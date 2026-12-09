<?php

namespace App\Domains\Attendance\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Services\BranchAccessService;
use App\Domains\Attendance\Exceptions\AttendanceException;
use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Services\CustomerService;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Services\MembershipAccessService;
use App\Domains\Memberships\Services\MembershipSessionService;
use App\Domains\Payments\Services\PaymentService;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceService
{
    public const TIMEZONE = 'America/La_Paz';

    /**
     * Registers a keyboard check-in.
     *
     * @param  array{ci: string, branch_id: int|string, idempotency_key: string}  $data
     * @return array{attendance: Attendance, replay: bool}
     *
     * @throws AttendanceException
     */
    public function checkIn(array $data, User $user): array
    {
        return $this->register(
            ci: (string) $data['ci'],
            branchId: (int) $data['branch_id'],
            idempotencyKey: (string) $data['idempotency_key'],
            tipo: Attendance::TIPO_TECLADO,
            notas: null,
            motivo: null,
            membershipId: null,
            user: $user,
        );
    }

    /**
     * Registers a manual entry with the same membership rules as a
     * regular check-in. An explicit membership_id restricts the
     * selection to that membership (operator intent); otherwise the
     * deterministic selection applies.
     *
     * @param  array{ci: string, branch_id: int|string, motivo: string, notas?: ?string, membership_id?: ?int, idempotency_key?: ?string}  $data
     * @return array{attendance: Attendance, replay: bool}
     *
     * @throws AttendanceException
     */
    public function manual(array $data, User $user): array
    {
        $motivo = (string) $data['motivo'];
        $extra = trim((string) ($data['notas'] ?? ''));
        $notas = $extra === '' ? $motivo : $motivo."\n".$extra;

        return $this->register(
            ci: (string) $data['ci'],
            branchId: (int) $data['branch_id'],
            idempotencyKey: isset($data['idempotency_key']) && $data['idempotency_key'] !== ''
                ? (string) $data['idempotency_key']
                : null,
            tipo: Attendance::TIPO_MANUAL,
            notas: $notas,
            motivo: $motivo,
            membershipId: isset($data['membership_id']) ? (int) $data['membership_id'] : null,
            user: $user,
        );
    }

    /**
     * Registers a casual guest session: no membership, the shared
     * "Cliente Sesión" placeholder customer, and a mandatory charge
     * computed from settings inside the same transaction.
     *
     * @param  array{branch_id: int|string, idempotency_key: string, metodo: string, referencia?: ?string, notas?: ?string}  $data
     * @return array{attendance: Attendance, payment: Payment, replay: bool}
     *
     * @throws AttendanceException
     * @throws AccessControlException
     */
    public function guest(array $data, User $user): array
    {
        $branchId = (int) $data['branch_id'];
        $idempotencyKey = (string) $data['idempotency_key'];

        Log::info('API: Registrar sesión de invitado', [
            'usuario' => $user->email,
            'branch_id' => $branchId,
        ]);

        // Never trust branch_id from the frontend.
        app(BranchAccessService::class)
            ->assertCanAccessBranch($user, $branchId);

        $branch = Branch::query()->find($branchId);

        if (! $branch || $branch->status !== 'active') {
            throw new AttendanceException('La sucursal no está activa para registrar ingresos.', 409);
        }

        // Idempotency fast path: same key → replay the original result.
        $existing = Attendance::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing) {
            return $this->replayGuest($existing, $branchId);
        }

        $customer = app(CustomerService::class)->findOrCreateGuest($branchId);
        $now = now(self::TIMEZONE);

        try {
            return DB::transaction(function () use ($customer, $branchId, $now, $idempotencyKey, $data, $user): array {
                $attendance = Attendance::create([
                    'customer_id' => $customer->id,
                    'membership_id' => null,
                    'branch_id' => $branchId,
                    'asistencia' => $now,
                    'tipo_asistencia' => Attendance::TIPO_INVITADO,
                    'session_consumida' => false,
                    'session_movement_id' => null,
                    'registrado_por' => $user->id,
                    'notas' => $data['notas'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                ]);

                // The charge is mandatory: a failure rolls the attendance
                // back, so an attendance row always has its payment.
                $payment = app(PaymentService::class)->registerForGuest($attendance, [
                    'metodo' => (string) $data['metodo'],
                    'referencia' => $data['referencia'] ?? null,
                ], $user);

                return [
                    'attendance' => $attendance->fresh($this->relations()),
                    'payment' => $payment,
                    'replay' => false,
                ];
            });
        } catch (QueryException $e) {
            // Concurrent request inserted the same idempotency_key:
            // this transaction was rolled back by the unique index.
            if ($this->isUniqueViolation($e)) {
                $existing = Attendance::query()->where('idempotency_key', $idempotencyKey)->first();

                if ($existing) {
                    return $this->replayGuest($existing, $branchId);
                }
            }

            throw $e;
        }
    }

    /**
     * Paginated attendance list scoped to the branches the user may
     * see: users without attendances.view-all only see their own.
     *
     * @param  array{fecha_inicio?: string, fecha_fin?: string, customer_id?: int, codigo?: string, branch_id?: int, membership_id?: int, tipo_asistencia?: string, registrado_por?: int, per_page?: int}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $query = Attendance::query()
            ->with([
                'customer:id,codigo,nombres,apellidos,fotografia',
                'membership:id,membership_plan_id,tipo_membresia_snapshot,fecha_inicio,fecha_fin,estado',
                'membership.plan:id,nombre,tipo_membresia',
                'branch:id,name,code',
                'registeredBy:id,name,email',
            ])
            ->orderByDesc('asistencia')
            ->orderByDesc('id');

        $this->applyScope($query, $user);
        $this->applyFilters($query, $filters);

        return $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
    }

    public function find(int $id): ?Attendance
    {
        return Attendance::query()
            ->with($this->relations())
            ->find($id);
    }

    /**
     * @param  array{per_page?: int}  $filters
     */
    public function historyFor(Customer $customer, User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Attendance::query()
            ->with($this->relations())
            ->where('customer_id', $customer->id)
            ->orderByDesc('asistencia')
            ->orderByDesc('id');

        $this->applyScope($query, $user);

        return $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
    }

    /**
     * Attendance of the current day in America/La_Paz.
     *
     * @param  array{per_page?: int}  $filters
     */
    public function today(User $user, array $filters = []): LengthAwarePaginator
    {
        $query = Attendance::query()
            ->with($this->relations())
            ->whereDate('asistencia', $this->currentDate())
            ->orderByDesc('asistencia')
            ->orderByDesc('id');

        $this->applyScope($query, $user);

        return $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
    }

    /**
     * Day summary: totals, unique customers, per branch, manual
     * entries and per membership type. Unique customers are counted
     * with COUNT(DISTINCT customer_id), never as attendance rows.
     *
     * @param  array{fecha?: string}  $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters, User $user): array
    {
        $fecha = $filters['fecha'] ?? $this->currentDate();

        $query = Attendance::query()->whereDate('asistencia', $fecha);
        $this->applyScope($query, $user);

        $total = (clone $query)->count();
        $clientesUnicos = (clone $query)->distinct()->count('customer_id');

        $porSucursal = (clone $query)->toBase()
            ->select('branch_id', DB::raw('COUNT(*) as total'))
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id')
            ->map(fn ($count, $branchId) => (int) $count)
            ->all();

        $branches = Branch::query()
            ->whereIn('id', array_keys($porSucursal))
            ->get(['id', 'name', 'code'])
            ->keyBy('id');

        $porSucursal = collect($porSucursal)
            ->map(fn (int $count, int $branchId) => [
                'branch_id' => $branchId,
                'name' => $branches[$branchId]->name ?? null,
                'code' => $branches[$branchId]->code ?? null,
                'total' => $count,
            ])
            ->values()
            ->all();

        $manuales = (clone $query)->where('tipo_asistencia', Attendance::TIPO_MANUAL)->count();

        // LEFT JOIN: guest sessions have no membership and must still
        // appear in the breakdown under "sin_membresia".
        $porTipo = (clone $query)->toBase()
            ->leftJoin('memberships', 'attendances.membership_id', '=', 'memberships.id')
            ->selectRaw("COALESCE(memberships.tipo_membresia_snapshot, 'sin_membresia') as tipo, COUNT(*) as total")
            ->groupByRaw("COALESCE(memberships.tipo_membresia_snapshot, 'sin_membresia')")
            ->pluck('total', 'tipo')
            ->map(fn ($count) => (int) $count)
            ->all();

        return [
            'fecha' => $fecha,
            'total_ingresos' => $total,
            'clientes_unicos' => $clientesUnicos,
            'por_sucursal' => $porSucursal,
            'ingresos_manuales' => $manuales,
            'por_tipo_membresia' => $porTipo,
        ];
    }

    /**
     * Shared flow for check-in and manual registration.
     *
     * @return array{attendance: Attendance, replay: bool}
     *
     * @throws AttendanceException
     */
    private function register(
        string $ci,
        int $branchId,
        ?string $idempotencyKey,
        string $tipo,
        ?string $notas,
        ?string $motivo,
        ?int $membershipId,
        User $user,
    ): array {
        Log::info('API: Registrar asistencia', [
            'usuario' => $user->email,
            'ci' => $ci,
            'branch_id' => $branchId,
            'tipo' => $tipo,
        ]);

        $customer = app(CustomerService::class)->findByCi($ci);

        if (! $customer) {
            throw new AttendanceException('Cliente no encontrado.', 404);
        }

        if ($customer->estado !== Customer::STATUS_ACTIVE) {
            throw new AttendanceException('El cliente está inactivo y no puede registrar ingresos.', 409);
        }

        // Never trust branch_id from the frontend.
        app(BranchAccessService::class)
            ->assertCanAccessBranch($user, $branchId);

        $branch = Branch::query()->find($branchId);

        if (! $branch || $branch->status !== 'active') {
            throw new AttendanceException('La sucursal no está activa para registrar ingresos.', 409);
        }

        // Idempotency fast path: same key → replay the original result.
        if ($idempotencyKey !== null) {
            $existing = Attendance::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                return $this->replay($existing, $customer, $branchId, $tipo);
            }
        }

        $now = now(self::TIMEZONE);

        $membership = $this->selectMembership($customer, $branchId, $now, $membershipId);

        if (! $membership) {
            throw new AttendanceException(
                $membershipId !== null
                    ? 'La membresía indicada no puede utilizarse en esta sucursal o fecha.'
                    : 'El cliente no tiene una membresía válida para esta sucursal o fecha.',
                409,
            );
        }

        $consumes = $this->consumesSessions($membership);

        try {
            $attendance = DB::transaction(function () use ($customer, $membership, $branchId, $now, $idempotencyKey, $tipo, $notas, $motivo, $user, $consumes): Attendance {
                $attendance = Attendance::create([
                    'customer_id' => $customer->id,
                    'membership_id' => $membership->id,
                    'branch_id' => $branchId,
                    'asistencia' => $now,
                    'tipo_asistencia' => $tipo,
                    'session_consumida' => false,
                    'session_movement_id' => null,
                    'registrado_por' => $user->id,
                    'notas' => $notas,
                    'idempotency_key' => $idempotencyKey,
                ]);

                // Session plans debit one session per successful entry.
                // debit() re-validates state, vigencia and balance under
                // lockForUpdate; any failure rolls the attendance back.
                if ($consumes) {
                    $movement = app(MembershipSessionService::class)->debit(
                        $membership,
                        1,
                        $this->movementDescription($attendance, $tipo, $motivo),
                        $user->id,
                    );

                    $attendance->update([
                        'session_movement_id' => $movement->id,
                        'session_consumida' => true,
                    ]);
                }

                return $attendance->fresh($this->relations());
            });
        } catch (MembershipException $e) {
            // debit() failure: the attendance insert was rolled back by
            // the surrounding transaction; surface the conflict as-is.
            throw new AttendanceException($e->getMessage(), $e->status());
        } catch (QueryException $e) {
            // Concurrent request inserted the same idempotency_key:
            // this transaction was rolled back by the unique index.
            if ($idempotencyKey !== null && $this->isUniqueViolation($e)) {
                $existing = Attendance::query()->where('idempotency_key', $idempotencyKey)->first();

                if ($existing) {
                    return $this->replay($existing, $customer, $branchId, $tipo);
                }
            }

            throw $e;
        }

        return ['attendance' => $attendance, 'replay' => false];
    }

    /**
     * Deterministic membership selection: among the memberships of the
     * customer usable at this branch on this date, pick the one with
     * the earliest expiration (never-expiring memberships last), and on
     * a tie the oldest (lowest id). Session-consuming memberships with
     * an empty balance are skipped in favour of another valid option.
     */
    private function selectMembership(Customer $customer, int $branchId, CarbonInterface $now, ?int $membershipId): ?Membership
    {
        $query = Membership::query()
            ->where('customer_id', $customer->id)
            ->orderByRaw('fecha_fin IS NULL')
            ->orderBy('fecha_fin')
            ->orderBy('id');

        if ($membershipId !== null) {
            $query->whereKey($membershipId);
        }

        $access = app(MembershipAccessService::class);
        $sessions = app(MembershipSessionService::class);

        foreach ($query->get() as $membership) {
            if (! $access->canUse($membership, $branchId, $now)) {
                continue;
            }

            if ($this->consumesSessions($membership) && $sessions->balance($membership) < 1) {
                continue;
            }

            return $membership;
        }

        return null;
    }

    /**
     * Session consumption follows the membership type snapshot:
     * por_tiempo never consumes; por_sesion and hibrido consume one
     * session per successful entry.
     */
    public function consumesSessions(Membership $membership): bool
    {
        return in_array($membership->tipo_membresia_snapshot, [
            MembershipPlan::TIPO_POR_SESION,
            MembershipPlan::TIPO_HIBRIDO,
        ], true);
    }

    /**
     * An idempotency key may only replay the operation it was issued
     * for: same customer, branch and entry type, otherwise it is a
     * different operation and must not be silently reused.
     */
    public function matchesIdempotency(Attendance $existing, Customer $customer, int $branchId, string $tipo): bool
    {
        return $existing->customer_id === $customer->id
            && $existing->branch_id === $branchId
            && $existing->tipo_asistencia === $tipo;
    }

    /**
     * @return array{attendance: Attendance, replay: bool}
     *
     * @throws AttendanceException
     */
    private function replay(Attendance $existing, Customer $customer, int $branchId, string $tipo): array
    {
        if (! $this->matchesIdempotency($existing, $customer, $branchId, $tipo)) {
            throw new AttendanceException('La clave idempotente ya fue utilizada para otra operación.', 409);
        }

        Log::info('API: Replay idempotente de asistencia', [
            'attendance_id' => $existing->id,
            'idempotency_key' => $existing->idempotency_key,
        ]);

        return ['attendance' => $existing->fresh($this->relations()), 'replay' => true];
    }

    /**
     * Replay for a guest session: the original attendance must be an
     * invitado entry of this branch owned by the shared placeholder.
     *
     * @return array{attendance: Attendance, payment: Payment|null, replay: bool}
     *
     * @throws AttendanceException
     */
    private function replayGuest(Attendance $existing, int $branchId): array
    {
        $customer = Customer::withTrashed()
            ->where('ci', CustomerService::GUEST_CI)
            ->first();

        if (! $customer || ! $this->matchesIdempotency($existing, $customer, $branchId, Attendance::TIPO_INVITADO)) {
            throw new AttendanceException('La clave idempotente ya fue utilizada para otra operación.', 409);
        }

        Log::info('API: Replay idempotente de sesión de invitado', [
            'attendance_id' => $existing->id,
            'idempotency_key' => $existing->idempotency_key,
        ]);

        return [
            'attendance' => $existing->fresh($this->relations()),
            'payment' => $existing->payment()->first(),
            'replay' => true,
        ];
    }

    private function movementDescription(Attendance $attendance, string $tipo, ?string $motivo): string
    {
        $base = $tipo === Attendance::TIPO_MANUAL
            ? 'Ingreso manual'.($motivo !== null ? ": {$motivo}" : '')
            : 'Ingreso registrado';

        return $base." (asistencia #{$attendance->id})";
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['fecha_inicio'])) {
            $query->whereDate('asistencia', '>=', $filters['fecha_inicio']);
        }

        if (! empty($filters['fecha_fin'])) {
            $query->whereDate('asistencia', '<=', $filters['fecha_fin']);
        }

        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }

        if (! empty($filters['codigo'])) {
            $query->whereHas('customer', fn ($q) => $q->where('codigo', (string) $filters['codigo']));
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['membership_id'])) {
            $query->where('membership_id', (int) $filters['membership_id']);
        }

        if (! empty($filters['tipo_asistencia'])) {
            $query->where('tipo_asistencia', $filters['tipo_asistencia']);
        }

        if (! empty($filters['registrado_por'])) {
            $query->where('registrado_por', (int) $filters['registrado_por']);
        }
    }

    /**
     * Cross-branch visibility is a permission (attendances.view-all):
     * only super-admin and admin-general hold it, everyone else is
     * restricted to their assigned branches.
     */
    private function applyScope(Builder $query, User $user): Builder
    {
        if ($user->can('attendances.view-all')) {
            return $query;
        }

        return $query->forBranches(
            $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'customer:id,codigo,nombres,apellidos,fotografia',
            'membership:id,membership_plan_id,tipo_membresia_snapshot,fecha_inicio,fecha_fin,estado',
            'membership.plan:id,nombre,tipo_membresia',
            'branch:id,name,code',
            'registeredBy:id,name,email',
            'sessionMovement:id,membership_id,tipo_movimiento,cantidad',
        ];
    }

    public function currentDate(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return ($e->errorInfo[0] ?? null) === '23000'
            || str_contains($e->getMessage(), 'UNIQUE constraint failed')
            || str_contains($e->getMessage(), 'Duplicate entry');
    }
}

<?php

namespace App\Domains\Reports\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Services\BranchAccessService;
use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Payments\Models\Payment;
use App\Domains\Products\Models\Product;
use App\Domains\Products\Models\Sale;
use App\Domains\Reports\Exceptions\ReportsException;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public const TIMEZONE = 'America/La_Paz';

    /**
     * Dashboard KPIs: registered customers, active memberships,
     * attendances of the day, income of the month, the attendance
     * series of the last 7 days and the active membership
     * distribution by type. All figures are branch-scoped.
     *
     * @param  array{fecha?: string, branch_id?: int}  $filters
     * @return array<string, mixed>
     *
     * @throws ReportsException
     */
    public function dashboard(array $filters, User $user): array
    {
        $fecha = Carbon::parse($filters['fecha'] ?? $this->currentDate(), self::TIMEZONE)->toDateString();
        $branchId = $this->assertBranchAccess($filters, $user);
        $branchIds = $this->accessibleBranchIds($user);

        $clientesRegistrados = Customer::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('registro_branch_id', $branchId))
            ->count();

        $membresiasActivas = Membership::query()
            ->active()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->count();

        $asistenciasDia = Attendance::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('attendances.branch_id', $branchId))
            ->where('asistencia', '>=', $this->dayStartWall($fecha))
            ->where('asistencia', '<', $this->nextDayStartWall($fecha))
            ->count();

        $mesInicio = Carbon::parse($fecha, self::TIMEZONE)->startOfMonth();
        $ingresosMes = (float) Payment::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->where('fecha_pago', '>=', $mesInicio->toDateString().' 00:00:00')
            ->where('fecha_pago', '<', $mesInicio->copy()->addMonth()->toDateString().' 00:00:00')
            ->whereDoesntHave('sale', fn (Builder $query) => $query->where('estado', Sale::ESTADO_ANULADA))
            ->sum('importe');

        $serieDesde = Carbon::parse($fecha, self::TIMEZONE)->subDays(6)->toDateString();
        $serieTimestamps = Attendance::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('attendances.branch_id', $branchId))
            ->where('asistencia', '>=', $this->dayStartWall($serieDesde))
            ->where('asistencia', '<', $this->nextDayStartWall($fecha))
            ->get(['asistencia'])
            ->map(fn (Attendance $attendance) => $attendance->asistencia)
            ->all();

        $distribucion = Membership::query()
            ->active()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->toBase()
            ->selectRaw('tipo_membresia_snapshot as tipo, COUNT(*) as total')
            ->groupBy('tipo_membresia_snapshot')
            ->pluck('total', 'tipo')
            ->map(fn ($total) => (int) $total)
            ->all();

        return [
            'fecha' => $fecha,
            'clientes_registrados' => $clientesRegistrados,
            'membresias_activas' => $membresiasActivas,
            'asistencias_dia' => $asistenciasDia,
            'ingresos_mes' => (float) round($ingresosMes, 2),
            'serie_asistencia_semana' => $this->countByDay($serieTimestamps, $serieDesde, $fecha),
            'distribucion_membresias' => $distribucion,
        ];
    }

    /**
     * Income totals for a date range: amount, payment count and
     * breakdowns by method, branch and day. Amounts are summed in
     * PHP from a single read to stay database-agnostic.
     *
     * @param  array{fecha_inicio?: string, fecha_fin?: string, branch_id?: int, metodo_pago?: string}  $filters
     * @return array<string, mixed>
     *
     * @throws ReportsException
     */
    public function incomes(array $filters, User $user): array
    {
        [$from, $to] = $this->resolveRange(
            $filters,
            Carbon::parse($this->currentDate(), self::TIMEZONE)->startOfMonth()->toDateString(),
            $this->currentDate(),
        );
        $branchId = $this->assertBranchAccess($filters, $user);
        $branchIds = $this->accessibleBranchIds($user);

        $query = Payment::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->where('fecha_pago', '>=', $this->dayStartWall($from))
            ->where('fecha_pago', '<', $this->nextDayStartWall($to))
            // Voided product sales do not count as income; their
            // payment rows stay in the ledger untouched.
            ->whereDoesntHave('sale', fn (Builder $query) => $query->where('estado', Sale::ESTADO_ANULADA));

        if (! empty($filters['metodo_pago'])) {
            $query->where('metodo_pago', $filters['metodo_pago']);
        }

        $rows = $query->get(['fecha_pago', 'importe', 'metodo_pago', 'branch_id']);

        $totalImporte = 0.0;
        $porMetodo = [];
        $porSucursal = [];
        $porDia = array_fill_keys($this->daysBetween($from, $to), ['cantidad' => 0, 'total' => 0.0]);

        foreach ($rows as $row) {
            $importe = (float) $row->importe;
            $totalImporte += $importe;

            $metodo = (string) $row->metodo_pago;
            $porMetodo[$metodo]['metodo'] = $metodo;
            $porMetodo[$metodo]['cantidad'] = ($porMetodo[$metodo]['cantidad'] ?? 0) + 1;
            $porMetodo[$metodo]['total'] = ($porMetodo[$metodo]['total'] ?? 0.0) + $importe;

            $sucursalId = (int) $row->branch_id;
            $porSucursal[$sucursalId]['branch_id'] = $sucursalId;
            $porSucursal[$sucursalId]['cantidad'] = ($porSucursal[$sucursalId]['cantidad'] ?? 0) + 1;
            $porSucursal[$sucursalId]['total'] = ($porSucursal[$sucursalId]['total'] ?? 0.0) + $importe;

            $dia = $row->fecha_pago->toDateString();
            if (isset($porDia[$dia])) {
                $porDia[$dia]['cantidad']++;
                $porDia[$dia]['total'] += $importe;
            }
        }

        return [
            'fecha_inicio' => $from,
            'fecha_fin' => $to,
            'total_importe' => (float) round($totalImporte, 2),
            'total_pagos' => $rows->count(),
            'por_metodo' => collect($porMetodo)
                ->map(fn (array $item) => [
                    'metodo' => $item['metodo'],
                    'cantidad' => $item['cantidad'],
                    'total' => (float) round($item['total'], 2),
                ])
                ->values()
                ->all(),
            'por_sucursal' => $this->hydrateBranchTotals($porSucursal),
            'por_dia' => collect($porDia)
                ->map(fn (array $item, string $fecha) => [
                    'fecha' => $fecha,
                    'cantidad' => $item['cantidad'],
                    'total' => (float) round($item['total'], 2),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Attendance totals for a date range: total entries, unique
     * customers and breakdowns by day, branch and entry type.
     *
     * @param  array{fecha_inicio?: string, fecha_fin?: string, branch_id?: int}  $filters
     * @return array<string, mixed>
     *
     * @throws ReportsException
     */
    public function attendances(array $filters, User $user): array
    {
        [$from, $to] = $this->resolveRange(
            $filters,
            Carbon::parse($this->currentDate(), self::TIMEZONE)->subDays(6)->toDateString(),
            $this->currentDate(),
        );
        $branchId = $this->assertBranchAccess($filters, $user);
        $branchIds = $this->accessibleBranchIds($user);

        $query = Attendance::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('attendances.branch_id', $branchId))
            ->where('asistencia', '>=', $this->dayStartWall($from))
            ->where('asistencia', '<', $this->nextDayStartWall($to));

        $total = (clone $query)->count();
        $clientesUnicos = (clone $query)->distinct()->count('customer_id');

        $serieTimestamps = (clone $query)
            ->get(['asistencia'])
            ->map(fn (Attendance $attendance) => $attendance->asistencia)
            ->all();

        $porSucursal = (clone $query)->toBase()
            ->select('branch_id', DB::raw('COUNT(*) as total'))
            ->groupBy('branch_id')
            ->pluck('total', 'branch_id')
            ->map(fn ($count) => (int) $count)
            ->all();

        $porTipo = (clone $query)->toBase()
            ->select('tipo_asistencia', DB::raw('COUNT(*) as total'))
            ->groupBy('tipo_asistencia')
            ->pluck('total', 'tipo_asistencia')
            ->map(fn ($count) => (int) $count)
            ->all();

        return [
            'fecha_inicio' => $from,
            'fecha_fin' => $to,
            'total' => $total,
            'clientes_unicos' => $clientesUnicos,
            'por_dia' => $this->countByDay($serieTimestamps, $from, $to),
            'por_sucursal' => $this->hydrateBranchCounts($porSucursal),
            'por_tipo_asistencia' => $porTipo,
        ];
    }

    /**
     * Memberships expiring within the next N days plus the ones
     * already expired (estado expirado, or still active with a
     * fecha_fin in the past).
     *
     * @param  array{dias?: int, branch_id?: int}  $filters
     * @return array<string, mixed>
     *
     * @throws ReportsException
     */
    public function expiringMemberships(array $filters, User $user): array
    {
        $dias = (int) ($filters['dias'] ?? 30);

        if ($dias < 1 || $dias > 365) {
            throw new ReportsException('El valor de días debe estar entre 1 y 365.', 422);
        }

        $branchId = $this->assertBranchAccess($filters, $user);
        $branchIds = $this->accessibleBranchIds($user);
        $hoy = Carbon::parse($this->currentDate(), self::TIMEZONE)->startOfDay();
        $limite = $hoy->copy()->addDays($dias);

        $base = fn (): Builder => Membership::query()
            ->with([
                'customer:id,codigo,nombres,apellidos,ci',
                'branch:id,name,code',
            ])
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId));

        $porVencer = $base()
            ->active()
            ->whereNotNull('fecha_fin')
            ->where('fecha_fin', '>=', $hoy->toDateString())
            ->where('fecha_fin', '<=', $limite->toDateString())
            ->orderBy('fecha_fin')
            ->orderBy('id')
            ->get()
            ->map(fn (Membership $membership) => $this->membershipReportItem($membership, 'dias_restantes', $hoy))
            ->values()
            ->all();

        $expiradas = $base()
            ->where(function (Builder $query) use ($hoy) {
                $query->where('estado', Membership::ESTADO_EXPIRADO)
                    ->orWhere(function (Builder $query) use ($hoy) {
                        $query->where('estado', Membership::ESTADO_ACTIVO)
                            ->whereNotNull('fecha_fin')
                            ->where('fecha_fin', '<', $hoy->toDateString());
                    });
            })
            ->orderByDesc('fecha_fin')
            ->orderBy('id')
            ->get()
            ->map(fn (Membership $membership) => $this->membershipReportItem($membership, 'dias_vencida', $hoy))
            ->values()
            ->all();

        return [
            'fecha' => $hoy->toDateString(),
            'dias' => $dias,
            'total_por_vencer' => count($porVencer),
            'por_vencer' => $porVencer,
            'total_expiradas' => count($expiradas),
            'expiradas' => $expiradas,
        ];
    }

    /**
     * Active products expiring today or within the next N days plus
     * the ones already expired. Purely informational: expiration
     * never blocks a sale.
     *
     * @param  array{dias?: int, branch_id?: int}  $filters
     * @return array<string, mixed>
     *
     * @throws ReportsException
     */
    public function expiringProducts(array $filters, User $user): array
    {
        $dias = (int) ($filters['dias'] ?? 30);

        if ($dias < 1 || $dias > 365) {
            throw new ReportsException('El valor de días debe estar entre 1 y 365.', 422);
        }

        $branchId = $this->assertBranchAccess($filters, $user);
        $branchIds = $this->accessibleBranchIds($user);
        $hoy = Carbon::parse($this->currentDate(), self::TIMEZONE)->startOfDay();

        $base = fn (): Builder => Product::query()
            ->with('branch:id,name,code')
            ->active()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId));

        $porVencer = $base()
            ->porVencer($dias)
            ->orderBy('fecha_vencimiento')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product) => $this->productReportItem($product, 'dias_restantes', $hoy))
            ->values()
            ->all();

        $vencidos = $base()
            ->vencidos()
            ->orderByDesc('fecha_vencimiento')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product) => $this->productReportItem($product, 'dias_vencida', $hoy))
            ->values()
            ->all();

        return [
            'fecha' => $hoy->toDateString(),
            'dias' => $dias,
            'total_por_vencer' => count($porVencer),
            'por_vencer' => $porVencer,
            'total_vencidos' => count($vencidos),
            'vencidos' => $vencidos,
        ];
    }

    /**
     * Cash-close style report per staff member for a date range:
     * payments received (broken down by method and origin) plus
     * sales made (active and voided counted separately). Only the
     * staff with movements in the period appear. Voided-sale
     * payments are excluded, matching the incomes report.
     *
     * @param  array{fecha_inicio?: string, fecha_fin?: string, branch_id?: int, user_id?: int}  $filters
     * @return array<string, mixed>
     *
     * @throws ReportsException
     */
    public function staffCashClose(array $filters, User $user): array
    {
        [$from, $to] = $this->resolveRange($filters, $this->currentDate(), $this->currentDate());
        $branchId = $this->assertBranchAccess($filters, $user);
        $branchIds = $this->accessibleBranchIds($user);
        $staffId = ! empty($filters['user_id']) ? (int) $filters['user_id'] : null;

        $payments = Payment::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($staffId !== null, fn (Builder $query) => $query->where('recibido_por', $staffId))
            ->where('fecha_pago', '>=', $this->dayStartWall($from))
            ->where('fecha_pago', '<', $this->nextDayStartWall($to))
            ->whereDoesntHave('sale', fn (Builder $query) => $query->where('estado', Sale::ESTADO_ANULADA))
            ->get(['importe', 'metodo_pago', 'recibido_por', 'membership_id', 'attendance_id', 'sale_id']);

        $sales = Sale::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($staffId !== null, fn (Builder $query) => $query->where('vendido_por', $staffId))
            ->where('fecha_venta', '>=', $this->dayStartWall($from))
            ->where('fecha_venta', '<', $this->nextDayStartWall($to))
            ->get(['vendido_por', 'total', 'estado']);

        $buckets = [];

        foreach ($payments as $payment) {
            $id = (int) $payment->recibido_por;

            if ($id === 0) {
                continue;
            }

            if (! isset($buckets[$id])) {
                $buckets[$id] = $this->emptyStaffBucket();
            }

            $importe = (float) $payment->importe;
            $metodo = (string) $payment->metodo_pago;
            $origen = $this->paymentOrigin($payment);

            $buckets[$id]['cobros']['cantidad']++;
            $buckets[$id]['cobros']['total'] += $importe;

            $buckets[$id]['cobros']['por_metodo'][$metodo]['metodo'] = $metodo;
            $buckets[$id]['cobros']['por_metodo'][$metodo]['cantidad'] = ($buckets[$id]['cobros']['por_metodo'][$metodo]['cantidad'] ?? 0) + 1;
            $buckets[$id]['cobros']['por_metodo'][$metodo]['total'] = ($buckets[$id]['cobros']['por_metodo'][$metodo]['total'] ?? 0.0) + $importe;

            $buckets[$id]['cobros']['por_origen'][$origen]['origen'] = $origen;
            $buckets[$id]['cobros']['por_origen'][$origen]['cantidad'] = ($buckets[$id]['cobros']['por_origen'][$origen]['cantidad'] ?? 0) + 1;
            $buckets[$id]['cobros']['por_origen'][$origen]['total'] = ($buckets[$id]['cobros']['por_origen'][$origen]['total'] ?? 0.0) + $importe;
        }

        foreach ($sales as $sale) {
            $id = (int) $sale->vendido_por;

            if ($id === 0) {
                continue;
            }

            if (! isset($buckets[$id])) {
                $buckets[$id] = $this->emptyStaffBucket();
            }

            $total = (float) $sale->total;

            if ($sale->estado === Sale::ESTADO_ANULADA) {
                $buckets[$id]['ventas']['cantidad_anuladas']++;
                $buckets[$id]['ventas']['total_anuladas'] += $total;
            } else {
                $buckets[$id]['ventas']['cantidad']++;
                $buckets[$id]['ventas']['total'] += $total;
            }
        }

        if ($buckets === []) {
            return $this->staffCashClosePayload($from, $to, [], $payments->count(), 0.0, 0, 0.0, 0, 0.0);
        }

        $users = $this->userIndex(array_keys($buckets));

        $porPersonal = collect($buckets)
            ->map(fn (array $bucket, int $id) => [
                'user_id' => $id,
                'name' => $users->get($id)?->name,
                'email' => $users->get($id)?->email,
                'cobros' => [
                    'cantidad' => $bucket['cobros']['cantidad'],
                    'total' => (float) round($bucket['cobros']['total'], 2),
                    'por_metodo' => collect($bucket['cobros']['por_metodo'])
                        ->sortKeys()
                        ->map(fn (array $item) => [
                            'metodo' => $item['metodo'],
                            'cantidad' => $item['cantidad'],
                            'total' => (float) round($item['total'], 2),
                        ])
                        ->values()
                        ->all(),
                    'por_origen' => collect($bucket['cobros']['por_origen'])
                        ->sortKeys()
                        ->map(fn (array $item) => [
                            'origen' => $item['origen'],
                            'cantidad' => $item['cantidad'],
                            'total' => (float) round($item['total'], 2),
                        ])
                        ->values()
                        ->all(),
                ],
                'ventas' => [
                    'cantidad' => $bucket['ventas']['cantidad'],
                    'total' => (float) round($bucket['ventas']['total'], 2),
                    'cantidad_anuladas' => $bucket['ventas']['cantidad_anuladas'],
                    'total_anuladas' => (float) round($bucket['ventas']['total_anuladas'], 2),
                ],
            ])
            ->sortBy([['name', 'asc'], ['user_id', 'asc']])
            ->values()
            ->all();

        $totalCobros = array_sum(array_map(fn (array $item) => $item['cobros']['total'], $porPersonal));
        $totalPagos = array_sum(array_map(fn (array $item) => $item['cobros']['cantidad'], $porPersonal));
        $cantActivas = array_sum(array_map(fn (array $item) => $item['ventas']['cantidad'], $porPersonal));
        $totalActivas = array_sum(array_map(fn (array $item) => $item['ventas']['total'], $porPersonal));
        $cantAnuladas = array_sum(array_map(fn (array $item) => $item['ventas']['cantidad_anuladas'], $porPersonal));
        $totalAnuladas = array_sum(array_map(fn (array $item) => $item['ventas']['total_anuladas'], $porPersonal));

        return $this->staffCashClosePayload(
            $from,
            $to,
            $porPersonal,
            $totalPagos,
            $totalCobros,
            $cantActivas,
            $totalActivas,
            $cantAnuladas,
            $totalAnuladas,
        );
    }

    /**
     * @return array{cobros: array{cantidad: int, total: float, por_metodo: array<string, array<string, mixed>>, por_origen: array<string, array<string, mixed>>}, ventas: array{cantidad: int, total: float, cantidad_anuladas: int, total_anuladas: float}}
     */
    private function emptyStaffBucket(): array
    {
        return [
            'cobros' => [
                'cantidad' => 0,
                'total' => 0.0,
                'por_metodo' => [],
                'por_origen' => [],
            ],
            'ventas' => [
                'cantidad' => 0,
                'total' => 0.0,
                'cantidad_anuladas' => 0,
                'total_anuladas' => 0.0,
            ],
        ];
    }

    private function paymentOrigin(Payment $payment): string
    {
        return match (true) {
            $payment->sale_id !== null => 'venta',
            $payment->attendance_id !== null => 'invitado',
            default => 'membresia',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $porPersonal
     * @return array<string, mixed>
     */
    private function staffCashClosePayload(
        string $from,
        string $to,
        array $porPersonal,
        int $totalPagos,
        float $totalCobros,
        int $cantidadVentasActivas,
        float $totalVentasActivas,
        int $cantidadVentasAnuladas,
        float $totalVentasAnuladas,
    ): array {
        return [
            'fecha_inicio' => $from,
            'fecha_fin' => $to,
            'resumen' => [
                'total_pagos' => $totalPagos,
                'total_cobros' => (float) round($totalCobros, 2),
                'cantidad_ventas_activas' => $cantidadVentasActivas,
                'total_ventas_activas' => (float) round($totalVentasActivas, 2),
                'cantidad_ventas_anuladas' => $cantidadVentasAnuladas,
                'total_ventas_anuladas' => (float) round($totalVentasAnuladas, 2),
            ],
            'por_personal' => $porPersonal,
        ];
    }

    /**
     * Customers registered within a date range (counted by created_at
     * converted to America/La_Paz) with per-day and per-branch
     * breakdowns of the registration branch.
     *
     * @param  array{fecha_inicio?: string, fecha_fin?: string, branch_id?: int}  $filters
     * @return array<string, mixed>
     *
     * @throws ReportsException
     */
    public function newCustomers(array $filters, User $user): array
    {
        [$from, $to] = $this->resolveRange(
            $filters,
            Carbon::parse($this->currentDate(), self::TIMEZONE)->startOfMonth()->toDateString(),
            $this->currentDate(),
        );
        $branchId = $this->assertBranchAccess($filters, $user);
        $branchIds = $this->accessibleBranchIds($user);

        $rows = Customer::query()
            ->forBranches($branchIds)
            ->when($branchId !== null, fn (Builder $query) => $query->where('registro_branch_id', $branchId))
            ->where('created_at', '>=', $this->dayStartUtc($from))
            ->where('created_at', '<', $this->nextDayStartUtc($to))
            ->get(['created_at', 'registro_branch_id']);

        $porDia = array_fill_keys($this->daysBetween($from, $to), 0);
        $porSucursal = [];

        foreach ($rows as $row) {
            $dia = Carbon::parse($row->created_at)->setTimezone(self::TIMEZONE)->toDateString();
            if (isset($porDia[$dia])) {
                $porDia[$dia]++;
            }

            $sucursalId = (int) $row->registro_branch_id;
            $porSucursal[$sucursalId] = ($porSucursal[$sucursalId] ?? 0) + 1;
        }

        return [
            'fecha_inicio' => $from,
            'fecha_fin' => $to,
            'total' => $rows->count(),
            'por_dia' => collect($porDia)
                ->map(fn (int $total, string $fecha) => ['fecha' => $fecha, 'total' => $total])
                ->values()
                ->all(),
            'por_sucursal' => $this->hydrateBranchCounts($porSucursal),
        ];
    }

    /**
     * Shared shape for one membership row of the expiring report.
     *
     * @return array<string, mixed>
     */
    private function membershipReportItem(Membership $membership, string $dayKey, Carbon $reference): array
    {
        $fechaFin = $membership->fecha_fin;

        $dias = null;
        if ($fechaFin !== null) {
            $fin = Carbon::parse($fechaFin->toDateString(), self::TIMEZONE)->startOfDay();
            $dias = (int) abs($reference->copy()->diffInDays($fin));
        }

        return [
            'id' => $membership->id,
            'customer' => [
                'id' => $membership->customer?->id,
                'codigo' => $membership->customer?->codigo,
                'nombres' => $membership->customer?->nombres,
                'apellidos' => $membership->customer?->apellidos,
                'ci' => $membership->customer?->ci,
            ],
            'branch' => [
                'id' => $membership->branch?->id,
                'name' => $membership->branch?->name,
                'code' => $membership->branch?->code,
            ],
            'tipo_membresia' => $membership->tipo_membresia_snapshot,
            'fecha_inicio' => $membership->fecha_inicio?->toDateString(),
            'fecha_fin' => $fechaFin?->toDateString(),
            'estado' => $membership->estado,
            $dayKey => $dias,
        ];
    }

    /**
     * Shared shape for one product row of the expiring report.
     *
     * @return array<string, mixed>
     */
    private function productReportItem(Product $product, string $dayKey, Carbon $reference): array
    {
        $fecha = $product->fecha_vencimiento;

        $dias = null;
        if ($fecha !== null) {
            $fin = Carbon::parse($fecha->toDateString(), self::TIMEZONE)->startOfDay();
            $dias = (int) abs($reference->copy()->diffInDays($fin));
        }

        return [
            'id' => $product->id,
            'branch' => [
                'id' => $product->branch?->id,
                'name' => $product->branch?->name,
                'code' => $product->branch?->code,
            ],
            'nombre' => $product->nombre,
            'codigo' => $product->codigo,
            'precio' => (float) $product->precio,
            'stock' => (int) $product->stock,
            'estado' => $product->estado,
            'fecha_vencimiento' => $fecha?->toDateString(),
            $dayKey => $dias,
        ];
    }

    /**
     * Validates the requested branch against the user's access and
     * returns it, or null when no branch filter was sent. The
     * branch_id coming from the frontend is never trusted.
     *
     * @param  array{branch_id?: int}  $filters
     *
     * @throws AccessControlException
     */
    private function assertBranchAccess(array $filters, User $user): ?int
    {
        if (empty($filters['branch_id'])) {
            return null;
        }

        $branchId = (int) $filters['branch_id'];

        app(BranchAccessService::class)->assertCanAccessBranch($user, $branchId);

        return $branchId;
    }

    /**
     * Null means no restriction (global access roles).
     *
     * @return list<int>|null
     */
    private function accessibleBranchIds(User $user): ?array
    {
        if ($user->hasGlobalBranchAccess()) {
            return null;
        }

        return $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Normalizes the requested range, applying the report default
     * when no dates were sent.
     *
     * @param  array{fecha_inicio?: string, fecha_fin?: string}  $filters
     * @return array{0: string, 1: string}
     *
     * @throws ReportsException
     */
    private function resolveRange(array $filters, string $defaultFrom, string $defaultTo): array
    {
        $from = Carbon::parse($filters['fecha_inicio'] ?? $defaultFrom, self::TIMEZONE)->toDateString();
        $to = Carbon::parse($filters['fecha_fin'] ?? $defaultTo, self::TIMEZONE)->toDateString();

        if ($from > $to) {
            throw new ReportsException('La fecha fin debe ser mayor o igual a la fecha inicio.', 422);
        }

        return [$from, $to];
    }

    /**
     * Business datetime columns (asistencia, fecha_pago) store
     * America/La_Paz wall time, so their bounds are plain wall-time
     * strings, not UTC instants.
     */
    private function dayStartWall(string $date): string
    {
        return Carbon::parse($date, self::TIMEZONE)->toDateString().' 00:00:00';
    }

    /** Exclusive upper bound: start of the following day (wall time). */
    private function nextDayStartWall(string $date): string
    {
        return Carbon::parse($date, self::TIMEZONE)->addDay()->toDateString().' 00:00:00';
    }

    /**
     * created_at/updated_at are written by Eloquent in the
     * application timezone (UTC), so their bounds must be the UTC
     * instants of the America/La_Paz day edges.
     */
    private function dayStartUtc(string $date): Carbon
    {
        return Carbon::parse($date, self::TIMEZONE)->startOfDay()->utc();
    }

    /** Exclusive upper bound: start of the following day in UTC. */
    private function nextDayStartUtc(string $date): Carbon
    {
        return Carbon::parse($date, self::TIMEZONE)->addDay()->startOfDay()->utc();
    }

    /**
     * Every day of the range (inclusive) with zero-filled counts.
     * Timestamps come from datetime columns that already store
     * America/La_Paz wall time, so no timezone conversion is applied.
     *
     * @param  list<\DateTimeInterface|string>  $timestamps
     * @param  string  $from  Y-m-d
     * @param  string  $to  Y-m-d
     * @return list<array{fecha: string, total: int}>
     */
    private function countByDay(array $timestamps, string $from, string $to): array
    {
        $counts = array_fill_keys($this->daysBetween($from, $to), 0);

        foreach ($timestamps as $timestamp) {
            $day = Carbon::parse($timestamp)->toDateString();
            if (array_key_exists($day, $counts)) {
                $counts[$day]++;
            }
        }

        return collect($counts)
            ->map(fn (int $total, string $fecha) => ['fecha' => $fecha, 'total' => $total])
            ->values()
            ->all();
    }

    /**
     * @param  string  $from  Y-m-d
     * @param  string  $to  Y-m-d
     * @return list<string>
     */
    private function daysBetween(string $from, string $to): array
    {
        $days = [];
        $current = Carbon::parse($from, self::TIMEZONE)->startOfDay();
        $end = Carbon::parse($to, self::TIMEZONE)->startOfDay();

        while ($current->lte($end)) {
            $days[] = $current->toDateString();
            $current->addDay();
        }

        return $days;
    }

    /**
     * @param  array<int|string, int>  $counts
     * @return list<array{branch_id: int, name: ?string, code: ?string, total: int}>
     */
    private function hydrateBranchCounts(array $counts): array
    {
        if ($counts === []) {
            return [];
        }

        $branches = $this->branchIndex(array_keys($counts));

        return collect($counts)
            ->map(fn (int $total, $branchId) => [
                'branch_id' => (int) $branchId,
                'name' => $branches[(int) $branchId]->name ?? null,
                'code' => $branches[(int) $branchId]->code ?? null,
                'total' => $total,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{branch_id: int, cantidad: int, total: float}>  $totals
     * @return list<array{branch_id: int, name: ?string, code: ?string, cantidad: int, total: float}>
     */
    private function hydrateBranchTotals(array $totals): array
    {
        if ($totals === []) {
            return [];
        }

        $branches = $this->branchIndex(array_keys($totals));

        return collect($totals)
            ->map(fn (array $item) => [
                'branch_id' => $item['branch_id'],
                'name' => $branches[$item['branch_id']]->name ?? null,
                'code' => $branches[$item['branch_id']]->code ?? null,
                'cantidad' => $item['cantidad'],
                'total' => (float) round($item['total'], 2),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<int|string>  $branchIds
     * @return Collection<int, Branch>
     */
    private function branchIndex(array $branchIds): Collection
    {
        return Branch::query()
            ->whereIn('id', array_map('intval', $branchIds))
            ->get(['id', 'name', 'code'])
            ->keyBy('id');
    }

    /**
     * @param  list<int|string>  $userIds
     * @return Collection<int, User>
     */
    private function userIndex(array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return User::query()
            ->whereIn('id', array_map('intval', $userIds))
            ->get(['id', 'name', 'email'])
            ->keyBy('id');
    }

    private function currentDate(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }
}

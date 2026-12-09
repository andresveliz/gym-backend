<?php

namespace App\Domains\Payments\Services;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Payments\Models\Payment;
use App\Domains\Products\Models\Sale;
use App\Domains\Settings\Services\SettingService;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    public const TIMEZONE = 'America/La_Paz';

    /**
     * Paginated payment list scoped to the branches the user can access.
     *
     * @param  array{customer_id?: int, membership_id?: int, branch_id?: int, metodo_pago?: string, fecha_inicio?: string, fecha_fin?: string, per_page?: int}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 15);

        return $this->query($filters, $user)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Paginated payment history of one membership (already authorized
     * by the controller through MembershipPolicy + payments.view).
     *
     * @param  array{per_page?: int}  $filters
     */
    public function forMembership(Membership $membership, array $filters, User $user): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 15);

        return $this->query($filters, $user)
            ->where('membership_id', $membership->id)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Paginated payment history of one customer (already authorized by
     * the controller through CustomerPolicy + payments.view).
     *
     * @param  array{per_page?: int}  $filters
     */
    public function forCustomer(Customer $customer, array $filters, User $user): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 15);

        return $this->query($filters, $user)
            ->whereHas('membership', function (Builder $query) use ($customer) {
                $query->where('customer_id', $customer->id);
            })
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function find(int $id): ?Payment
    {
        return Payment::query()
            ->with($this->relations())
            ->find($id);
    }

    /**
     * Records the payment of a membership. Always invoked from inside
     * the contract transaction so membership and payment succeed or
     * roll back together. The amount is computed exclusively from the
     * membership snapshot; clients never send it.
     *
     * @param  array{metodo: string, referencia?: ?string, observaciones?: ?string}  $data
     *
     * @throws PaymentException
     */
    public function registerForMembership(Membership $membership, array $data, User $user): Payment
    {
        if ($membership->payment()->exists()) {
            throw new PaymentException('Esta membresía ya tiene un pago registrado; no se permiten pagos duplicados.', 409);
        }

        $metodo = (string) ($data['metodo'] ?? '');

        if (! in_array($metodo, Payment::METODOS, true)) {
            throw new PaymentException('Método de pago no válido.', 422);
        }

        $importe = round((float) $membership->precio_final, 2);

        if ($importe <= 0) {
            throw new PaymentException('La membresía no puede registrarse con importe cero.', 422);
        }

        Log::info('API: Registrar pago de membresía', [
            'membership_id' => $membership->id,
            'importe' => $importe,
            'metodo_pago' => $metodo,
            'usuario' => $user->email,
        ]);

        return Payment::create([
            'membership_id' => $membership->id,
            'branch_id' => (int) $membership->branch_id,
            'importe' => $importe,
            'metodo_pago' => $metodo,
            'referencia' => $data['referencia'] ?? null,
            'observaciones' => $data['observaciones'] ?? null,
            'fecha_pago' => now(self::TIMEZONE),
            'recibido_por' => $user->id,
        ]);
    }

    /**
     * Records the mandatory charge of a casual guest session. The amount
     * comes exclusively from the settings table; clients never send it.
     * Must be invoked inside the attendance transaction so attendance
     * and payment succeed or roll back together.
     *
     * @param  array{metodo: string, referencia?: ?string, observaciones?: ?string}  $data
     *
     * @throws PaymentException
     */
    public function registerForGuest(Attendance $attendance, array $data, User $user): Payment
    {
        $importe = app(SettingService::class)->guestSessionPrice();

        if ($importe === null || $importe <= 0) {
            throw new PaymentException('El precio de la sesión de invitado no está configurado.', 500);
        }

        $metodo = (string) ($data['metodo'] ?? '');

        if (! in_array($metodo, Payment::METODOS, true)) {
            throw new PaymentException('Método de pago no válido.', 422);
        }

        Log::info('API: Registrar pago de sesión de invitado', [
            'attendance_id' => $attendance->id,
            'importe' => $importe,
            'metodo_pago' => $metodo,
            'usuario' => $user->email,
        ]);

        return Payment::create([
            'membership_id' => null,
            'attendance_id' => $attendance->id,
            'branch_id' => (int) $attendance->branch_id,
            'importe' => $importe,
            'metodo_pago' => $metodo,
            'referencia' => $data['referencia'] ?? null,
            'observaciones' => $data['observaciones'] ?? null,
            'fecha_pago' => now(self::TIMEZONE),
            'recibido_por' => $user->id,
        ]);
    }

    /**
     * Records the charge of a product sale. The amount comes
     * exclusively from the sale total computed by the sale service;
     * clients never send it. Must be invoked inside the sale
     * transaction so sale, stock and payment succeed or roll back
     * together.
     *
     * @param  array{metodo: string, referencia?: ?string}  $data
     *
     * @throws PaymentException
     */
    public function registerForSale(Sale $sale, array $data, User $user): Payment
    {
        $metodo = (string) ($data['metodo'] ?? '');

        if (! in_array($metodo, Payment::METODOS, true)) {
            throw new PaymentException('Método de pago no válido.', 422);
        }

        $importe = round((float) $sale->total, 2);

        if ($importe <= 0) {
            throw new PaymentException('La venta no puede registrarse con importe cero.', 422);
        }

        Log::info('API: Registrar pago de venta', [
            'sale_id' => $sale->id,
            'importe' => $importe,
            'metodo_pago' => $metodo,
            'usuario' => $user->email,
        ]);

        return Payment::create([
            'membership_id' => null,
            'attendance_id' => null,
            'sale_id' => $sale->id,
            'branch_id' => (int) $sale->branch_id,
            'importe' => $importe,
            'metodo_pago' => $metodo,
            'referencia' => $data['referencia'] ?? null,
            'fecha_pago' => now(self::TIMEZONE),
            'recibido_por' => $user->id,
        ]);
    }

    /**
     * @param  array{customer_id?: int, membership_id?: int, branch_id?: int, metodo_pago?: string, fecha_inicio?: string, fecha_fin?: string}  $filters
     */
    private function query(array $filters, User $user): Builder
    {
        $query = Payment::query()
            ->with($this->relations())
            ->forBranches($this->accessibleBranchIds($user));

        if (! empty($filters['customer_id'])) {
            $query->whereHas('membership', function (Builder $q) use ($filters) {
                $q->where('customer_id', (int) $filters['customer_id']);
            });
        }

        if (! empty($filters['membership_id'])) {
            $query->where('membership_id', (int) $filters['membership_id']);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['metodo_pago'])) {
            $query->where('metodo_pago', $filters['metodo_pago']);
        }

        if (! empty($filters['fecha_inicio'])) {
            $query->whereDate('fecha_pago', '>=', $filters['fecha_inicio']);
        }

        if (! empty($filters['fecha_fin'])) {
            $query->whereDate('fecha_pago', '<=', $filters['fecha_fin']);
        }

        return $query;
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'membership:id,customer_id,membership_plan_id,branch_id,precio_final,estado',
            'membership.customer:id,codigo,nombres,apellidos,ci',
            'sale:id,branch_id,total,estado,fecha_venta',
            'branch:id,name,code',
            'recibidoPor:id,name,email',
        ];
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
}

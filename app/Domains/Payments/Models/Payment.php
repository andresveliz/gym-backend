<?php

namespace App\Domains\Payments\Models;

use App\Domains\Attendance\Models\Attendance;
use App\Domains\Branches\Models\Branch;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Products\Models\Sale;
use App\Models\User;
use Database\Factories\Domains\Payments\Models\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    public const METODO_EFECTIVO = 'efectivo';

    public const METODO_TRANSFERENCIA = 'transferencia';

    /** Allowed catalog: labels only, no payment gateways or card data. */
    public const METODOS = [
        self::METODO_EFECTIVO,
        self::METODO_TRANSFERENCIA,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'membership_id',
        'attendance_id',
        'sale_id',
        'branch_id',
        'importe',
        'metodo_pago',
        'referencia',
        'observaciones',
        'fecha_pago',
        'recibido_por',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'importe' => 'decimal:2',
            'fecha_pago' => 'datetime:Y-m-d H:i:s',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    /** The attendance this payment settles (guest sessions only). */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class, 'attendance_id');
    }

    /** The sale this payment charges (product sales only). */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function recibidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recibido_por');
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    public function scopeForBranches(Builder $query, ?array $branchIds): Builder
    {
        if ($branchIds === null) {
            return $query;
        }

        return $query->whereIn('branch_id', $branchIds);
    }
}

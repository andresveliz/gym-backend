<?php

namespace App\Domains\Products\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Payments\Models\Payment;
use App\Models\User;
use Database\Factories\Domains\Products\Models\SaleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use HasFactory;

    public const ESTADO_ACTIVA = 'activa';

    public const ESTADO_ANULADA = 'anulada';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'fecha_venta',
        'vendido_por',
        'total',
        'estado',
        'motivo_anulacion',
        'anulada_por',
        'fecha_anulacion',
        'idempotency_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_venta' => 'datetime:Y-m-d H:i:s',
            'total' => 'decimal:2',
            'fecha_anulacion' => 'datetime:Y-m-d H:i:s',
            'estado' => 'string',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function vendidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendido_por');
    }

    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'sale_id');
    }

    /** The charge of this sale in the payments ledger (immutable). */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'sale_id');
    }

    /**
     * Sales of the given branches. Null means no branch restriction
     * (global access roles).
     *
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

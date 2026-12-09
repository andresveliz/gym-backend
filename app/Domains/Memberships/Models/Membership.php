<?php

namespace App\Domains\Memberships\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Payments\Models\Payment;
use App\Models\User;
use Database\Factories\Domains\Memberships\Models\MembershipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Membership extends Model
{
    /** @use HasFactory<MembershipFactory> */
    use HasFactory, SoftDeletes;

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_EXPIRADO = 'expirado';

    public const ESTADO_SUSPENDIDO = 'suspendido';

    public const ESTADO_CANCELADO = 'cancelado';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'customer_id',
        'membership_plan_id',
        'branch_id',
        'promotion_id',
        'fecha_inicio',
        'fecha_fin',
        'tipo_membresia_snapshot',
        'dias_duracion_snapshot',
        'total_sesiones_snapshot',
        'access_scope_snapshot',
        'domingo_acceso_snapshot',
        'precio_original',
        'cantidad_descuento',
        'precio_final',
        'estado',
        'notas',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date:Y-m-d',
            'fecha_fin' => 'date:Y-m-d',
            'domingo_acceso_snapshot' => 'boolean',
            'precio_original' => 'decimal:2',
            'cantidad_descuento' => 'decimal:2',
            'precio_final' => 'decimal:2',
            'estado' => 'string',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MembershipSessionMovement::class, 'membership_id');
    }

    /** One payment per membership (unique at database level). */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'membership_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('estado', self::ESTADO_ACTIVO);
    }

    public function scopeEstado(Builder $query, string $estado): Builder
    {
        return $query->where('estado', $estado);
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

    /**
     * Search by customer name, document or phone.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        return $query->whereHas('customer', function (Builder $q) use ($term) {
            $q->where('nombres', 'like', "%{$term}%")
                ->orWhere('apellidos', 'like', "%{$term}%")
                ->orWhere('ci', 'like', "%{$term}%")
                ->orWhere('celular', 'like', "%{$term}%");
        });
    }
}

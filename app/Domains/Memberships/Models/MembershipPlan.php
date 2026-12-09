<?php

namespace App\Domains\Memberships\Models;

use App\Domains\Branches\Models\Branch;
use Database\Factories\Domains\Memberships\Models\MembershipPlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MembershipPlan extends Model
{
    /** @use HasFactory<MembershipPlanFactory> */
    use HasFactory, SoftDeletes;

    public const TIPO_POR_TIEMPO = 'por_tiempo';

    public const TIPO_POR_SESION = 'por_sesion';

    public const TIPO_HIBRIDO = 'hibrido';

    public const SCOPE_SINGLE_BRANCH = 'single_branch';

    public const SCOPE_ALL_BRANCHES = 'all_branches';

    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_INACTIVO = 'inactivo';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'nombre',
        'descripcion',
        'tipo_membresia',
        'dias_duracion',
        'total_sesiones',
        'precio',
        'access_scope',
        'domingo_acceso',
        'estado',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'domingo_acceso' => 'boolean',
            'estado' => 'string',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function promotions(): BelongsToMany
    {
        return $this->belongsToMany(Promotion::class)->withTimestamps();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('estado', self::ESTADO_ACTIVO);
    }

    /**
     * Global plans (branch_id null) plus plans of the given branches.
     * Null means no branch restriction (global access roles).
     *
     * @param  list<int>|null  $branchIds
     */
    public function scopeForBranches(Builder $query, ?array $branchIds): Builder
    {
        if ($branchIds === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($branchIds) {
            $q->whereNull('branch_id')
                ->orWhereIn('branch_id', $branchIds);
        });
    }

    /**
     * Search by name.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        return $query->where('nombre', 'like', "%{$term}%");
    }
}

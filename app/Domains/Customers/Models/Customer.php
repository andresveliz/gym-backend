<?php

namespace App\Domains\Customers\Models;

use App\Domains\Branches\Models\Branch;
use Database\Factories\Domains\Customers\Models\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'registro_branch_id',
        'codigo',
        'nombres',
        'apellidos',
        'ci',
        'celular',
        'fecha_nacimiento',
        'genero',
        'fotografia',
        'notas',
        'estado',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date:Y-m-d',
            'estado' => 'string',
        ];
    }

    public function registrationBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'registro_branch_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('estado', self::STATUS_ACTIVE);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->where('estado', self::STATUS_INACTIVE);
    }

    /**
     * Restrict to the given registration branches. A null value means
     * "no restriction" (users with global branch access).
     *
     * @param  list<int>|null  $branchIds
     */
    public function scopeForBranches(Builder $query, ?array $branchIds): Builder
    {
        if ($branchIds === null) {
            return $query;
        }

        return $query->whereIn('registro_branch_id', $branchIds);
    }

    /**
     * Search by code, name, document or phone.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('codigo', $term)
                ->orWhere('codigo', 'like', "%{$term}%")
                ->orWhere('nombres', 'like', "%{$term}%")
                ->orWhere('apellidos', 'like', "%{$term}%")
                ->orWhere('ci', 'like', "%{$term}%")
                ->orWhere('celular', 'like', "%{$term}%");
        });
    }
}

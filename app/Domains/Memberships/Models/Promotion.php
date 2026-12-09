<?php

namespace App\Domains\Memberships\Models;

use Database\Factories\Domains\Memberships\Models\PromotionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use HasFactory, SoftDeletes;

    public const TIPO_PORCENTAJE = 'porcentaje';

    public const TIPO_FIXED = 'fixed';

    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_INACTIVO = 'inactivo';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nombre',
        'descripcion',
        'tipo_descuento',
        'valor_descuento',
        'fecha_inicio',
        'fecha_fin',
        'estado',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date:Y-m-d',
            'fecha_fin' => 'date:Y-m-d',
            'valor_descuento' => 'decimal:2',
            'estado' => 'string',
        ];
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(MembershipPlan::class)->withTimestamps();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('estado', self::ESTADO_ACTIVO);
    }

    /**
     * Promotions whose date range includes the given day (America/La_Paz).
     */
    public function scopeInEffect(Builder $query, string $date): Builder
    {
        return $query->where('fecha_inicio', '<=', $date)
            ->where('fecha_fin', '>=', $date);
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

    public function isAvailableOn(string $date): bool
    {
        return $this->estado === self::ESTADO_ACTIVO
            && $this->fecha_inicio->toDateString() <= $date
            && $this->fecha_fin->toDateString() >= $date;
    }
}

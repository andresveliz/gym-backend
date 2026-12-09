<?php

namespace App\Domains\Products\Models;

use App\Domains\Branches\Models\Branch;
use Carbon\Carbon;
use Database\Factories\Domains\Products\Models\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_INACTIVO = 'inactivo';

    public const TIMEZONE = 'America/La_Paz';

    /** Days ahead considered "por vencer" in listings and reports. */
    public const DIAS_AVISO_VENCIMIENTO = 30;

    public const VENCIMIENTO_SIN_FECHA = 'sin_vencimiento';

    public const VENCIMIENTO_VENCIDO = 'vencido';

    public const VENCIMIENTO_POR_VENCER = 'por_vencer';

    public const VENCIMIENTO_VIGENTE = 'vigente';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'nombre',
        'descripcion',
        'codigo',
        'precio',
        'stock',
        'fecha_vencimiento',
        'estado',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'stock' => 'integer',
            // date:Y-m-d stores a plain date: string comparisons
            // against Y-m-d bounds must never see a time suffix.
            'fecha_vencimiento' => 'date:Y-m-d',
            'estado' => 'string',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'product_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('estado', self::ESTADO_ACTIVO);
    }

    /**
     * Products of the given branches. Null means no branch
     * restriction (global access roles).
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

    /**
     * Search by name or code.
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('nombre', 'like', "%{$term}%")
                ->orWhere('codigo', 'like', "%{$term}%");
        });
    }

    /**
     * Products whose fecha_vencimiento is already in the past.
     */
    public function scopeVencidos(Builder $query): Builder
    {
        return $query
            ->whereNotNull('fecha_vencimiento')
            ->where('fecha_vencimiento', '<', $this->today()->toDateString());
    }

    /**
     * Products expiring today or within the next N days.
     */
    public function scopePorVencer(Builder $query, int $dias = self::DIAS_AVISO_VENCIMIENTO): Builder
    {
        $hoy = $this->today();
        $limite = $hoy->copy()->addDays($dias);

        return $query
            ->whereNotNull('fecha_vencimiento')
            ->where('fecha_vencimiento', '>=', $hoy->toDateString())
            ->where('fecha_vencimiento', '<=', $limite->toDateString());
    }

    /**
     * Informational expiration status used by listings and the
     * ProductResource. Today counts as "por vencer".
     */
    public function estadoVencimiento(): string
    {
        if ($this->fecha_vencimiento === null) {
            return self::VENCIMIENTO_SIN_FECHA;
        }

        // Compare date strings only: timezone offsets must never
        // move a product across the today boundary.
        $fecha = $this->fecha_vencimiento->toDateString();
        $hoy = $this->today()->toDateString();
        $limite = $this->today()->addDays(self::DIAS_AVISO_VENCIMIENTO)->toDateString();

        if ($fecha < $hoy) {
            return self::VENCIMIENTO_VENCIDO;
        }

        if ($fecha <= $limite) {
            return self::VENCIMIENTO_POR_VENCER;
        }

        return self::VENCIMIENTO_VIGENTE;
    }

    /**
     * Business-date "today" in the gym timezone.
     */
    private function today(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->startOfDay();
    }
}

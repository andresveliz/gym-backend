<?php

namespace App\Domains\Memberships\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Session ledger row. Amounts are signed: credit and debit store
 * positive values, adjustments store +N or -N.
 */
class MembershipSessionMovement extends Model
{
    public const TIPO_CREDIT = 'credit';

    public const TIPO_DEBIT = 'debit';

    public const TIPO_ADJUSTMENT = 'adjustment';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'membership_id',
        'tipo_movimiento',
        'cantidad',
        'descripcion',
        'creado_por',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}

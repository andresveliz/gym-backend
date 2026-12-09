<?php

namespace App\Domains\Attendance\Models;

use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipSessionMovement;
use App\Domains\Payments\Models\Payment;
use App\Models\User;
use Database\Factories\Domains\Attendance\Models\AttendanceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Immutable attendance history. Records are never edited or deleted
 * through the API; multiple entries per customer per day are allowed.
 */
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    public const TIPO_TECLADO = 'teclado';

    public const TIPO_MANUAL = 'manual';

    /** Casual guest entry: no membership, always paid on the spot. */
    public const TIPO_INVITADO = 'invitado';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'customer_id',
        'membership_id',
        'branch_id',
        'asistencia',
        'tipo_asistencia',
        'session_consumida',
        'session_movement_id',
        'registrado_por',
        'notas',
        'idempotency_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'asistencia' => 'datetime',
            'session_consumida' => 'boolean',
            'tipo_asistencia' => 'string',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function sessionMovement(): BelongsTo
    {
        return $this->belongsTo(MembershipSessionMovement::class, 'session_movement_id');
    }

    /** The payment of a guest session (one per attendance, nullable). */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'attendance_id');
    }

    /**
     * @param  list<int>|null  $branchIds
     */
    public function scopeForBranches(Builder $query, ?array $branchIds): Builder
    {
        if ($branchIds === null) {
            return $query;
        }

        // Qualified: the summary query joins memberships, where
        // branch_id would otherwise be ambiguous.
        return $query->whereIn('attendances.branch_id', $branchIds);
    }
}

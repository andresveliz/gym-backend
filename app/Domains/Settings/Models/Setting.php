<?php

namespace App\Domains\Settings\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    /** Keys exposed/managed through the API. */
    public const KEY_GUEST_SESSION_PRICE = 'guest_session_price';

    /** @var list<string> */
    public const ALLOWED_KEYS = [
        self::KEY_GUEST_SESSION_PRICE,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];
}

<?php

namespace App\Domains\Settings\Services;

use App\Domains\Settings\Models\Setting;
use Illuminate\Support\Facades\Log;

class SettingService
{
    /**
     * Raw value of a setting key, or null when it has no row.
     */
    public function get(string $key): ?string
    {
        $setting = Setting::query()->where('key', $key)->first();

        return $setting?->value;
    }

    /**
     * Price charged for a casual guest session. Returns null when the
     * setting row is missing so callers can fail explicitly instead of
     * charging zero.
     */
    public function guestSessionPrice(): ?float
    {
        $value = $this->get(Setting::KEY_GUEST_SESSION_PRICE);

        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        return round((float) $value, 2);
    }

    /**
     * Upsert a setting value (allowed keys only).
     *
     * @throws \InvalidArgumentException when the key is not allowed
     */
    public function set(string $key, string $value): Setting
    {
        if (! in_array($key, Setting::ALLOWED_KEYS, true)) {
            throw new \InvalidArgumentException("Clave de configuración no permitida: {$key}");
        }

        Log::info('API: Actualizar configuración', [
            'key' => $key,
            'value' => $value,
        ]);

        $setting = Setting::query()->firstOrCreate(
            ['key' => $key],
            ['value' => $value],
        );

        if ($setting->value !== $value) {
            $setting->update(['value' => $value]);
        }

        return $setting;
    }
}

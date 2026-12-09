<?php

namespace App\Domains\Settings\Controllers;

use App\Domains\Settings\Requests\ShowSettingRequest;
use App\Domains\Settings\Requests\UpdateSettingRequest;
use App\Domains\Settings\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class SettingController
{
    public function show(ShowSettingRequest $request, SettingService $settingService): JsonResponse
    {
        Log::info('API: Consultar configuración', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $key = $request->validated('key');
            $value = $settingService->get($key);

            return response()->json([
                'res' => true,
                'data' => [
                    'key' => $key,
                    'value' => $value,
                ],
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Consultar configuración', $e);
        }
    }

    public function update(UpdateSettingRequest $request, SettingService $settingService): JsonResponse
    {
        Log::info('API: Actualizar configuración', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $validated = $request->validated();
            $setting = $settingService->set($validated['key'], (string) $validated['value']);

            return response()->json([
                'res' => true,
                'message' => 'Configuración actualizada.',
                'data' => [
                    'key' => $setting->key,
                    'value' => $setting->value,
                ],
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Actualizar configuración', $e);
        }
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], 400);
    }
}

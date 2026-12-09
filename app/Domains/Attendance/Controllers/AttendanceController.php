<?php

namespace App\Domains\Attendance\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Attendance\Exceptions\AttendanceException;
use App\Domains\Attendance\Requests\CheckInAttendanceRequest;
use App\Domains\Attendance\Requests\GuestAttendanceRequest;
use App\Domains\Attendance\Requests\IndexAttendanceRequest;
use App\Domains\Attendance\Requests\ManualAttendanceRequest;
use App\Domains\Attendance\Requests\SummaryAttendanceRequest;
use App\Domains\Attendance\Resources\AttendanceResource;
use App\Domains\Attendance\Resources\CheckInResource;
use App\Domains\Attendance\Services\AttendanceService;
use App\Domains\Customers\Models\Customer;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Payments\Resources\PaymentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class AttendanceController
{
    public function checkIn(CheckInAttendanceRequest $request, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Check-in de asistencia', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $result = $attendanceService->checkIn($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => $result['replay'] ? 'Ingreso ya registrado.' : 'Ingreso registrado.',
                'data' => new CheckInResource($result['attendance']),
            ], $result['replay'] ? 200 : 201);
        } catch (\Exception $e) {
            return $this->error('Check-in de asistencia', $e);
        }
    }

    public function manual(ManualAttendanceRequest $request, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Registro manual de asistencia', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $result = $attendanceService->manual($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => $result['replay'] ? 'Ingreso ya registrado.' : 'Ingreso manual registrado.',
                'data' => new CheckInResource($result['attendance']),
            ], $result['replay'] ? 200 : 201);
        } catch (\Exception $e) {
            return $this->error('Registro manual de asistencia', $e);
        }
    }

    public function guest(GuestAttendanceRequest $request, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Sesión de invitado', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $result = $attendanceService->guest($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => $result['replay'] ? 'Sesión de invitado ya registrada.' : 'Sesión de invitado registrada.',
                'data' => [
                    'attendance' => new CheckInResource($result['attendance']),
                    'payment' => $result['payment'] ? new PaymentResource($result['payment']) : null,
                ],
            ], $result['replay'] ? 200 : 201);
        } catch (\Exception $e) {
            return $this->error('Sesión de invitado', $e);
        }
    }

    public function index(IndexAttendanceRequest $request, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Listar asistencias', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $attendanceService->list($request->validated(), $request->user());

            $paginated = AttendanceResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar asistencias', $e);
        }
    }

    public function show(int $id, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Detalle de asistencia', [
            'usuario' => Auth::user()?->email,
            'attendance_id' => $id,
        ]);

        $attendance = $attendanceService->find($id);

        if (! $attendance) {
            return $this->notFound();
        }

        Gate::authorize('view', $attendance);

        return response()->json([
            'res' => true,
            'data' => new AttendanceResource($attendance),
        ], 200);
    }

    public function customerHistory(int $customerId, IndexAttendanceRequest $request, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Historial de asistencias del cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $customerId,
        ]);

        $customer = Customer::find($customerId);

        if (! $customer) {
            return response()->json([
                'res' => false,
                'message' => 'Cliente no encontrado.',
            ], 404);
        }

        Gate::authorize('view', $customer);

        try {
            $paginator = $attendanceService->historyFor($customer, $request->user(), $request->validated());

            $paginated = AttendanceResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Historial de asistencias del cliente', $e);
        }
    }

    public function today(IndexAttendanceRequest $request, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Asistencias de hoy', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $attendanceService->today($request->user(), $request->validated());

            $paginated = AttendanceResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Asistencias de hoy', $e);
        }
    }

    public function summary(SummaryAttendanceRequest $request, AttendanceService $attendanceService): JsonResponse
    {
        Log::info('API: Resumen de asistencias', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $summary = $attendanceService->summary($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $summary,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Resumen de asistencias', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Asistencia no encontrada.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof AttendanceException
            || $e instanceof AccessControlException
            || $e instanceof PaymentException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}

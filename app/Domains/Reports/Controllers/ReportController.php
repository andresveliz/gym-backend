<?php

namespace App\Domains\Reports\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Reports\Exceptions\ReportsException;
use App\Domains\Reports\Requests\AttendanceRangeReportRequest;
use App\Domains\Reports\Requests\DashboardReportRequest;
use App\Domains\Reports\Requests\ExpiringMembershipsReportRequest;
use App\Domains\Reports\Requests\ExpiringProductsReportRequest;
use App\Domains\Reports\Requests\IncomeReportRequest;
use App\Domains\Reports\Requests\NewCustomersReportRequest;
use App\Domains\Reports\Requests\StaffCashCloseReportRequest;
use App\Domains\Reports\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ReportController
{
    public function dashboard(DashboardReportRequest $request, ReportService $reportService): JsonResponse
    {
        Log::info('API: Reporte dashboard', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $data = $reportService->dashboard($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Reporte dashboard', $e);
        }
    }

    public function incomes(IncomeReportRequest $request, ReportService $reportService): JsonResponse
    {
        Log::info('API: Reporte de ingresos', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $data = $reportService->incomes($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Reporte de ingresos', $e);
        }
    }

    public function attendances(AttendanceRangeReportRequest $request, ReportService $reportService): JsonResponse
    {
        Log::info('API: Reporte de asistencias', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $data = $reportService->attendances($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Reporte de asistencias', $e);
        }
    }

    public function expiringMemberships(ExpiringMembershipsReportRequest $request, ReportService $reportService): JsonResponse
    {
        Log::info('API: Reporte de membresías por vencer', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $data = $reportService->expiringMemberships($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Reporte de membresías por vencer', $e);
        }
    }

    public function expiringProducts(ExpiringProductsReportRequest $request, ReportService $reportService): JsonResponse
    {
        Log::info('API: Reporte de productos por vencer', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $data = $reportService->expiringProducts($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Reporte de productos por vencer', $e);
        }
    }

    public function newCustomers(NewCustomersReportRequest $request, ReportService $reportService): JsonResponse
    {
        Log::info('API: Reporte de nuevos clientes', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $data = $reportService->newCustomers($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Reporte de nuevos clientes', $e);
        }
    }

    public function staffCashClose(StaffCashCloseReportRequest $request, ReportService $reportService): JsonResponse
    {
        Log::info('API: Reporte de cierre de caja por personal', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $data = $reportService->staffCashClose($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Reporte de cierre de caja por personal', $e);
        }
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof ReportsException
            || $e instanceof AccessControlException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}

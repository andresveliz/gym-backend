<?php

namespace App\Domains\Branches\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Resources\UserResource;
use App\Domains\Branches\Exceptions\BranchException;
use App\Domains\Branches\Models\Branch;
use App\Domains\Branches\Requests\AssignBranchUserRequest;
use App\Domains\Branches\Services\BranchUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class BranchUserController
{
    public function index(int $id): JsonResponse
    {
        Log::info('API: Listar usuarios de sucursal', [
            'usuario' => Auth::user()?->email,
            'branch_id' => $id,
        ]);

        $branch = Branch::find($id);

        if (! $branch) {
            return $this->notFound();
        }

        Gate::authorize('viewUsers', $branch);

        try {
            $users = $branch->users()->with('roles')->orderBy('name')->get();

            return response()->json([
                'res' => true,
                'data' => UserResource::collection($users),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar usuarios de sucursal', $e);
        }
    }

    public function store(int $id, AssignBranchUserRequest $request, BranchUserService $branchUserService): JsonResponse
    {
        Log::info('API: Asignar usuario a sucursal', [
            'usuario' => Auth::user()?->email,
            'branch_id' => $id,
            'params' => $request->all(),
        ]);

        $branch = Branch::find($id);

        if (! $branch) {
            return $this->notFound();
        }

        try {
            $user = $branchUserService->assign($branch, $request->validated(), Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Usuario asignado a la sucursal.',
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Asignar usuario a sucursal', $e);
        }
    }

    public function destroy(int $id, int $userId, BranchUserService $branchUserService): JsonResponse
    {
        Log::info('API: Retirar usuario de sucursal', [
            'usuario' => Auth::user()?->email,
            'branch_id' => $id,
            'user_id' => $userId,
        ]);

        $branch = Branch::find($id);

        if (! $branch) {
            return $this->notFound();
        }

        Gate::authorize('manageUsers', $branch);

        try {
            $branchUserService->remove($branch, $userId, Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Usuario retirado de la sucursal.',
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Retirar usuario de sucursal', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Sucursal no encontrada.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof BranchException || $e instanceof AccessControlException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}

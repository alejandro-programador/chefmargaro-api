<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Models\UserRole;
use App\Support\BranchScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with('role');

        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->has('role_id')) {
            $query->where('role_id', $request->get('role_id'));
        }

        $perPage = $request->get('per_page', 15);
        return UserResource::collection($query->orderByDesc('user_id')->paginate($perPage));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'user_type' => ['required', 'string', 'max:20'],
            'role_id' => ['nullable', 'integer', 'exists:user_roles,role_id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,branch_id'],
        ]);

        $data['password_hash'] = Hash::make($data['password']);
        $data['password'] = Hash::make($data['password']);
        unset($data['password_confirmation']);
        $data = $this->applyRoleBranchRules($request, $data);

        $user = User::create($data);
        $user->load('role');

        return response()->json([
            'message' => 'User created successfully',
            'data' => new UserResource($user),
        ], 201);
    }

    public function show(Request $request, User $user)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && (int) ($user->branch_id ?? 0) !== $branchId) {
            abort(404);
        }
        $user->load('role');
        return new UserResource($user);
    }

    public function update(Request $request, User $user)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && (int) ($user->branch_id ?? 0) !== $branchId) {
            abort(404);
        }
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'max:150', 'unique:users,email,' . $user->user_id . ',user_id'],
            'password' => ['sometimes', 'string', 'min:8', 'confirmed'],
            'user_type' => ['sometimes', 'string', 'max:20'],
            'role_id' => ['nullable', 'integer', 'exists:user_roles,role_id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,branch_id'],
        ]);

        if (isset($data['password'])) {
            $data['password_hash'] = Hash::make($data['password']);
            $data['password'] = Hash::make($data['password']);
            unset($data['password_confirmation']);
        }

        if (array_key_exists('role_id', $data) || array_key_exists('branch_id', $data)) {
            $data['role_id'] = $data['role_id'] ?? $user->role_id;
            if (! array_key_exists('branch_id', $data)) {
                $data['branch_id'] = $user->branch_id;
            }
            $data = $this->applyRoleBranchRules($request, $data);
        }

        $user->update($data);
        $user->load('role');

        return response()->json([
            'message' => 'User updated successfully',
            'data' => new UserResource($user),
        ]);
    }

    public function destroy(Request $request, User $user)
    {
        $branchId = BranchScope::requestedBranchId($request);
        if ($branchId !== null && (int) ($user->branch_id ?? 0) !== $branchId) {
            abort(404);
        }
        $user->delete();
        return response()->noContent();
    }

    /**
     * El rol admin y el superadmin solo los asigna un superadmin.
     * Admin y verificador quedan atados a una sucursal.
     * Superadmin sin sucursal ve todas; con sucursal queda limitado a esa sede.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function applyRoleBranchRules(Request $request, array $data): array
    {
        $roleId = isset($data['role_id']) ? (int) $data['role_id'] : 0;
        if ($roleId <= 0) {
            return $data;
        }

        $role = UserRole::query()->find($roleId);
        $roleName = strtolower(trim((string) ($role->role_name ?? '')));
        $actor = strtolower(trim((string) $request->header('X-Actor-Role', '')));

        if ($actor !== '' && in_array($roleName, ['admin', 'superadmin'], true) && $actor !== 'superadmin') {
            throw ValidationException::withMessages([
                'role_id' => ['Solo el superadmin puede crear o asignar el rol '.$roleName.'.'],
            ]);
        }

        if ($roleName === 'superadmin') {
            if (empty($data['branch_id'])) {
                $data['branch_id'] = null;
            }
        } elseif (in_array($roleName, ['admin', 'verificador', 'verifier'], true) && empty($data['branch_id'])) {
            throw ValidationException::withMessages([
                'branch_id' => ['Este rol debe tener una sucursal asignada.'],
            ]);
        }

        return $data;
    }
}

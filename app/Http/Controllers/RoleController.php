<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Support\AccessGuard;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class RoleController extends Controller implements HasMiddleware
{
    private const BEYOND_YOUR_ACCESS = 'You cannot change this role: it has access that you do not have.';

    // Each method only runs with the matching permission.
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view roles', only: ['index']),
            new Middleware('permission:create roles', only: ['store']),
            new Middleware('permission:edit roles', only: ['edit', 'update']),
            new Middleware('permission:delete roles', only: ['destroy']),
        ];
    }

    // Display the page, and the table feed for its AJAX request.
    public function index(Request $request)
    {
        $guard = AccessGuard::for($request->user());

        if ($request->ajax()) {
            return DataTables::collection(Role::getAll())
                ->skipPaging()
                ->addColumn('role', function (object $role) {
                    return e($role->name).($role->is_protected ? ' <span class="layer-tag ms-2">'.e(__('protected')).'</span>' : '');
                })
                ->addColumn('action', function (object $role) use ($guard) {
                    $buttons = '';

                    // No Edit or Delete on a protected role, or one with more access than yours.
                    $manageable = ! $role->is_protected && $guard->coversRole((int) $role->id);

                    if (auth()->user()->can('edit roles') && $manageable) {
                        $buttons .= '<button type="button" data-row-action="edit"'
                            .' data-edit-url="'.e(route('roles.edit', $role->id)).'"'
                            .' data-update-url="'.e(route('roles.update', $role->id)).'"'
                            .' data-loading-label="'.e(__('Loading...')).'"'
                            .' class="row-btn row-btn-edit">'.e(__('Edit')).'</button>';
                    }

                    if (auth()->user()->can('delete roles') && $manageable) {
                        $buttons .= '<button type="button" data-row-action="delete"'
                            .' data-name="'.e($role->name).'"'
                            .' data-delete-url="'.e(route('roles.destroy', $role->id)).'"'
                            .' class="row-btn row-btn-delete">'.e(__('Delete')).'</button>';
                    }

                    return $buttons;
                })
                ->rawColumns(['role', 'action'])
                ->toJson();
        }

        return view('roles.index', [
            'permissionGroups' => Role::permissionGroups(),
            // The picker shows these disabled: permissions you may not give.
            'lockedPermissionIds' => $guard->lockedPermissionIds(),
        ]);
    }

    // Rules shared by create and update.
    protected function validateRole(Request $request): array
    {
        // The picker posts nothing when every box is unticked, and a role with no permission is
        // allowed: it simply grants nothing.
        $request->merge([
            'permissions' => array_map('intval', (array) $request->input('permissions', [])),
        ]);

        return $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')->ignore($request->route('id')),
            ],
            // Only permissions you have yourself (AccessGuard).
            'permissions' => ['array', function (string $attribute, mixed $permissionIds, Closure $fail) use ($request) {
                $names = array_intersect_key(Role::permissionNamesById(), array_flip($permissionIds));

                if (! AccessGuard::for($request->user())->coversPermissions($names)) {
                    $fail('You can only give permissions you have yourself.');
                }
            }],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);
    }

    // Get one role with its permission ids, for the edit modal.
    public function edit($id): JsonResponse
    {
        $role = Role::findOneById((int) $id);

        if (! $role) {
            return $this->errorResponse('Role not found.', 404);
        }

        return response()->json($role);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateRole($request);

        $roleId = Role::createRole($validated, $validated['permissions']);
        AuditLog::record('Created a role', $validated['name'], AuditLog::diff([], Role::auditSnapshot($roleId)));

        return $this->successResponse('Role created successfully.');
    }

    // Rename a role and replace its permissions. Protected roles are read only.
    public function update(Request $request, $id): JsonResponse
    {
        if (! Role::existsById((int) $id)) {
            return $this->errorResponse('Role not found.', 404);
        }

        if (Role::isProtected((int) $id)) {
            return $this->errorResponse('This role is protected and cannot be edited.', 422);
        }

        // What the role holds now: without this you could strip a role stronger than yours.
        if (! AccessGuard::for($request->user())->coversRole((int) $id)) {
            return $this->errorResponse(self::BEYOND_YOUR_ACCESS, 403);
        }

        $validated = $this->validateRole($request);

        $before = Role::auditSnapshot((int) $id);

        Role::updateRole((int) $id, $validated, $validated['permissions']);
        AuditLog::record('Edited a role', $before['name'], AuditLog::diff($before, Role::auditSnapshot((int) $id)));

        return $this->successResponse('Role updated successfully.');
    }

    // Delete a role. Refused for a protected role, and while a user still holds it.
    public function destroy(Request $request, $id): JsonResponse
    {
        if (! Role::existsById((int) $id)) {
            return $this->errorResponse('Role not found.', 404);
        }

        if (Role::isProtected((int) $id)) {
            return $this->errorResponse('This role is protected and cannot be deleted.', 422);
        }

        if (! AccessGuard::for($request->user())->coversRole((int) $id)) {
            return $this->errorResponse(self::BEYOND_YOUR_ACCESS, 403);
        }

        // Deleting a role in use would silently strip those users' access, so make the admin move them first.
        if (Role::isAssignedToUsers((int) $id)) {
            return $this->errorResponse('Cannot delete this role because it is still assigned to users.', 422);
        }

        $before = Role::auditSnapshot((int) $id);

        Role::deleteRole((int) $id);
        AuditLog::record('Deleted a role', $before['name'], AuditLog::diff(['permissions' => $before['permissions']], []));

        return $this->successResponse('Role deleted successfully.');
    }
}

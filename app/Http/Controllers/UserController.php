<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvited;
use App\Support\AccessGuard;
use Closure;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Yajra\DataTables\Facades\DataTables;

class UserController extends Controller implements HasMiddleware
{
    private const BEYOND_YOUR_ACCESS = 'You cannot change this account: it has access that you do not have.';

    // Each method only runs with the matching permission.
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view users', only: ['index']),
            new Middleware('permission:create users', only: ['store', 'invite']),
            // Each call sends an email.
            new Middleware('throttle:6,1', only: ['invite']),
            new Middleware('permission:edit users', only: ['edit', 'update']),
            new Middleware('permission:delete users', only: ['destroy']),
        ];
    }

    // Display the page, and the table feed for its AJAX request.
    public function index(Request $request)
    {
        $guard = AccessGuard::for($request->user());

        if ($request->ajax()) {
            return DataTables::collection(User::getAll())
                ->skipPaging()
                ->addColumn('roles', function (object $user) {
                    if ($user->role_names === []) {
                        return '<span class="text-slate-400">'.e(__('No role')).'</span>';
                    }

                    return '<span class="flex flex-wrap gap-1">'
                        .implode('', array_map(fn (string $name) => '<span class="layer-tag">'.e($name).'</span>', $user->role_names))
                        .'</span>';
                })
                ->addColumn('action', function (object $user) use ($guard) {
                    $buttons = '';

                    // No buttons on an account with more access than yours.
                    $manageable = $guard->coversUser((int) $user->id);

                    if (auth()->user()->can('create users') && $manageable && $user->invited) {
                        $buttons .= '<button type="button" data-row-action="invite"'
                            .' data-invite-url="'.e(route('users.invite', $user->id)).'"'
                            .' data-loading-label="'.e(__('Sending...')).'"'
                            .' class="row-btn row-btn-edit">'.e(__('Resend invite')).'</button>';
                    }

                    if (auth()->user()->can('edit users') && $manageable) {
                        $buttons .= '<button type="button" data-row-action="edit"'
                            .' data-edit-url="'.e(route('users.edit', $user->id)).'"'
                            .' data-update-url="'.e(route('users.update', $user->id)).'"'
                            .' data-loading-label="'.e(__('Loading...')).'"'
                            .' class="row-btn row-btn-edit">'.e(__('Edit')).'</button>';
                    }

                    // No Delete button on a Super Admin row: destroy() would refuse it anyway.
                    if (auth()->user()->can('delete users') && $manageable && ! in_array(Role::SUPER_ADMIN, $user->role_names, true)) {
                        $buttons .= '<button type="button" data-row-action="delete"'
                            .' data-name="'.e($user->name).'"'
                            .' data-delete-url="'.e(route('users.destroy', $user->id)).'"'
                            .' class="row-btn row-btn-delete">'.e(__('Delete')).'</button>';
                    }

                    return $buttons;
                })
                ->rawColumns(['roles', 'action'])
                ->toJson();
        }

        $roles = Role::options();

        return view('users.index', [
            // The Role filter lists every role, in use or not.
            'roleNames' => array_column($roles, 'name'),
            // The role boxes in the modal: only roles you may give.
            'grantableRoles' => $guard->grantableRoles($roles),
        ]);
    }

    // Rules shared by create and update.
    protected function validateUser(Request $request): array
    {
        $userId = $request->route('id');

        $request->merge([
            'roles' => array_map('intval', (array) $request->input('roles', [])),
        ]);

        // A blank password on the edit form means "keep the stored one".
        if (! $request->filled('password')) {
            $request->merge(['password' => null]);
        }

        // users.email is unique including deleted rows. Inviting a deleted account's email restores
        // that account, but an edit can never take its address.
        $uniqueEmail = Rule::unique('users', 'email');
        $uniqueEmail = $userId ? $uniqueEmail->ignore($userId) : $uniqueEmail->whereNull('deleted_at');

        $rules = [
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                $uniqueEmail,
            ],
            'roles' => ['required', 'array', 'min:1', $this->rolesRule($request)],
            'roles.*' => ['integer', 'exists:roles,id'],
        ];

        // Creating is an invitation (email and roles only). Names and a password can be set when editing;
        // blank names are allowed because an invited user has none yet.
        if ($userId) {
            $rules += [
                'first_name' => ['nullable', 'string', 'max:255'],
                'last_name' => ['nullable', 'string', 'max:255'],
                'password' => ['nullable', 'confirmed', Password::defaults()],
            ];
        }

        return $request->validate($rules, [
            'roles.required' => 'Pick at least one role.',
            'roles.min' => 'Pick at least one role.',
        ]);
    }

    // Which roles may be posted: your own never change, and for anyone else only roles whose access
    // you have yourself (AccessGuard).
    protected function rolesRule(Request $request): Closure
    {
        return function (string $attribute, mixed $roleIds, Closure $fail) use ($request) {
            $userId = (int) $request->route('id');

            if ($userId === (int) $request->user()->id) {
                $current = User::roleIdsOfUser($userId);

                if (array_diff($roleIds, $current) !== [] || array_diff($current, $roleIds) !== []) {
                    $fail('You cannot change your own roles. Ask another administrator.');
                }

                return;
            }

            $guard = AccessGuard::for($request->user());

            foreach ($roleIds as $roleId) {
                if (! $guard->coversRole($roleId)) {
                    $fail('You can only give a role whose access you have yourself.');

                    return;
                }
            }
        };
    }

    // Get one user, for the edit modal.
    public function edit(Request $request, $id): JsonResponse
    {
        $user = User::findById((int) $id);

        if (! $user) {
            return $this->errorResponse('User not found.', 404);
        }

        // The modal locks the role boxes on your own account (the server refuses a change anyway).
        $user->is_own = (int) $id === (int) $request->user()->id;

        return response()->json($user);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateUser($request);

        $userId = User::createUser($validated, $validated['roles']);
        AuditLog::record('Invited a user', $validated['email'], AuditLog::diff([], User::auditSnapshot($userId)));

        // The account stands even if the email fails: they can sign in without it.
        if (! $this->sendInvitation(User::findOrFail($userId))) {
            return $this->successResponse('User created, but the invitation email could not be sent. Ask them to open the sign-in page.');
        }

        return $this->successResponse('Invitation sent to '.$validated['email'].'.');
    }

    // Send the invitation again, to someone who has no name yet (so is still shown as Invited).
    public function invite(Request $request, $id): JsonResponse
    {
        $user = User::find((int) $id);

        if (! $user) {
            return $this->errorResponse('User not found.', 404);
        }

        if (! AccessGuard::for($request->user())->coversUser((int) $id)) {
            return $this->errorResponse(self::BEYOND_YOUR_ACCESS, 403);
        }

        if ($user->first_name !== '' || $user->last_name !== '') {
            return $this->errorResponse('This person has already signed in or has a name.', 422);
        }

        if (! $this->sendInvitation($user)) {
            return $this->errorResponse('The invitation email could not be sent. Try again later.', 502);
        }

        AuditLog::record('Resent an invitation', $user->email);

        return $this->successResponse('Invitation sent to '.$user->email.'.');
    }

    private function sendInvitation(User $user): bool
    {
        try {
            $user->notify(new UserInvited);

            return true;
        } catch (Exception $e) {
            report($e);

            return false;
        }
    }

    public function update(Request $request, $id): JsonResponse
    {
        if (! User::existsById((int) $id)) {
            return $this->errorResponse('User not found.', 404);
        }

        // Before validating: this also protects the password and the email.
        if (! AccessGuard::for($request->user())->coversUser((int) $id)) {
            return $this->errorResponse(self::BEYOND_YOUR_ACCESS, 403);
        }

        $validated = $this->validateUser($request);

        $before = User::auditSnapshot((int) $id);

        User::updateUser((int) $id, $validated, $validated['roles']);

        // Your own password: reload, or the session keeps the old hash and the next request signs you out.
        if ((int) $id === (int) $request->user()->id) {
            $request->user()->refresh();
        }

        $changes = AuditLog::diff($before, User::auditSnapshot((int) $id));

        // Only the fact: the value is never written down.
        if (! empty($validated['password'])) {
            $changes['password'] = ['(hidden)', 'changed'];
        }

        AuditLog::record('Edited a user', $before['email'], $changes);

        return $this->successResponse('User updated successfully.');
    }

    // Soft delete a user. Refused for your own account and for any Super Admin.
    public function destroy(Request $request, $id): JsonResponse
    {
        if (! User::existsById((int) $id)) {
            return $this->errorResponse('User not found.', 404);
        }

        if ((int) $id === (int) $request->user()->id) {
            return $this->errorResponse('You cannot delete your own account.', 422);
        }

        // A Super Admin is never deleted, by anyone: it is the account that can fix everything else.
        if (User::isSuperAdmin((int) $id)) {
            return $this->errorResponse('A Super Admin account cannot be deleted.', 422);
        }

        if (! AccessGuard::for($request->user())->coversUser((int) $id)) {
            return $this->errorResponse(self::BEYOND_YOUR_ACCESS, 403);
        }

        $before = User::auditSnapshot((int) $id);

        User::deleteUser((int) $id);
        AuditLog::record('Deleted a user', $before['email'], AuditLog::diff(['roles' => $before['roles']], []));

        return $this->successResponse('User deleted successfully.');
    }
}

<?php

declare(strict_types=1);

namespace Magna\Management\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Magna\Audit\AuditLog;
use Magna\Users\Http\Resources\UserResource;
use Magna\Users\User;

class UserController extends ManagementController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('users.view');

        // Eager-load roles: UserResource reads the loaded relation, so without
        // this each row would fire its own roles query (N+1).
        $paginator = User::query()->with('roles')->orderByDesc('created_at')->paginate($this->perPage($request));

        return response()->json([
            'data' => UserResource::collection($paginator->items()),
            'meta' => $this->paginationMeta($paginator),
        ]);
    }

    public function show(string $user): JsonResponse
    {
        Gate::authorize('users.view');

        $record = $this->findOrFail(User::query(), $user, 'User');

        return response()->json(['data' => UserResource::make($record)]);
    }

    public function update(Request $request, string $user): JsonResponse
    {
        Gate::authorize('users.manage');

        $record = $this->findOrFail(User::query(), $user, 'User');

        // Mirrors UserRoleController: 'users.manage' alone must never be
        // enough to edit a super admin (email, suspension) — that takes a
        // super admin, otherwise it is an account-takeover path.
        $actor = auth()->user();
        if ($record->isSuperAdmin() && ! ($actor instanceof User && $actor->isSuperAdmin())) {
            return response()->json(['message' => 'Only a super admin can modify a super-admin account.'], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($record->getKey())],
            'status' => ['sometimes', 'string', 'in:active,suspended'],
        ]);

        $before = $record->only(array_keys($validated));
        $record->fill($validated);

        // Stage 3 (C3-08): an admin-changed email previously inherited the
        // verified state of the *previous* address — the new address is
        // unproven until the user (or admin) actually verifies it.
        // email_verified_at isn't in $fillable (not meant to be settable
        // from raw request input), so this is forced explicitly, only
        // ever to null, only when the email actually changed.
        if ($record->isDirty('email')) {
            $record->forceFill(['email_verified_at' => null]);
        }

        $record->save();

        AuditLog::record(
            action: 'users.updated',
            actorId: $this->actorId(),
            ip: $request->ip(),
            subject: $record,
            before: $before,
            after: $record->only(array_keys($validated)),
        );

        return response()->json(['data' => UserResource::make($record)]);
    }
}

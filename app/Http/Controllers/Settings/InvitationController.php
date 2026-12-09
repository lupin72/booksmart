<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\Application\AlreadyAMember;
use App\Identity\Application\InviteToWorkspace;
use App\Identity\Application\RevokeInvitation;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\InvitationId;
use App\Identity\Domain\InvitationNotPending;
use App\Identity\Domain\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Owner-only: inviting people to the current Workspace and revoking invitations.
 */
class InvitationController extends Controller
{
    public function store(Request $request, CurrentWorkspace $currentWorkspace, InviteToWorkspace $invite): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
        ]);

        try {
            $invite->handle($currentWorkspace->id(), $request->string('email')->toString(), Role::from($request->string('role')->toString()));
        } catch (AlreadyAMember $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return back();
    }

    public function destroy(string $invitation, CurrentWorkspace $currentWorkspace, RevokeInvitation $revoke): RedirectResponse
    {
        try {
            $revoke->handle($currentWorkspace->id(), InvitationId::fromString($invitation));
        } catch (InvalidArgumentException|InvitationNotPending $e) {
            throw new NotFoundHttpException(previous: $e);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation revoked.')]);

        return back();
    }
}

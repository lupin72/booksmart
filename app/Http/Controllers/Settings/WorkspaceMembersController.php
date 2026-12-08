<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\Application\ChangeMemberRole;
use App\Identity\Application\RemoveMember;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\LastOwnerRequired;
use App\Identity\Domain\MemberNotFound;
use App\Identity\Domain\Role;
use App\Identity\Domain\UserId;
use App\Identity\Read\WorkspaceMembersOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Owner-only: the current Workspace's Members and pending invitations.
 */
class WorkspaceMembersController extends Controller
{
    public function index(CurrentWorkspace $currentWorkspace, WorkspaceMembersOverview $overview): Response
    {
        $workspaceId = $currentWorkspace->id();

        return Inertia::render('settings/members', [
            'members' => $overview->members($workspaceId),
            'invitations' => $overview->pendingInvitations($workspaceId),
        ]);
    }

    public function update(Request $request, int $member, CurrentWorkspace $currentWorkspace, ChangeMemberRole $changeRole): RedirectResponse
    {
        $request->validate(['role' => ['required', Rule::enum(Role::class)]]);

        try {
            $changeRole->handle($currentWorkspace->id(), new UserId($member), Role::from($request->string('role')->toString()));
        } catch (MemberNotFound $e) {
            throw new NotFoundHttpException(previous: $e);
        } catch (LastOwnerRequired $e) {
            throw ValidationException::withMessages(['role' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated.')]);

        return back();
    }

    public function destroy(int $member, CurrentWorkspace $currentWorkspace, RemoveMember $removeMember): RedirectResponse
    {
        try {
            $removeMember->handle($currentWorkspace->id(), new UserId($member));
        } catch (MemberNotFound $e) {
            throw new NotFoundHttpException(previous: $e);
        } catch (LastOwnerRequired $e) {
            throw ValidationException::withMessages(['member' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member removed.')]);

        return back();
    }
}

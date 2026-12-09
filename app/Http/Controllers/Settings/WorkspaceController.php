<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\Application\DeleteWorkspace;
use App\Identity\Application\RequestWorkspaceExport;
use App\Identity\Application\WorkspaceNotFound;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\OwnerRequired;
use App\Identity\Domain\UserId;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Owner-only: the current Workspace's data, to export or delete it.
 */
class WorkspaceController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/workspace');
    }

    public function export(#[CurrentUser] User $user, CurrentWorkspace $currentWorkspace, RequestWorkspaceExport $requestExport): RedirectResponse
    {
        try {
            $requestExport->handle($currentWorkspace->id(), new UserId($user->id));
        } catch (WorkspaceNotFound $e) {
            throw new NotFoundHttpException(previous: $e);
        } catch (OwnerRequired $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The export is being prepared. We will email you a download link.')]);

        return back();
    }

    public function destroy(Request $request, #[CurrentUser] User $user, CurrentWorkspace $currentWorkspace, DeleteWorkspace $deleteWorkspace): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password']]);

        try {
            $deleteWorkspace->handle($currentWorkspace->id(), $user);
        } catch (WorkspaceNotFound $e) {
            throw new NotFoundHttpException(previous: $e);
        } catch (OwnerRequired $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workspace deleted.')]);

        return to_route('dashboard');
    }
}

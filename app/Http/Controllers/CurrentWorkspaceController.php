<?php

namespace App\Http\Controllers;

use App\Identity\Application\SwitchCurrentWorkspace;
use App\Identity\Application\WorkspaceNotFound;
use App\Identity\Domain\WorkspaceId;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CurrentWorkspaceController extends Controller
{
    public function update(Request $request, SwitchCurrentWorkspace $switch): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $switch->handle($user, WorkspaceId::fromString($request->string('workspace')->toString()));
        } catch (InvalidArgumentException|WorkspaceNotFound $e) {
            throw new NotFoundHttpException(previous: $e);
        }

        return back();
    }
}

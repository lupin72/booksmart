<?php

namespace App\Http\Middleware;

use App\Identity\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Owner-only routes (alias `owner`): Templates, Provider Credentials, Plugin
 * settings, invitations, Members and Usage of the current Workspace.
 * Members get 403: the Workspace is theirs, only the action is not.
 */
class EnsureWorkspaceOwner
{
    public function __construct(private readonly CurrentWorkspace $currentWorkspace) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->currentWorkspace->isOwner()) {
            throw new AccessDeniedHttpException('Only Owners can do this.');
        }

        return $next($request);
    }
}

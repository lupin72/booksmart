<?php

namespace App\Http\Controllers;

use App\Identity\Application\ConnectExtension;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\ApiAbility;
use App\Identity\Read\WorkspaceMemberships;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The Member approves (or declines) a browser extension's request for a
 * Capture-only API Token in the current Workspace (docs/api.md).
 */
class ConnectExtensionController extends Controller
{
    public function show(Request $request, #[CurrentUser] User $user, ConnectExtension $connect, CurrentWorkspace $workspace, WorkspaceMemberships $memberships): Response
    {
        $input = $this->input($request);
        $current = $memberships->find($user, $workspace->id()->value);

        assert($current !== null);

        return Inertia::render('connect-extension', [
            ...$input,
            'redirectHost' => $this->redirectHost($connect, $input['redirect_uri']),
            'workspace' => $current->name,
            'abilities' => [ApiAbility::Capture->label()],
        ]);
    }

    public function approve(Request $request, #[CurrentUser] User $user, ConnectExtension $connect, CurrentWorkspace $workspace): HttpResponse
    {
        $input = $this->input($request);
        $this->redirectHost($connect, $input['redirect_uri']);

        return Inertia::location($connect->approve($user, $workspace->id(), $input['client'], $input['redirect_uri'], $input['state']));
    }

    public function deny(Request $request, ConnectExtension $connect): HttpResponse
    {
        $input = $this->input($request);
        $this->redirectHost($connect, $input['redirect_uri']);

        return Inertia::location($connect->deny($input['redirect_uri'], $input['state']));
    }

    /**
     * @return array{client: string, redirect_uri: string, state: string}
     */
    private function input(Request $request): array
    {
        $client = trim($request->string('client')->toString());
        $redirectUri = $request->string('redirect_uri')->toString();
        $state = $request->string('state')->toString();

        if ($client === '' || mb_strlen($client) > 100 || $redirectUri === '' || strlen($redirectUri) > 2048 || strlen($state) > 512) {
            throw new BadRequestHttpException('The extension sent an incomplete connection request.');
        }

        return ['client' => $client, 'redirect_uri' => $redirectUri, 'state' => $state];
    }

    private function redirectHost(ConnectExtension $connect, string $redirectUri): string
    {
        try {
            return $connect->redirectHost($redirectUri);
        } catch (InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }
    }
}

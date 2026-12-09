<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\Application\IssueApiToken;
use App\Identity\Application\RevokeApiToken;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\ApiAbility;
use App\Identity\Read\ApiTokens;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A Member's personal API Tokens in the current Workspace. A new token's
 * value is shown once, right after it is created.
 */
class ApiTokenController extends Controller
{
    public function index(Request $request, #[CurrentUser] User $user, CurrentWorkspace $workspace, ApiTokens $tokens): Response
    {
        return Inertia::render('settings/api-tokens', [
            'tokens' => $tokens->of($user->id, $workspace->id()),
            'abilities' => array_map(fn (ApiAbility $ability) => ['value' => $ability->value, 'label' => $ability->label()], ApiAbility::cases()),
            'newToken' => $request->session()->get('apiToken'),
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $user, CurrentWorkspace $workspace, IssueApiToken $issue): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['required', 'string', Rule::enum(ApiAbility::class)],
        ]);

        /** @var list<string> $abilities */
        $abilities = $request->input('abilities');

        $token = $issue->handle(
            $user,
            $workspace->id(),
            $request->string('name')->toString(),
            array_map(ApiAbility::from(...), $abilities),
        );

        return to_route('api-tokens.index')->with('apiToken', $token);
    }

    public function destroy(#[CurrentUser] User $user, string $token, CurrentWorkspace $workspace, RevokeApiToken $revoke): RedirectResponse
    {
        if (! $revoke->handle($user, $workspace->id(), $token)) {
            throw new NotFoundHttpException;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('API Token revoked.')]);

        return to_route('api-tokens.index');
    }
}

<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\Application\IssueApiToken;
use App\Identity\Application\RevokeApiToken;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\ApiAbility;
use App\Identity\Read\ApiTokens;
use App\Models\User;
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
    public function index(Request $request, CurrentWorkspace $workspace, ApiTokens $tokens): Response
    {
        return Inertia::render('settings/api-tokens', [
            'tokens' => $tokens->of($this->member($request)->id, $workspace->id()),
            'abilities' => array_map(fn (ApiAbility $ability) => ['value' => $ability->value, 'label' => $ability->label()], ApiAbility::cases()),
            'newToken' => $request->session()->get('apiToken'),
        ]);
    }

    public function store(Request $request, CurrentWorkspace $workspace, IssueApiToken $issue): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['required', 'string', Rule::enum(ApiAbility::class)],
        ]);

        /** @var list<string> $abilities */
        $abilities = $request->input('abilities');

        $token = $issue->handle(
            $this->member($request),
            $workspace->id(),
            $request->string('name')->toString(),
            array_map(ApiAbility::from(...), $abilities),
        );

        return to_route('api-tokens.index')->with('apiToken', $token);
    }

    public function destroy(Request $request, string $token, CurrentWorkspace $workspace, RevokeApiToken $revoke): RedirectResponse
    {
        if (! $revoke->handle($this->member($request), $workspace->id(), $token)) {
            throw new NotFoundHttpException;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('API Token revoked.')]);

        return to_route('api-tokens.index');
    }

    private function member(Request $request): User
    {
        $user = $request->user();

        assert($user instanceof User);

        return $user;
    }
}

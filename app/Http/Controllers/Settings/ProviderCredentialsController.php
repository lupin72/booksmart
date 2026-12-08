<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\Application\RemoveProviderCredential;
use App\Identity\Application\SaveProviderCredential;
use App\Identity\CurrentWorkspace;
use App\Identity\Domain\AiProvider;
use App\Identity\Read\ProviderCredentialsOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner-only: the current Workspace's Provider Credentials. Keys go in, never out.
 */
class ProviderCredentialsController extends Controller
{
    public function index(CurrentWorkspace $currentWorkspace, ProviderCredentialsOverview $overview): Response
    {
        return Inertia::render('settings/provider-credentials', [
            'providers' => $overview->of($currentWorkspace->id()),
        ]);
    }

    public function update(Request $request, AiProvider $provider, CurrentWorkspace $currentWorkspace, SaveProviderCredential $save): RedirectResponse
    {
        $request->validate(['key' => ['required', 'string', 'max:2000']]);

        $save->handle($currentWorkspace->id(), $provider, $request->string('key')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':provider key saved.', ['provider' => $provider->label()])]);

        return back();
    }

    public function destroy(AiProvider $provider, CurrentWorkspace $currentWorkspace, RemoveProviderCredential $remove): RedirectResponse
    {
        $remove->handle($currentWorkspace->id(), $provider);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':provider key removed.', ['provider' => $provider->label()])]);

        return back();
    }
}

<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Identity\Application\ConfigurePlugin;
use App\Identity\Application\PluginNotFound;
use App\Identity\Application\PluginUnavailable;
use App\Identity\Application\SwitchPlugin;
use App\Identity\CurrentWorkspace;
use App\Identity\Read\PluginsOverview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Owner-only: the installed Plugins, enabled, disabled and configured for
 * the current Workspace. Secret settings go in, never out.
 */
class PluginController extends Controller
{
    public function index(CurrentWorkspace $currentWorkspace, PluginsOverview $overview): Response
    {
        return Inertia::render('settings/plugins', [
            'plugins' => $overview->of($currentWorkspace->id()),
        ]);
    }

    public function updateEnabled(Request $request, string $plugin, CurrentWorkspace $currentWorkspace, SwitchPlugin $switch): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');

        try {
            $switch->handle($currentWorkspace->id(), $plugin, $enabled);
        } catch (PluginNotFound) {
            throw new NotFoundHttpException;
        } catch (PluginUnavailable) {
            throw ValidationException::withMessages(['enabled' => __('This Plugin is not available on this installation.')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled ? __('Plugin enabled.') : __('Plugin disabled.')]);

        return back();
    }

    public function updateSettings(Request $request, string $plugin, CurrentWorkspace $currentWorkspace, ConfigurePlugin $configure): RedirectResponse
    {
        $request->validate([
            'settings' => ['present', 'array'],
            'settings.*' => ['nullable', 'string', 'max:2000'],
            'remove' => ['sometimes', 'array'],
            'remove.*' => ['string'],
        ]);

        /** @var array<string, string|null> $settings */
        $settings = $request->array('settings');
        /** @var list<string> $removedSecrets */
        $removedSecrets = array_values($request->array('remove'));

        try {
            $configure->handle($currentWorkspace->id(), $plugin, $settings, $removedSecrets);
        } catch (PluginNotFound) {
            throw new NotFoundHttpException;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plugin settings saved.')]);

        return back();
    }
}

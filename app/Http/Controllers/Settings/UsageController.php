<?php

namespace App\Http\Controllers\Settings;

use App\Enrichment\Read\UsageTotals;
use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner-only, read-only: the current Workspace's Usage per month, and for
 * one month (`?month=2026-12`, default the current one) per Processing step
 * and per provider.
 */
class UsageController extends Controller
{
    public function index(Request $request, CurrentWorkspace $currentWorkspace, UsageTotals $usage): Response
    {
        $request->validate(['month' => ['sometimes', 'date_format:Y-m']]);

        $month = $request->filled('month')
            ? CarbonImmutable::createFromFormat('!Y-m', $request->string('month')->toString(), config()->string('app.timezone'))
            : null;
        $month = $month instanceof CarbonImmutable ? $month : Date::now()->toImmutable()->startOfMonth();

        $workspaceId = $currentWorkspace->id();

        return Inertia::render('settings/usage', [
            'month' => $month->format('Y-m'),
            'months' => $usage->perMonth($workspaceId),
            'steps' => $usage->perStep($workspaceId, $month),
            'providers' => $usage->perProvider($workspaceId, $month),
        ]);
    }
}

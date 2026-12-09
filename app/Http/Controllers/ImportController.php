<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\BookmarkSources;
use App\Bookmarking\Application\CancelImport;
use App\Bookmarking\Application\ImportNotFound;
use App\Bookmarking\Application\StartImport;
use App\Bookmarking\Domain\ImportId;
use App\Identity\CurrentWorkspace;
use Booksmart\Contracts\Sources\SourceUnreadable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;

/**
 * A Member Imports a file into the current Workspace through one of the
 * Sources its enabled Plugins offer. The Import runs in the background; the
 * Bookmarks page shows its progress and summary, and lets a Member cancel it.
 */
class ImportController extends Controller
{
    public function store(Request $request, CurrentWorkspace $currentWorkspace, BookmarkSources $sources, StartImport $import): RedirectResponse
    {
        $workspaceId = $currentWorkspace->id();
        $available = $sources->availableIn($workspaceId);

        $request->validate([
            'source' => ['required', 'string', Rule::in(array_keys($available))],
            'file' => ['required', 'file', 'max:'.config()->integer('booksmart.imports.max_kilobytes')],
        ]);

        $file = $request->file('file');
        assert($file instanceof UploadedFile);
        $sourceId = $request->string('source')->toString();

        try {
            $started = $import->handle($workspaceId, $sourceId, $available[$sourceId], (string) $file->getRealPath(), $file->getClientOriginalName());
        } catch (SourceUnreadable $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Import of :file started: :count entry.|Import of :file started: :count entries.', $started->total, [
            'file' => $started->fileName,
            'count' => $started->total,
        ])]);

        return to_route('bookmarks.index');
    }

    public function cancel(string $import, CurrentWorkspace $currentWorkspace, CancelImport $cancel): RedirectResponse
    {
        try {
            $cancel->handle($currentWorkspace->id(), ImportId::fromString($import));
        } catch (InvalidArgumentException|ImportNotFound) {
            abort(404);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Import cancelled.')]);

        return to_route('bookmarks.index');
    }
}

<?php

namespace App\Http\Controllers;

use App\Bookmarking\Application\BookmarkSources;
use App\Bookmarking\Application\ImportBookmarks;
use App\Identity\CurrentWorkspace;
use Booksmart\Contracts\Sources\SourceFile;
use Booksmart\Contracts\Sources\SourceUnreadable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * A Member Imports a file into the current Workspace through one of the
 * Sources its enabled Plugins offer.
 */
class ImportController extends Controller
{
    public function store(Request $request, CurrentWorkspace $currentWorkspace, BookmarkSources $sources, ImportBookmarks $import): RedirectResponse
    {
        $workspaceId = $currentWorkspace->id();
        $available = $sources->availableIn($workspaceId);

        $request->validate([
            'source' => ['required', 'string', Rule::in(array_keys($available))],
            'file' => ['required', 'file', 'max:'.config()->integer('booksmart.imports.max_kilobytes')],
        ]);

        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        try {
            $summary = $import->handle(
                $workspaceId,
                $available[$request->string('source')->toString()],
                new SourceFile($workspaceId->value, (string) $file->getRealPath(), $file->getClientOriginalName()),
            );
        } catch (SourceUnreadable $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Import finished: :captured Captured, :saved already saved, :refused refused.', [
            'captured' => $summary->captured,
            'saved' => $summary->alreadySaved,
            'refused' => $summary->refused,
        ])]);

        return to_route('bookmarks.index');
    }
}

<?php

namespace App\Http\Controllers\Settings;

use App\Bookmarking\Application\BookmarkNotFound;
use App\Bookmarking\Application\ReprocessBookmark;
use App\Bookmarking\Domain\InvalidProcessingTransition;
use App\Enrichment\Application\ReviseTemplate;
use App\Enrichment\Domain\CustomField;
use App\Enrichment\Domain\CustomFieldType;
use App\Enrichment\Domain\InvalidTemplate;
use App\Enrichment\Domain\Templates;
use App\Enrichment\Domain\WorkspaceLanguages;
use App\Enrichment\Read\OutOfDateDigests;
use App\Enrichment\Read\TemplateView;
use App\Http\Controllers\Controller;
use App\Identity\CurrentWorkspace;
use Booksmart\Contracts\ContentType;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Locale;

/**
 * Owner-only: the current Workspace's Templates and Workspace Language.
 */
class TemplateController extends Controller
{
    public function index(CurrentWorkspace $workspace, Templates $templates, OutOfDateDigests $outOfDate, Config $config): Response
    {
        $workspaceId = $workspace->id()->value;

        return Inertia::render('settings/templates', [
            'templates' => array_map(TemplateView::of(...), $templates->all($workspaceId)),
            'workspaceLanguage' => $templates->workspaceLanguage($workspaceId),
            'languages' => array_map(fn (string $code) => [
                'code' => $code,
                'name' => Locale::getDisplayLanguage($code, 'en') ?: $code,
            ], WorkspaceLanguages::CODES),
            'maxCustomFields' => $config->integer('booksmart.enrichment.max_custom_fields'),
            'outOfDateBookmarks' => $outOfDate->count($workspace->id()),
        ]);
    }

    public function update(Request $request, string $contentType, CurrentWorkspace $workspace, ReviseTemplate $revise): RedirectResponse
    {
        $request->validate([
            'instructions' => ['required', 'string', 'max:5000'],
            'customFields' => ['nullable', 'array'],
            'customFields.*.name' => ['required', 'string', 'max:60'],
            'customFields.*.type' => ['required', Rule::enum(CustomFieldType::class)],
            'customFields.*.description' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            /** @var list<array{name: string, type: string, description?: ?string}> $fields */
            $fields = array_values($request->array('customFields'));

            $revise->handle(
                $workspace->id()->value,
                ContentType::from($contentType),
                $request->string('instructions')->toString(),
                array_map(fn (array $field) => new CustomField(
                    trim($field['name']),
                    CustomFieldType::from($field['type']),
                    trim($field['description'] ?? ''),
                ), $fields),
            );
        } catch (InvalidTemplate $e) {
            throw ValidationException::withMessages(['customFields' => $e->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Template saved. Existing Digests keep their Template version until you Reprocess them.')]);

        return to_route('templates.index');
    }

    public function updateLanguage(Request $request, CurrentWorkspace $workspace, Templates $templates): RedirectResponse
    {
        $request->validate(['language' => ['required', 'string', Rule::in(WorkspaceLanguages::CODES)]]);

        $templates->changeWorkspaceLanguage($workspace->id()->value, $request->string('language')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workspace Language saved. New Digests will be written in it.')]);

        return to_route('templates.index');
    }

    /**
     * Reprocess every Bookmark whose Digest came from an older Template
     * version. Bookmarks still being processed are skipped.
     */
    public function reprocess(CurrentWorkspace $workspace, OutOfDateDigests $outOfDate, ReprocessBookmark $reprocess): RedirectResponse
    {
        $workspaceId = $workspace->id();
        $reprocessed = 0;

        foreach ($outOfDate->bookmarkIds($workspaceId) as $bookmarkId) {
            try {
                $reprocess->handle($workspaceId, $bookmarkId);
                $reprocessed++;
            } catch (BookmarkNotFound|InvalidProcessingTransition) {
                continue;
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('{0} No Bookmark needed Reprocess.|{1} 1 Bookmark is being Reprocessed.|[2,*] :count Bookmarks are being Reprocessed.', $reprocessed)]);

        return to_route('templates.index');
    }
}

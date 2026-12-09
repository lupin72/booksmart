export type ProcessingState =
    | 'pending'
    | 'extracting'
    | 'enriching'
    | 'ready'
    | 'failed';

export type Processing = {
    state: ProcessingState;
    failedStep: string | null;
    failureReason: string | null;
};

export type BookmarkListItem = {
    id: string;
    url: string;
    title: string | null;
    contentType: string | null;
    imageUrl: string | null;
    processing: Processing;
    tags: string[];
    capturedAt: string;
    /** Why a Guardrail Flagged the Bookmark; null when it is not Flagged. */
    flagReason: string | null;
};

export type BookmarkDetail = BookmarkListItem & {
    author: string | null;
    publishedAt: string | null;
    language: string | null;
};

export type Digest = {
    summary: string;
    keyPoints: string[];
    suggestedTags: string[];
    contentType: string;
    estimatedMinutes: number;
    language: string;
    templateVersion: number;
};

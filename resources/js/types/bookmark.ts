export type ProcessingState =
    | 'pending'
    | 'extracting'
    | 'enriching'
    | 'indexing'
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
};

export type BookmarkDetail = BookmarkListItem & {
    author: string | null;
    publishedAt: string | null;
    language: string | null;
    userTags: string[];
};

export type Digest = {
    summary: string;
    keyPoints: string[];
    suggestedTags: string[];
    contentType: string;
    estimatedMinutes: number;
    language: string;
    templateVersion: number;
    currentTemplateVersion: number;
    outOfDate: boolean;
    customFields: DigestCustomField[];
};

export type DigestCustomField =
    | { name: string; type: 'text'; value: string }
    | { name: string; type: 'list'; value: string[] };

export type OriginalFile = {
    filename: string;
    mediaType: string;
    sizeBytes: number;
    pageCount: number | null;
};

export type SearchResult = {
    bookmarkId: string;
    url: string;
    title: string | null;
    summary: string | null;
    chunk: string | null;
};

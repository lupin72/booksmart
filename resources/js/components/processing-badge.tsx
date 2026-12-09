import { usePoll } from '@inertiajs/react';
import { useEffect } from 'react';
import { Badge } from '@/components/ui/badge';
import type { Processing, ProcessingState } from '@/types';

const labels: Record<ProcessingState, string> = {
    pending: 'Pending',
    extracting: 'Extracting',
    enriching: 'Enriching',
    indexing: 'Indexing',
    ready: 'Ready',
    failed: 'Failed',
};

export function isProcessing(processing: Processing): boolean {
    return processing.state !== 'ready' && processing.state !== 'failed';
}

export function ProcessingBadge({ processing }: { processing: Processing }) {
    if (processing.state === 'failed') {
        return (
            <Badge
                variant="destructive"
                title={processing.failureReason ?? undefined}
            >
                Failed while {processing.failedStep}
            </Badge>
        );
    }

    return (
        <Badge variant={processing.state === 'ready' ? 'secondary' : 'outline'}>
            {labels[processing.state]}
        </Badge>
    );
}

/**
 * Reloads the page props every few seconds while `active` is true, so
 * Processing progress shows up without a manual refresh.
 */
export function useProcessingPoll(active: boolean, only: string[]) {
    const { start, stop } = usePoll(
        3000,
        { only },
        { autoStart: false, keepAlive: false },
    );

    useEffect(() => {
        if (active) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [active, start, stop]);
}

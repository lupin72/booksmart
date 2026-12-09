import { ShieldAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';

/**
 * A Flagged Bookmark: a Guardrail found something suspicious (ADR-0009).
 * The Bookmark stays usable; the reason tells the Member what to double-check.
 */
export function FlaggedBadge({ reason }: { reason: string }) {
    return (
        <Badge
            variant="outline"
            title={reason}
            className="border-amber-500/50 text-amber-700 dark:text-amber-400"
        >
            <ShieldAlert />
            Flagged
        </Badge>
    );
}

export function FlaggedNotice({ reason }: { reason: string }) {
    return (
        <Alert>
            <ShieldAlert />
            <AlertTitle>Flagged</AlertTitle>
            <AlertDescription>
                <p>{reason}</p>
                <p>
                    The Bookmark is kept and works as usual; double-check its
                    Digest against the original.
                </p>
            </AlertDescription>
        </Alert>
    );
}

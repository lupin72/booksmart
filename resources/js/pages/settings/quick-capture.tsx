import { Head } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import Heading from '@/components/heading';
import { show as quickCaptureSettings } from '@/routes/quick-capture-settings';

export default function QuickCapture({ bookmarklet }: { bookmarklet: string }) {
    const link = useRef<HTMLAnchorElement>(null);

    // React blocks javascript: URLs in href, so the bookmarklet is set on the element directly.
    useEffect(() => {
        link.current?.setAttribute('href', bookmarklet);
    }, [bookmarklet]);

    return (
        <>
            <Head title="Quick Capture" />

            <h1 className="sr-only">Quick Capture</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Bookmarklet"
                    description="Capture the page you are on from any desktop browser. Drag the button to your bookmarks bar, then click it on any page to save it to your current Workspace."
                />

                <a
                    ref={link}
                    onClick={(event) => event.preventDefault()}
                    draggable
                    className="inline-flex cursor-grab items-center rounded-md border bg-secondary px-4 py-2 text-sm font-medium"
                >
                    Save to Booksmart
                </a>
            </div>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Share from your phone"
                    description="Open Booksmart in your phone's browser and install it (Add to Home Screen / Install app). Booksmart then appears in the share sheet of any app, such as Instagram, X or YouTube: share a link to it to Capture it."
                />
            </div>
        </>
    );
}

QuickCapture.layout = {
    breadcrumbs: [
        {
            title: 'Quick Capture',
            href: quickCaptureSettings(),
        },
    ],
};

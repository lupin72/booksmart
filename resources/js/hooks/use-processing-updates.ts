import { router, usePage } from '@inertiajs/react';
import { configureEcho, echo, echoIsConfigured } from '@laravel/echo-react';
import type { ChannelAuthorizationHandler } from 'pusher-js';
import { useEffect } from 'react';
import { useProcessingPoll } from '@/components/processing-badge';
import type { Broadcasting, ProcessingState } from '@/types';

/**
 * What the server broadcasts on `workspace.{id}` as `.bookmark.processing`
 * whenever a Bookmark's Processing state changes.
 */
export type BookmarkProcessingChanged = {
    id: string;
    state: ProcessingState;
    failedStep: string | null;
    failureReason: string | null;
};

const EVENT = '.bookmark.processing';

function xsrfToken(): string {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.split('=')[1]) : '';
}

/**
 * Configures Echo once, from the settings the server shares with every page
 * (so a prebuilt bundle works on any host). Private channels are authorised
 * with the current XSRF cookie, which stays valid after login rotates it.
 */
function connect(broadcasting: Broadcasting) {
    if (!echoIsConfigured()) {
        configureEcho({
            broadcaster: 'reverb',
            key: broadcasting.key,
            wsHost: broadcasting.host,
            wsPort: broadcasting.port,
            wssPort: broadcasting.port,
            forceTLS: broadcasting.scheme === 'https',
            enabledTransports: ['ws', 'wss'],
            channelAuthorization: {
                endpoint: AUTH_ENDPOINT,
                transport: 'ajax',
                customHandler: authorizeChannel,
            },
        });
    }

    return echo();
}

const AUTH_ENDPOINT = '/broadcasting/auth';

const authorizeChannel: ChannelAuthorizationHandler = (params, callback) => {
    fetch(AUTH_ENDPOINT, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: new URLSearchParams({
            socket_id: params.socketId,
            channel_name: params.channelName,
        }),
    })
        .then((response) => {
            if (!response.ok) {
                throw new Error(
                    `Channel authorisation failed (${response.status})`,
                );
            }

            return response.json() as Promise<{ auth: string }>;
        })
        .then((data) => callback(null, data))
        .catch((error: Error) => callback(error, null));
};

/**
 * Keeps a page's Processing states current without a reload: reloads the
 * `only` props whenever the server broadcasts a change for the current
 * Workspace (or for `bookmarkId` only, when given). When the installation
 * does not broadcast, it polls while `active` instead.
 */
export function useProcessingUpdates(
    active: boolean,
    only: string[],
    bookmarkId?: string,
) {
    const { broadcasting, currentWorkspace } = usePage().props;
    const workspaceId = currentWorkspace?.id ?? null;
    const live = broadcasting !== null && workspaceId !== null;

    useProcessingPoll(active && !live, only);

    const key = broadcasting?.key;
    const host = broadcasting?.host;
    const port = broadcasting?.port;
    const scheme = broadcasting?.scheme;
    const props = only.join(',');

    useEffect(() => {
        if (
            workspaceId === null ||
            key === undefined ||
            host === undefined ||
            port === undefined ||
            scheme === undefined
        ) {
            return;
        }

        const channelName = `workspace.${workspaceId}`;
        const connection = connect({ key, host, port, scheme });
        const channel = connection.private(channelName);
        const reloadProps = () => router.reload({ only: props.split(',') });
        const reload = (change: BookmarkProcessingChanged) => {
            if (bookmarkId === undefined || change.id === bookmarkId) {
                reloadProps();
            }
        };

        // Catch up with changes made before the page started listening.
        channel.subscribed(reloadProps);
        channel.listen(EVENT, reload);

        // Leaving drops this page's callbacks; the next page subscribes afresh.
        return () => connection.leave(channelName);
    }, [workspaceId, key, host, port, scheme, bookmarkId, props]);
}

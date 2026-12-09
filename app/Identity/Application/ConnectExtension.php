<?php

namespace App\Identity\Application;

use App\Identity\Domain\ApiAbility;
use App\Identity\Domain\WorkspaceId;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The "connect extension" flow: a browser extension sends the Member to
 * Booksmart with its name and its redirect address; once the Member
 * approves, it gets a Capture-only API Token in the fragment of that
 * address (`#token=...&state=...`), or `#error=access_denied&state=...` when
 * the Member declines. Only https addresses on the configured extension
 * hosts (`booksmart.api.connect_redirect_hosts`) are accepted, so a token
 * never reaches a website.
 */
final readonly class ConnectExtension
{
    public function __construct(private IssueApiToken $issue) {}

    /**
     * The host the token would be sent to.
     *
     * @throws InvalidArgumentException when the address is not an accepted extension address
     */
    public function redirectHost(string $redirectUri): string
    {
        $parts = parse_url($redirectUri);

        if (! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || ! isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || str_contains($redirectUri, '#')
        ) {
            throw new InvalidArgumentException('The extension sent an address Booksmart does not send tokens to.');
        }

        $host = strtolower($parts['host']);

        /** @var list<string> $allowed */
        $allowed = config()->array('booksmart.api.connect_redirect_hosts');

        foreach ($allowed as $pattern) {
            if (Str::is(strtolower($pattern), $host)) {
                return $host;
            }
        }

        throw new InvalidArgumentException('The extension sent an address Booksmart does not send tokens to.');
    }

    /**
     * Issues the token and returns the address to send the Member's browser to.
     *
     * @throws InvalidArgumentException like redirectHost()
     */
    public function approve(User $member, WorkspaceId $workspaceId, string $client, string $redirectUri, string $state): string
    {
        $this->redirectHost($redirectUri);

        $token = $this->issue->handle($member, $workspaceId, $client, [ApiAbility::Capture]);

        return $redirectUri.'#'.http_build_query(['token' => $token, 'state' => $state]);
    }

    /**
     * @throws InvalidArgumentException like redirectHost()
     */
    public function deny(string $redirectUri, string $state): string
    {
        $this->redirectHost($redirectUri);

        return $redirectUri.'#'.http_build_query(['error' => 'access_denied', 'state' => $state]);
    }
}

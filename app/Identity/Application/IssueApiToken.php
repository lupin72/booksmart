<?php

namespace App\Identity\Application;

use App\Identity\Domain\ApiAbility;
use App\Identity\Domain\WorkspaceId;
use App\Identity\Infrastructure\ApiToken;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A Member gets a personal API Token that acts in one Workspace with the
 * chosen abilities. Returns the token's value, which is never readable again.
 */
final readonly class IssueApiToken
{
    /**
     * @param  list<ApiAbility>  $abilities
     */
    public function handle(User $member, WorkspaceId $workspaceId, string $name, array $abilities): string
    {
        $name = trim($name);

        if ($name === '' || $abilities === []) {
            throw new InvalidArgumentException('An API Token needs a name and at least one ability.');
        }

        $secret = config()->string('sanctum.token_prefix', '').($entropy = Str::random(40)).hash('crc32b', $entropy);

        $token = new ApiToken([
            'name' => $name,
            'token' => hash('sha256', $secret),
            'abilities' => array_values(array_unique(array_map(fn (ApiAbility $ability) => $ability->value, $abilities))),
            'workspace_id' => $workspaceId->value,
        ]);
        $member->tokens()->save($token);

        return $token->id.'|'.$secret;
    }
}

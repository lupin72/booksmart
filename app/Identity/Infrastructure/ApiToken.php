<?php

namespace App\Identity\Infrastructure;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum's personal access token, bound to the one Workspace it acts in.
 *
 * @property int $id
 * @property string $workspace_id
 */
class ApiToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'workspace_id'];
}

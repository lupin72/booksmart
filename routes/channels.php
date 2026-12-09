<?php

use App\Identity\Read\WorkspaceMemberships;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Live Processing progress of a Workspace's Bookmarks: its Members only.
Broadcast::channel('workspace.{workspaceId}', fn (User $user, string $workspaceId): bool => app(WorkspaceMemberships::class)->isMember($user, $workspaceId));

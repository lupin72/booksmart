<?php

namespace App\Identity;

use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\DatabaseWorkspaceRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Identity/Tenancy bounded context.
 */
class IdentityServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        WorkspaceRepository::class => DatabaseWorkspaceRepository::class,
    ];

    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
    }
}

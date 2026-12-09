<?php

namespace App\Identity;

use App\Enrichment\Application\SubscriptionTokenRejected;
use App\Identity\Console\PruneWorkspaceExportsCommand;
use App\Identity\Domain\InvitationRepository;
use App\Identity\Domain\ProviderCredentialRepository;
use App\Identity\Domain\WorkspaceRepository;
use App\Identity\Infrastructure\ApiToken;
use App\Identity\Infrastructure\DatabaseInvitationRepository;
use App\Identity\Infrastructure\DatabaseProviderCredentialRepository;
use App\Identity\Infrastructure\DatabaseWorkspaceRepository;
use App\Identity\Infrastructure\NotifyInstanceAdminOfRejectedToken;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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
        InvitationRepository::class => DatabaseInvitationRepository::class,
        ProviderCredentialRepository::class => DatabaseProviderCredentialRepository::class,
    ];

    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(ApiToken::class);

        // Scoped instances live as long as the container; start every request
        // with a fresh membership check (long-lived workers and test runs reuse it).
        Event::listen(SubscriptionTokenRejected::class, NotifyInstanceAdminOfRejectedToken::class);

        Event::listen(RouteMatched::class, fn () => $this->app->forgetInstance(CurrentWorkspace::class));

        if ($this->app->runningInConsole()) {
            $this->commands([PruneWorkspaceExportsCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PruneWorkspaceExportsCommand::class)->hourly();
        });
    }
}

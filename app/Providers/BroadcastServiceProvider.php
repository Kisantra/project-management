<?php

namespace App\Providers;

use App\Broadcasting\UnconfiguredBroadcaster;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\ServiceProvider;

class BroadcastServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Registering even one channel immediately constructs the default broadcaster.
        $this->guardIncompleteCredentials();
        Broadcast::routes();

        require base_path('routes/channels.php');
    }

    private function guardIncompleteCredentials(): void
    {
        $connection = Broadcast::getDefaultDriver();
        if (! in_array($connection, ['reverb', 'pusher'], true)) {
            return;
        }

        $settings = config("broadcasting.connections.{$connection}");
        $missing = array_filter(['key', 'secret', 'app_id'], fn (string $field) => blank($settings[$field] ?? null));
        if ($missing || blank(config('filament.broadcasting.echo.key'))) {
            config(['filament.broadcasting.echo' => null]);
        }

        if ($missing) {
            Broadcast::extend($connection, fn () => new UnconfiguredBroadcaster($connection, array_values($missing)));
        }
    }
}

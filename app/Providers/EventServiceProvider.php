<?php

namespace App\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use App\Models\PushDevice;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        Event::listen(Logout::class, function (Logout $event) {
            // The inactivity guard also fires Logout, through a Livewire request.
            $key = request()->cookie(PushDevice::COOKIE);
            if ($key && request()->routeIs('filament.*.auth.logout')) {
                PushDevice::where('device_key', $key)->where('user_id', $event->user?->id)->delete();
                Cookie::queue(Cookie::forget(PushDevice::COOKIE, '/'));
            }
        });
        Event::listen(Login::class, function (Login $event) {
            if ($key = request()->cookie(PushDevice::COOKIE)) {
                PushDevice::where('device_key', $key)->where('user_id', '!=', $event->user->id)->delete();
            }
        });
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}

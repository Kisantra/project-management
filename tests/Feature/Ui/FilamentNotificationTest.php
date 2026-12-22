<?php

namespace Tests\Feature\Ui;

use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

class FilamentNotificationTest extends TestCase
{
    public function test_a_stale_published_template_cannot_break_a_livewire_notification(): void
    {
        // Simulate a server-local published view without modifying the checkout.
        $published = Storage::fake('published-notifications');
        $published->put('notification.blade.php', '@if (true) <div>Unfinished override</div>');
        View::prependNamespace('filament-notifications', $published->path(''));

        $notification = Notification::make('saved')
            ->success()
            ->title('Perubahan tersimpan')
            ->body('Data proyek telah diperbarui.');

        Livewire::test(Notifications::class)
            ->dispatch('notificationSent', notification: $notification->toArray())
            ->assertSeeHtml('fi-no-notification-title')
            ->assertSee('Perubahan tersimpan')
            ->assertSee('Data proyek telah diperbarui.')
            ->dispatch('notificationClosed', id: 'saved')
            ->assertDontSee('Perubahan tersimpan');
    }
}

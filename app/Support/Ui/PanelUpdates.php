<?php

namespace App\Support\Ui;

final class PanelUpdates
{
    /**
     * Livewire rebuilds Filament's notification collection before updating hooks
     * run. Check the batch before any component can apply its actions.
     */
    public static function validate(array $components): void
    {
        foreach ($components as $component) {
            $name = null;

            foreach ($component['updates'] ?? [] as $path => $value) {
                $property = explode('.', $path, 2)[0];
                if ($property !== 'search' && $property !== 'notifications') {
                    continue;
                }

                // Only use the name to reject input. Livewire still verifies the original snapshot.
                $name ??= json_decode($component['snapshot'], true)['memo']['name'] ?? '';

                if ($property === 'search' && in_array($name, ['global-search-modal', 'filament.livewire.global-search'], true)) {
                    $valid = $path === 'search' && ($value === null || is_string($value));
                    abort_unless($valid, 422, 'Kata pencarian tidak valid.');
                }

                // Filament adds and dismisses notifications through events, never direct writes.
                if ($property === 'notifications' && in_array($name, ['notifications', 'filament.livewire.notifications'], true)) {
                    abort(422, 'Perubahan notifikasi tidak valid.');
                }
            }
        }
    }
}

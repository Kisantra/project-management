<?php

namespace App\Support\Ui;

use Filament\Pages\BasePage;
use Livewire\Component;

final class PanelUpdates
{
    private const SEARCH_COMPONENTS = ['global-search-modal', 'filament.livewire.global-search'];

    /**
     * Livewire rebuilds Filament's notification collection before updating hooks
     * run. Check the batch before any component can apply its actions.
     */
    public static function validate(array $components): void
    {
        foreach ($components as $component) {
            $name = null;

            foreach ($component['calls'] ?? [] as $call) {
                if (($call['method'] ?? null) === '_startUpload') {
                    $name ??= self::componentName($component);
                    abort_if(in_array($name, self::SEARCH_COMPONENTS, true), 422, 'Pencarian tidak menerima unggahan.');
                }
            }

            foreach ($component['updates'] ?? [] as $path => $value) {
                $property = explode('.', $path, 2)[0];
                if ($property !== 'search' && $property !== 'notifications') {
                    continue;
                }

                $name ??= self::componentName($component);

                if ($property === 'search' && in_array($name, self::SEARCH_COMPONENTS, true)) {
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

    public static function guardInfolist(Component $component, string $path): void
    {
        if (! $component instanceof BasePage) {
            return;
        }

        // Filament mounts the action, component and list together. Only the
        // action's form data (mountedInfolistActionsData) is client-editable.
        $property = explode('.', $path, 2)[0];
        abort_if(in_array($property, [
            'mountedInfolistActions',
            'mountedInfolistActionsComponent',
            'mountedInfolistActionsInfolist',
        ], true), 422, 'Perubahan tindakan tidak valid.');
    }

    private static function componentName(array $component): string
    {
        // Only use the name to reject input. Livewire still verifies the original snapshot.
        $name = json_decode($component['snapshot'], true)['memo']['name'] ?? null;

        return is_string($name) ? $name : '';
    }
}

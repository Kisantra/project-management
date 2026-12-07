<?php

use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        DB::transaction(function () {
            $this->migrator->update('pwa.pwa_app_name', fn () => 'Project');
            $this->migrator->update('pwa.pwa_short_name', fn () => 'Project');

            // Select the bundled Watchpost icons. Previous uploads stay on disk.
            foreach ([72, 96, 128, 144, 152, 192, 384, 512] as $size) {
                $this->migrator->update("pwa.pwa_icons_{$size}x{$size}", fn () => '');
            }
        });
    }
};

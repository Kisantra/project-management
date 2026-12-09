<?php

use App\Support\Access\LegacyNotificationWorkspace;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')->where('type', DatabaseNotification::class)->chunkById(250, function ($rows) {
            foreach ($rows as $row) {
                $data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);
                $references = LegacyNotificationWorkspace::references($data);
                if ($references) {
                    DB::table('notifications')->where('id', $row->id)->update([
                        'data' => json_encode($data + $references + ['workspace_backfilled' => true], JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('notifications')->where('data->workspace_backfilled', true)->chunkById(250, function ($rows) {
            foreach ($rows as $row) {
                $data = json_decode($row->data, true, flags: JSON_THROW_ON_ERROR);
                unset($data['workspace_backfilled'], $data['workspace_project_id'], $data['workspace_event_id']);
                DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode($data, JSON_THROW_ON_ERROR)]);
            }
        });
    }
};

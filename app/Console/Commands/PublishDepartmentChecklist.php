<?php

namespace App\Console\Commands;

use App\Services\DepartmentChecklist\SharedChecklist;
use Illuminate\Console\Command;

class PublishDepartmentChecklist extends Command
{
    protected $signature = 'checklist:publish {workbook : File Excel Checklist Klien Aktif per SOP}';
    protected $description = 'Terbitkan checklist dari Excel dan buat tautan edit bersama';

    public function handle(SharedChecklist $checklist): int
    {
        $path = $this->argument('workbook');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('File Excel tidak dapat dibaca.');

            return self::FAILURE;
        }

        $token = $checklist->create($path);
        $this->line(route('shared-checklist.show', ['token' => $token]));

        return self::SUCCESS;
    }
}

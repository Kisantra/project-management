<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceDefaultTones();
    }

    public function down(): void
    {
        $this->replaceDefaultTones(reverse: true);
    }

    private function replaceDefaultTones(bool $reverse = false): void
    {
        // Only replace colors that still match the previous default for that group.
        $replace = static function (Builder $rows, string $old, string $new) use ($reverse): void {
            $rows->where('tone', $reverse ? $new : $old)->update(['tone' => $reverse ? $old : $new]);
        };

        $statuses = DB::table('project_statuses');
        $unpaid = ['completed_not_paid', 'completed (Not Payed Yet)'];

        $replace((clone $statuses)->where('category', 'done')->whereIn('key', $unpaid), 'blue', 'amber');
        $replace((clone $statuses)->where('category', 'done')->whereNotIn('key', $unpaid), 'blue', 'green');
        $replace((clone $statuses)->where('category', 'closed'), 'neutral', 'red');
        $replace((clone $statuses)->where(['category' => 'active', 'shape' => 'clock']), 'outline', 'amber');
        $replace((clone $statuses)->where(['category' => 'active', 'shape' => 'dashed']), 'outline', 'blue');
    }
};

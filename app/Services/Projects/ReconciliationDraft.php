<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Services\AI\WorkingPaperContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReconciliationDraft
{
    public static function allowed(WorkingPaper $paper, ?User $user): bool
    {
        $project = $paper->project;
        $types = ['E-1' => 'equalization', 'K-1' => 'spt_fs_reconciliation'];

        return WorkingPaperContext::enabled() && $user && $project && $project->client && $paper->editable()
            && ($types[$paper->index_code] ?? '') === $paper->type
            && $project->status !== 'completed' && $project->client->status !== 'Inactive'
            && WorkingPaper::canView($project, $user) && ExplanationPaper::canWrite($project, $user);
    }

    public static function version(WorkingPaper $paper): string
    {
        return hash('sha256', json_encode([
            $paper->only(['id', 'project_id', 'tax_year', 'index_code', 'status', 'lock_version', 'is_listed']),
            $paper->project->only(['client_id', 'department_id']),
        ], JSON_THROW_ON_ERROR));
    }

    public static function key(int $userId, int $paperId, string $uuid): string
    {
        return "wp-reconcile:$userId:$paperId:$uuid";
    }

    public static function put(string $key, array $data, int $minutes = 30): void
    {
        $value = gzencode(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 3);
        Cache::put($key, Crypt::encryptString($value), now()->addMinutes($minutes));
    }

    public static function read(string $key): ?array
    {
        $value = Cache::get($key);

        return $value ? json_decode(gzdecode(Crypt::decryptString($value)), true, 32, JSON_THROW_ON_ERROR) : null;
    }

    public static function proposals(WorkingPaper $paper, array $report): array
    {
        $annual = $paper->index_code === 'K-1';
        $existing = $paper->comparisons()->get(['label', 'month'])->mapWithKeys(fn ($row) => [
            $annual ? TransactionMatcher::labelKey($row->label ?? '') : $row->month => true,
        ]);
        $proposals = [];
        foreach ($report['targets'] as $target) {
            $key = $annual ? TransactionMatcher::labelKey($target['label']) : $target['month'];
            $proposals[] = $target + ['exists' => $existing->has($key)];
        }

        return $proposals;
    }

    /** The sheets only sum differences for positions with values on both sides. */
    public static function previewTotals(array $proposals): array
    {
        $new = array_filter($proposals, fn ($row) => ! $row['exists']);
        $paired = array_filter($new, fn ($row) => $row['difference'] !== null);

        return [
            'count' => count($new), 'paired' => count($paired),
            'difference' => CoretaxPaper::sum(array_column($paired, 'difference')),
        ];
    }

    public static function sourceLabel(array $table, int $number): string
    {
        return $table['name'].($table['sheet'] === 'CSV' ? '' : ' · '.$table['sheet']).' · baris '.$number;
    }

    private static function sources(array $tables, array $refs): ?string
    {
        if (! $refs) {
            return null;
        }
        $grouped = [];
        foreach ($refs as $ref) {
            [$i, $n] = explode('-', $ref);
            $grouped[$i][] = $n;
        }
        $labels = [];
        foreach ($grouped as $i => $lines) {
            sort($lines, SORT_NUMERIC);
            $labels[] = self::sourceLabel($tables[$i], (int) $lines[0])
                .(count($lines) > 1 ? '–'.end($lines).' ('.count($lines).' baris)' : '');
        }

        return mb_strimwidth(implode(' · ', $labels), 0, 250, '…');
    }

    public static function apply(WorkingPaper $original, User $user, string $version, array $tables, array $report): int
    {
        return DB::transaction(function () use ($original, $user, $version, $tables, $report) {
            $project = Project::lockForUpdate()->findOrFail($original->project_id);
            $paper = $project->workingPapers()->lockForUpdate()->findOrFail($original->id);
            $paper->setRelation('project', $project);
            abort_unless(self::allowed($paper, $user), 403);
            if ($version !== self::version($paper) || $report['issues']) {
                throw ValidationException::withMessages(['paper' => 'Data lembar berubah atau masih ada masalah. Tinjau kembali rekonsiliasi.']);
            }
            $inserts = [];
            $annual = $paper->index_code === 'K-1';
            foreach (self::proposals($paper, $report) as $target) {
                if ($target['exists']) {
                    continue;
                }
                $a = self::sources($tables, $target['refs']['a'] ?? []);
                $b = self::sources($tables, $target['refs']['b'] ?? []);
                $notes = ['Rekonsiliasi transaksi · '.count($target['exceptions']).' temuan untuk diperiksa.'];
                if ($annual) {
                    $notes[] = 'LK · '.($a ?? 'Belum ditemukan');
                    $notes[] = 'SPT · '.($b ?? 'Belum ditemukan');
                }
                if ($report['counts']['excluded']) {
                    $notes[] = 'Baris dikecualikan dalam impor ini · '.$report['counts']['excluded'];
                }
                $notes = [...$notes, ...array_slice(array_values($target['exceptions']), 0, 12)];
                if (count($target['exceptions']) > 12) {
                    $notes[] = 'Rincian lainnya tersedia pada unduhan rekonsiliasi.';
                }
                $inserts[] = [
                    'working_paper_id' => $paper->id,
                    'section' => $annual ? ReconciliationPaper::SECTION : 'equalization',
                    'month' => $target['month'], 'label' => $annual ? $target['label'] : null,
                    'amount_a' => $target['a'], 'amount_b' => $target['b'],
                    'source_a' => $a, 'source_b' => $b, 'note' => mb_substr(implode("\n", $notes), 0, 3000),
                ];
            }
            $count = count($inserts);
            if (! $count) {
                throw ValidationException::withMessages(['paper' => 'Semua masa atau pos sudah terisi. Tidak ada yang diubah.']);
            }
            foreach (array_chunk($inserts, 200) as $rows) {
                $paper->comparisons()->insert($rows);
            }
            $paper->prepared_by ??= $user->id;
            $paper->lock_version++;
            $paper->save();
            $project->logActivity('working_paper_updated', $paper->index_code." · Hasil rekonsiliasi ditambahkan ke $count baris.");

            return $count;
        });
    }
}

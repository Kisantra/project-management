<?php

declare(strict_types=1);

namespace App\Services\AI;

use App\Models\CaseIssue;
use App\Services\Projects\EqualizationPaper;
use App\Services\Projects\ReconciliationPaper;
use App\Services\Projects\TransactionMatcher;
use App\Support\TaxPeriod;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** T-1 and X-1 use the same rules for comparing staff-confirmed evidence to a DJP amount. */
final class IssueSources
{
    public static function reconciliations(array $sheets): array
    {
        $choices = [];
        foreach ($sheets as $sheet => $data) {
            $annual = $sheet === 'K';
            $causes = $annual ? ReconciliationPaper::CAUSES : EqualizationPaper::CAUSES;
            foreach ($data['rows'] ?? [] as $item) {
                if (! isset($item['amount_a']) && ! isset($item['amount_b'])) {
                    continue;
                }
                $code = $annual ? 'K-1/'.$item['id'] : 'E-1/'.$item['month'];
                $details = [];
                foreach ($item['breakdowns'] ?? [] as $part) {
                    $details[] = trim(($causes[$part['cause']] ?? 'Perlu ditelusuri').' '.CaseIssue::rupiah($part['amount']).' '.($part['note'] ?? ''));
                }
                $choices[$code] = [
                    'Cakupan' => $annual ? $item['label'] : TaxPeriod::NAMES[$item['month']],
                    'Dasar perbandingan' => $annual ? 'Laporan keuangan − SPT Tahunan' : $data['header']['label_a'].' − '.$data['header']['label_b'],
                    'Nilai A' => CaseIssue::rupiah($item['amount_a']), 'Nilai B' => CaseIssue::rupiah($item['amount_b']),
                    'Selisih' => CaseIssue::rupiah($item['difference']),
                    'Rincian staf' => implode("\n", $details),
                    'Catatan' => preg_replace('/^(LK|SPT) · .+$/mu', '', (string) $item['note']),
                ];
            }
        }

        return $choices;
    }

    /** Only staff-assigned portions of B reduce the open amount. E/K can cover the very same transactions. */
    public static function packet(array $sources, array $selected, array $amounts, int $year): array
    {
        if (count($selected) > 24 || ! array_is_list($selected) || count(array_filter($selected, 'is_string')) !== count($selected)
            || count(array_unique($selected)) !== count($selected) || array_diff($selected, array_keys($sources['choices']))) {
            throw ValidationException::withMessages(['selection' => 'Pilih maksimal 24 sumber berbeda yang tersedia untuk poin ini.']);
        }
        $row = $sources['row'];
        $data = $sources['base'] + array_intersect_key($sources['choices'], array_flip($selected));
        $tokens = ['[[TAHUN]]' => (string) $year];
        foreach (['DJP' => $row['disputed_amount'], 'DIAKUI' => $row['accepted_amount']] as $label => $value) {
            if ($value !== null) {
                $tokens['[['.$label.']]'] = CaseIssue::rupiah($value);
            }
        }
        $total = null;
        foreach ($amounts as $code => $raw) {
            if ($raw === null || $raw === '') {
                continue;
            }
            if (! is_string($raw) || ! is_string($code) || ! str_starts_with($code, 'B-') || ! isset($data[$code]) || ! $sources['canCount']) {
                throw ValidationException::withMessages(['selection' => 'Gunakan nominal hanya pada bukti terpilih dengan jenis nilai dan angka DJP yang jelas.']);
            }
            try {
                $amount = TransactionMatcher::money($raw);
                if (! $amount->isPositive()) {
                    throw new InvalidArgumentException;
                }
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['selection' => "Periksa nominal $code. Masukkan nilai positif atau kosongkan."]);
            }
            $total = ($total ?? BigDecimal::zero())->plus($amount);
            $tokens['[['.$code.']]'] = CaseIssue::rupiah((string) $amount);
            $data[$code]['Bagian yang dikonfirmasi staf'] = '[['.$code.']]';
        }
        if ($total !== null) {
            $balance = BigDecimal::of($row['disputed_amount'])->minus($total);
            if ($balance->isNegative()) {
                throw ValidationException::withMessages(['selection' => 'Jumlah bukti melebihi nilai DJP. Periksa nominal dan transaksi yang terhitung dua kali.']);
            }
            $tokens['[[BUKTI]]'] = CaseIssue::rupiah((string) $total);
            $tokens['[[SISA]]'] = CaseIssue::rupiah((string) $balance);
        }
        $input = ['sumber' => array_map(fn ($values) => array_filter($values, fn ($v) => filled($v)), $data), 'angka' => $tokens];
        $payload = json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($payload) > 48000) {
            throw ValidationException::withMessages(['selection' => 'Teks sumber terlalu panjang. Kurangi jumlah pilihan atau ringkas keterangan.']);
        }
        $hash = hash('sha256', $sources['fingerprint'].$payload);

        return compact('input', 'hash');
    }
}

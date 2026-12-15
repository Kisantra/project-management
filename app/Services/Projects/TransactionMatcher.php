<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Support\TaxPeriod;
use Brick\Math\BigDecimal;
use InvalidArgumentException;

final class TransactionMatcher
{
    public const LABELS = [
        'invalid' => 'Data tidak valid', 'duplicate' => 'Indikasi duplikat',
        'party' => 'Beda pihak', 'period' => 'Beda masa', 'amount' => 'Beda nominal',
        'date' => 'Beda tanggal', 'only_a' => 'Hanya di A', 'only_b' => 'Hanya di B',
        'candidate' => 'Tanpa nomor', 'match' => 'Cocok', 'excluded' => 'Dikecualikan',
    ];

    public const MAX = '9999999999999999.99';

    public static function labelKey(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    private static function key(string $value): string
    {
        return preg_replace('/[\s.\/-]+/u', '', mb_strtoupper(trim($value)));
    }

    public static function money(string $raw, bool $numeric = false): BigDecimal
    {
        $value = preg_replace('/^(?:Rp\.?|IDR)\s*/i', '', trim($raw));
        if (preg_match('/^\(([^()]+)\)$/D', $value, $match)) {
            $value = '-'.$match[1];
        }
        if (! $numeric && preg_match('/^[+-]?(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$/D', $value)) {
            $value = str_replace(['.', ','], ['', '.'], $value);
        } elseif (! $numeric && preg_match('/^[+-]?\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?$/D', $value)) {
            $value = str_replace(',', '', $value);
        }
        if (! preg_match('/^[+-]?\d{1,16}(?:\.\d{1,2})?$/D', $value)) {
            throw new InvalidArgumentException('Nominal kosong atau tidak valid. Periksa tanda dan pemisah desimal.');
        }

        return BigDecimal::of($value)->toScale(2);
    }

    /** Month-only reporting dates do not establish a specific transaction day. */
    public static function period(string $raw, int $year): array
    {
        $value = trim(preg_replace('/[ T]\d{2}:\d{2}:\d{2}$/', '', trim($raw)));
        $y = $year;
        $d = null;
        if (preg_match('/^(\d{4})[-\/](\d{1,2})(?:[-\/](\d{1,2}))?$/D', $value, $parts)) {
            $y = (int) $parts[1];
            $m = (int) $parts[2];
            $d = isset($parts[3]) ? (int) $parts[3] : null;
        } elseif (preg_match('/^(?:(\d{1,2})[.\/ -])?([a-zA-Z]+|\d{1,2})[.\/ -](\d{4})$/D', $value, $parts)) {
            $y = (int) $parts[3];
            $m = self::month($parts[2]);
            $d = $parts[1] === '' ? null : (int) $parts[1];
        } else {
            $m = self::month($value);
        }
        if (! checkdate($m, $d ?? 1, $y)) {
            throw new InvalidArgumentException('Tanggal atau masa tidak valid. Gunakan DD/MM/YYYY, YYYY-MM-DD atau bulan.');
        }
        if ($y !== $year) {
            throw new InvalidArgumentException("Tahun $y di luar tahun pajak $year.");
        }

        return [$m, $d ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null];
    }

    private static function month(string $value): int
    {
        return TaxPeriod::index($value)
            ?: (int) array_search(strtolower($value), array_map('strtolower', TaxPeriod::SHORT), true)
            ?: (int) array_search(strtolower($value), array_map(fn ($name) => strtolower(substr($name, 0, 3)), TaxPeriod::MONTHS), true);
    }

    private static function candidateKey(array $item): string
    {
        return 'candidate:'.json_encode([self::key($item['party']), $item['day'], $item['amount']], JSON_THROW_ON_ERROR);
    }

    private static function record(array $row, array $map, string $side, string $id, bool $annual, int $year): array
    {
        $cell = static fn (string $field): string => $row['cells'][$map[$field] ?? ''] ?? '';
        $item = [
            'id' => $id, 'side' => $side, 'ref' => $cell($annual ? 'label' : 'ref'), 'party' => $cell('party'),
            'date' => $cell('date'), 'month' => null, 'day' => null, 'amount' => null, 'error' => null,
        ];
        try {
            if (mb_strlen($item['ref']) > 255 || mb_strlen($item['party']) > 255) {
                throw new InvalidArgumentException('Nama pos, nomor atau nama pihak terlalu panjang.');
            }
            if (! $annual) {
                [$item['month'], $item['day']] = self::period($item['date'], $year);
            }
            $plus = $cell('amount');
            $minus = $cell('subtract');
            $numeric = $row['numeric'];
            $amount = $plus === '' && $minus !== '' ? BigDecimal::zero() : self::money($plus, in_array($map['amount'], $numeric, true));
            if ($minus !== '') {
                $amount = $amount->minus(self::money($minus, in_array($map['subtract'], $numeric, true)));
            }
            if ($amount->abs()->isGreaterThan(self::MAX)) {
                throw new InvalidArgumentException('Nilai melebihi kapasitas kolom rupiah.');
            }
            $item['amount'] = (string) $amount->toScale(2);
            $key = $annual ? self::labelKey($item['ref']) : self::key($item['ref']);
            if ($key !== '') {
                $item['key'] = 'ref:'.$key;
            } elseif (! $annual && $item['day'] && self::key($item['party']) !== '') {
                $item['key'] = self::candidateKey($item);
            } else {
                throw new InvalidArgumentException($annual ? 'Nama pos kosong.' : 'Tanpa nomor diperlukan tanggal lengkap dan nama pihak.');
            }
        } catch (InvalidArgumentException $error) {
            $item['key'] = 'invalid:'.$id;
            $item['error'] = $error->getMessage();
        }

        return $item;
    }

    private static function flags(array $group): array
    {
        $left = $group['a'];
        $right = $group['b'];
        $first = $left[0] ?? $right[0];
        if ($first['error']) {
            return ['invalid'];
        }
        if (count($left) > 1 || count($right) > 1) {
            return ['duplicate'];
        }
        if (! $left || ! $right) {
            return [$left ? 'only_a' : 'only_b'];
        }
        [$a, $b] = [$left[0], $right[0]];
        $flags = [];
        if ($a['party'] !== '' && $b['party'] !== '' && self::key($a['party']) !== self::key($b['party'])) {
            $flags[] = 'party';
        }
        if ($a['month'] !== $b['month']) {
            $flags[] = 'period';
        } elseif ($a['day'] && $b['day'] && $a['day'] !== $b['day']) {
            $flags[] = 'date';
        }
        if ($a['amount'] !== $b['amount']) {
            $flags[] = 'amount';
        }
        if (str_starts_with($a['key'], 'candidate:') || str_starts_with($b['key'], 'candidate:')) {
            $flags[] = 'candidate';
        }

        return $flags ?: ['match'];
    }

    /** Pair an unnumbered line only when the other side has exactly one possible unmatched reference. */
    private static function attachCandidates(array &$groups): void
    {
        $options = [];
        foreach ($groups as $key => $group) {
            if (! str_starts_with($key, 'ref:') || count($group['a']) + count($group['b']) !== 1) {
                continue;
            }
            $line = $group['a'][0] ?? $group['b'][0];
            if (! $line['day'] || $line['party'] === '') {
                continue;
            }
            $candidate = self::candidateKey($line);
            if (isset($groups[$candidate])) {
                $options[$candidate][$line['side']][] = $key;
            }
        }
        foreach ($options as $key => $sides) {
            if (count($groups[$key]['a']) + count($groups[$key]['b']) !== 1) {
                continue;
            }
            $missing = $groups[$key]['a'] ? 'b' : 'a';
            if (count($sides[$missing] ?? []) === 1) {
                $source = $sides[$missing][0];
                $groups[$key][$missing] = $groups[$source][$missing];
                unset($groups[$source]);
            }
        }
    }

    public static function compare(array $tables, array $maps, bool $annual, int $year, array $excluded = []): array
    {
        $groups = $totals = $targets = $issues = [];
        $skip = array_fill_keys($excluded, true);
        $lineCount = 0;
        foreach (ReconciliationInput::validate($tables, $maps, $annual) as $i => $map) {
            $side = $tables[$i]['side'];
            foreach ($tables[$i]['rows'] as $number => $row) {
                if ($number <= $map['header']) {
                    continue;
                }
                $lineCount++;
                $id = "$i-$number";
                $record = self::record($row, $map, $side, $id, $annual, $year);
                $key = isset($skip[$id]) ? 'skip:'.$id : $record['key'];
                $groups[$key] ??= ['a' => [], 'b' => []];
                $groups[$key][$side][] = $record;
            }
        }
        if (! $annual) {
            self::attachCandidates($groups);
        }
        $counts = array_fill_keys(array_keys(self::LABELS), 0);
        $results = [];
        foreach ($groups as $key => $group) {
            $flags = str_starts_with($key, 'skip:') ? ['excluded'] : self::flags($group);
            $status = $flags[0];
            foreach ($flags as $flag) {
                $counts[$flag]++;
            }
            $head = $group['a'][0] ?? $group['b'][0];
            $title = $head['ref'] !== '' ? $head['ref'] : (($group['b'][0]['ref'] ?? '') ?: ($head['party'] ?: 'Tanpa identitas'));
            $sums = ['a' => null, 'b' => null];
            foreach (['a', 'b'] as $side) {
                foreach ($group[$side] as $record) {
                    if ($record['amount'] === null) {
                        continue;
                    }
                    $amount = $record['amount'];
                    $sums[$side] = (string) BigDecimal::of($sums[$side] ?? '0.00')->plus($amount);
                    if (in_array($status, ['excluded', 'invalid'], true)) {
                        continue;
                    }
                    $totals[$side] = (string) BigDecimal::of($totals[$side] ?? '0.00')->plus($amount);
                    $target = $annual ? $key : $record['month'];
                    $targets[$target] ??= [
                        'label' => $annual ? $title : TaxPeriod::NAMES[$target],
                        'month' => $record['month'], 'a' => null, 'b' => null, 'refs' => [], 'exceptions' => [],
                    ];
                    $entry = &$targets[$target];
                    $entry[$side] = (string) BigDecimal::of($entry[$side] ?? '0.00')->plus($amount);
                    $entry['refs'][$side][] = $record['id'];
                    if ($status !== 'match') {
                        $entry['exceptions'][$key] = mb_substr($title, 0, 80).' · '.implode(', ', array_map(fn ($f) => self::LABELS[$f], $flags));
                    }
                    unset($entry);
                }
            }
            $results[] = [
                'label' => $title, 'flags' => $flags, 'status' => $status, 'sums' => $sums, 'lines' => $group,
                'difference' => self::difference($sums),
            ];
        }
        if (! $annual) {
            ksort($targets);
        }
        foreach ($targets as &$entry) {
            $entry['difference'] = self::difference($entry);
            if (BigDecimal::of($entry['a'] ?? '0')->abs()->isGreaterThan(self::MAX)
                || BigDecimal::of($entry['b'] ?? '0')->abs()->isGreaterThan(self::MAX)) {
                $issues[] = 'Nilai '.$entry['label'].' melebihi kapasitas kolom rupiah.';
            }
        }
        unset($entry);
        if (! isset($totals['a'], $totals['b'])) {
            $issues[] = 'Kedua sumber harus memiliki data valid.';
        }
        if ($counts['invalid'] || $counts['duplicate']) {
            $issues[] = 'Perbaiki pemetaan atau kecualikan baris tidak valid dan duplikat sebelum menyimpan.';
        }
        $totals += ['a' => null, 'b' => null];
        $totals['difference'] = self::difference($totals);

        return compact('counts', 'totals', 'results', 'targets', 'lineCount', 'issues');
    }

    public static function difference(array $values): ?string
    {
        return isset($values['a'], $values['b']) ? (string) BigDecimal::of($values['a'])->minus($values['b']) : null;
    }
}

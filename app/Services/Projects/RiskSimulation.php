<?php

declare(strict_types=1);

namespace App\Services\Projects;

use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class RiskSimulation
{
    public const SCENARIOS = [
        'best' => ['Optimistis', 'Seluruh penjelasan diterima'],
        'partial' => ['Moderat', 'Sebagian koreksi dipertahankan'],
        'full' => ['Pesimistis', 'Seluruh koreksi dipertahankan'],
    ];

    /** Resolve amounts on the server, keeping an unknown value distinct from an explicit zero. */
    public static function compare(array $source, array $scenarios): array
    {
        $rows = [];
        foreach (self::SCENARIOS as $key => [$label]) {
            $row = $scenarios[$key] ?? [];
            $ref = $row['source'] ?? '';
            if (! is_array($row) || ! is_string($ref) || ($ref !== '' && ! isset($source['penalties'][$ref]))) {
                throw ValidationException::withMessages(['simulation' => "Pilih ulang sumber S-1 untuk skenario $label."]);
            }
            $preset = $source['penalties'][$ref] ?? null;
            $values = ['origin' => $preset ? 'S-1 · '.$preset['name'] : 'Isian tim'];
            foreach (['principal' => 'pokok', 'penalty' => 'sanksi'] as $field => $name) {
                $raw = $preset ? $preset[$field] : ($row[$field] ?? null);
                $amount = null;
                if ($raw !== null && $raw !== '') {
                    try {
                        if (! is_string($raw) || strlen($raw) > 40) {
                            throw new InvalidArgumentException;
                        }
                        $amount = TransactionMatcher::money($raw, $preset !== null);
                        if ($amount->isNegative()) {
                            throw new InvalidArgumentException;
                        }
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages(['simulation' => "Periksa $name skenario $label. Gunakan angka positif atau nol dengan maksimal dua desimal."]);
                    }
                }
                $values['potential_'.$field] = $amount === null ? null : (string) $amount;
            }
            $rows[$key] = $values + ['exposure' => RiskPaper::exposure($values)];
        }

        return $rows;
    }

    public static function verified(array $source, array $scenarios, string $selected): array
    {
        $rows = self::compare($source, $scenarios);
        $last = null;
        foreach ($rows as $key => $row) {
            if ($row['exposure'] === null) {
                if ($selected === $key || isset($row['potential_principal']) || isset($row['potential_penalty'])) {
                    throw ValidationException::withMessages(['simulation' => 'Lengkapi pokok dan sanksi skenario '.self::SCENARIOS[$key][0].'. Isi nol hanya jika sudah dipastikan.']);
                }
                unset($rows[$key]);

                continue;
            }
            $value = BigDecimal::of($row['exposure']);
            if ($last && $value->isLessThan($last)) {
                throw ValidationException::withMessages(['simulation' => 'Periksa urutan eksposur dari optimistis ke pesimistis.']);
            }
            $last = $value;
        }
        if ($selected !== '' && ! isset($rows[$selected])) {
            throw ValidationException::withMessages(['simulation' => 'Pilih skenario yang tersedia.']);
        }

        return $rows;
    }
}

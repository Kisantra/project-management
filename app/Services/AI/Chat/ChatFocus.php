<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\TaxConversation;
use App\Models\WorkingPaper;

/** Narrow an already authorized project. Never use a question to expand the access scope. */
final class ChatFocus
{
    private const TOPICS = [
        'A' => 'sp2dk|pertanyaan djp|poin kasus|penjelasan kasus',
        'B' => 'bukti|lampiran',
        'C' => 'coretax|bupot',
        'D' => 'permintaan data|dokumen|unggahan',
        'E' => 'ekualisasi|masa ppn',
        'K' => 'rekonsiliasi|spt tahunan',
        'L' => 'laporan keuangan|neraca',
        'P' => 'persediaan|arus barang',
        'R' => 'ringkasan kasus|ringkasan eksekutif',
        'S' => 'simulasi sanksi|bunga sanksi',
        'T' => 'tanggapan|argumentasi|sikap kantor',
        'U' => 'arus kas|mutasi bank',
        'X' => 'risiko|resiko|eksposur|exposure|peluang bertahan',
    ];

    public static function rewrite(string $question, ?TaxConversation $chat): bool
    {
        if (! $chat) {
            return false;
        }
        $q = trim($question, " \n\r\t.!?");
        $edit = '(?:ringkas(?:kan)?|persingkat|terjemahkan|tulis ulang|sederhanakan|perpendek|ubah)';
        $previous = '(?:jawaban|respons|balasan|penjelasan|teks)(?:nya| sebelumnya| tadi| terakhir| itu)?';
        $style = '(?:(?:jadi|menjadi|dengan|pakai|dalam) )?(?:lebih singkat|lebih sederhana|bahasa sederhana|bahasa inggris|poin-poin|tabel)';

        return (bool) preg_match("/^(?:(?:tolong|coba) )?(?:$edit $previous(?: $style)?|(?:buat|jelaskan|tulis)(?: $previous)? $style)$/iu", $q);
    }

    public static function projectCount(string $question): bool
    {
        return (bool) preg_match('/^(?:ada )?(?:berapa(?: banyak| jumlah)?|jumlah|total) (?:proyek|project)(?: saya)?(?: per status| sekarang| saat ini)?[.!? ]*$/iu', trim($question));
    }

    public static function departmentActivity(string $question): bool
    {
        return (bool) preg_match('/\b(?:departemen|department|divisi)\b/iu', $question)
            && preg_match('/\b(?:aktif|aktivitas|keaktifan|sibuk|tersibuk|beban kerja|terbanyak|teraktif)\b/iu', $question);
    }

    /** Empty means use the full project. A nonempty list is limited to those sheets. */
    public static function sheets(string $question, ?TaxConversation $chat): array
    {
        if (blank($question)) {
            return [];
        }
        $q = mb_strtolower($question);
        $codes = [];
        foreach (array_keys(WorkingPaper::SHEETS) as $key) {
            $pattern = $key === 'B' ? '(?:(?:lembar|bukti|indeks)\s+b|b[-–]\d+)' : $key.'\s*[-–]?\s*1';
            if (preg_match('/\b'.$pattern.'\b/iu', $q)) {
                $codes[] = $key;
            }
        }
        if (preg_match('/\b(?:semua|seluruh) (?:lembar|kertas kerja|sumber)|lintas lembar/iu', $q)) {
            return [];
        }
        $overview = preg_match('/\b(?:tenggat|deadline|status proyek|jatuh tempo proyek|progres|progress|kemajuan)\b/u', $q);
        if ($overview) {
            $codes[] = 'overview';
        }
        if (array_diff($codes, ['overview'])) {
            return $codes;
        }
        foreach (self::TOPICS as $code => $pattern) {
            if (preg_match('/\b(?:'.$pattern.')\b/u', $q)) {
                $codes[] = $code;
            }
        }
        if (in_array('B', $codes, true) || in_array('T', $codes, true)) {
            $codes = array_unique([...$codes, 'A', 'B', 'T']);
        }
        if ($codes) {
            return $codes;
        }
        if ($chat && preg_match('/\b(?:itu|tersebut|tadi|yang sama|lanjutkan|selanjutnya|poin \d+|rinciannya|alasannya)\b/u', $q)) {
            $last = $chat->turns()->latest('id')->first(['sources']);
            foreach ($last?->sources ?? [] as $source) {
                if (preg_match('/[?&]lembar=([A-Z])(?:#|$)/', $source['url'], $m)) {
                    $codes[] = $m[1];
                }
            }
        }

        return array_unique($codes);
    }
}

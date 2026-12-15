<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\User;
use App\Models\WorkingPaper;
use App\Models\Workspace;
use App\Support\Access\PathPermission;

final class ApplicationGuide
{
    /** Only skip the planner for standalone navigation requests. Mixed questions still need it. */
    public static function isNavigation(string $question): bool
    {
        $question = trim(mb_strtolower(preg_replace('/\s+/u', ' ', $question)), " \n\r\t.!?");
        $intro = '(?:(?:tolong|mau|saya mau|aku mau|gimana|bagaimana|di mana|dimana|cara(?:nya)?|menu|untuk) )*';
        $action = '(?:input|menginput|masuk(?:kan|in)|memasukkan|tambah(?:kan)?|buat|unggah|upload|impor|import|buka|lihat)';
        $feature = '(?:faktur(?: pajak| ppn| masukan| masuk| keluaran)?|invoice|sp2dk|surat sp2dk|laporan pajak|bupot|bukti potong|kertas kerja)';
        $location = '(?: (?:di|ke|dalam) (?:aplikasi ini|aplikasi|kisantra|sini|mana|menu mana))?';

        return (bool) preg_match("/^{$intro}{$action} {$feature}{$location}(?: ya)?$/u", $question);
    }

    public static function instructions(User $user): string
    {
        $menus = array_filter(Workspace::MENUS, static fn (string $path): bool => PathPermission::allows($user, $path), ARRAY_FILTER_USE_KEY);
        $guide = file_get_contents(resource_path('ai/working-papers/application_guide.md'));
        $guide .= "\nMenu yang lolos pemeriksaan akses halaman daftar saat ini: ".implode(', ', $menus).'.';
        if (isset($menus['tax-reports'])) {
            $guide .= "\n".file_get_contents(resource_path('ai/working-papers/tax_reports_guide.md'));
        } else {
            $guide .= "\nInput faktur PPN tersedia di Laporan Pajak, tetapi menu ini tidak tersedia untuk akun atau workspace saat ini. Sarankan periksa workspace dan izin ke admin. Jangan arahkan ke tombol yang tidak dapat diakses.";
        }
        if (isset($menus['projects'])) {
            $guide .= "\nProjects → pilih proyek → Kertas Kerja. Gunakan Tambah lembar bila perlu. Dengan hak tulis dan klien terkait, pilih Impor SP2DK → pilih PDF → Analisis dengan OpenAI (seluruh PDF dikirim ke OpenAI) → tinjau dan konfirmasi → Simpan ke kertas kerja. Tanya Kisantra AI membuka panel chat proyek.";
            foreach (WorkingPaper::SHEETS as $sheet) {
                $guide .= "\n- ".$sheet['index'].' · '.$sheet['label'];
            }
        }

        return $guide;
    }
}

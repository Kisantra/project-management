<?php

declare(strict_types=1);

namespace App\Services\Projects;

use App\Services\AI\DataRequestAssistant;
use App\Services\AI\DataRequestContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DataRequestPlan
{
    private static function key(string $name, int $year): string
    {
        $name = preg_replace('/\.(pdf|xlsx?|csv|docx?|png|jpe?g)$/i', '', trim($name));
        $name = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($name))));
        $name = preg_replace('/\b(?:tahun pajak |tahun |thn |fy )?'.$year.'\b/', ' ', $name);
        $name = preg_replace('/\b(?:berita acara serah terima|bukti serah terima|bast)(?: barang)?\b/', 'bast', $name);
        $name = preg_replace('/\b(?:general ledger|gl)\b/', 'buku besar', $name);

        return trim(preg_replace('/\s+/', ' ', $name));
    }

    private static function matches(string $name, array $snapshot): array
    {
        $key = self::key($name, $snapshot['year']);
        $matches = [];
        foreach ($snapshot['rows'] as $code => $row) {
            if (self::key($row['name'], $snapshot['year']) === $key) {
                $matches[] = $code;
            }
        }
        foreach ($snapshot['files'] as $code => $filename) {
            if (self::key($filename, $snapshot['year']) === $key) {
                $matches[] = $code;
            }
        }

        return $matches;
    }

    /** The model may suggest an existing row, but the application decides what can be added. */
    public static function classify(array $snapshot, array $suggestions): array
    {
        $result = $seen = [];
        foreach ($suggestions as $i => $suggestion) {
            $matches = self::matches($suggestion['name'], $snapshot);
            if ($suggestion['existing'] !== null) {
                $matches[] = $suggestion['existing'];
            }
            $matches = array_values(array_unique($matches));
            $code = $matches[0] ?? null;
            $row = $snapshot['rows'][$code] ?? null;
            $name = $row['name'] ?? $suggestion['name'];
            $key = self::key($name, $snapshot['year']);
            $mode = 'new';
            $label = 'Permintaan baru';
            if (count($matches) > 1) {
                $mode = 'skip';
                $label = 'Beberapa dokumen serupa. Periksa di D-1 dan B.';
            } elseif ($row) {
                $mode = in_array($row['receipt'], ['partial', 'pending', 'expired', 'rejected'], true) ? 'remind' : 'skip';
                $label = ($mode === 'remind' ? 'Pengingat · ' : 'Dilewati · ').(DataRequestContext::STATUS[$row['receipt']] ?? 'Periksa status');
            } elseif ($code !== null) {
                $mode = 'skip';
                $label = 'Nama serupa dengan bukti '.$code;
            }
            if ($key === '' || isset($seen[$key])) {
                $mode = 'skip';
                $label = 'Nama kosong atau usulan berulang';
            }
            $seen[$key] = true;
            $result[$i] = ['mode' => $mode, 'label' => $label, 'name' => $name, 'existing' => $code] + $suggestion;
        }

        return $result;
    }

    public static function select(array $snapshot, array $items, array $selected, array $edits): array
    {
        $invalid = static fn (string $message) => ValidationException::withMessages(['selection' => $message]);
        if (! $selected || ! array_is_list($selected) || count($selected) > count($items)) {
            throw $invalid('Pilih minimal satu usulan.');
        }
        $chosen = $used = [];
        foreach ($selected as $i) {
            if ((! is_int($i) && ! is_string($i)) || ! isset($items[$i]) || isset($chosen[$i]) || $items[$i]['mode'] === 'skip') {
                throw $invalid('Pilih usulan yang tersedia dan belum diterima.');
            }
            $item = $items[$i];
            $edit = $edits[$i] ?? [];
            if (! is_array($edit)) {
                throw $invalid('Periksa kembali isian dokumen.');
            }
            if ($item['mode'] === 'remind') {
                $edit['name'] = $item['name'];
            }
            $validator = Validator::make($edit, [
                'name' => 'required|string|max:255', 'period' => 'required|string|max:120',
                'description' => 'required|string|max:1200', 'required' => 'required|boolean',
                'priority' => 'required|in:'.implode(',', array_keys(DataRequestAssistant::PRIORITIES)),
            ]);
            if ($validator->fails()) {
                throw $invalid('Lengkapi nama, periode, prioritas dan keterangan usulan '.($i + 1).'.');
            }
            $values = $validator->validated();
            foreach (['name', 'period', 'description'] as $field) {
                $values[$field] = trim(preg_replace('/\s+/u', ' ', $values[$field]));
                if (preg_match('/\b(?:kata sandi|password|passphrase|kode otp|token akses|kredensial|api key)\b/iu', $values[$field])) {
                    throw $invalid('Hapus permintaan informasi akses akun pada usulan '.($i + 1).'.');
                }
                if (blank($values[$field]) || preg_match('/[<>]|\[(?:klien|disamarkan)\]|\b(?:https?:\/\/|www\.|[ABETKXR]-\d+\b|catatan internal\b)/iu', $values[$field])) {
                    throw $invalid('Periksa teks untuk klien pada usulan '.($i + 1).'. Hapus tautan, penanda tersamar atau kode internal.');
                }
            }
            if ($item['mode'] === 'new' && self::matches($values['name'], $snapshot)) {
                throw $invalid('Nama dokumen sudah ada di D-1 atau B. Periksa kembali pilihan.');
            }
            $key = self::key($values['name'], $snapshot['year']);
            if ($key === '' || isset($used[$key])) {
                throw $invalid('Periksa kembali nama dokumen yang kosong atau berulang.');
            }
            $used[$key] = true;
            $chosen[$i] = $values + $item;
        }

        return $chosen;
    }

    /** Both drafts use the reviewed client wording, never the analyst's reason or point references. */
    public static function messages(array $items, int $year): array
    {
        $new = $reminders = [];
        foreach ($items as $item) {
            $line = $item['name'].' ('.$item['period'].')';
            if ($item['mode'] === 'new') {
                $new[$line] = $item['description'];
            } else {
                $reminders[$line] = $item['description'];
            }
        }
        $subject = ($new ? 'Permintaan' : 'Tindak lanjut permintaan').' dokumen tahun pajak '.$year;
        $wa = ["Halo Bapak/Ibu,\n\nMohon bantuan untuk melengkapi dokumen tahun pajak $year."];
        $email = ["Yth. Bapak/Ibu,\n\nUntuk menindaklanjuti pembahasan tahun pajak $year, mohon bantuan Bapak/Ibu menyiapkan dokumen berikut."];
        foreach (['Dokumen baru' => $new, 'Tindak lanjut permintaan sebelumnya' => $reminders] as $label => $rows) {
            if (! $rows) {
                continue;
            }
            $wa[] = $label."\n• ".implode("\n• ", array_keys($rows));
            $list = [];
            foreach ($rows as $name => $detail) {
                $list[] = (count($list) + 1).'. '.$name."\n".$detail;
            }
            $email[] = $label."\n".implode("\n\n", $list);
        }
        $close = 'Bila dokumen sudah disampaikan, mohon informasikan tanggal pengirimannya agar kami bisa mencocokkan kembali. Terima kasih.';
        $wa[] = $close;
        $email[] = $close."\n\nSalam,\nTim Konsultan";

        return ['whatsapp' => implode("\n\n",$wa), 'subject' => $subject, 'email' => implode("\n\n",$email)];
    }
}

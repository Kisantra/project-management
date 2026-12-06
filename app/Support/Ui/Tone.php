<?php

namespace App\Support\Ui;

use App\Models\ProjectStatus;

/** Shared badge tones. Project statuses also distinguish completion and pending action. */
final class Tone
{
    public const BLUE = 'blue';
    public const NEUTRAL = 'neutral';
    public const RED = 'red';
    public const OUTLINE = 'outline';

    public const GREEN = 'green';
    public const AMBER = 'amber';

    public const ALL = [self::BLUE, self::NEUTRAL, self::RED, self::OUTLINE, self::GREEN, self::AMBER];

    /** Choices shown where admins pick a tone (project statuses). */
    public const LABELS = [
        self::BLUE => ['label' => 'Biru', 'hint' => 'Sedang dikerjakan'],
        self::GREEN => ['label' => 'Hijau', 'hint' => 'Selesai'],
        self::AMBER => ['label' => 'Kuning amber', 'hint' => 'Perlu ditinjau atau menunggu'],
        self::OUTLINE => ['label' => 'Garis biru', 'hint' => 'Menunggu pihak lain'],
        self::NEUTRAL => ['label' => 'Netral', 'hint' => 'Belum dimulai'],
        self::RED => ['label' => 'Merah', 'hint' => 'Dibatalkan atau bermasalah'],
    ];

    /**
     * Hex values for markup that needs a literal colour (SVG attributes,
     * inline custom properties): text/icon colour and fill, light theme.
     * Matches the primary, gray and danger ramps in AdminPanelProvider::palette().
     */
    private const SWATCHES = [
        self::GREEN => ['color' => '#166534', 'bg' => '#eaf7ee'],
        self::AMBER => ['color' => '#854d0e', 'bg' => '#fff5dc'],
        self::BLUE => ['color' => '#10657f', 'bg' => '#dff4fe'],
        self::OUTLINE => ['color' => '#10657f', 'bg' => 'transparent'],
        self::NEUTRAL => ['color' => '#485156', 'bg' => '#ebf2f4'],
        self::RED => ['color' => '#af3628', 'bg' => '#fff4f2'],
    ];

    public static function normalize(?string $tone): string
    {
        return in_array($tone, self::ALL, true) ? $tone : self::NEUTRAL;
    }

    /** @return array{color: string, bg: string} */
    public static function swatch(?string $tone): array
    {
        return self::SWATCHES[self::normalize($tone)];
    }

    /**
     * Project statuses carry a tone picked in the status manager. Rows saved
     * before that column existed fall back to category and shape.
     */
    public static function forProjectStatus(ProjectStatus|string|null $status, ?string $fallbackKey = null): string
    {
        if (is_string($status)) {
            $fallbackKey = $status;
            $status = ProjectStatus::where('key', $status)->first();
        }

        return in_array($status?->tone, self::ALL, true)
            ? $status->tone
            : self::defaultForProjectStatus($status?->category, $status?->shape, $status?->key ?? $fallbackKey);
    }

    public static function defaultForProjectStatus(?string $category, ?string $shape, ?string $key = null): string
    {
        // The unpaid state needs follow-up even though the project work is complete.
        if (in_array($key, ['completed_not_paid', 'completed (Not Payed Yet)'], true)) {
            return self::AMBER;
        }

        return match ($category) {
            ProjectStatus::CATEGORY_ACTIVE => $shape === 'clock' || in_array($key, ['review', 'on_hold'], true) ? self::AMBER : self::BLUE,
            ProjectStatus::CATEGORY_DONE => self::GREEN,
            ProjectStatus::CATEGORY_CLOSED => self::RED,
            ProjectStatus::CATEGORY_NOT_STARTED => self::NEUTRAL,
            default => self::forWorkflowKey($key),
        };
    }

    /** Project step states and legacy projects without a status definition. */
    public static function forWorkflowKey(?string $key): string
    {
        return match ($key) {
            'completed' => self::GREEN,
            'review', 'on_hold', 'waiting_for_documents', 'completed_not_paid', 'completed (Not Payed Yet)' => self::AMBER,
            'analysis', 'in_progress' => self::BLUE,
            'canceled', 'cancelled', 'blocked' => self::RED,
            default => self::NEUTRAL,
        };
    }

    /** @param iterable<ProjectStatus> $statuses */
    public static function projectStatusChart(iterable $statuses): array
    {
        $colors = [];
        foreach ($statuses as $status) {
            $colors[$status->key] = 'var(--kis-status-'.self::forProjectStatus($status).')';
        }

        return $colors;
    }

    /** Status Bayar on tax reports (status_final of the PPN summary). */
    public static function forPaymentStatus(?string $status): string
    {
        return match ($status) {
            'Kurang Bayar' => self::RED,
            'Lebih Bayar' => self::BLUE,
            default => self::NEUTRAL,
        };
    }

    /** report_status of a tax calculation summary. */
    public static function forReportStatus(?string $status): string
    {
        return match ($status) {
            'Sudah Lapor' => self::BLUE,
            'Belum Lapor' => self::RED,
            default => self::NEUTRAL,
        };
    }

    public static function forClientStatus(?string $status): string
    {
        return $status === 'Active' ? self::BLUE : self::NEUTRAL;
    }

    /** Bridge for native Filament badges (TextColumn::badge()->color(...)). */
    public static function filamentColor(string $tone): string|array
    {
        return match ($tone) {
            self::BLUE, self::OUTLINE => 'primary',
            self::GREEN => \Filament\Support\Colors\Color::Green,
            self::AMBER => 'warning',
            self::RED => 'danger',
            default => 'gray',
        };
    }
}

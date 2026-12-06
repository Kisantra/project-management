<?php

namespace Tests\Unit\Ui;

use App\Models\ProjectStatus;
use App\Support\Ui\Tone;
use Tests\TestCase;

class ToneTest extends TestCase
{
    public function test_payment_status_uses_three_voices(): void
    {
        $this->assertSame(Tone::RED, Tone::forPaymentStatus('Kurang Bayar'));
        $this->assertSame(Tone::BLUE, Tone::forPaymentStatus('Lebih Bayar'));
        $this->assertSame(Tone::NEUTRAL, Tone::forPaymentStatus('Nihil'));
        $this->assertSame(Tone::NEUTRAL, Tone::forPaymentStatus(null));
    }

    public function test_report_and_client_status(): void
    {
        $this->assertSame(Tone::BLUE, Tone::forReportStatus('Sudah Lapor'));
        $this->assertSame(Tone::RED, Tone::forReportStatus('Belum Lapor'));
        $this->assertSame(Tone::BLUE, Tone::forClientStatus('Active'));
        $this->assertSame(Tone::NEUTRAL, Tone::forClientStatus('Inactive'));
    }

    public function test_project_status_follows_category_and_shape_not_colour(): void
    {
        $status = fn (string $category, string $shape) => new ProjectStatus(['category' => $category, 'shape' => $shape, 'color' => '#ff00ff']);

        $this->assertSame(Tone::NEUTRAL, Tone::forProjectStatus($status(ProjectStatus::CATEGORY_NOT_STARTED, 'empty')));
        $this->assertSame(Tone::BLUE, Tone::forProjectStatus($status(ProjectStatus::CATEGORY_ACTIVE, 'half')));
        $this->assertSame(Tone::AMBER, Tone::forProjectStatus($status(ProjectStatus::CATEGORY_ACTIVE, 'clock')));
        $this->assertSame(Tone::GREEN, Tone::forProjectStatus($status(ProjectStatus::CATEGORY_DONE, 'check')));
        $this->assertSame(Tone::RED, Tone::forProjectStatus($status(ProjectStatus::CATEGORY_CLOSED, 'x')));
        $this->assertSame(Tone::NEUTRAL, Tone::forProjectStatus(null));
    }

    public function test_stored_project_status_tone_wins_over_category(): void
    {
        $status = new ProjectStatus(['category' => ProjectStatus::CATEGORY_CLOSED, 'shape' => 'x', 'tone' => Tone::RED]);

        $this->assertSame(Tone::RED, Tone::forProjectStatus($status));
        $this->assertSame(['color' => '#af3628', 'bg' => '#fff4f2'], Tone::swatch(Tone::RED));
        $this->assertSame('transparent', Tone::swatch(Tone::OUTLINE)['bg']);
        $this->assertSame(Tone::swatch(Tone::NEUTRAL), Tone::swatch('ungu'));
    }

    public function test_chart_uses_the_same_semantic_colors_as_project_badges(): void
    {
        $status = fn (string $key, string $category) => new ProjectStatus(['key' => $key, 'category' => $category, 'shape' => 'half']);
        $statuses = [
            $status('draft', ProjectStatus::CATEGORY_NOT_STARTED),
            $status('in_progress', ProjectStatus::CATEGORY_ACTIVE),
            $status('review', ProjectStatus::CATEGORY_ACTIVE),
            $status('completed', ProjectStatus::CATEGORY_DONE),
            $status('completed_not_paid', ProjectStatus::CATEGORY_DONE),
            $status('canceled', ProjectStatus::CATEGORY_CLOSED),
        ];

        $this->assertSame([
            'draft' => 'var(--kis-status-neutral)',
            'in_progress' => 'var(--kis-status-blue)',
            'review' => 'var(--kis-status-amber)',
            'completed' => 'var(--kis-status-green)',
            'completed_not_paid' => 'var(--kis-status-amber)',
            'canceled' => 'var(--kis-status-red)',
        ], Tone::projectStatusChart($statuses));

        $this->assertSame(['solo' => 'var(--kis-status-blue)'], Tone::projectStatusChart([$status('solo', ProjectStatus::CATEGORY_ACTIVE)]));
    }

    public function test_unknown_tone_falls_back_to_neutral_and_maps_to_filament_colours(): void
    {
        $this->assertSame(Tone::NEUTRAL, Tone::normalize('invalid'));
        $this->assertSame(\Filament\Support\Colors\Color::Green, Tone::filamentColor(Tone::GREEN));
        $this->assertSame('warning', Tone::filamentColor(Tone::AMBER));
        $this->assertSame('primary', Tone::filamentColor(Tone::OUTLINE));
        $this->assertSame('danger', Tone::filamentColor(Tone::RED));
        $this->assertSame('gray', Tone::filamentColor(Tone::NEUTRAL));
    }
}

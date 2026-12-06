<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Services\Projects\ExecutiveSummaryPaper;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;

trait ExecutiveSummaryPaperForms
{
    public function editSummary(): void
    {
        abort_unless($this->sheet === 'R', 403);
        $this->authorizeWrite($this->project);
        $this->dismiss();
        $paper = $this->paperQuery()->first();
        if ($paper) {
            abort_unless($paper->editable(), 403);
            $this->editor = 'r_notes';
            $this->version = $paper->lock_version;
            $this->paperEditor->fill(array_merge($paper->content ?? [], ['sources' => ExecutiveSummaryPaper::sourceIds($paper)]));
        } else {
            $this->editor = 'r_year';
            $year = $this->project->workingPapers()->where('index_code', 'A-1')->value('tax_year');
            $this->paperEditor->fill(['tax_year' => $year ?? now()->year]);
        }
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function summaryFields(): array
    {
        $fields = [
            Textarea::make('leadership_note')->label('Catatan pimpinan')->rows(3)->maxLength(15000)->rule('string')
                ->placeholder('Misalnya, tanggal serah terima pada poin 1 masih perlu dikonfirmasi ke klien.'),
            Textarea::make('decision')->label('Keputusan yang diambil')->rows(3)->maxLength(15000)->rule('string')
                ->placeholder('Misalnya, minta berita acara serah terima sebelum mengirim tanggapan atas poin 1.'),
        ];
        $paper = $this->paperQuery()->firstOrFail();
        $candidates = ExecutiveSummaryPaper::candidates($paper);
        foreach (ExecutiveSummaryPaper::SOURCES as $type => $definition) {
            $available = $candidates->get($type, collect());
            $previousId = $paper->content['sources'][$type] ?? null;
            $needsReplacement = $previousId && $available->isNotEmpty() && ! $available->contains('id', $previousId);
            if ($available->count() > 1 || $needsReplacement) {
                $fields[] = Select::make('sources.'.$type)->label('Sumber · '.$definition['label'])->native(false)->required()
                    ->options($available->mapWithKeys(fn ($source) => [$source->id => $source->index_code.' · '.$source->title]))
                    ->placeholder('Pilih lembar sumber');
            }
        }

        return $fields;
    }

    public function saveSummary(): void
    {
        abort_unless($this->sheet === 'R' && in_array($this->editor, ['r_notes', 'r_year'], true), 403);
        $values = $this->paperEditor->getState();
        if ($this->editor === 'r_year') {
            $this->createSheet((int) $values['tax_year']);

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($values) {
            $content = $paper->content ?? [];
            $paper->content = array_merge($content, [
                'sources' => ExecutiveSummaryPaper::sourceIds($paper, $values['sources'] ?? []),
                'leadership_note' => $values['leadership_note'] ?? null, 'decision' => $values['decision'] ?? null,
            ]);
        }, 'Ringkasan pimpinan disimpan.');
    }
}

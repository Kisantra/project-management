<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use App\Models\WorkingPaperIssueResponse;
use App\Services\Projects\ResponsePaper;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Get;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

trait ResponsePaperForms
{
    #[Locked]
    public ?int $responseId = null;

    public function editResponseOpening(): void
    {
        abort_unless($this->sheet === 'T', 403);
        $this->authorizeWrite($this->project);
        $paper = $this->paperQuery()->first();
        abort_if($paper && ! $paper->editable(), 403);
        $this->dismiss();
        $this->version = $paper?->lock_version ?? 0;
        $this->editor = $paper ? 't_opening' : 't_setup';
        $this->paperEditor->fill(['tax_year' => $paper?->tax_year ?? $this->project->workingPapers()->where('index_code', 'A-1')->value('tax_year') ?? now()->year,
            'opening' => $paper?->content['opening'] ?? null]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function pullResponsePoints(): void
    {
        abort_unless($this->sheet === 'T', 403);
        $this->mutate(fn (WorkingPaper $paper) => ResponsePaper::pull($paper) > 0, 'Daftar poin sudah sesuai dengan A-1.');
    }

    public function editResponse(int $id, bool $partial = false): void
    {
        abort_unless($this->sheet === 'T', 403);
        $paper = $this->editablePaper();
        $row = ResponsePaper::responses($paper)->findOrFail($id);
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->responseId = $id;
        $this->editor = 't_point';
        $values = $row->only(['stance', 'accepted_amount', 'legal_basis', 'argument', 'internal_note']);
        if ($partial && $values['stance'] !== 'partial') {
            $values['stance'] = 'partial';
            $values['accepted_amount'] = null;
        }
        $this->paperEditor->fill($values);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function setResponseStance(int $id, string $stance): void
    {
        abort_unless($this->sheet === 'T', 403);
        if ($stance === 'partial') {
            $this->editResponse($id, true);

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($stance, $id) {
            $row = ResponsePaper::responses($paper)->findOrFail($id);
            $row->fill(['stance' => $stance, 'accepted_amount' => ResponsePaper::acceptedAmount($stance, $row->issue->disputed_amount, null)]);
            if (! $row->isDirty()) {
                return false;
            }
            $row->save();
        }, 'Sikap kantor disimpan.');
    }

    private function responseFields(): array
    {
        if ($this->editor !== 't_point') {
            $fields = [];
            if ($this->editor === 't_setup' || ! $this->paperQuery()->firstOrFail()->responses()->exists()) {
                $fields[] = $this->comparisonYear();
            }
            $fields[] = Textarea::make('opening')->label('Kalimat pengantar')->rows(3)->rule('string')->maxLength(10000)
                ->placeholder('Menanggapi SP2DK nomor … tanggal …, kami menyampaikan penjelasan atas poin-poin berikut.');

            return $fields;
        }

        return [
            Grid::make(2)->schema([
                Select::make('stance')->label('Sikap kantor')->required()->native(false)->live()
                    ->options(WorkingPaperIssueResponse::STANCES)->in(array_keys(WorkingPaperIssueResponse::STANCES))->placeholder('Pilih sikap kantor'),
                $this->comparisonAmount('accepted_amount', 'Nilai diakui', 'Misalnya, 48.000.000')->required()
                    ->visible(fn (Get $get) => $get('stance') === 'partial'),
            ]),
            Textarea::make('legal_basis')->label('Dasar hukum')->rows(2)->rule('string')->maxLength(15000)
                ->placeholder('Cantumkan pasal, ayat, dan peraturan yang menjadi dasar tanggapan.'),
            Textarea::make('argument')->label('Argumentasi ke DJP')->rows(5)->rule('string')->maxLength(15000)
                ->placeholder('Jelaskan sikap kantor, fakta yang mendukung, serta nomor lampiran yang dirujuk.'),
            Textarea::make('internal_note')->label('Catatan internal')->rows(2)->rule('string')->maxLength(15000)
                ->placeholder('Misalnya, minta tim memeriksa tanggal serah terima sebelum surat dikirim.'),
        ];
    }

    public function confirmResponseRemoval(): void
    {
        abort_unless($this->sheet === 'T' && $this->editor === 't_point' && $this->responseId !== null, 403);
        $this->editablePaper();
        $this->editor = 't_remove';
        $this->resetValidation();
    }

    public function saveResponse(): void
    {
        abort_unless($this->sheet === 'T' && in_array($this->editor, ['t_setup', 't_opening', 't_point', 't_remove'], true), 403);
        if ($this->editor === 't_remove') {
            $this->mutate(fn (WorkingPaper $paper) => ResponsePaper::responses($paper)->findOrFail($this->responseId)->delete(), 'Tanggapan dihapus dari T-1.');

            return;
        }
        $values = $this->paperEditor->getState();
        if ($this->editor === 't_setup') {
            $this->createSheet((int) $values['tax_year'], ['opening' => $values['opening'] ?? null]);

            return;
        }
        if ($this->editor === 't_opening') {
            $this->mutate(function (WorkingPaper $paper) use ($values) {
                $paper->content = array_merge($paper->content ?? [], ['opening' => $values['opening'] ?? null]);
                if (isset($values['tax_year']) && ! $paper->responses()->exists()) {
                    $paper->tax_year = (int) $values['tax_year'];
                }
            }, 'Pengantar tanggapan disimpan.');

            return;
        }
        $this->mutate(function (WorkingPaper $paper) use ($values) {
            $row = ResponsePaper::responses($paper)->findOrFail($this->responseId);
            $accepted = ResponsePaper::acceptedAmount($values['stance'], $row->issue->disputed_amount, $values['accepted_amount'] ?? null);
            $row->update(Arr::only($values, ['stance', 'legal_basis', 'argument', 'internal_note']) + ['accepted_amount' => $accepted]);
        }, 'Tanggapan poin disimpan.');
    }
}

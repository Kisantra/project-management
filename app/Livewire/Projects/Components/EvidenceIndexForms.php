<?php

namespace App\Livewire\Projects\Components;

use App\Models\CaseEvidence;
use App\Models\CaseIssue;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Get;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

trait EvidenceIndexForms
{
    #[Locked]
    public ?int $editingEvidenceId = null;

    public ?int $filterIssue = null;

    private function evidenceFields(): array
    {
        $binding = ['document' => 'Dokumen tersedia', 'upload' => 'Unggah berkas'];
        if ($this->editingEvidenceId) {
            $binding = ['keep' => 'Berkas saat ini'] + $binding;
        }

        return [
            Grid::make(['lg' => 2])->schema([
                Group::make([
                    ToggleButtons::make('binding')->label('Berkas lampiran')->options($binding)->inline()->live()
                        ->required()->rule(Rule::in(array_keys($binding))),
                    Select::make('source')->label('Dokumen yang sudah diterima')->searchable()->native(false)
                        ->visible(fn (Get $get) => $get('binding') === 'document')->required()
                        ->placeholder('Pilih dari dokumen klien atau checklist proyek')->searchPrompt('Cari nama dokumen')
                        ->options(fn () => $this->documentOptions())->rule('regex:/^(client|project):\d+$/'),
                    FileUpload::make('attachment')->label('Unggah lampiran')->visible(fn (Get $get) => $get('binding') === 'upload')
                        ->required()->disk('local')->visibility('private')->storeFiles(false)->previewable(false)->maxSize(10240)
                        ->placeholder('Tarik atau pilih berkas, misalnya PDF berita acara')
                        ->helperText('PDF, gambar, dokumen, atau spreadsheet hingga 10 MB.'),
                    TextInput::make('name')->label('Nama dokumen')->maxLength(255)->rule('string')
                        ->required(fn () => $this->editingEvidenceId !== null)
                        ->placeholder('Misalnya, rekening koran BCA Desember 2023')
                        ->helperText(fn () => $this->editingEvidenceId ? null : 'Jika kosong, nama diambil dari berkas.'),
                ]),
                Group::make([
                    Grid::make(2)->schema([
                        Select::make('origin')->label('Sumber bukti')->options(CaseEvidence::ORIGINS)->native(false)
                            ->placeholder('Pilih asal dokumen')->required()->rule(Rule::in(array_keys(CaseEvidence::ORIGINS))),
                        TextInput::make('pages')->label('Jumlah halaman')->inputMode('numeric')
                            ->placeholder('Misalnya, 12')->rules(['nullable', 'integer', 'between:1,10000']),
                    ]),
                    Select::make('issue_ids')->label('Mendukung poin')->multiple()->searchable()->native(false)
                        ->placeholder('Pilih poin yang didukung')->searchPrompt('Cari nomor atau judul poin')
                        ->options(fn () => CaseIssue::where('project_id', $this->project->id)->orderBy('number')->get(['id', 'number', 'title'])
                            ->mapWithKeys(fn ($issue) => [$issue->id => 'Poin '.$issue->number.' · '.$issue->title])->all()),
                    Textarea::make('proves')->label('Apa yang ditunjukkan dokumen?')->rows(3)->maxLength(3000)->rule('string')
                        ->placeholder('Misalnya, rekening koran menunjukkan uang muka diterima pada 29 Desember.'),
                ]),
            ]),
        ];
    }

    public function editEvidence(?int $id = null): void
    {
        abort_unless($this->sheet === 'B', 403);
        $paper = $this->editablePaper();
        $file = $id === null ? null : CaseEvidence::where('project_id', $paper->project_id)->with('issues:id')->findOrFail($id);
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->editor = 'evidence';
        $this->editingEvidenceId = $id;
        $this->paperEditor->fill(($file?->only('name', 'pages', 'proves', 'origin') ?? []) + [
            'binding' => $file ? 'keep' : 'document', 'issue_ids' => $file?->issues->modelKeys() ?? [],
        ]);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    public function saveEvidence(): void
    {
        abort_unless($this->sheet === 'B' && $this->editor === 'evidence', 403);
        $values = $this->paperEditor->getState();
        Validator::make(['form' => $values], [
            'form.issue_ids' => 'nullable|array', 'form.issue_ids.*' => 'integer|distinct',
            'form.attachment' => 'required_if:form.binding,upload|nullable|file|mimes:pdf,jpg,jpeg,png,xlsx,xls,csv,doc,docx,txt|max:10240',
        ])->validate();
        $stored = null;
        try {
            $this->mutate(function ($paper) use ($values, &$stored) {
                $ids = $values['issue_ids'] ?? [];
                abort_unless(CaseIssue::where('project_id', $paper->project_id)->whereIn('id', $ids)->count() === count($ids), 403);
                $query = CaseEvidence::where('project_id', $paper->project_id);
                $file = $this->editingEvidenceId ? (clone $query)->findOrFail($this->editingEvidenceId) : null;
                $oldPath = $file?->file_path;
                $data = Arr::only($values, ['name', 'pages', 'origin', 'proves']);

                if ($values['binding'] !== 'keep') {
                    $data += ['file_path' => null, 'client_document_id' => null, 'submitted_document_id' => null];
                    if ($values['binding'] === 'document') {
                        [$field, $document] = $this->documentReference($values['source']);
                        $existing = (clone $query)->where($field, $document->id)->first();
                        if ($existing && ! $existing->is($file)) {
                            throw ValidationException::withMessages(['form.source' => "Dokumen sudah terdaftar sebagai {$existing->index_code}. Ubah bukti tersebut untuk menautkan poin lain."]);
                        }
                        $name = $document->original_filename ?: basename($document->file_path);
                        $data[$field] = $document->id;
                    } else {
                        $upload = $values['attachment'];
                        abort_unless($upload instanceof TemporaryUploadedFile, 422);
                        $name = $upload->getClientOriginalName();
                        $stored = $upload->store('working-papers/'.$paper->project_id.'/uploads', 'local');
                        throw_unless($stored, \RuntimeException::class, 'Unggahan bukti gagal disimpan.');
                        $data['file_path'] = $stored;
                    }
                    $data['name'] = filled($data['name'] ?? null) ? $data['name'] : mb_substr($name, 0, 255);
                }

                if ($file) {
                    $file->update($data);
                } else {
                    $file = $this->newEvidence($data, $values);
                }
                $file->issues()->sync($ids);
                $this->touchOtherDraft('A-1');
                if ($oldPath && $oldPath !== $file->file_path && str_starts_with($oldPath, "working-papers/{$paper->project_id}/uploads/")) {
                    DB::afterCommit(static function () use ($oldPath) {
                        if (! CaseEvidence::where('file_path', $oldPath)->exists()) {
                            Storage::disk('local')->delete($oldPath);
                        }
                    });
                }
            }, 'Bukti disimpan.');
        } catch (\Throwable $error) {
            if ($stored && ! CaseEvidence::where('file_path', $stored)->exists()) {
                Storage::disk('local')->delete($stored);
            }
            throw $error;
        }
    }
}

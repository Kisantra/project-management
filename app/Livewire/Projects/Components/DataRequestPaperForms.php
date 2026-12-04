<?php

namespace App\Livewire\Projects\Components;

use App\Models\ClientDocument;
use App\Models\ClientDocumentRequirement;
use App\Models\ClientRequirementGroup;
use App\Models\DataRequestPackage;
use App\Services\Projects\DataRequestPaper;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\Tabs\Tab;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait DataRequestPaperForms
{
    #[Locked]
    public ?int $requestEditId = null;

    public function editRequest(string $mode, ?int $id = null): void
    {
        abort_unless($this->sheet === 'D' && in_array($mode, ['schedule', 'item', 'package', 'undo', 'letter', 'links'], true), 403);
        $paper = $this->editablePaper();
        $this->dismiss();
        $this->version = $paper->lock_version;
        $this->editor = 'd_'.$mode;
        $this->requestEditId = $id;
        $group = $paper->requestGroup()->where('client_id', $this->project->client_id)->first();
        $values = match ($mode) {
            'links' => [
                'group_ids' => DataRequestPaper::clientGroups($this->project->client_id)
                    ->whereIn('id', $paper->linkedRequestGroups()->select('client_requirement_groups.id'))->pluck('id')->all(),
                'request_ids' => DataRequestPaper::clientRequests($this->project->client_id)
                    ->whereIn('id', $paper->linkedRequirements()->select('client_document_requirements.id'))->pluck('id')->all(),
                'checklist_ids' => DataRequestPaper::checklistDocuments($this->project->id)
                    ->whereIn('id', $paper->linkedProjectDocuments()->select('required_documents.id'))->pluck('id')->all(),
            ],
            'schedule' => ['name' => $group?->name, 'tax_year' => $paper->tax_year, 'requested_at' => $group?->requested_at,
                'due_date' => $group?->due_date, 'kpp_due_date' => $group?->kpp_due_date],
            'item' => $id ? $group?->requirements()->where('client_id', $this->project->client_id)->findOrFail($id)->attributesToArray()
                : ['is_required' => true, 'receipt_status' => 'pending'],
            'letter' => $id ? $group?->letters()->findOrFail($id)->attributesToArray() : ['letter_date' => today()->toDateString()],
            default => [],
        };
        abort_if($values === null, 404);
        if ($mode === 'item' && $id) {
            $values['receipt_status'] ??= $values['status'];
        }
        $this->paperEditor->fill($values);
        $this->dispatch('open-modal', id: 'working-paper-'.$this->getId());
    }

    private function requestDate(string $key, string $label): DatePicker
    {
        return DatePicker::make($key)->label($label)->native(false)->displayFormat('d/m/Y')->placeholder('Pilih tanggal')->rule('date');
    }

    private function requestSourceSelect(string $key, string $label, Builder $query, Closure $format): Select
    {
        $options = function (?string $search = null, ?array $ids = null) use ($query, $format) {
            $rows = clone $query;
            if ($ids !== null) {
                $rows->whereKey($ids);
            } else {
                $rows->when(filled($search), fn ($q) => $q->where('name', 'like', '%'.$search.'%'))->limit(40);
            }

            return $rows->orderBy('name')->orderBy('id')->get()->mapWithKeys(fn ($row) => [$row->id => $format($row)])->all();
        };

        return Select::make($key)->label($label)->multiple()->native(false)->searchable()->nestedRecursiveRules(['integer', 'distinct'])
            ->options(fn () => $options())->getSearchResultsUsing(fn (string $search) => $options($search))
            ->getOptionLabelsUsing(fn (array $values) => $options(null, $values))->preload()
            ->placeholder('Cari dan pilih')->searchPrompt('Ketik nama untuk mencari')->noSearchResultsMessage('Tidak ada hasil yang cocok.');
    }

    private function requestFields(): array
    {
        if ($this->editor === 'd_links') {
            $clientId = $this->project->client_id;

            $groups = DataRequestPaper::clientGroups($clientId);
            $requests = DataRequestPaper::clientRequests($clientId)->with('group:id,name');
            $documents = DataRequestPaper::checklistDocuments($this->project->id)->with('projectStep:id,name');
            $clientFields = [];
            if ($groups->exists()) {
                $clientFields[] = $this->requestSourceSelect('group_ids', 'Grup permintaan', $groups, fn ($g) => $g->name)
                    ->helperText('Semua permintaan dalam grup akan tampil di D-1, termasuk yang ditambahkan nanti.');
            }
            if ($requests->exists()) {
                $clientFields[] = $this->requestSourceSelect('request_ids', 'Permintaan satuan', $requests,
                    fn ($r) => $r->name.($r->group ? ' · '.$r->group->name : ''));
            }
            $hasDocuments = $documents->exists();

            return [Tabs::make('Sumber permintaan')->activeTab(! $clientFields && $hasDocuments ? 2 : 1)->tabs([
                Tab::make('Dokumen klien')->schema($clientFields ?: [
                    Placeholder::make('empty_client')->hiddenLabel()->content('Belum ada permintaan lain di menu Dokumen klien untuk klien ini.'),
                ]),
                Tab::make('Checklist proyek')->schema([$hasDocuments
                    ? $this->requestSourceSelect('checklist_ids', 'Dokumen dari tahapan proyek', $documents, fn ($d) => $d->name.' · '.$d->projectStep->name)
                        ->helperText('Berkas dan status persetujuan mengikuti checklist proyek ini.')
                    : Placeholder::make('empty_checklist')->hiddenLabel()->content('Checklist proyek ini belum memiliki dokumen yang diminta.'),
                ]),
            ])];
        }
        if ($this->editor === 'd_schedule') {
            return [
                Grid::make(2)->schema([
                    TextInput::make('name')->label('Nama permintaan di portal klien')->required()->maxLength(255)->placeholder('Misalnya, Permintaan data SP2DK 2023'),
                    TextInput::make('tax_year')->label('Tahun pajak')->required()->inputMode('numeric')->rules(['integer', 'between:1900,2199'])->placeholder('Misalnya, 2023'),
                ]),
                Grid::make(3)->schema([
                    $this->requestDate('requested_at', 'Tanggal permintaan'),
                    $this->requestDate('due_date', 'Tenggat klien')->rule(fn (Get $get) => $get('requested_at') ? 'after_or_equal:form.requested_at' : 'nullable'),
                    $this->requestDate('kpp_due_date', 'Tenggat KPP'),
                ]),
            ];
        }
        if ($this->editor === 'd_package' || $this->editor === 'd_undo') {
            $packages = DataRequestPackage::query()->withCount('items')->orderBy('name');
            if ($this->editor === 'd_undo') {
                $groupId = $this->paperQuery()->firstOrFail()->requestGroup()->where('client_id', $this->project->client_id)->value('id');
                $packages->whereHas('items', fn ($q) => $q->whereIn('id', ClientDocumentRequirement::where('group_id', $groupId)->where('client_id', $this->project->client_id)->select('package_item_id')));
            }

            return [Select::make('package_id')->label('Paket permintaan')->required()->native(false)->searchable()
                ->options($packages->get()->mapWithKeys(fn ($p) => [$p->id => $p->name.' · '.$p->items_count.' item'])->all())
                ->placeholder('Pilih paket dokumen')->searchPrompt('Cari nama paket')
                ->helperText($this->editor === 'd_package' ? 'Item dari paket akan muncul di daftar permintaan klien.' : 'Yang dihapus hanya item paket berstatus Diminta yang belum memiliki berkas, tanggal penerimaan, atau catatan internal.')];
        }
        if ($this->editor === 'd_letter') {
            return [
                Select::make('kind')->label('Jenis surat')->native(false)->required()->options(DataRequestPaper::LETTERS)->rule(Rule::in(array_keys(DataRequestPaper::LETTERS)))->placeholder('Pilih jenis surat'),
                Grid::make(2)->schema([
                    TextInput::make('letter_number')->label('Nomor surat')->required()->maxLength(255)->placeholder('Misalnya, S-041/KSN/IX/2026'),
                    $this->requestDate('letter_date', 'Tanggal surat')->required(),
                ]),
                TextInput::make('external_url')->label('Tautan ke register surat')->rules(['nullable', 'url:http,https'])->maxLength(2048)->placeholder('https://…'),
            ];
        }

        return [
            TextInput::make('name')->label('Dokumen yang diminta')->required()->maxLength(255)->placeholder('Misalnya, rekening koran seluruh bank tahun 2023'),
            Grid::make(3)->schema([
                ToggleButtons::make('is_required')->label('Sifat permintaan')->inline()->options([1 => 'Wajib', 0 => 'Opsional'])->required()->rule('boolean'),
                Select::make('receipt_status')->label('Status penerimaan')->required()->native(false)->live()
                    ->options(DataRequestPaper::RECEIPTS)->rule(Rule::in(array_keys(DataRequestPaper::RECEIPTS))),
                $this->requestDate('received_at', 'Tanggal diterima')
                    ->visible(fn (Get $get) => in_array($get('receipt_status'), ['partial', 'fulfilled'], true))->required(),
            ]),
            Select::make('document_ids')->label('Tautkan berkas yang sudah diterima')->multiple()->native(false)->searchable()->nestedRecursiveRules(['integer'])
                ->getSearchResultsUsing(fn (string $search) => $this->requestDocumentOptions($this->availableRequestDocuments()
                    ->where(fn ($q) => $q->where('original_filename', 'like', '%'.$search.'%')->orWhere('file_path', 'like', '%'.$search.'%'))
                    ->orderBy('original_filename')->limit(40)))
                ->getOptionLabelsUsing(fn (array $values) => $this->requestDocumentOptions($this->availableRequestDocuments()->whereKey($values)))
                ->placeholder('Cari berkas klien')->searchPrompt('Ketik nama berkas'),
            Textarea::make('description')->label('Keterangan untuk klien')->maxLength(3000)->rows(2)->placeholder('Misalnya, kirim rekening Mandiri Januari–Juni dalam format PDF.'),
            Textarea::make('admin_notes')->label('Catatan internal')->maxLength(3000)->rows(2)->placeholder('Misalnya, BCA lengkap. Mandiri masih menunggu konfirmasi.'),
        ];
    }

    public function saveRequest(): void
    {
        abort_unless($this->sheet === 'D' && str_starts_with($this->editor, 'd_'), 403);
        $values = $this->paperEditor->getState();
        $notice = null;
        $this->mutate(function ($paper) use ($values, &$notice) {
            if ($this->editor === 'd_links') {
                $notice = 'Tautan permintaan disimpan.';

                return DataRequestPaper::linkSources($paper, $values['group_ids'] ?? [], $values['request_ids'] ?? [], $values['checklist_ids'] ?? []);
            }
            $group = DataRequestPaper::group($paper, auth()->id());
            if ($this->editor === 'd_package' || $this->editor === 'd_undo') {
                $package = DataRequestPackage::findOrFail($values['package_id']);
                if ($this->editor === 'd_package') {
                    $count = DataRequestPaper::loadPackage($group, $package, auth()->id());
                    $notice = $count ? "$count permintaan ditambahkan." : 'Semua item paket sudah ada.';
                } else {
                    $count = DataRequestPaper::undoPackage($group, $package);
                    $notice = $count ? "$count permintaan dibatalkan." : 'Tidak ada item yang bisa dibatalkan.';
                }
                if (! $count) {
                    return false;
                }
            } elseif ($this->editor === 'd_schedule') {
                $oldDue = $group->due_date?->toDateString();
                $group->fill(Arr::only($values, ['name', 'due_date', 'requested_at', 'kpp_due_date']));
                if ($group->isDirty('due_date')) {
                    $group->requirements()->where('client_id', $group->client_id)->where('due_date', $oldDue)->update(['due_date' => $group->due_date]);
                }
                $group->year = $paper->tax_year = $values['tax_year'];
                $group->save();
            } elseif ($this->editor === 'd_item') {
                $this->saveRequestItem($group, $values);
            } elseif ($this->editor === 'd_letter') {
                $letter = $this->requestEditId ? $group->letters()->findOrFail($this->requestEditId) : $group->letters()->make();
                $letter->fill(Arr::only($values, ['kind', 'letter_number', 'letter_date', 'external_url']))->save();
            } else {
                abort(403);
            }
            DataRequestPaper::refreshPortalAfterCommit($group);

            return true;
        }, 'Perubahan D-1 disimpan.');
        if ($notice !== null) {
            $this->notice = $notice;
        }
    }

    private function availableRequestDocuments(): Builder
    {
        return ClientDocument::where('client_id', $this->project->client_id)->whereNull('requirement_id')->whereNotNull('file_path');
    }

    private function requestDocumentOptions(Builder $query): array
    {
        return $query->get(['id', 'original_filename', 'file_path'])
            ->mapWithKeys(fn ($doc) => [$doc->id => $doc->original_filename ?: basename($doc->file_path)])->all();
    }

    private function saveRequestItem(ClientRequirementGroup $group, array $values): void
    {
        $row = $this->requestEditId
            ? $group->requirements()->where('client_id', $group->client_id)->findOrFail($this->requestEditId)
            : $group->requirements()->make(['client_id' => $group->client_id, 'created_by' => auth()->id(), 'due_date' => $group->due_date]);
        abort_if($row->status === 'waived', 409);
        $row->fill(Arr::only($values, ['name', 'is_required', 'description', 'admin_notes', 'receipt_status']));
        $row->received_at = in_array($row->receipt_status, ['fulfilled', 'partial'], true) ? $values['received_at'] : null;
        $row->save();
        $ids = array_unique($values['document_ids'] ?? []);
        if ($ids) {
            $linked = $this->availableRequestDocuments()->whereIn('id', $ids)->update(['requirement_id' => $row->id]);
            if ($linked !== count($ids)) {
                throw ValidationException::withMessages(['form.document_ids' => 'Berkas sudah tertaut atau tidak tersedia untuk klien ini. Pilih ulang berkas.']);
            }
        }
    }
}

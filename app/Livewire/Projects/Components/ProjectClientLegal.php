<?php

namespace App\Livewire\Projects\Components;

use App\Models\ClientDocument;
use App\Models\Project;
use App\Filament\Resources\ProjectResource;
use App\Models\User;
use App\Services\Projects\ClientDocumentFollowUp;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class ProjectClientLegal extends Component implements HasForms, HasActions
{
    use InteractsWithActions, InteractsWithForms, WithFileUploads, WithPagination;

    public Project $project;
    public string $section = 'requests';
    public string $search = '';
    public string $fileTypeFilter = '';
    public string $uploaderFilter = '';
    public array $selectedDocuments = [];

    public const FILE_TYPES = ['pdf' => 'PDF', 'image' => 'Gambar', 'document' => 'Word', 'spreadsheet' => 'Spreadsheet'];
    private const EXTENSIONS = ['pdf' => ['pdf'], 'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp'], 'document' => ['doc', 'docx'], 'spreadsheet' => ['xls', 'xlsx']];

    protected $queryString = ['search' => ['except' => ''], 'fileTypeFilter' => ['except' => ''], 'uploaderFilter' => ['except' => '']];

    public function mount(Project $project): void
    {
        $this->project = $project;
        if ($this->search !== '' || $this->fileTypeFilter !== '' || $this->uploaderFilter !== '') {
            $this->section = 'files';
        }
    }

    private function files(): HasMany
    {
        return $this->project->client->clientDocuments()->whereNotNull('file_path')->where('file_path', '!=', '');
    }

    #[Computed]
    public function outstanding(): Collection
    {
        return ClientDocumentFollowUp::forClient($this->project->client);
    }

    #[Computed]
    public function documents(): LengthAwarePaginator
    {
        return $this->files()->with(['user:id,name', 'requirement:id,name', 'sopLegalDocument:id,name'])
            ->when(trim($this->search) !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($q) => $q->where('original_filename', 'like', $term)->orWhere('file_path', 'like', $term));
            })->when(self::EXTENSIONS[$this->fileTypeFilter] ?? [], fn ($query, $extensions) => $query->where(function ($q) use ($extensions) {
                foreach ($extensions as $extension) {
                    $q->orWhere('file_path', 'like', '%.'.$extension);
                }
            }))->when($this->uploaderFilter !== '', fn ($q) => $q->where('user_id', $this->uploaderFilter))
            ->latest()->orderByDesc('id')->paginate(10, ['*'], 'legalPage')->through(function (ClientDocument $file) {
                $disk = Storage::disk('public');
                $file->display_size = $disk->fileExists($file->file_path) ? Number::fileSize($disk->size($file->file_path), 1) : 'Ukuran tidak tersedia';
                return $file;
            });
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'fileTypeFilter', 'uploaderFilter'], true)) {
            $this->resetPage('legalPage');
        }
    }

    public function uploadAction(): Action
    {
        return Action::make('upload')->visible(fn () => ProjectResource::canEdit($this->project))->label('Unggah berkas')->icon('heroicon-o-arrow-up-tray')
            ->modalHeading('Unggah berkas klien')->modalWidth('lg')->modalFooterActionsAlignment('end')
            ->modalSubmitActionLabel('Simpan berkas')->modalCancelActionLabel('Batal')
            ->modalDescription(fn (array $arguments) => $this->outstanding->get($arguments['target'] ?? '')['name'] ?? $this->project->client->name)
            ->form([
                FileUpload::make('documents')->label('Berkas')->multiple()->required()->storeFiles(false)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif',
                        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'text/csv', 'text/plain', 'application/zip', 'application/x-zip-compressed'])
                    ->reorderable()->appendFiles()->maxFiles(10)->maxSize(10240)
                    ->helperText('Hingga 10 berkas, masing-masing maksimal 10 MB.'),
            ])->action(function (array $data, array $arguments) {
                $target = $arguments['target'] ?? null;
                $paths = [];
                $disk = Storage::disk('public');
                try {
                    DB::transaction(function () use ($target, $data, $disk, &$paths) {
                        $link = [];
                        if ($target !== null) {
                            if (! $this->outstanding->has($target)) {
                                throw ValidationException::withMessages(['mountedActionsData.0.documents' => 'Persyaratan ini sudah tidak menunggu berkas.']);
                            }
                            [$source, $id] = explode(':', $target);
                            $link[$source === 'req' ? 'requirement_id' : 'sop_legal_document_id'] = $id;
                        }
                        foreach ($data['documents'] as $file) {
                            abort_unless($file instanceof TemporaryUploadedFile, 422);
                            $path = $file->store($this->project->client->getLegalFolderPath(), 'public');
                            throw_unless($path && $disk->fileExists($path), \RuntimeException::class, 'Berkas gagal disimpan.');
                            $paths[] = $path;
                            $this->project->client->clientDocuments()->create($link + [
                                'user_id' => auth()->id(), 'original_filename' => $file->getClientOriginalName(),
                                'file_path' => $path, 'status' => 'pending_review',
                            ]);
                        }
                    });
                } catch (\Throwable $error) {
                    $disk->delete($paths);
                    throw $error;
                }
                $this->refreshDocuments();
                Notification::make()->success()->title(count($paths).' berkas disimpan')->send();
            });
    }

    public function previewAction(): Action
    {
        return Action::make('preview')->label('Pratinjau berkas')->modalWidth('5xl')->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')->modalContent(function (array $arguments) {
                $file = $this->files()->findOrFail($arguments['document'] ?? 0);

                return view('livewire.projects.components.project-legal-preview', [
                    'file' => $file, 'url' => route('projects.legal.file', [$this->project, $file->id]),
                ]);
            });
    }

    public function deleteAction(): Action
    {
        return Action::make('delete')->visible(fn () => ProjectResource::canEdit($this->project))->label('Hapus berkas')->color('danger')->requiresConfirmation()
            ->modalDescription(fn (array $arguments) => $this->files()->findOrFail($arguments['document'] ?? 0)->file_name)
            ->modalSubmitActionLabel('Hapus')->modalCancelActionLabel('Batal')
            ->action(function (array $arguments) {
                $file = $this->files()->findOrFail($arguments['document'] ?? 0);
                $file->delete();
                if (! ClientDocument::where('file_path', $file->file_path)->exists()) {
                    Storage::disk('public')->delete($file->file_path);
                }
                $this->selectedDocuments = array_values(array_diff($this->selectedDocuments, [$file->id]));
                $this->refreshDocuments();
                Notification::make()->success()->title('Berkas dihapus')->send();
            });
    }

    private function refreshDocuments(): void
    {
        unset($this->documents, $this->outstanding);
        $this->resetPage('legalPage');
        $client = $this->project->client;
        foreach ($client->userClients()->distinct()->pluck('user_id') as $userId) {
            foreach (['client_checklist', 'client_requirements', 'client_groups', 'client_additional_docs', 'client_doc_stats', 'overview_doc_checklist', 'overview_requirements'] as $prefix) {
                Cache::forget("{$prefix}_{$userId}_{$client->id}");
            }
        }
    }

    public function downloadDocument(int $documentId): ?BinaryFileResponse
    {
        $file = $this->files()->findOrFail($documentId);
        $disk = Storage::disk('public');
        if (! $disk->fileExists($file->file_path)) {
            Notification::make()->warning()->title('Berkas tidak ditemukan di penyimpanan')->send();
            return null;
        }

        return response()->download($disk->path($file->file_path), basename($file->file_name));
    }

    public function selectAllDocuments(): void
    {
        $this->selectedDocuments = array_values(array_unique(array_merge($this->selectedDocuments, $this->documents->pluck('id')->all())));
    }

    public function downloadZipAction(): Action
    {
        return Action::make('downloadZip')->label('Unduh ZIP')->icon('heroicon-o-arrow-down-tray')
            ->visible(fn () => filled($this->selectedDocuments))
            ->requiresConfirmation()->modalHeading('Unduh berkas terpilih?')->modalDescription('Berkas akan digabungkan dalam satu arsip ZIP.')
            ->modalSubmitActionLabel('Unduh ZIP')->modalCancelActionLabel('Batal')
            ->action(fn () => $this->downloadSelectedAsZip());
    }

    public function downloadSelectedAsZip(): ?BinaryFileResponse
    {
        $disk = Storage::disk('public');
        $files = $this->files()->whereKey($this->selectedDocuments)->get()->filter(fn ($file) => $disk->fileExists($file->file_path));
        if ($files->isEmpty()) {
            Notification::make()->warning()->title('Tidak ada berkas yang dapat diunduh')->send();
            return null;
        }

        $path = tempnam(sys_get_temp_dir(), 'legal-');
        $zip = new ZipArchive();
        try {
            throw_unless($zip->open($path, ZipArchive::OVERWRITE) === true, \RuntimeException::class, 'Arsip gagal dibuka.');
            foreach ($files as $file) {
                $name = basename(str_replace('\\', '/', $file->file_name));
                while ($zip->locateName($name) !== false) {
                    $name = $file->id.'-'.$name;
                }
                throw_unless($zip->addFile($disk->path($file->file_path), $name), \RuntimeException::class, 'Berkas gagal diarsipkan.');
            }
            throw_unless($zip->close(), \RuntimeException::class, 'Arsip gagal disimpan.');
            return response()->download($path, Str::slug($this->project->client->name).'-dokumen.zip')->deleteFileAfterSend();
        } catch (\Throwable $error) {
            @unlink($path);
            throw $error;
        }
    }

    public function render(): View
    {
        $archive = $this->section === 'files';
        return view('livewire.projects.components.project-client-legal', [
            'canEdit' => ProjectResource::canEdit($this->project),
            'outstanding' => $this->outstanding,
            'fileCount' => $this->files()->count(),
            'documents' => $archive ? $this->documents : null,
            'uploaders' => $archive ? User::whereIn('id', $this->files()->select('user_id'))->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}

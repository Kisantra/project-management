<?php

namespace App\Livewire\Projects\Concerns;

use App\Filament\Resources\ProjectResource;
use App\Models\SubmittedDocument;

trait AuthorizesProjectDocument
{
    public function hydrateAuthorizesProjectDocument(): void
    {
        if (isset($this->document)) {
            $this->authorizeDocumentView();
        }
    }

    private function authorizeDocumentView(): void
    {
        abort_unless(isset($this->document) && ProjectResource::canView($this->document->projectStep->project), 403);
    }

    protected function canEditDocument(): bool
    {
        return isset($this->document) && ProjectResource::canEdit($this->document->projectStep->project);
    }

    protected function canReviewDocument(): bool
    {
        return $this->canEditDocument() && ! auth()->user()->hasRole(['staff', 'client']);
    }

    private function ensureOwnSubmission(SubmittedDocument $submission): void
    {
        abort_unless(isset($this->document) && $submission->required_document_id == $this->document->id, 404);
    }
}

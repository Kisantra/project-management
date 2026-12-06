<?php

namespace App\Livewire\Projects\Components;

use App\Models\WorkingPaper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Lang;
use Livewire\Component;

class WorkingPaperGuide extends Component
{
    public string $modalId;

    public function render(): View
    {
        $guides = Lang::get('kisantra::working-papers', [], 'id');
        $catalog = collect(WorkingPaper::SHEETS)->map(fn ($sheet, $code) => [
            'index' => $sheet['index'], 'title' => $sheet['title'],
        ] + $guides[$code]);

        return view('livewire.projects.components.working-paper-guide', ['catalog' => $catalog]);
    }
}

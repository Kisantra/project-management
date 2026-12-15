<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\Project;
use App\Models\TaxConversation;
use App\Models\WorkingPaper;
use App\Services\AI\WorkingPaperContext;
use App\Services\Projects\RiskPaper;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class ChatContext
{
    private array $data = [];

    private array $links = [];

    private array $clients = [];

    private array $versions = [];

    private array $projectMap = [];

    private bool $showMatches = false;

    public function __construct(ChatWorkspace $workspace, string $scope, string $question = '', ?TaxConversation $chat = null, ?int $taxYear = null)
    {
        $projects = $workspace->selected($scope);
        $option = $workspace->options[$scope];
        $this->clients = $projects->pluck('client.name', 'client_id')->all();
        if ($scope === 'auto') {
            return;
        }
        $this->projectMap = $workspace->projectMap($scope);
        if ($projects->isEmpty() || ApplicationGuide::isNavigation($question) || ChatFocus::rewrite($question, $chat)) {
            return;
        }
        $focus = str_starts_with($scope, 'project:') ? ChatFocus::sheets($question, $chat) : [];
        $portfolio = ! isset($option['project']);
        if ($portfolio && ChatFocus::projectCount($question)) {
            $this->data['S1'] = ['jumlah_proyek' => $projects->count(), 'jumlah_per_status' => $projects->countBy('status_label')->all()];
            $this->links['S1'] = ['label' => 'Jumlah proyek per status', 'url' => '/projects'];

            return;
        }
        $papers = $projects->flatMap(fn (Project $p) => $p->workingPapers)->filter(
            fn (WorkingPaper $p) => ! $portfolio || $p->index_code === 'X-1'
        );
        if ($taxYear) {
            $papers = $papers->where('tax_year', $taxYear);
        }
        if (isset($option['sheet'])) {
            $papers = $papers->where('index_code', WorkingPaper::SHEETS[$option['sheet']]['index']);
        } elseif ($focus) {
            $indexes = array_column(array_intersect_key(WorkingPaper::SHEETS, array_flip($focus)), 'index');
            $papers = $papers->whereIn('index_code', $indexes);
        }
        $records = WorkingPaper::whereKey($papers->pluck('id'))->where('is_listed', true)
            ->with(['riskItems' => fn ($q) => $q->select(['working_paper_id', 'potential_principal', 'potential_penalty'])])
            ->get()->groupBy('project_id');
        foreach ($projects as $project) {
            $sheets = WorkingPaper::inWorkspaceOrder($records->get($project->id, collect()));
            $overview = [
                'status' => $project->status_label, 'tenggat_proyek' => $project->due_date?->toDateString(),
                'lembar' => $project->workingPapers->mapWithKeys(fn ($p) => [$p->index_code => WorkingPaper::STATUSES[$p->status] ?? $p->status])->all(),
            ];
            if ($portfolio && ($risk = $sheets->get('X'))) {
                $overview['tahun_pajak'] = $risk->tax_year;
                $overview['X-1'] = $risk->visibleRevision(null)?->snapshot['totals'] ?? RiskPaper::totals($risk->riskItems->toArray());
            }
            if (! isset($option['sheet']) && (! $focus || $sheets->isEmpty() || in_array('overview', $focus, true))) {
                $this->add($project, null, $overview);
            }
            if (! $portfolio) {
                foreach ($sheets as $code => $paper) {
                    $paper->setRelation('project', $project);
                    $snapshot = $paper->visibleRevision(null)?->snapshot ?? $paper->liveContents();
                    $this->versions[] = [$paper->id, $paper->revision_number, $paper->lock_version];
                    $this->add($project, $code, [
                        'lembar' => $paper->index_code.' · '.WorkingPaper::SHEETS[$code]['label'],
                        'tahun_pajak' => $paper->tax_year, 'status' => WorkingPaper::STATUSES[$paper->status],
                        'data' => $this->fields($code, $snapshot),
                    ]);
                }
            }
        }
        $this->finish();
    }

    public static function detail(ChatWorkspace $workspace, string $scope, string $question, ?TaxConversation $chat, ?int $taxYear, ?int $reference): self
    {
        $context = new self($workspace, $scope, $question, $chat, $taxYear);
        // Automatic history can contain questions about several clients.
        $context->clients = $workspace->projects->pluck('client.name', 'client_id')->all();
        $context->finish();
        if (count($context->data) === 1) {
            $key = 'S'.($reference ?? 1);
            $context->data = [$key => $context->data['S1']];
            $context->links = [$key => $context->links['S1']];
            $context->showMatches = true;
        }
        $project = $workspace->selected($scope)->sole();
        foreach ($context->links as $code => $link) {
            if (str_contains($link['url'], '?lembar=')) {
                $context->links[$code]['label'] = $project->name.' · '.$link['label'];
            }
        }

        return $context;
    }

    public static function counts(ChatWorkspace $workspace, array $ids, array $counts): self
    {
        abort_unless(count($ids) === array_sum($counts), 409);
        $context = new self($workspace, 'auto');
        $context->projectMap = $workspace->projects->only($ids)->pluck('client_id', 'id')->all();
        $context->showMatches = true;
        $context->data['S1'] = ['jumlah_proyek' => count($ids), 'jumlah_per_status' => $counts];
        $context->links['S1'] = ['label' => 'Jumlah proyek per status', 'url' => '/projects'];
        $context->finish();

        return $context;
    }

    public static function matches(ChatWorkspace $workspace, array $ids, int $total, array $plan): self
    {
        $context = new self($workspace, 'auto');
        $context->showMatches = true;
        $context->projectMap = $workspace->projects->only($ids)->pluck('client_id', 'id')->all();
        $risks = collect();
        if ($plan['action'] === 'risks') {
            $risks = WorkingPaper::whereIn('project_id', $ids)->where('is_listed', true)->where('index_code', 'X-1')
                ->when($plan['tax_year'], fn ($q, $year) => $q->where('tax_year', $year))
                ->with('riskItems:working_paper_id,potential_principal,potential_penalty')->get()->keyBy('project_id');
        }
        foreach ($ids as $index => $id) {
            $project = $workspace->projects->get($id);
            $value = ['status' => $project->status_label, 'tenggat_proyek' => $project->due_date?->toDateString()];
            if ($index === 0) {
                $value['hasil_pencarian'] = ['ditemukan' => $total, 'ditampilkan' => count($ids),
                    'perlu_pilihan' => $plan['action'] === 'detail'];
            }
            if ($risk = $risks->get($id)) {
                $value['tahun_pajak'] = $risk->tax_year;
                $value['X-1'] = $risk->visibleRevision(null)?->snapshot['totals'] ?? RiskPaper::totals($risk->riskItems->toArray());
            }
            $context->add($project, null, $value);
        }
        $context->finish();

        return $context;
    }

    public function projectMap(): array
    {
        return $this->projectMap;
    }

    private function finish(): void
    {
        $this->data = $this->redact($this->data);
        if (strlen(json_encode($this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 96000) {
            throw ValidationException::withMessages(['scope' => 'Konteks terlalu panjang. Pilih satu proyek atau lembar yang lebih spesifik.']);
        }
    }

    private function add(Project $project, ?string $code, array $data): void
    {
        $key = 'S'.(count($this->data) + 1);
        $this->data[$key] = $data;
        $this->links[$key] = [
            'label' => $code ? $data['lembar'] : $project->name,
            'url' => '/projects/'.$project->id.($code ? '?lembar='.$code.'#kertas-kerja' : '#ringkasan'),
        ];
    }

    /** Only allow listed facts. Never pass file metadata, internal notes or complete snapshots. */
    private function fields(string $code, array $d): array
    {
        $rows = static fn (string $section, array $fields): array => collect($d[$section] ?? [])
            ->map(fn ($row) => Arr::only($row, $fields))->values()->all();

        return match ($code) {
            'A' => ['poin' => $rows('points', ['number', 'title', 'djp_question', 'amount_type', 'disputed_amount',
                'facts', 'assumptions', 'client_needs', 'preliminary_conclusion'])],
            'B' => ['keterangan_bukti' => $this->evidence($d)],
            'C' => Arr::only($d, ['totals', 'checks', 'missing']),
            'D' => Arr::only($d, ['complete', 'required_open', 'percent']) + [
                'permintaan' => $rows('rows', ['name', 'receipt', 'is_required', 'received_at']),
            ],
            'E', 'K' => Arr::only($d, ['totals', 'compared', 'open']) + [
                'perbandingan' => Arr::only($d['header'] ?? [], ['label_a', 'label_b']),
                'rincian' => collect($d['rows'] ?? [])->where('state', '!=', 'empty')
                    ->map(fn ($row) => Arr::only($row, ['month', 'label', 'amount_a', 'amount_b', 'difference', 'state', 'remaining']) + [
                        'penyebab' => collect($row['breakdowns'] ?? [])->map(fn ($part) => Arr::only($part, ['cause', 'amount']))->all(),
                    ])->values()->all(),
            ],
            'L' => Arr::only($d, ['finished', 'assessed', 'compared', 'different', 'counts']) + [
                'saldo' => $rows('balances', ['label', 'amount_a', 'amount_b', 'difference']),
            ],
            'P' => Arr::only($d, ['totals', 'compared', 'different']),
            'R' => Arr::only($d, ['exposure', 'risk_count', 'assessed_risks', 'disputed', 'accepted']) + [
                'poin' => $rows('points', ['number', 'title', 'amount_type', 'complete', 'stance', 'accepted_amount', 'disputed_amount']),
            ],
            'S' => ['simulasi' => $rows('scenarios', ['tax_period', 'name', 'principal', 'interest', 'months', 'total'])],
            'T' => ['tanggapan' => $rows('responses', ['number', 'title', 'amount_type', 'stance', 'argument', 'disputed_amount',
                'accepted_amount', 'denied_amount', 'needs_confirmation'])],
            'U' => ['total' => $d['totals'] ?? [], 'pembanding' => Arr::only($d['comparison'] ?? [], ['revenue', 'difference'])],
            'X' => ['total' => $d['totals'], 'risiko' => $rows('items', ['number', 'title', 'potential_principal',
                'potential_penalty', 'exposure', 'survival_chance', 'recommendation'])],
            default => [],
        };
    }

    private function evidence(array $d): array
    {
        $points = collect($d['issues'] ?? [])->pluck('number', 'id');

        return collect($d['items'] ?? [])->map(fn ($item) => Arr::only($item, ['index_code', 'origin', 'proves', 'pages', 'has_file'])
            + ['poin_terkait' => $points->only($item['issue_ids'] ?? [])->values()->all()])->values()->all();
    }

    public function redact(array $data): array
    {
        $names = array_unique(array_filter($this->clients, 'filled'));
        usort($names, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        if ($names) {
            array_walk_recursive($data, static function (mixed &$value) use ($names): void {
                if (is_string($value)) {
                    $value = str_ireplace($names, '[klien]', $value);
                }
            });
        }

        return WorkingPaperContext::redact($data, null);
    }

    public function preview(): array
    {
        $sources = [];
        foreach ($this->data as $code => $fields) {
            $sources[$code] = $this->links[$code] + ['data' => $fields];
        }

        return $sources;
    }

    public function data(): array
    {
        return $this->data;
    }

    public function links(string $answer): array
    {
        if ($this->showMatches) {
            return $this->links;
        }
        preg_match_all('/\[(S\d+)\]/', $answer, $matches);

        return array_intersect_key($this->links, array_flip($matches[1]));
    }

    public function fingerprint(ChatWorkspace $workspace, string $scope): string
    {
        return hash_hmac('sha256', serialize([$workspace->id, $workspace->user->id, $scope, $workspace->projectMap($scope),
            $this->projectMap, $this->data, $this->versions, $this->links, config('services.openai.model')]), config('app.key'));
    }
}

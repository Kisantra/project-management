<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\Project;
use App\Models\TaxConversation;
use App\Models\WorkingPaper;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** The model chooses filters. Only the application defines database operations. */
final class ChatSearch
{
    private const ACTIONS = ['none', 'count', 'list', 'risks', 'detail', 'departments'];

    private const STATUSES = ['all', 'open', 'active', 'not_started', 'done', 'closed'];

    private const DUE = ['all', 'overdue', 'today', 'next7', 'upcoming'];

    public const LIMIT = 12;

    public function __construct(
        private readonly ChatWorkspace $workspace,
        private readonly string $question,
        private readonly ?TaxConversation $chat,
    ) {}

    public function plan(): array
    {
        if (ApplicationGuide::isNavigation($this->question) || ChatFocus::rewrite($this->question, $this->chat)) {
            return ['action' => 'none', 'keyword' => '', 'reference' => null, 'project_id' => null, 'sheet' => 'auto',
                'status' => 'all', 'due' => 'all', 'tax_year' => null];
        }
        $previous = $this->chat?->turns()->latest('id')->limit(2)->get(['question', 'sources']);
        // A request to explain a specific prior project or one sheet is an unambiguous read.
        // Do not let a new model call reinterpret "S2" as a project ID or the penalty sheet.
        $last = $previous?->first();
        if ($last && preg_match_all('/\bS([1-9]\d?)\b/i', $this->question, $codes) === 1) {
            $ref = (int) $codes[1][0];
            $source = $last->sources['S'.$ref]['url'] ?? '';
            $text = trim(str_ireplace($codes[0][0], '', $this->question), " []\t\n,.!?") ?: $last->question;
            $sheets = ChatFocus::sheets($text, null);
            // An upload can belong to a project task even if there is no D-1 or B sheet.
            $files = preg_match('/\b(?:berkas|file|dokumen|lampiran|unggahan|pdf|csv|excel|xlsx|gambar|pindaian)\b/iu', $text)
                && ! preg_match('/\b(?:[A-Z]\s*[-–]\s*\d+|lembar B|indeks B)\b/iu', $text);
            $explain = ! $sheets && preg_match('/\b(?:jelasin|jelaskan|detail|rincikan|uraikan|bahas)\b/iu', $text);
            if ($ref <= self::LIMIT && str_starts_with($source, '/projects/')
                && ($files || $explain || (count($sheets) === 1 && isset(WorkingPaper::SHEETS[$sheets[0]])))) {
                preg_match('/\b(?:19|20)\d{2}\b/', $text, $year);

                return ['action' => 'detail', 'keyword' => '', 'reference' => $ref, 'project_id' => null,
                    'sheet' => $files ? 'auto' : ($sheets[0] ?? 'auto'), 'status' => 'all', 'due' => 'all', 'tax_year' => isset($year[0]) ? (int) $year[0] : null];
            }
        }
        $redactor = new ChatContext($this->workspace, 'auto');
        $input = $redactor->calendar() + $redactor->redact([
            'sebelumnya' => $previous?->reverse()->pluck('question')->values()->all() ?? [],
            'kode_sumber_terakhir' => array_keys(array_filter($previous?->first()?->sources ?? [],
                fn ($source) => str_starts_with($source['url'], '/projects/'))),
            'pertanyaan' => $this->question,
        ]);
        $properties = [
            'action' => ['type' => 'string', 'enum' => self::ACTIONS],
            'keyword' => ['type' => 'string'],
            'project_id' => ['type' => ['integer', 'null']],
            'reference' => ['type' => ['integer', 'null']],
            'status' => ['type' => 'string', 'enum' => self::STATUSES],
            'due' => ['type' => 'string', 'enum' => self::DUE],
            'tax_year' => ['type' => ['integer', 'null']],
            'sheet' => ['type' => 'string', 'enum' => ['auto', ...array_keys(WorkingPaper::SHEETS)]],
        ];
        $model = config('services.openai.model');
        $response = Http::withToken(config('services.openai.key'))->withoutRedirecting()
            ->connectTimeout(5)->timeout(30)->post('https://api.openai.com/v1/responses', [
                'model' => $model, 'store' => false, 'max_output_tokens' => 1200,
                ...($model === 'gpt-6.2-sol' ? ['reasoning' => ['effort' => 'low']] : []),
                'instructions' => file_get_contents(resource_path('ai/working-papers/tax_search.md')),
                'input' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'parallel_tool_calls' => false,
                'tool_choice' => ['type' => 'function', 'name' => 'cari_data'],
                'tools' => [[
                    'type' => 'function', 'name' => 'cari_data', 'strict' => true,
                    'description' => 'Pilih operasi baca data proyek dan filter yang diperlukan.',
                    'parameters' => ['type' => 'object', 'properties' => $properties,
                        'required' => array_keys($properties), 'additionalProperties' => false],
                ]],
            ]);

        $calls = collect($response->json('output', []))->where('type', 'function_call');
        if (! $response->successful() || $response->json('status') !== 'completed' || $calls->count() !== 1
            || ($calls->first()['name'] ?? '') !== 'cari_data') {
            throw new RuntimeException('Permintaan pencarian tidak lengkap.');
        }

        return $this->validate(json_decode($calls->first()['arguments'], true, 8, JSON_THROW_ON_ERROR));
    }

    private function validate(array $plan): array
    {
        $rules = [
            'action' => ['required', 'string', Rule::in(self::ACTIONS)],
            'keyword' => ['present', 'string', 'max:120'],
            'project_id' => 'present|nullable|integer|min:1',
            'reference' => 'present|nullable|integer|between:1,'.self::LIMIT,
            'status' => ['required', 'string', Rule::in(self::STATUSES)],
            'due' => ['required', 'string', Rule::in(self::DUE)],
            'tax_year' => 'present|nullable|integer|between:1900,2200',
            'sheet' => ['required', 'string', Rule::in(['auto', ...array_keys(WorkingPaper::SHEETS)])],
        ];
        $validator = Validator::make($plan, $rules);
        if (array_diff_key($plan, $rules) || $validator->fails()) {
            throw ValidationException::withMessages(['question' => 'Pencarian belum dipahami. Coba sebutkan nama proyek atau statusnya.']);
        }

        return $validator->validated();
    }

    private function binding(): array
    {
        return [$this->workspace->user->id, $this->workspace->id, $this->chat?->id, $this->chat?->version, hash('sha256', $this->question)];
    }

    // A review replays exactly the same validated search, without a second planning call.
    public function seal(array $plan): string
    {
        return Crypt::encryptString(json_encode([$this->binding(), now()->addMinutes(10)->timestamp, $plan], JSON_THROW_ON_ERROR));
    }

    public function unseal(string $token): array
    {
        try {
            [$binding, $expires, $plan] = json_decode(Crypt::decryptString($token), true, 12, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(409);
        }
        abort_unless($binding === $this->binding() && $expires >= now()->timestamp, 409);

        return $this->validate($plan);
    }

    public function execute(array $plan): ChatContext
    {
        $plan = $this->validate($plan);
        if ($plan['action'] === 'none') {
            return new ChatContext($this->workspace, 'auto');
        }
        $db = DB::connection();
        // MySQL applies this to the next transaction only, never to the later chat save.
        if ($db->transactionLevel() === 0 && $db->getDriverName() === 'mysql') {
            $db->statement('SET TRANSACTION READ ONLY');
        }

        return $db->transaction(fn () => $this->read($plan));
    }

    private function read(array $plan): ChatContext
    {
        $query = $this->query($plan);
        if ($plan['action'] === 'departments') {
            $ids = $query->pluck('id')->all();

            return ChatContext::department($this->workspace, $ids);
        }
        if ($plan['action'] === 'count') {
            $counts = (clone $query)->select('status')->selectRaw('COUNT(*) AS amount')
                ->groupBy('status')->with('statusRecord')->get()
                ->groupBy('status_label')->map(fn ($group) => (int) $group->sum('amount'))->all();

            return ChatContext::counts($this->workspace, $query->pluck('id')->all(), $counts);
        }
        $total = (clone $query)->count();
        if ($total === 0) {
            return ChatContext::counts($this->workspace, [], []);
        }
        if ($plan['due'] !== 'all' || $plan['action'] === 'list') {
            $query->orderBy('due_date');
        }
        $ids = $query->orderBy('id')->limit(self::LIMIT)->pluck('id')->all();
        abort_unless(count($ids) === min($total, self::LIMIT), 409);

        if ($plan['action'] === 'detail' && $total === 1) {
            $id = $ids[0];
            $scope = $plan['sheet'] === 'auto' ? "project:$id" : "sheet:$id:".$plan['sheet'];

            $question = $this->question;
            if ($plan['reference']) {
                // "S1" refers to the previous result, while "S-1" is a working paper.
                $question = trim(preg_replace('/\bS'.$plan['reference'].'\b/iu', '', $question), " []\t\n,.!?");
                if ($question === '') {
                    $question = $this->chat?->turns()->latest('id')->first(['question'])?->question ?? '';
                }
            }

            return ChatContext::detail($this->workspace, $scope, $question, $this->chat, $plan['tax_year'], $plan['reference']);
        }

        return ChatContext::matches($this->workspace, $ids, $total, $plan);
    }

    /** A fixed query on authorized project IDs. Values are bound by Eloquent. */
    private function query(array $plan): Builder
    {
        $query = Project::query()->whereKey($this->workspace->projects->keys()->all());
        if ($plan['project_id']) {
            $query->whereKey($plan['project_id']);
        }
        if ($plan['reference']) {
            $last = $this->chat?->turns()->latest('id')->first(['sources']);
            $url = $last?->sources['S'.$plan['reference']]['url'] ?? '';
            if (! preg_match('~^/projects/(\d+)[?#]~', $url, $matches)) {
                return $query->whereKey([]);
            }
            $query->whereKey((int) $matches[1]);
        }
        $clientIds = $this->workspace->projects->filter(fn ($project) => filled($project->client->name)
            && mb_stripos($this->question, $project->client->name) !== false)->pluck('client_id')->unique();
        if ($clientIds->isNotEmpty()) {
            $query->whereIn('client_id', $clientIds);
        }
        // A complete name in the question is more specific than a shortened model keyword.
        $normalize = static fn (string $text): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));
        $question = ' '.$normalize($this->question).' ';
        $named = $this->workspace->projects->filter(function ($project) use ($question, $normalize) {
            $name = $normalize(preg_replace('/\s*\(demo\)$/i', '', $project->name));

            return mb_strlen($name) >= 5 && str_contains($name, ' ') && str_contains($question, " $name ");
        });
        if ($named->isNotEmpty()) {
            $query->whereKey($named->keys()->all());
        }
        $terms = $named->isNotEmpty() ? [] : preg_split('/[^\p{L}\p{N}]+/u', $plan['keyword'], -1, PREG_SPLIT_NO_EMPTY);
        if (count($terms) > 12 || (! $terms && $named->isEmpty() && filled($plan['keyword']))) {
            return $query->whereKey([]);
        }
        foreach ($terms as $term) {
            $query->where(fn ($q) => $q->where('name', 'like', "%$term%")
                ->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%$term%")));
        }
        if ($plan['status'] === 'open' || ($plan['status'] === 'all' && $plan['due'] === 'overdue')) {
            $query->whereDoesntHave('statusRecord', fn ($q) => $q->whereIn('category', ['done', 'closed']));
        } elseif ($plan['status'] !== 'all') {
            $query->whereHas('statusRecord', fn ($q) => $q->where('category', $plan['status']));
        }
        $today = $this->workspace->today;
        match ($plan['due']) {
            'overdue' => $query->whereDate('due_date', '<', $today),
            'today' => $query->whereDate('due_date', $today),
            'next7' => $query->whereDate('due_date', '>', $today)->whereDate('due_date', '<=', $today->addDays(7)),
            'upcoming' => $query->whereDate('due_date', '>', $today),
            default => null,
        };
        if ($plan['tax_year'] || $plan['sheet'] !== 'auto') {
            $query->whereHas('workingPapers', function ($q) use ($plan) {
                $q->where('is_listed', true);
                if ($plan['tax_year']) {
                    $q->where('tax_year', $plan['tax_year']);
                }
                if ($plan['sheet'] !== 'auto') {
                    $q->where('index_code', WorkingPaper::SHEETS[$plan['sheet']]['index']);
                }
            });
        }

        return $query;
    }
}

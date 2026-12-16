<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TaxChatTurn;
use App\Models\TaxConversation;
use App\Services\AI\Chat\ChatContext;
use App\Services\AI\Chat\ChatDocuments;
use App\Services\AI\Chat\ChatSearch;
use App\Services\AI\Chat\ChatWorkspace;
use App\Services\AI\Chat\TaxChatStream;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class TaxChatController
{
    private const DOCUMENT_RULES = [
        'documents' => 'sometimes|array|min:1|max:5',
        'documents.*' => 'required|string|distinct|regex:/^[a-f0-9]{64}$/D',
    ];

    public function document(Request $request, int $project, string $file, string $signature): \Symfony\Component\HttpFoundation\Response
    {
        $documents = new ChatDocuments(new ChatWorkspace($request->user()), $project);

        return $documents->open($file, $signature);
    }

    private function workspace(Request $request): ChatWorkspace
    {
        $workspace = new ChatWorkspace($request->user());
        abort_unless((string) $workspace->id === $request->header('X-Chat-Workspace'), 409);

        return $workspace;
    }

    private function summary(TaxConversation $chat): array
    {
        return $chat->only('id', 'scope', 'title', 'pinned', 'archived', 'version') + ['updated' => $chat->updated_at->toISOString()];
    }

    private function turn(TaxChatTurn $turn): array
    {
        return $turn->only('id', 'question', 'answer', 'sources', 'model') + ['date' => $turn->created_at->toISOString()];
    }

    public function index(Request $request): JsonResponse
    {
        $workspace = $this->workspace($request);
        $history = $workspace->conversations()->latest('updated_at')->get()
            ->filter(fn ($chat) => $workspace->visible($chat))->map(fn ($chat) => $this->summary($chat))->values();

        return response()->json(['scopes' => $workspace->options, 'history' => $history])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $chat = $this->workspace($request)->find($id);

        return response()->json(['chat' => $this->summary($chat),
            'turns' => $chat->turns()->orderBy('id')->get()->map(fn ($t) => $this->turn($t)),
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $chat = $this->workspace($request)->find($id);
        if ($request->isMethod('delete')) {
            $chat->delete();

            return response()->json(['removed' => true]);
        }
        $changes = $request->validate([
            'title' => 'sometimes|required|string|max:100', 'archived' => 'sometimes|boolean', 'pinned' => 'sometimes|boolean',
        ]);
        $chat->update($changes);

        return response()->json($this->summary($chat));
    }

    public function preview(Request $request): JsonResponse
    {
        $workspace = $this->workspace($request);
        $values = $request->validate([
            'scope' => 'required|string|max:80', 'question' => 'required_with:documents|nullable|string|max:4000',
            'conversation' => 'nullable|uuid', 'include_documents' => 'sometimes|boolean', 'search' => 'sometimes|string|max:32768',
        ] + self::DOCUMENT_RULES);
        $scope = $values['scope'];
        $chat = isset($values['conversation']) ? $workspace->find($values['conversation']) : null;
        abort_if($chat && $chat->scope !== $scope, 403);
        $question = trim($values['question'] ?? '');
        $token = null;
        if ($scope === 'auto') {
            abort_if($question === '', 422);
            if (isset($values['search'])) {
                $token = $values['search'];
                $search = new ChatSearch($workspace, $question, $chat);
                $context = $search->execute($search->unseal($token));
            } else {
                [$context, $token] = $this->search($workspace, $chat, $question);
            }
        } else {
            $context = new ChatContext($workspace, $scope, $question, $chat);
        }

        $fingerprint = $context->fingerprint($workspace, $scope);
        $extra = [];
        if (($values['include_documents'] ?? false) || isset($values['documents'])) {
            $documents = ChatDocuments::forContext($workspace, $context);
            $extra['catalog'] = $documents?->catalog($question);
            if (isset($values['documents'])) {
                abort_unless($documents, 409);
                $packet = $documents->prepare($values['documents'], $fingerprint, $question, $chat);
                $fingerprint = $packet['fingerprint'];
                $extra['attachments'] = array_values(array_map(fn ($file) => Arr::only($file, ['id', 'name', 'scope', 'format', 'url']), $packet['manifest']));
            }
        }

        return response()->json(['search' => $token, 'sources' => $context->preview(), 'fingerprint' => $fingerprint] + $extra)
            ->header('Cache-Control', 'no-store');
    }

    private function search(ChatWorkspace $workspace, ?TaxConversation $chat, string $question): array
    {
        $search = new ChatSearch($workspace, $question, $chat);
        try {
            $plan = $search->plan();
        } catch (Throwable $e) {
            Log::warning('Kisantra AI tidak dapat memilih pencarian', ['type' => $e::class, 'file' => basename($e->getFile()), 'line' => $e->getLine(), 'code' => $e->getCode()]);
            abort(503, 'Pencarian otomatis belum tersedia.');
        }
        // Permissions or active workspace may have changed while waiting for the model.
        $current = new ChatWorkspace($workspace->user->fresh());
        abort_unless($current->id === $workspace->id && $current->projectMap('auto') === $workspace->projectMap('auto'), 409);
        if ($chat) {
            $latest = $current->find($chat->id);
            abort_if($latest->archived || $latest->version !== $chat->version, 409);
        }
        $fresh = new ChatSearch($current, $question, $chat);

        return [$fresh->execute($plan), $fresh->seal($plan)];
    }

    public function send(Request $request, TaxChatStream $assistant): StreamedResponse
    {
        $workspace = $this->workspace($request);
        $direct = $request->input('delivery') === 'direct';
        $values = $request->validate([
            'conversation' => 'present|nullable|uuid', 'version' => 'required|integer|min:0',
            'scope' => 'sometimes|string|max:80', 'question' => 'required|string|max:4000',
            'delivery' => 'sometimes|in:direct,review',
            'search' => $direct ? 'prohibited' : 'sometimes|string|max:32768',
            'confirmed' => $direct ? 'prohibited' : 'accepted',
            'fingerprint' => $direct ? 'prohibited' : 'required|string|size:64',
            'documents_confirmed' => $direct || ! $request->has('documents') ? 'prohibited' : 'accepted',
        ] + ($direct ? ['documents' => 'prohibited'] : self::DOCUMENT_RULES));
        $chat = $values['conversation'] ? $workspace->find($values['conversation']) : null;
        $scope = $values['scope'] ?? $chat?->scope ?? 'general';
        abort_if($chat && ($chat->scope !== $scope || $chat->archived), 403);
        abort_unless((int) $values['version'] === ($chat?->version ?? 0), 409);
        $question = trim($values['question']);
        if ($scope === 'auto' && $direct) {
            [$context] = $this->search($workspace, $chat, $question);
        } elseif ($scope === 'auto') {
            abort_unless(isset($values['search']), 409);
            $search = new ChatSearch($workspace, $question, $chat);
            $context = $search->execute($search->unseal($values['search']));
        } else {
            $context = new ChatContext($workspace, $scope, $question, $chat);
        }
        $packet = null;
        if (! $direct) {
            $hash = $context->fingerprint($workspace, $scope);
            if (isset($values['documents'])) {
                $documents = ChatDocuments::forContext($workspace, $context);
                abort_unless($documents, 409);
                $packet = $documents->prepare($values['documents'], $hash, $question, $chat);
                $hash = $packet['fingerprint'];
            }
            abort_unless(hash_equals($hash, $values['fingerprint']), 409);
        }

        return response()->stream(function () use ($workspace, $assistant, $chat, $question, $scope, $context, $packet) {
            $output = static function (array $event): void {
                echo json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                if (! app()->runningUnitTests()) {
                    if (ob_get_level()) {
                        @ob_flush();
                    }
                    flush();
                }
            };
            try {
                $output(['type' => 'start', 'sources' => $context->links()]);
                $answer = $assistant->answer($workspace->user, $context, $chat, $question, static function (string $delta) use ($output) {
                    $output(['type' => 'delta', 'text' => $delta]);
                    if (connection_aborted()) {
                        throw new RuntimeException('Koneksi ditutup.');
                    }
                }, $packet['parts'] ?? []);
                $answer = preg_replace_callback('/\[(S\d+)\]/', static fn ($m) => isset($context->data()[$m[1]]) ? $m[0] : '[rujukan tidak tersedia]', $answer);
                $sources = $context->links($answer);
                if ($packet && ! $sources) {
                    // Keep the project available for follow-ups even when only files were cited.
                    $sources = array_slice($context->links(), 0, 1, true);
                }
                $sources += ChatDocuments::citations($answer, $packet);
                // Re-check the workspace and any existing conversation after the external call.
                $current = new ChatWorkspace($workspace->user->fresh());
                abort_unless($current->id === $workspace->id && $current->projectMap($scope) === $workspace->projectMap($scope), 409);
                $saved = DB::transaction(function () use ($current, $chat, $question, $answer, $scope, $context, $sources) {
                    $record = $chat ? $current->find($chat->id, true) : $current->conversations()->make([
                        'workspace_id' => $current->id, 'user_id' => $current->user->id, 'scope' => $scope,
                        'title' => Str::limit(Str::squish($question), 64), 'pinned' => false, 'archived' => false, 'version' => 0,
                    ]);
                    abort_if($record->archived || $record->version !== ($chat?->version ?? 0), 409);
                    $record->project_map = ($record->project_map ?? []) + $context->projectMap();
                    $record->version++;
                    $record->save();
                    $turn = $record->turns()->create(['question' => $question, 'answer' => $answer,
                        'sources' => $sources, 'model' => config('services.openai.model')]);

                    return ['chat' => $this->summary($record), 'turn' => $this->turn($turn)];
                });
                $output(['type' => 'done'] + $saved);
            } catch (Throwable $e) {
                Log::warning('Percakapan Kisantra AI tidak selesai', ['type' => $e::class, 'code' => $e->getCode()]);
                $output(['type' => 'error']);
            }
        }, 200, ['Cache-Control' => 'no-cache, no-store, no-transform', 'Content-Type' => 'application/x-ndjson', 'X-Accel-Buffering' => 'no']);
    }
}

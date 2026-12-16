<?php

declare(strict_types=1);

namespace App\Services\AI\Chat;

use App\Models\TaxConversation;
use App\Models\User;
use Closure;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class TaxChatStream
{
    public const HISTORY = 8;

    public function answer(User $user, ChatContext $context, ?TaxConversation $chat, string $question, Closure $emit, array $parts = []): string
    {
        $messages = [];
        $recent = $chat?->turns()->latest('id')->limit(self::HISTORY)->get()->reverse() ?? [];
        foreach ($recent as $turn) {
            $messages[] = ['role' => 'user', 'content' => $turn->question];
            $messages[] = ['role' => 'assistant', 'content' => preg_replace('~\[(?:S\d+|F\d+(?:/[A-Z0-9]+)*)\]~', '', $turn->answer)];
        }
        $messages = $context->redact($messages);
        $text = json_encode($context->calendar() + [
            'sumber' => $context->data(), 'pertanyaan' => $context->redact([$question])[0],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $messages[] = ['role' => 'user', 'content' => $parts ? [['type' => 'input_text', 'text' => $text], ...$parts] : $text];
        $model = config('services.openai.model');
        $response = Http::withToken(config('services.openai.key'))->withoutRedirecting()
            ->accept('text/event-stream')->connectTimeout(6)->timeout(90)
            ->withOptions(['stream' => true, 'read_timeout' => 65])
            ->post('https://api.openai.com/v1/responses', [
                'model' => $model, 'store' => false, 'stream' => true, 'input' => $messages,
                ...($model === 'gpt-6.2-sol' ? ['reasoning' => ['effort' => 'low']] : []),
                'instructions' => file_get_contents(resource_path('ai/working-papers/tax_chat.md'))."\n".ApplicationGuide::instructions($user),
                'max_output_tokens' => 5000,
            ]);
        if (! $response->successful()) {
            throw new RuntimeException('Koneksi model gagal.', $response->status());
        }

        $stream = $response->toPsrResponse()->getBody();
        $answer = '';
        try {
            while (! $stream->eof()) {
                $line = Utils::readLine($stream);
                if (! str_starts_with($line, 'data:')) {
                    continue;
                }
                $data = trim(substr($line, 5));
                if ($data === '[DONE]') {
                    break;
                }
                $event = json_decode($data, true, 64, JSON_THROW_ON_ERROR);
                $type = $event['type'] ?? '';
                if ($type === 'response.output_text.delta' && is_string($event['delta'] ?? null)) {
                    $answer .= $event['delta'];
                    $emit($event['delta']);
                } elseif ($type === 'response.completed' && ($event['response']['status'] ?? '') === 'completed' && filled($answer)) {
                    return trim($answer);
                } elseif (in_array($type, ['error', 'response.incomplete', 'response.failed'], true)) {
                    break;
                }
            }
        } finally {
            $stream->close();
        }

        throw new RuntimeException('Jawaban tidak lengkap.');
    }
}

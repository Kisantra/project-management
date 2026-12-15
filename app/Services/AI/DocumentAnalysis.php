<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class DocumentAnalysis
{
    public static function pdf(string $filename, string $bytes): array
    {
        return [
            'type' => 'input_file', 'filename' => $filename, 'detail' => 'high',
            'file_data' => 'data:application/pdf;base64,'.base64_encode($bytes),
        ];
    }

    public static function instructions(string $name): string
    {
        $prompt = File::get(resource_path("ai/working-papers/{$name}.md"));
        if (in_array($name, ['response_draft', 'readiness', 'data_requests', 'incoming', 'risk_review'], true)) {
            // Share the finance review standards, without the separate three-section review format.
            $prompt = explode("\nPenyajian", self::instructions('finance'), 2)[0]."\n".$prompt;
        }

        return $prompt;
    }

    public static function request(string $name, array $parts, array $schema): array
    {
        $model = config('services.openai.model');
        $response = Http::withToken(config('services.openai.key'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(6)->timeout(65)
            ->post('https://api.openai.com/v1/responses', [
                'model' => $model,
                ...($model === 'gpt-6.2-sol' ? ['reasoning' => ['effort' => 'low']] : []),
                'store' => false,
                'instructions' => self::instructions($name),
                'input' => [['role' => 'user', 'content' => $parts]],
                'max_output_tokens' => 16000,
                'text' => ['format' => [
                    'type' => 'json_schema', 'name' => $name, 'strict' => true, 'schema' => $schema,
                ]],
            ]);

        if (! $response->successful() || $response->json('status') !== 'completed') {
            throw new RuntimeException('Analisis dokumen tidak selesai.', $response->status());
        }
        $content = collect($response->json('output'))->where('type', 'message')->pluck('content')->collapse();
        if ($content->count() !== 1 || ($content->first()['type'] ?? null) !== 'output_text') {
            throw new RuntimeException('Respons tidak dapat digunakan.');
        }

        return json_decode($content->first()['text'], true, 12, JSON_THROW_ON_ERROR);
    }
}

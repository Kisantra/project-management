<?php

declare(strict_types=1);

namespace App\Services\AI;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

final class WorkingPaperAssistant
{
    public const SECTIONS = [
        'A-1' => ['Fakta tercatat', 'Perlu dikonfirmasi', 'Langkah berikutnya'],
        'T-1' => ['Dukungan bukti', 'Celah argumentasi', 'Saran perbaikan'],
        'R-1' => ['Pokok kasus', 'Perhatian pimpinan', 'Tindak lanjut'],
    ];

    public static function instructions(string $sheet): string
    {
        if (! isset(self::SECTIONS[$sheet])) {
            throw new RuntimeException('Unsupported working paper');
        }

        $path = resource_path('ai/working-papers');

        return File::get($path.'/finance.md')."\n\n".File::get($path.'/'.$sheet.'.md');
    }

    /** @return array{sections: array, model: string, tokens: int} */
    public function generate(array $input): array
    {
        $sheet = $input['lembar'];
        $sources = array_keys($input['sumber']);
        $model = config('services.openai.model');
        $sol = $model === 'gpt-6.2-sol';
        $part = [
            'type' => 'object', 'additionalProperties' => false,
            'properties' => [
                'text' => ['type' => 'string'],
                'sources' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 12, 'items' => ['type' => 'string', 'enum' => $sources]],
            ],
            'required' => ['text', 'sources'],
        ];
        $keys = ['main', 'review', 'next'];
        $parts = array_fill_keys($keys, $part);
        $parts['main']['properties']['headline'] = ['type' => 'string'];
        $parts['main']['required'][] = 'headline';
        if ($sheet === 'T-1') {
            // Keep proposed client wording separate from the staff's verification instructions.
            $parts['next']['properties']['draft'] = ['type' => 'string'];
            $parts['next']['required'][] = 'draft';
        }
        $response = Http::withToken(config('services.openai.key'))->acceptJson()
            ->withoutRedirecting()->connectTimeout(6)->timeout(60)
            ->post('https://api.openai.com/v1/responses', [
                'model' => $model,
                ...($sol ? ['reasoning' => ['effort' => 'medium']] : []),
                'store' => false,
                'instructions' => self::instructions($sheet),
                'input' => json_encode($input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                // Sol's token budget also covers internal reasoning.
                'max_output_tokens' => $sol ? 4096 : 1500,
                'text' => ['format' => [
                    'type' => 'json_schema', 'name' => 'working_paper_review', 'strict' => true,
                    'schema' => [
                        'type' => 'object', 'additionalProperties' => false,
                        'properties' => $parts, 'required' => $keys,
                    ],
                ]],
            ]);

        if (! $response->successful() || $response->json('status') !== 'completed') {
            throw new RuntimeException('OpenAI request incomplete', $response->status());
        }
        $content = collect($response->json('output'))->where('type', 'message')->pluck('content')->collapse();
        if ($content->count() !== 1 || $content->first()['type'] !== 'output_text') {
            throw new RuntimeException('No review returned');
        }
        $parsed = json_decode($content->first()['text'], true, 12, JSON_THROW_ON_ERROR);
        $validation = Validator::make(['result' => $parsed], [
            'result' => ['required', 'array:main,review,next', 'required_array_keys:main,review,next'],
            'result.main' => ['array:text,sources,headline'],
            'result.main.headline' => ['required', 'string', 'max:220'],
            'result.review' => ['array:text,sources'],
            'result.next' => [$sheet === 'T-1' ? 'array:text,sources,draft' : 'array:text,sources'],
            'result.next.draft' => $sheet === 'T-1' ? ['required', 'string', 'max:1000'] : ['prohibited'],
            'result.*.text' => ['required', 'string', 'max:1600'],
            'result.*.sources' => ['required', 'array', 'min:1', 'max:12'],
            'result.*.sources.*' => ['required', 'string', Rule::in($sources)],
        ]);
        if ($validation->fails() || ! $this->hasPrimarySources($sheet, $parsed)) {
            throw new RuntimeException('Review does not match its sources');
        }

        $sections = [];
        foreach ($keys as $index => $key) {
            $item = $parsed[$key];
            $prose = implode("\n", [$item['headline'] ?? '', $item['text'], $item['draft'] ?? '']);
            $pattern = $sheet === 'R-1' ? '/\b(?:[A-Z]-\d+|Poin \d+)\b/i' : '/\b[A-Z]-\d+\b/i';
            preg_match_all($pattern, $prose, $references);
            $unknown = array_diff(array_map('strtolower', $references[0]), array_map('strtolower', $sources));
            $amount = preg_match('/\b(?:Rp\.?\s*(?=\d)|(?:rupiah|juta|miliar|triliun)\b|\d{1,3}(?:[.,]\d{3})+\b|\d{5,})/iu', $prose);
            if ($unknown || ($sheet === 'R-1' && $amount)) {
                throw new RuntimeException('Unknown reference');
            }
            $sections[] = [
                'title' => self::SECTIONS[$sheet][$index],
                'headline' => trim($item['headline'] ?? ''),
                'text' => trim($item['text']),
                'draft' => trim($item['draft'] ?? ''),
                'sources' => array_values(array_unique($item['sources'])),
            ];
        }

        return ['sections' => $sections, 'model' => $response->json('model'), 'tokens' => (int) $response->json('usage.total_tokens')];
    }

    private function hasPrimarySources(string $sheet, array $result): bool
    {
        $main = $result['main']['sources'];

        return match ($sheet) {
            'A-1' => in_array('A-1', $main, true),
            'T-1' => ! array_diff(['T-1', 'A-1'], $main),
            'R-1' => in_array('R-1', $result['review']['sources'], true)
                && collect($main)->contains(fn (string $source) => str_starts_with($source, 'Poin ')),
        };
    }
}

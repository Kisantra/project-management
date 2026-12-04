<?php

namespace App\Services\Projects;

use App\Models\WorkingPaperIssueExplanation;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class AnalysisNotes
{
    private readonly HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(-1)->allowLinkSchemes(['https', 'http', 'mailto']);
        foreach (['p', 'div', 'br', 'strong', 'b', 'em', 'i', 'ol', 'ul', 'li'] as $tag) {
            $config = $config->allowElement($tag);
        }
        $this->sanitizer = new HtmlSanitizer($config->allowElement('a', ['href'])->blockElement('span'));
    }

    /** Old revisions contain plain text, including literal angle brackets and newlines. */
    public function displayField(array $point, string $field): string
    {
        $markup = $point['analysis_markup'][$field] ?? null;

        return $markup === null
            ? preg_replace('/\R/u', '<br>', e($point[$field] ?? ''))
            : $this->sanitizer->sanitize($markup);
    }

    public function forDisplay(array $point): array
    {
        $html = [];
        foreach (WorkingPaperIssueExplanation::FIELDS as $field => $label) {
            $html[$field] = $this->displayField($point, $field);
        }

        return $html;
    }

    public function forStorage(array $values): array
    {
        $notes = [];
        $markup = [];
        foreach (WorkingPaperIssueExplanation::FIELDS as $field => $label) {
            $html = $this->sanitizer->sanitize($values[$field] ?? '');
            $withBreaks = preg_replace('~<br\s*/?>|</(?:div|p|li)>~i', "\n", $html);
            $text = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = trim(str_replace("\u{00a0}", ' ', $text));
            if (mb_strlen($text) > 15000) {
                throw ValidationException::withMessages(["form.$field" => "$label maksimal 15.000 karakter."]);
            }
            $notes[$field] = $text === '' ? null : $text;
            if ($text !== '') {
                $markup[$field] = $html;
            }
        }

        return $notes + ['analysis_markup' => $markup ?: null];
    }
}

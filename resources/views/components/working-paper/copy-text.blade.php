@props(['text', 'label'])
<button type="button" {{ $attributes->class('wp-ai-copy') }} data-copy="{{ $text }}"
    x-data="{ feedback: '', timer: null }"
    x-on:click="async () => {
        clearTimeout(timer)
        try {
            await navigator.clipboard.writeText($el.dataset.copy)
            feedback = 'Tersalin'
        } catch {
            feedback = 'Salin manual'
        }
        timer = setTimeout(() => feedback = '', 2500)
    }">
    <x-heroicon-o-clipboard-document aria-hidden="true" x-show="feedback !== 'Tersalin'"/>
    <x-heroicon-o-check aria-hidden="true" x-cloak x-show="feedback === 'Tersalin'"/>
    <span aria-live="polite" x-text="feedback || @js($label)">{{ $label }}</span>
</button>

@props(['workspace'])

<span class="kis-workspace-avatar" data-tone="{{ $workspace->id % 4 }}" aria-hidden="true">
    {{ \App\Support\Ui\ClientAvatar::initials($workspace->name) }}
    @if ($workspace->avatar_path)
        <img src="{{ route('workspace.avatar', $workspace->avatar_path) }}" alt="" loading="lazy" decoding="async" x-on:error="$el.hidden = true">
    @endif
</span>

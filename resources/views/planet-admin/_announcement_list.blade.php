@forelse ($announcements as $a)
    <article style="padding:.9rem 0;{{ $loop->first ? '' : 'border-top:1px solid rgba(255,255,255,.08);' }}overflow-wrap:anywhere;">
        <h2 style="margin:0;">{{ $a->title }}</h2>
        <div class="kx-muted kx-small">
            {{ $a->created_at->format('d/m/Y H:i') }}@if ($a->author) · {{ $a->author->name }}@endif
            @if ($canDelete) · {{ trans_choice('planet_admin.recipients', $a->recipients_count, ['n' => $a->recipients_count]) }}@if ($a->sent_by_email), {{ __('planet_admin.by_email') }}@endif @endif
        </div>
        <p style="margin:.5rem 0 0;line-height:1.55;">{!! nl2br(e($a->body)) !!}</p>
        @if ($canDelete)
            <form method="POST" action="{{ route('planet-admin.announcements.destroy', [$chapter, $a]) }}" style="margin-top:.6rem;"
                  onsubmit="return confirm(@js(__('planet_admin.announcement_delete_confirm')))">
                @csrf
                @method('DELETE')
                <button type="submit" class="kx-btn kx-btn-sm kx-btn-danger">{{ __('planet_admin.delete') }}</button>
            </form>
        @endif
    </article>
@empty
    <p class="kx-muted">{{ __('planet_admin.announcements_empty') }}</p>
@endforelse
{{ $announcements->links() }}

{{-- Casella "accetto lo Statuto": vedi App\Services\Statute.
     Non mostra nulla finché la pagina CMS "statuto" non è pubblicata.
     Uso: <x-statute-consent /> dentro il <form>, oppure con testi tradotti
     <x-statute-consent :text="'... :link'" :link="'...'" /> --}}
@props(['text' => __('statute.consent'), 'link' => __('statute.link')])

@php($statutePage = \App\Services\Statute::page())
@if($statutePage)
    @php($statuteHash = \App\Services\Statute::hash($statutePage))
    @php($statuteParts = explode(':link', $text, 2))
    <label style="display:flex;align-items:flex-start;gap:.6rem;margin:1rem 0 0;font-size:.8rem;font-weight:500;line-height:1.5;letter-spacing:0;color:rgba(224,235,243,.92);cursor:pointer">
        <input type="checkbox" name="{{ \App\Services\Statute::FIELD }}" value="{{ $statuteHash }}" required
               @checked(old(\App\Services\Statute::FIELD) === $statuteHash)
               style="flex-shrink:0;width:1.05rem;height:1.05rem;margin:.1rem 0 0;accent-color:#8bc53f">
        <span>{{ $statuteParts[0] }}<a href="{{ route('page.show', \App\Services\Statute::PAGE_SLUG) }}" target="_blank" rel="noopener" style="color:#9ad84a;text-decoration:underline;text-underline-offset:3px">{{ $link }}</a>{{ $statuteParts[1] ?? '' }}</span>
    </label>
@endif

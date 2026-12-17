{{-- Presentazione calda: chiedi a un contatto in comune di presentarti a $user. Tema chiaro (pagina profilo). --}}
@php
    $kmSvc = app(\App\Services\KMatch\KMatchService::class);
    $kmMutual = \App\Services\KMatch\KMatchService::enabled() && $kmSvc->canRequestIntroduction(auth()->id(), $user->id)
        ? $kmSvc->mutualConnections(auth()->id(), $user->id, 20)
        : collect();
    $kmFirst = explode(' ', trim((string) $user->name))[0];
    $kmUid = 'kmi' . uniqid();
@endphp
@if ($kmMutual->isNotEmpty())
    <div class="km-panel p-6">
        <h3 class="text-sm font-semibold uppercase tracking-[0.18em] text-stone-500">{{ __('kmatch_intro.box_title') }}</h3>
        <p style="margin:.6rem 0 .8rem;font-size:.9rem;color:#57534e;line-height:1.5;">{{ __('kmatch_intro.box_help', ['name' => $kmFirst]) }}</p>
        <form method="POST" action="{{ route('kmatch.introductions.store') }}" style="display:grid;gap:.6rem;">
            @csrf
            <input type="hidden" name="target_id" value="{{ $user->id }}">
            <label for="{{ $kmUid }}-who" style="font-size:.8rem;font-weight:600;color:#44403c;">{{ __('kmatch_intro.box_who') }}</label>
            <select id="{{ $kmUid }}-who" name="introducer_id" required style="width:100%;border:1px solid #d6d3d1;border-radius:12px;padding:.55rem .7rem;font-size:.9rem;">
                @foreach ($kmMutual as $friend)
                    <option value="{{ $friend->id }}">{{ $friend->name }}</option>
                @endforeach
            </select>
            <label for="{{ $kmUid }}-msg" style="font-size:.8rem;font-weight:600;color:#44403c;">{{ __('kmatch_intro.box_message') }}</label>
            <textarea id="{{ $kmUid }}-msg" name="message" rows="3" maxlength="1000" style="width:100%;border:1px solid #d6d3d1;border-radius:12px;padding:.55rem .7rem;font-size:.9rem;">{{ __('kmatch_intro.box_default', ['name' => $kmFirst]) }}</textarea>
            <button type="submit" style="justify-self:start;background:#8bc53f;color:#04210f;border:0;border-radius:999px;padding:.55rem 1.1rem;font-weight:700;font-size:.9rem;cursor:pointer;">{{ __('kmatch_intro.box_submit') }}</button>
        </form>
    </div>
@endif

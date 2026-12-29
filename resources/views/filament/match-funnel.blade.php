{{-- Percorso dei match: match inviati → incontri → voti alti → primi passi scritti → mantenuti --}}
@php
    $labels = ['sent' => 'K-Meet inviati', 'met' => 'Incontri fatti', 'good' => 'Voto 4 o 5', 'steps' => 'Primi passi scritti', 'kept' => 'Primi passi mantenuti'];
@endphp
<x-filament-widgets::widget>
    <x-filament::section heading="Il percorso dei K-Meet" description="Contato per coppia. La percentuale è sul numero di K-Meet inviati.">
        <div style="display:grid;gap:1.25rem;">
            @foreach ($periods as $period => $n)
                <div>
                    <div style="font-size:.8rem;font-weight:700;opacity:.7;margin-bottom:.5rem;">{{ $period }}</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.75rem;">
                        @foreach ($labels as $key => $label)
                            @php($share = $n['sent'] > 0 && $n[$key] !== null ? (int) round(100 * $n[$key] / $n['sent']) : 0)
                            <div>
                                <div style="font-size:1.5rem;font-weight:700;line-height:1.2;">{{ $n[$key] ?? '—' }}
                                    @if ($key !== 'sent' && $n[$key] !== null && $n['sent'] > 0)<span style="font-size:.85rem;font-weight:600;opacity:.65;">{{ $share }}%</span>@endif
                                </div>
                                <div style="font-size:.8rem;opacity:.75;">{{ $label }}</div>
                                <div style="height:6px;border-radius:99px;background:rgba(128,128,128,.2);margin-top:.4rem;overflow:hidden;">
                                    <div style="height:100%;width:{{ $key === 'sent' && $n['sent'] > 0 ? 100 : $share }}%;background:#8bc53f;"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
            @if ($periods['Da sempre']['steps'] === null)
                <div style="font-size:.8rem;opacity:.7;">I primi passi si contano quando accendi "Primo passo dopo il 1:1" in Feature flags.</div>
            @endif
            @if ($silent->isNotEmpty())
                <details style="font-size:.85rem;">
                    <summary style="cursor:pointer;font-weight:600;">Primi passi di cui l'altra persona non ha saputo più nulla ({{ $silent->count() }})</summary>
                    <ul style="margin-top:.5rem;display:grid;gap:.35rem;">
                        @foreach ($silent as $c)
                            <li><strong>{{ $c->author?->name ?? '—' }}</strong> per {{ $c->recipient?->name ?? '—' }}, entro il {{ $c->due_on->format('d/m/Y') }}: “{{ $c->text }}”</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

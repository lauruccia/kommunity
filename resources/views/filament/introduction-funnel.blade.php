{{-- Presentazioni: proposte → accettate → incontri → referenze --}}
@php
    $labels = ['proposed' => 'Proposte', 'accepted' => 'Accettate', 'met' => 'Si sono incontrati', 'referral' => 'Nata una referenza'];
@endphp
<x-filament-widgets::widget>
    <x-filament::section heading="Le presentazioni" description="Presentazioni chieste o proposte dai membri. La percentuale è sul numero di presentazioni proposte.">
        <div style="display:grid;gap:1.25rem;">
            @foreach ($periods as $period => $n)
                <div>
                    <div style="font-size:.8rem;font-weight:700;opacity:.7;margin-bottom:.5rem;">{{ $period }}</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.75rem;">
                        @foreach ($labels as $key => $label)
                            @php($share = $n['proposed'] > 0 ? (int) round(100 * $n[$key] / $n['proposed']) : 0)
                            <div>
                                <div style="font-size:1.5rem;font-weight:700;line-height:1.2;">{{ $n[$key] }}
                                    @if ($key !== 'proposed' && $n['proposed'] > 0)<span style="font-size:.85rem;font-weight:600;opacity:.65;">{{ $share }}%</span>@endif
                                </div>
                                <div style="font-size:.8rem;opacity:.75;">{{ $label }}</div>
                                <div style="height:6px;border-radius:99px;background:rgba(128,128,128,.2);margin-top:.4rem;overflow:hidden;">
                                    <div style="height:100%;width:{{ $share }}%;background:#8bc53f;"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>

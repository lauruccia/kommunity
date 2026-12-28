{{-- Cosa funziona: percorso degli iscritti e uso delle funzioni (App\Services\FeatureUsage) --}}
@php
    $verdicts = [
        'used'    => ['Usata', '#15803d'],
        'low'     => ['Poco usata', '#b45309'],
        'stopped' => ['Ferma', '#b91c1c'],
        'never'   => ['Mai usata', '#b91c1c'],
        'early'   => ['Presto per dirlo', '#1d4ed8'],
        'unknown' => ['Non si misura', '#6b7280'],
        'off'     => ['Spenta', '#6b7280'],
    ];
    $tables = [
        ['Le funzioni con interruttore', "Persone diverse che l'hanno usata, contate su {$active} membri visti negli ultimi 30 giorni. In alto quelle che chiedono una decisione.", $features],
        ['Le funzioni di base', 'Sempre presenti, senza interruttore.', $basics],
    ];
@endphp
<x-filament-panels::page>
    <style>
        .fu-step{display:grid;grid-template-columns:minmax(0,15rem) minmax(0,1fr) 6rem;gap:.35rem 1rem;align-items:center;padding:.7rem 0;border-top:1px solid rgba(128,128,128,.2)}
        .fu-step:first-child{border-top:0}
        .fu-bar{height:.6rem;border-radius:99px;background:rgba(128,128,128,.2);overflow:hidden}
        .fu-bar>div{height:100%;background:#8bc53f}
        .fu-more{grid-column:1/-1;font-size:.85rem}
        .fu-more summary{cursor:pointer;font-weight:600}
        .fu-people{display:grid;grid-template-columns:repeat(auto-fill,minmax(15rem,1fr));gap:.35rem 1rem;margin-top:.6rem}
        .fu-table{width:100%;border-collapse:collapse;font-size:.875rem}
        .fu-table th{text-align:left;font-weight:600;padding:.5rem .6rem;opacity:.7;white-space:nowrap}
        .fu-table td{padding:.6rem;border-top:1px solid rgba(128,128,128,.2);vertical-align:top}
        .fu-tag{display:inline-block;border-radius:99px;padding:.12rem .6rem;color:#fff;font-size:.75rem;font-weight:600;white-space:nowrap}
        @media (max-width:640px){
            .fu-step{grid-template-columns:minmax(0,1fr) auto}
            .fu-step .fu-bar{grid-column:1/-1;grid-row:2}
            .fu-table thead{display:none}
            .fu-table tr{display:block;border-top:1px solid rgba(128,128,128,.2);padding:.6rem 0}
            .fu-table td{display:block;border:0;padding:.12rem 0}
            .fu-table td[data-label]::before{content:attr(data-label) ": ";opacity:.7}
        }
    </style>

    <x-filament::section heading="Il percorso di chi si iscrive" description="La barra dice quante persone hanno fatto quel passo. Sotto trovi chi è fermo lì, cioè chi ha fatto tutti i passi prima ma non questo.">
        <div>
            @foreach ($journey as $step)
                <div class="fu-step">
                    <strong>{{ $step['name'] }}</strong>
                    <div class="fu-bar"><div style="width:{{ $step['share'] }}%"></div></div>
                    <span style="text-align:right;white-space:nowrap;"><strong>{{ $step['count'] }}</strong> <span style="opacity:.65;">{{ $step['share'] }}%</span></span>
                    @if ($step['stuck'] > 0)
                        <details class="fu-more">
                            <summary>{{ $step['stuck'] === 1 ? '1 persona ferma qui' : $step['stuck'] . ' persone ferme qui' }}</summary>
                            <div style="margin-top:.4rem;opacity:.8;">{{ $step['hint'] }}</div>
                            <div class="fu-people">
                                @foreach ($step['people'] as $person)
                                    <div>
                                        @if ($person->memberProfile)
                                            <a href="{{ \App\Filament\Resources\MemberProfiles\MemberProfileResource::getUrl('edit', ['record' => $person->memberProfile->id]) }}" style="text-decoration:underline;">{{ $person->name }}</a>
                                        @else
                                            {{ $person->name }}
                                        @endif
                                        <span style="opacity:.65;">{{ $person->last_seen_at ? 'ultimo accesso ' . $person->last_seen_at->format('d/m/Y') : 'nessun accesso' }}</span>
                                    </div>
                                @endforeach
                            </div>
                            @if ($step['stuck'] > $step['people']->count())
                                <div style="margin-top:.5rem;opacity:.7;">E altre {{ $step['stuck'] - $step['people']->count() }}. In alto chi è entrato più di recente.</div>
                            @endif
                        </details>
                    @endif
                </div>
            @endforeach
        </div>
    </x-filament::section>

    @foreach ($tables as [$heading, $description, $rows])
        <x-filament::section :heading="$heading" :description="$description">
            <table class="fu-table">
                <thead><tr><th>Funzione</th><th>Esito</th><th>Ultimi 30 giorni</th><th>30 giorni prima</th><th>Ultimo uso</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>
                                <strong>{{ $row['name'] }}</strong>
                                @if ($row['trial'])<span style="opacity:.7;">(in prova, non per tutti)</span>@endif
                                @if ($row['note'] !== '' && $row['verdict'] !== 'off')<div style="opacity:.7;font-size:.82rem;">{{ $row['note'] }}</div>@endif
                            </td>
                            <td><span class="fu-tag" style="background:{{ $verdicts[$row['verdict']][1] }};">{{ $verdicts[$row['verdict']][0] }}</span></td>
                            @if ($row['now'] === null)
                                <td></td><td></td><td></td>
                            @else
                                <td data-label="Ultimi 30 giorni">{{ $row['now'] }} {{ $row['now'] === 1 ? 'persona' : 'persone' }} <span style="opacity:.65;">({{ $row['share'] }}%)</span></td>
                                <td data-label="30 giorni prima">{{ $row['before'] }}</td>
                                <td data-label="Ultimo uso">{{ $row['last']?->format('d/m/Y') ?? 'mai' }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endforeach

    @if (($gifts['Inviti mandati'] ?? 0) > 0 || ($gifts['Non scrivermi più'] ?? 0) > 0)
        <x-filament::section heading="Regala un incontro" description="Le persone non iscritte invitate per email da quando esiste la funzione. Gli inviti senza iscrizione escono dal conto dopo circa sei mesi. &quot;Aperti&quot; è una stima: alcuni programmi di posta aprono i link da soli.">
            <div class="fu-people">
                @foreach ($gifts as $label => $number)
                    <div><strong style="font-size:1.3rem;">{{ $number }}</strong> {{ $label }}</div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>

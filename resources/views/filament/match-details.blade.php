{{-- Dettaglio di una coppia K-Match (Match da approvare e Confronto calcoli) --}}
<div style="display:grid;gap:1.1rem;font-size:.9rem;line-height:1.55;">
    <div>
        <strong>Affinità {{ $record->score }}%</strong>
        @if ($sides)
            <div>Quanto serve a {{ $nameA }}: {{ $sides[0] }}% · a {{ $nameB }}: {{ $sides[1] }}%</div>
        @endif
        <div>Punti: {{ $points }}</div>
    </div>
    @foreach ([[$nameA, $reasonsA], [$nameB, $reasonsB]] as [$name, $reasons])
        <div>
            <strong>Cosa leggerebbe {{ $name }}</strong>
            <ul style="list-style:disc;padding-left:1.2rem;margin-top:.3rem;">
                @forelse ($reasons as $reason)
                    <li>{{ $reason }}</li>
                @empty
                    <li>Nessun motivo da mostrare.</li>
                @endforelse
            </ul>
        </div>
    @endforeach
    @if ($record->admin_note)
        <div><strong>Nota interna</strong><br>{{ $record->admin_note }}</div>
    @endif
    <div style="opacity:.7;">Calcolato il {{ $record->created_at?->format('d/m/Y') }}</div>
</div>

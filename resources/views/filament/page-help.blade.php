{{-- Spiegazione in alto nelle pagine dell'admin. I testi stanno in App\Filament\Support\AdminHelp. --}}
<x-filament::section
    heading="A cosa serve questa pagina"
    icon="heroicon-o-information-circle"
    compact
    collapsible
    persist-collapsed
    :collapse-id="'aiuto-' . $id"
>
    <div style="font-size:.875rem;line-height:1.55;max-width:70rem;">
        <p>{{ $help[0] }}</p>
        @if (count($help) > 1)
            <ul style="list-style:disc;padding-left:1.2rem;margin-top:.45rem;">
                @foreach (array_slice($help, 1) as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</x-filament::section>

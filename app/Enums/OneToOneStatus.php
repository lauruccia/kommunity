<?php

namespace App\Enums;

enum OneToOneStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Rescheduled = 'rescheduled';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case Expired = 'expired';

    public function label(): string
    {
        $fallback = match ($this) {
            self::Pending => 'In attesa',
            self::Accepted => 'Accettato',
            self::Declined => 'Rifiutato',
            self::Rescheduled => 'Riprogrammato',
            self::Cancelled => 'Annullato',
            self::Completed => 'Completato',
            self::Expired => 'Scaduta',
        };
        $key = 'oto.status.' . $this->value;
        $text = function_exists('__') ? __($key) : $key;

        return is_string($text) && $text !== $key ? $text : $fallback;
    }

    /**
     * Colore unico dello stato in tutto il sito (Agenda, pagina 1:1, dashboard, K-Match):
     * giallo = in attesa, verde = confermato, blu = fatto, grigio = chiuso.
     *
     * @return array{0:string,1:string,2:string} [testo, sfondo, bordo]
     */
    public function tone(): array
    {
        return match ($this) {
            self::Pending, self::Rescheduled => ['#FCD34D', 'rgba(245,158,11,.14)', 'rgba(245,158,11,.36)'],
            self::Accepted => ['#B5E27A', 'rgba(139,197,63,.15)', 'rgba(139,197,63,.40)'],
            self::Completed => ['#93C5FD', 'rgba(96,165,250,.15)', 'rgba(96,165,250,.38)'],
            self::Declined, self::Cancelled, self::Expired => ['#CBD5E1', 'rgba(148,163,184,.12)', 'rgba(148,163,184,.28)'],
        };
    }

    /** Stile inline pronto per una pillola di stato. */
    public function pillStyle(): string
    {
        [$c, $bg, $b] = $this->tone();

        return "background:{$bg};border-color:{$b};color:{$c};";
    }

    /** Variabili CSS usate da .km-oto-status (Agenda). */
    public function cssVars(): string
    {
        [$c, $bg, $b] = $this->tone();

        return "--status-bg:{$bg};--status-color:{$c};--status-border:{$b};";
    }

    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case) => [$case->value => $case->label()])
            ->all();
    }
}

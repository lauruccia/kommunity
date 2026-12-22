<?php

namespace App\Services;

use App\Models\Page;
use App\Models\StatuteVersion;

/**
 * Accettazione dello Statuto in registrazione e candidatura.
 *
 * Il testo è la pagina CMS con slug "statuto". Finché la pagina non è
 * pubblicata (o è vuota) la casella non compare e non è richiesta.
 */
class Statute
{
    public const PAGE_SLUG = 'statuto';

    /** Campo del form: il suo valore è l'impronta del testo mostrato. */
    public const FIELD = 'statute_accepted';

    public static function page(): ?Page
    {
        $page = Page::query()
            ->where('slug', self::PAGE_SLUG)
            ->where('is_published', true)
            ->first();

        return $page && self::hasText($page->content) ? $page : null;
    }

    public static function isActive(): bool
    {
        return self::page() !== null;
    }

    public static function hash(Page $page): string
    {
        return hash('sha256', $page->title . "\n" . $page->content);
    }

    /**
     * Regole di validazione. L'impronta deve essere quella del testo attuale:
     * se lo Statuto cambia mentre il form è aperto va riletto e riaccettato.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(?Page $page): array
    {
        return $page ? [self::FIELD => ['required', 'string', 'in:' . self::hash($page)]] : [];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            self::FIELD . '.required' => __('statute.required'),
            self::FIELD . '.string'   => __('statute.required'),
            self::FIELD . '.in'       => __('statute.changed'),
        ];
    }

    /**
     * Dati da salvare su utente o candidatura dopo la validazione.
     *
     * @return array{statute_accepted_at?: \Illuminate\Support\Carbon, statute_version_id?: int}
     */
    public static function acceptance(?Page $page): array
    {
        if (! $page) {
            return [];
        }

        $version = StatuteVersion::query()->firstOrCreate(
            ['hash' => self::hash($page)],
            ['title' => $page->title, 'content' => $page->content],
        );

        return [
            'statute_accepted_at' => now(),
            'statute_version_id'  => $version->id,
        ];
    }

    private static function hasText(?string $html): bool
    {
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\s\x{00A0}\x{200B}]+/u', '', $text) !== '';
    }
}

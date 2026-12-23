<?php

namespace App\Services\KMatch;

/**
 * Legge i testi del profilo a regole (nessun servizio esterno): riconosce l'ambito di lavoro
 * anche quando due persone usano parole diverse ("impresa edile" / "ristrutturo appartamenti")
 * e distingue quello che una persona offre da chi vuole incontrare.
 *
 * Per insegnare una parola nuova basta aggiungerla all'ambito giusto in TOPICS.
 */
class ProfileTopics
{
    /** ambito => inizi di parola o espressioni (regex, minuscolo) */
    private const TOPICS = [
        'edilizia'       => 'edil[ei]|edilizi|ristruttur(?!azion\w* (?:del debito|aziendal|d.impresa|societari))|costruzioni|costruttor|impres\w+ di costruzion|cantier|cartongess|cappott\w+ termic|general contractor|serrament|infiss|muratur',
        'progettazione'  => 'architett|geometr[ai]|ingegner\w* (?:civil|edil|struttur)|interior design|home staging|catast|direzione lavori|studi\w* tecnic|progettazion\w+ (?:d.interni|di interni|architetton|edil|struttur)',
        'arredo'         => 'arred|falegnam|mobili su misura|tappezz|cucine su misura',
        'immobiliare'    => 'immobiliar|property manag|affitti brevi|compravendit\w+ (?:di )?(?:cas|immobil)|vendita (?:di )?(?:cas[ae]|immobili)|real estate',
        'impianti'       => 'impiantist|impianti (?:elettric|idraulic|termic|fotovolt|di climat)|elettricist|idraulic|fotovolta|climatizza|domotic|termotecnic|pompe di calore',
        'energia'        => '(?:efficien|riqualificazion|consulen|certificazion|risparmi)\w* energetic|energie rinnovabil|rinnovabil|fotovolta|luce e gas|utility manager',
        'condominio'     => 'condomin',
        'fisco'          => 'commercialist|fiscal|fiscalit|tributar|contabil|revisor\w* (?:legal|dei conti)|dichiarazion\w+ dei redditi',
        'legale'         => 'avvocat|legal[ei]|diritto (?!d)|contrattualistic|contenzios|recupero crediti|lawyer',
        'notaio'         => 'notai|notar(?:il|ie|y)',
        'personale'      => 'consulen\w+ del lavoro|buste paga|payroll|risorse umane|hr(?!\p{L})|selezion\w+ del personale|recruit|head ?hunt|welfare aziendal',
        'finanza'        => 'consulen\w+ (?:finanziari|(?:del )?credit)|finanziament|finanza agevolata|mutui|mutuo(?! aiuto)|mediator\w* creditiz|bandi(?!\p{L})|leasing|factoring|gestion\w+ (?:del |di )?(?:patrimon|risparmi)|financial advis',
        'assicurazioni'  => 'assicura(?:zion|tiv|tor)|polizz|insurance',
        'marketing'      => 'marketing|comunicazion\w+ (?:aziendal|digital|visiv|integrat|d.impresa)|pubblicit|social media|branding|brand identity|seo(?!\p{L})|copywrit|grafic[aoi]|graphic|ufficio stampa|advertis|visibilit\w+ (?:online|sul web|digital)|campagne (?:google|facebook|meta|social)',
        'informatica'    => 'software|informatic|sviluppat|programmat\w*r|web (?:agency|design|develop|master)|agenzi\w+ web|sit[oi] (?:web|internet)|e-?commerce|gestional[ei]|cyber|cloud|crm(?!\p{L})|erp(?!\p{L})|intelligenza artificial|sistemist|digitalizzazion|app mobile',
        'foto_video'     => 'fotograf|photograph|videomak|video(?:produ|produzion|making)|produzion\w+ video|riprese (?:aere|video)',
        'stampa'         => 'tipograf|stamp[ae] (?:digital|grand|su|offset)|serigraf|insegne|packaging|gadget',
        'eventi'         => 'organizz\w+ (?:di )?event|event[oi] (?:aziendal|privat)|wedding|matrimoni(?!al)|event (?:manager|planner)|allestiment',
        'ristorazione'   => 'ristorant|ristorazion|ristorator|catering|banqueting|chef|pasticc|enotec|vinicol|cantin[ae](?!\p{L})|pizzer|gastronom|food (?:and|&) beverage',
        'turismo'        => 'turis[mt]|hotel|alberg|b&b|bed and breakfast|agriturism|agenzi\w+ (?:di )?viagg|tour operator|travel|ricettiv|consulen\w+ (?:di )?viagg',
        'salute'         => 'medic[oi](?!\p{L})|studio medic|fisioterap|dentist|odontoiat|psicolog|psicoterap|osteopat|nutrizion|farmaci|infermier|logoped|podolog|dietist',
        'benessere'      => 'centr\w+ benesser|estetist|centr\w+ estetic|parrucch|personal train|palestr|fitness|yoga|pilates|massagg|naturopat|olistic',
        'formazione'     => 'formator|formazion\w+ (?:aziendal|professional|finanziat|manager|del personale)|corsi di formazion|coach|public speaking|docent',
        'consulenza'     => 'consulen\w+ (?:aziendal|strategic|direzional|di direzion|d.impresa)|business (?:coach|consult)|temporary manager|controllo di gestion|certificazion\w+ (?:iso|di qualit)|organizzazion\w+ aziendal|passaggio generazional|export manager|internazionalizzazion',
        'sicurezza'      => 'sicurezza (?:sul|del|nei) (?:lavor|luogh)|rspp|antincendi|haccp|privacy|gdpr',
        'trasporti'      => 'trasport|autotrasport|logistic|spedizion|corrier|trasloch|noleggi',
        'auto'           => 'concessionari\w* (?:auto|moto)|autosalon|autofficin|officin\w+ (?:mecc|auto)|carrozzer|gommist|automotive|vendita auto',
        'moda'           => 'abbigliament|sartor|stilist|gioiell|tessil|calzatur|boutique',
        'industria'      => 'manifattur|metalmeccanic|carpenteri|produzion\w+ industrial|automazion\w+ industrial|lavorazion\w+ meccanic',
        'agricoltura'    => 'agricol|agronom|vivai|giardin|paesaggist|agroalimentar',
        'pulizie'        => 'impres\w+ di puliz|servizi di puliz|pulizi[ae] (?:industrial|condomin|uffici|civil)|sanificazion|disinfestazion|facility',
        'traduzioni'     => 'traduzion|traduttor|interpretariat',
    ];

    /** Ambiti che si passano clienti a vicenda. Basta scrivere la coppia una volta. */
    private const PARTNERS = [
        'edilizia'      => ['progettazione', 'immobiliare', 'impianti', 'condominio', 'arredo', 'finanza', 'sicurezza'],
        'progettazione' => ['immobiliare', 'impianti', 'arredo', 'condominio', 'energia', 'agricoltura'],
        'immobiliare'   => ['finanza', 'arredo', 'foto_video', 'legale', 'condominio', 'assicurazioni'],
        'impianti'      => ['condominio', 'energia'],
        'condominio'    => ['pulizie', 'assicurazioni', 'legale', 'energia'],
        'fisco'         => ['legale', 'personale', 'finanza', 'consulenza'],
        'legale'        => ['personale', 'consulenza', 'traduzioni'],
        'notaio'        => ['immobiliare', 'legale', 'fisco', 'finanza'],
        'personale'     => ['formazione', 'sicurezza', 'consulenza'],
        'finanza'       => ['assicurazioni', 'consulenza'],
        'consulenza'    => ['formazione', 'marketing', 'informatica'],
        'marketing'     => ['informatica', 'foto_video', 'stampa', 'eventi', 'moda'],
        'foto_video'    => ['eventi', 'moda', 'turismo', 'informatica'],
        'eventi'        => ['ristorazione', 'turismo', 'stampa', 'traduzioni'],
        'turismo'       => ['ristorazione', 'trasporti', 'benessere', 'pulizie', 'traduzioni'],
        'ristorazione'  => ['agricoltura'],
        'salute'        => ['benessere'],
        'auto'          => ['assicurazioni', 'trasporti'],
        'industria'     => ['trasporti', 'sicurezza'],
    ];

    /** Da qui in poi la frase parla di chi si vuole incontrare, non di sé. */
    private const WANTED = '(?<!non )(?<!\p{L})(?:cerc(?:o|hiamo|ando)|alla ricerca d|vorre(?:i|mmo)|mi piacerebbe|desider(?:o|iamo)'
        . '|(?:conoscere|incontrare)|entrare in (?:contatto|relazione) con|collabor\w+ (?:\w+ )?con|lavor\w+ (?:\w+ ){0,2}con'
        . '|in (?:sinergia|collaborazione|partnership) con|(?:mi rivolgo|ci rivolgiamo|rivolt[oaie]) a'
        . '|looking for|work(?:ing)? with|collaborat\w+ with)';

    /** "per aziende turistiche", "per studi legali": clienti serviti, fino alla fine dell'inciso. */
    private const SERVED = '(?<!\p{L})(?:per|a|ad|di) (?:\w+ )?(?:aziende|imprese|attività|studi|negozi|strutture|clienti|professionisti|hotel|ristoranti|imprenditori)(?!\p{L})[^,.;:()\n]*';

    /** @var array<string,array<string,string>> */
    private array $cache = [];

    /** @var array<string,array{0:string,1:string}> */
    private array $splitCache = [];

    /**
     * Ambiti citati in un testo, con la parola che li ha fatti riconoscere.
     *
     * @return array<string,string>
     */
    public function in(?string $text): array
    {
        $text = self::clean($text);
        if ($text === '') {
            return [];
        }
        if (isset($this->cache[$text])) {
            return $this->cache[$text];
        }

        $found = [];
        foreach (self::TOPICS as $topic => $pattern) {
            if (preg_match('/(?<!\p{L})(?:' . $pattern . ')\p{L}*/iu', $text, $m)) {
                $found[$topic] = mb_strtolower($m[0]);
            }
        }

        return $this->cache[$text] = $found;
    }

    /**
     * Divide un testo in [quello che la persona fa, chi vuole incontrare o servire].
     *
     * @return array{0:string,1:string}
     */
    public function split(?string $text): array
    {
        $text = self::clean($text);
        if (isset($this->splitCache[$text])) {
            return $this->splitCache[$text];
        }

        $offers = $wants = [];
        foreach (preg_split('/(?<=[.!?;])\s+|\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $sentence) {
            if (preg_match('/' . self::WANTED . '/iu', $sentence, $m, PREG_OFFSET_CAPTURE)) {
                $wants[] = substr($sentence, $m[0][1]);
                $sentence = substr($sentence, 0, $m[0][1]);
            }
            $offers[] = preg_replace_callback('/' . self::SERVED . '/iu', function (array $m) use (&$wants): string {
                $wants[] = $m[0];

                return ' ';
            }, $sentence) ?? $sentence;
        }

        return $this->splitCache[$text] = [trim(implode(' . ', $offers)), trim(implode(' . ', $wants))];
    }

    /**
     * Due gruppi di ambiti che si passano clienti?
     *
     * @param  array<string,string>  $a
     * @param  array<string,string>  $b
     */
    public function complementary(array $a, array $b): bool
    {
        foreach (array_keys($a) as $x) {
            foreach (array_keys($b) as $y) {
                if (in_array($y, self::PARTNERS[$x] ?? [], true) || in_array($x, self::PARTNERS[$y] ?? [], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function clean(?string $text): string
    {
        $text = preg_replace('/<(?:br|\/p|\/li|\/div|\/h\d)[^>]*>/i', "\n", (string) $text) ?? '';

        return trim(preg_replace('/[^\S\n]+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)) ?? '');
    }
}

<?php

namespace App\Filament\Support;

use App\Filament\Pages\DiscountCodesPage;
use App\Filament\Pages\FeatureUsagePage;
use App\Filament\Pages\SiteSettingsPage;
use App\Filament\Resources as R;
use Filament\Pages\Dashboard;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

/**
 * Spiegazioni mostrate in alto nelle pagine dell'admin (elenchi, bacheca, impostazioni).
 * Prima riga = a cosa serve la pagina; le altre = cosa ci si fa e a cosa stare attenti.
 * Una nuova risorsa va aggiunta qui: AdminPagesSmokeTest segnala quelle senza testo.
 */
class AdminHelp
{
    public const TEXTS = [
        // ── Generali ────────────────────────────────────────────────────────
        Dashboard::class => [
            'Il riepilogo della community: numeri principali, cose da approvare e chi è online.',
            'Parti da qui per vedere cosa aspetta una tua risposta.',
        ],
        SiteSettingsPage::class => [
            'I testi della pagina di registrazione, le regole dell\'abbonamento e le voci del menu dei membri.',
            'In "Abbonamento" decidi da quando è obbligatorio per i nuovi iscritti, fino a quando resta gratis per chi c\'era già e scrivi come pagare.',
            'Una voce tolta dal menu sparisce solo da lì: la pagina resta raggiungibile dal suo indirizzo.',
        ],

        DiscountCodesPage::class => [
            'I codici sconto del mese per l\'abbonamento annuale: 25%, 50%, 75% e 100%. Sono gli stessi per tutti i Pianeti e li vedono anche i leader.',
            'Ogni mese i codici nuovi compaiono da soli e quelli vecchi scadono. Lo stesso codice può essere usato da più persone.',
            'Il codice del 100% attiva subito l\'abbonamento, senza la tua approvazione: ricevi un avviso ogni volta. Con gli altri la persona paga il resto e tu verifichi.',
            '"Cambia codice" serve se un codice è finito in giro: quello vecchio smette subito di funzionare.',
        ],
        FeatureUsagePage::class => [
            'Dove si fermano le persone dopo l\'iscrizione e quante usano davvero ogni funzione.',
            'Usata: almeno 1 membro attivo su 10 negli ultimi 30 giorni. Poco usata: meno di così. Ferma: è stata usata, ma non nell\'ultimo mese.',
            'Una funzione poco usata va prima spiegata meglio, poi, se non cambia nulla, spenta da Feature flags.',
            'Presto per dirlo: c\'è da meno di 30 giorni. Non si misura: pagine da leggere ed email automatiche.',
        ],

        // ── Kommunity ───────────────────────────────────────────────────────
        R\Chapters\ChapterResource::class => [
            'I Pianeti, cioè i gruppi in cui si incontrano i membri.',
            'Aprendo un Pianeta gestisci membri, leader, inviti e richieste.',
            'Il numero massimo di membri non respinge nessuno: oltre il limite la richiesta resta in attesa.',
        ],
        R\ChapterJoinRequests\ChapterJoinRequestResource::class => [
            'Chi ha chiesto di entrare in un Pianeta e aspetta una risposta.',
            'Approva: la persona entra subito, anche se il Pianeta è al completo, e riceve un avviso.',
            'Rifiuta: se scrivi il motivo, la persona lo legge nell\'avviso.',
            'Sposta: proponi un altro Pianeta quando quello scelto non è adatto.',
        ],
        R\MembershipApplications\MembershipApplicationResource::class => [
            'Le candidature di chi vuole entrare in Kommunity e non ha ancora un account.',
            'Approva: crea l\'account nel Pianeta che scegli e manda l\'email di benvenuto.',
            'Rifiuta: il motivo resta interno, a meno che tu non scelga di inserirlo nell\'email.',
        ],
        R\PlanetRoles\PlanetRoleResource::class => [
            'I ruoli dentro un Pianeta e cosa permettono di fare a chi li riceve.',
            'Valgono solo in quel Pianeta. Per l\'accesso all\'admin usa invece Sicurezza › Ruoli.',
        ],
        R\Events\EventResource::class => [
            'Gli eventi della community, online e dal vivo.',
            'L\'audience decide chi vede l\'evento e può partecipare: tutti, un Pianeta, una professione o un ruolo.',
            'Un evento non pubblicato non è visibile ai membri.',
        ],
        R\KMatchFavors\KMatchFavorResource::class => [
            'Le richieste di chi ha ricevuto una referenza o una presentazione, vuole ricambiare e non trova chi presentare tra i suoi contatti.',
            'Trova una persona adatta, poi vai in K-Meet e usa "Presenta due persone". Alla fine torna qui e premi "Gestita".',
            'Si riempie solo con "K-Meet: ricambia il favore" acceso in Feature flags.',
        ],
        R\MissingNeeds\MissingNeedResource::class => [
            'Le ricerche di "Di cosa hai bisogno?" che non hanno trovato nessuno: ti dicono quali professionisti invitare.',
            'Il nome di chi cercava non viene salvato. La stessa ricerca fatta più volte resta su una riga sola, con il conteggio.',
            '"Gestita" la toglie dall\'elenco. Se qualcuno la cerca di nuovo, ricompare.',
            'Si riempie solo con "Chi manca in Kommunity" acceso in Feature flags.',
        ],
        R\MemberMatches\MemberMatchResource::class => [
            'I K-Meet già arrivati ai membri: chi è stato presentato a chi e com\'è andata.',
            '"Il percorso dei K-Meet": quanti diventano incontri, voti alti e primi passi mantenuti. Dove il numero crolla c\'è da lavorare.',
            '"Le presentazioni": quante sono state proposte e accettate dai membri, quante hanno portato a un incontro o a una referenza.',
            '"Presenta due persone": scegli tu una coppia e il K-Meet parte subito, con notifica a entrambi.',
            '"Calcola ora": fa partire il calcolo senza aspettare lunedì. Prima di confermare leggi se le coppie passano dall\'approvazione.',
        ],
        R\MemberMatchSuggestions\MemberMatchSuggestionResource::class => [
            'Le coppie trovate da K-Meet che aspettano il tuo ok. Finché non approvi, i membri non ricevono nulla.',
            'Approva e invia: le due persone ricevono subito il K-Meet, con il tuo messaggio se lo scrivi.',
            'Scarta: la coppia non viene più proposta. Il motivo serve a migliorare il calcolo.',
            'Clicca una riga per leggere tutti i motivi e i punti.',
            'Con impara_dai_voti acceso, "Sono concorrenti" blocca le due professioni per tutti: le ritrovi, e le riammetti, in "Professioni che non si abbinano".',
        ],
        R\MatchComparisons\MatchComparisonResource::class => [
            'Una prova: qui ci sono le coppie che sceglierebbe solo il nuovo calcolo di K-Meet. Ai membri non arriva nulla, qualunque cosa premi.',
            'Buona coppia: le presenteresti davvero. Il giudizio serve solo a capire quale calcolo funziona meglio.',
            'Non va bene: la coppia non verrà proposta da nessuno dei due calcoli.',
            'Clicca una riga per leggere tutti i motivi. Dopo almeno 40 giudizi si può decidere se passare al nuovo calcolo.',
        ],
        R\ProfileSuggestions\ProfileSuggestionResource::class => [
            'Le voci che i membri non hanno trovato compilando il profilo: professioni, categorie, città, tipi di azienda.',
            '"Approva e aggiungi" inserisce la voce nell\'elenco giusto. Prima controlla che non ci sia già con un nome simile.',
        ],
        R\ForumCategories\ForumCategoryResource::class => [
            'Gli argomenti in cui è diviso il forum.',
            'Per nascondere una categoria spegni "Attiva" invece di eliminarla: dentro ci sono le discussioni.',
        ],
        R\ForumCategoryProposals\ForumCategoryProposalResource::class => [
            'Le nuove categorie del forum proposte dai membri.',
            'Approva: la categoria viene creata e attivata subito.',
            'Rifiuta: serve una motivazione.',
        ],
        R\ForumThreads\ForumThreadResource::class => [
            'Tutte le discussioni aperte nel forum, da controllare e moderare.',
            '"In evidenza" mette in risalto la discussione, "Bloccata" impedisce nuove risposte.',
        ],

        // ── Relazioni ───────────────────────────────────────────────────────
        R\AvailabilitySlots\AvailabilitySlotResource::class => [
            'Gli orari settimanali in cui i membri accettano un One-to-One.',
            'Chi prenota in uno di questi orari ha l\'incontro confermato subito, senza attese.',
            'Puoi aggiungerli al posto di un membro, dopo averli concordati.',
        ],
        R\Conversations\ConversationResource::class => [
            'I messaggi privati tra i membri.',
            'Sono conversazioni riservate: aprile solo se serve, per esempio per una segnalazione.',
        ],
        R\OneToOneRequests\OneToOneRequestResource::class => [
            'Gli incontri One-to-One tra i membri: richiesti, confermati, conclusi o annullati.',
            'Serve per seguire come vanno. Lo stato di solito lo aggiornano i due membri dal sito.',
        ],
        R\Referrals\ReferralResource::class => [
            'Le referenze: un membro segnala un cliente a un professionista.',
            'Il professionista segna il lavoro come concluso, il cliente conferma e chi ha segnalato riceve 50 punti. Tu non devi approvare.',
            'Il numero nel menu conta quelle concluse che aspettano il cliente: se non risponde puoi confermare tu.',
            '"Non valida" toglie la referenza dalla classifica, anche se era già confermata.',
        ],

        // ── Utenti e abbonamenti ────────────────────────────────────────────
        R\Users\UserResource::class => [
            'Gli account: email, password, ruoli e permessi di accesso.',
            'I dati professionali (bio, servizi, professione) stanno invece in Profili utenti.',
        ],
        R\MemberProfiles\MemberProfileResource::class => [
            'I profili professionali dei membri: professioni, città, servizi, contatti e Pianeta.',
            'Chi non è attivo, o non è visibile in directory, non compare tra i membri e non riceve K-Meet.',
            'Più il profilo è completo, più i K-Meet sono precisi.',
        ],
        R\MemberOnepages\MemberOnepageResource::class => [
            'Le pagine personali dei membri, quelle da condividere con chi è fuori dalla community.',
            'I campi lasciati vuoti prendono i testi dal profilo.',
        ],
        R\SubscriptionPlans\SubscriptionPlanResource::class => [
            'I piani di abbonamento che i membri possono scegliere, con prezzi e caratteristiche.',
            'In "Cosa possono fare i membri" scegli le funzioni incluse: di partenza lo sono tutte. Vale subito per chi ha già quel piano attivo.',
            'Un piano non attivo non è più visibile agli utenti.',
        ],
        R\MemberSubscriptions\MemberSubscriptionResource::class => [
            'Gli abbonamenti dei singoli membri, con stato, pagamento e scadenza.',
            'In "Da pagare" c\'è l\'importo già scontato, con il codice usato.',
            'Nella scheda "Pagamento da verificare" c\'è chi dice di aver pagato: controlla l\'importo e approva.',
            '"Avvia prova" dà un periodo gratuito fino alla data che scegli.',
        ],

        // ── Anagrafiche ─────────────────────────────────────────────────────
        R\Professions\ProfessionResource::class => [
            'L\'elenco delle professioni che i membri scelgono nel profilo, per sé e per chi vogliono conoscere.',
            'K-Meet si basa soprattutto su queste voci: evita doppioni e nomi troppo simili.',
        ],
        R\Categories\CategoryResource::class => [
            'Le categorie e sottocategorie di attività che i membri possono indicare nel profilo.',
            'Contano per l\'affinità di K-Meet e per scegliere a chi mostrare i banner.',
        ],
        R\CompanyInterestTypes\CompanyInterestTypeResource::class => [
            'I tipi di cliente e di azienda che un membro vuole raggiungere ("clienti tipo").',
            'Due membri con clienti tipo in comune hanno più affinità in K-Meet.',
        ],
        R\Sectors\SectorResource::class => [
            'I vecchi settori di attività.',
            'Il profilo oggi usa Professioni e Categorie: di norma qui non serve intervenire.',
        ],
        R\Regions\RegionResource::class => [
            'Le regioni italiane, usate per città, filtri e K-Meet.',
            'Di solito non serve toccarle: eliminarne una può lasciare città e profili senza regione.',
        ],
        R\Cities\CityResource::class => [
            'I comuni che i membri scelgono nel profilo.',
            'Controlla che regione e provincia siano giuste: K-Meet dà più punti a chi è vicino.',
        ],

        // ── Banner ──────────────────────────────────────────────────────────
        R\Advertisers\AdvertiserResource::class => [
            'Le aziende che comprano spazi pubblicitari sul sito.',
            'È il primo passo: poi si crea la campagna e si caricano le immagini.',
        ],
        R\BannerCampaigns\BannerCampaignResource::class => [
            'Le campagne pubblicitarie: periodo, posizione, pubblico e risultati.',
            'Quando ci sono più campagne nello stesso spazio, passa quella con la priorità più alta; a parità conta il peso.',
            'Raggiunto il limite di impression o di click, la campagna non viene più mostrata.',
        ],
        R\BannerCreatives\BannerCreativeResource::class => [
            'Le immagini dei banner, collegate a una campagna.',
            'Una campagna senza immagini attive non mostra nulla.',
        ],
        R\BannerPlacements\BannerPlacementResource::class => [
            'Gli spazi del sito in cui possono apparire i banner, con misure e peso massimo.',
            'La chiave tecnica è usata nel codice: non cambiarla, altrimenti lo spazio resta vuoto.',
        ],

        // ── Sito, sicurezza, sistema ────────────────────────────────────────
        R\Pages\PageResource::class => [
            'Le pagine di testo del sito, come privacy, statuto e informazioni.',
            'Puoi decidere se mostrarle nel menu in alto o in fondo al sito.',
        ],
        R\Roles\RoleResource::class => [
            'I ruoli generali del sito e i permessi che danno.',
            'Una modifica vale subito per tutti gli utenti con quel ruolo. Per i ruoli di un singolo Pianeta usa Ruoli Pianeta.',
        ],
        R\Permissions\PermissionResource::class => [
            'I singoli permessi tecnici che compongono i ruoli.',
            'Sono usati dal codice: non rinominarli e non eliminarli. Per dare un accesso usa i Ruoli.',
        ],
        R\FeatureFlags\FeatureFlagResource::class => [
            'Gli interruttori delle funzioni del sito: accese o spente, senza toccare il codice.',
            'Con la chiave "pubblico" puoi provarne una solo con gli admin o con alcuni volontari prima di aprirla a tutti.',
            'Le impostazioni di K-Meet sono nella voce con chiave ai_matching.',
        ],
    ];

    /** @param  array<int,string>  $scopes  classe della pagina e, negli elenchi, della risorsa */
    public static function render(array $scopes): ?View
    {
        $page = $scopes[0] ?? '';
        $key = is_subclass_of($page, ListRecords::class) ? $page::getResource() : $page;
        $help = self::TEXTS[$key] ?? null;

        return $help ? view('filament.page-help', ['help' => $help, 'id' => class_basename($key)]) : null;
    }
}

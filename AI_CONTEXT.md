# Contesto progetto

Questo progetto è già stato analizzato.

## Stack
- Framework: Laravel 12
- Linguaggio: PHP 8.2+
- Database: MySQL (gestito via phpMyAdmin su cPanel)
- Frontend: Blade + Tailwind CSS 3 + Alpine.js 3
- Backend: Laravel (MVC), Filament 4 per /admin, Laravel Breeze per auth
- Auth: Laravel Breeze (sessioni, email verification)
- Permessi: Spatie laravel-permission (roles/policies)
- Build: Vite 7 (`npm run build` → `public/build/`)

## Struttura principale
- Rotte: `routes/web.php` (+ `routes/auth.php` per Breeze)
- Controller: `app/Http/Controllers/` (sottocartelle `Admin/`, `Auth/`)
- Viste: `resources/views/` (layouts/, components/, partials/, dashboard, forum, events, members, one-to-ones, conversations, notifications, onboarding, subscriptions, referrals, card, invito, directory, …)
- Componenti principali: Filament Resources in `app/Filament/Resources/`, View composers in `app/View/`
- Middleware: Laravel standard + Spatie permission + `auth` + `verified`
- Modelli principali (48 totali): `User`, `MembershipApplication`, `Chapter`, `ChapterMember`, `ChapterRole`, `ChapterInvitation`, `ChapterJoinRequest`, `PlanetRole`, `MemberProfile`, `MemberOnepage`, `MemberGalleryImage`, `ForumCategory`, `ForumThread`, `ForumPost`, `ForumCategoryProposal`, `Conversation`, `Message`, `OneToOneRequest`, `OneToOneNote`, `OneToOneFollowup`, `OneToOneReference`, `Event`, `EventRegistration`, `EventInvitation`, `SubscriptionPlan`, `MemberSubscription`, `BannerCampaign`, `BannerCreative`, `BannerPlacement`, `BannerClick`, `BannerImpression`, `Advertiser`, `PushSubscription`, `FeatureFlag`, `Referral`, `Page`, `SiteSetting`, `City`, `Province`, `Region`, `Sector`, `Category`, `Profession`, `AvailabilitySlot`, `ProfileSuggestion`, `ProfileVideoAccessRequest`, `CompanyInterestType`

## Vincoli funzionali
- Profilo: max **3 professioni** selezionabili (`profession_ids` max:3 in `ProfileUpdateRequest` + limite UI in `kmMultiSelect` con parametro `maxSelected`). I padri gerarchici auto-inclusi in `ProfileController@update` non contano nel limite.

## Flussi da non rompere
- Login: Laravel Breeze, sessioni, email verification (`routes/auth.php`)
- Registrazione: Breeze + referral tracking (`Referral` model)
- Pagamenti: `SubscriptionPlan`, `MemberSubscription` — gestione abbonamenti
- Dashboard: `DashboardController` → `resources/views/dashboard.blade.php`
- Invio notifiche: `PushSubscription`, service worker `public/sw.js`, `app/Services/WebPush/`
- Chat pianeta: `PlanetChatController` + polling JSON + push via `WebPushService`
- API: nessuna API pubblica — tutto via web routes

## Enums (`app/Enums/`)
`ContactMethod`, `EventAttendanceStatus`, `EventType`, `MemberProfileStatus`, `OneToOneStatus`, `OnepageVisibility`, `PaymentMethod`, `ReferralStatus`, `SubscriptionPlanType`, `SubscriptionStatus`

## Gestione 419/CSRF (non rompere)
- Il render callback in `bootstrap/app.php` è registrato su `HttpException` con check status 419, NON su `TokenMismatchException`: in Laravel 12 `prepareException()` la converte prima dei callback.
- `layouts/guest.blade.php` ricarica la pagina se ripristinata da bfcache (`pageshow` + `e.persisted`) per evitare token CSRF stantii su mobile.

## Policies (`app/Policies/`)
`ConversationPolicy`, `EventPolicy`, `MemberOnepagePolicy`, `OneToOnePolicy`, `ReferralPolicy`

## Services (`app/Services/`)
`BannerService`, `Features` (feature flags), `MemberAnalyticsService`, `ProfileAiRewriteService`, `ProfileCompletionService`, `WebPush/`

## Observers (`app/Observers/`)
`UserObserver`

## Filament Resources (`app/Filament/Resources/`) — 31 risorse
Advertisers, MembershipApplications, AvailabilitySlots, BannerCampaigns, BannerCreatives, BannerPlacements, Categories, Chapters, Cities, CompanyInterestTypes, Conversations, Events, FeatureFlags, ForumCategories, ForumCategoryProposals, ForumThreads, MemberOnepages, MemberProfiles, MemberSubscriptions, OneToOneRequests, Pages, Permissions, PlanetRoles, Professions, ProfileSuggestions, Referrals, Regions, Roles, Sectors, SubscriptionPlans, Users

## Migrazioni
44 migrazioni in `database/migrations/`

## i18n
- `lang/it/` e `lang/en/`: `application.php`, `auth.php`, `directory.php`, `nav.php`, `planet_chat.php`, `profile.php`, `push.php`, `subscription.php`, `validation.php`

## Convenzioni
- Non modificare `.env` (né locale né produzione).
- Non eseguire `composer`, `npm`, `artisan` in produzione — solo in locale.
- Non cambiare nomi di rotte esistenti.
- Non rimuovere funzioni senza verificare dipendenze.
- Ogni stringa visibile all'utente va in `lang/it/` E `lang/en/`.
- CSS: usare classi `.km-*` in `public/css/kommunity.css`; Tailwind solo per layout/utility.
- Body theme via `@push('body-class')` nel layout.
- Creare copia `.bak` prima di modificare qualsiasi file.
- Quando modifichi qualcosa, aggiorna questo file.

## Ultime modifiche
Data: 2026-12-28 — Il servizio K-Match ora si chiama K-Meet: testi e indirizzi (`/k-meet`, i vecchi `/k-match` reindirizzano). Classi, tabelle, flag e nomi delle route restano `kmatch`. Dal 29/12 non si usa più nemmeno "match" da solo nei testi visibili. SQL: `nome_kmeet_2.sql` (comprende `nome_kmeet.sql`). Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-28 — "Regala un incontro" (flag `gift_meeting`) rifatto: `GiftMeetings` = parte dei membri, `GiftGuests` = persona non iscritta con link personale a tempo (`/incontro/{token}`). Ogni nuovo modo di fissare 1:1 deve passare da `OneToOneBooking`, che conta anche questi incontri. SQL: `regala_un_incontro_con_email.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-28 — `EventGuests` (ospiti non iscritti agli eventi, pagine `/evento/{slug}` e `/ospite/{token}`, flag spento `event_guests`; i posti si contano con `Event::takenSpots()`) e `FeatureUsage` (Admin › Cosa funziona: aggiungere lì ogni nuova funzione, in `measured()` o `AUTOMATIC`). SQL: `ospiti_agli_eventi.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-28 — `ReturnFavor` (ricambia il favore), `GiftMeetings` (regala un incontro, parametro `regalo` nel link di registrazione), `MatchRhythm` (data del prossimo match, `/k-match/ritmo`), `MonthlyMeeting` (evento del mese, uno slug `incontro-del-mese-AAAA-MM` per mese). Flag spenti: `kmatch_favors`, `gift_meeting`, `kmatch_next_date`, `monthly_meeting`. SQL: `favori_regali_e_incontro_mensile.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-23 — Nuova grafica di `/k-match/rete`: `NetworkMap` calcola posizioni e linee del disegno. Nessun SQL. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-23 — `QuickSetup` (K-Match in un minuto, `/k-match/un-minuto`) e `NextMove` (La tua prossima mossa in dashboard: una voce per funzione, in ordine di priorità). Flag spenti: `kmatch_quick_setup`, `dashboard_next_move`. SQL: `un_minuto_e_prossima_mossa.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-23 — K-Match, seguito della rete: `MissingNeeds` (ricerche senza risposta, Admin › Chi manca in Kommunity), `IntroductionOutcomes` (seguito delle presentazioni e numeri in admin), rete cresciuta dopo un 1:1, `KMatchHelp` (richieste di aiuto con consenso), `EventAcquaintances` (conosciuti a un evento). Flag spenti: `kmatch_missing`, `kmatch_intro_outcome`, `kmatch_network_growth`, `kmatch_help`, `kmatch_event_network`. SQL: `aiuto_e_seguito_presentazioni.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-23 — K-Match attraverso le persone: `MemberNetwork` (chi conosce chi), `KMatchPresentations`, `NeedFinder`, pagina primi passi, pausa in evidenza. Flag spenti: `kmatch_present`, `kmatch_can_introduce`, `kmatch_network`, `kmatch_need`, `kmatch_doors`, `kmatch_pause_box`. SQL: `vi_presento_e_rete.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-23 — Primi passi dopo il 1:1 (`one_to_one_commitments`), traccia dell'incontro (`one_to_one_guide`), K-Match che impara (`ai_matching` › `impara_dai_voti`, `KMatchLearning`) e percorso dei match in admin (`KMatchFunnel`). Tutto spento tranne i numeri. SQL: `primi_passi_1to1.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-12-22 — K-Match, motore sicuro: niente più `sector_id` (la colonna non esiste), ritmo rispettato per entrambe le persone, ricontrollo all'approvazione. Nel flag `ai_matching`: `calcolo_migliorato` (0/1). `calcolo_reciproco` (0 / confronto / 1): `KMatchScorer::reciprocal()` + `PairPlanner`, confronto in Admin › Confronto calcoli. In ogni flag: `pubblico` (tutti/admin/volontari) e `volontari`, vedi `App\Services\Features`; per i comandi pianificati usare `Features::isOn()` + `audienceUserIds()`, non `enabled()`, se la funzione può essere riservata. Nessun SQL.

Data: 2026-12-17 — K-Match (match automatici, feature flag `ai_matching`), preferenze email per categoria con disiscrizione firmata (`users.email_preferences`, canale mail custom `KommunityMailChannel`), template email brand in `resources/views/vendor/mail`, .ics/Google/Outlook + link Jitsi automatico per i 1:1. SQL: `kmatch_e_preferenze_email.sql`. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-07-27 — Nuovo flag "Card (etichetta)" sull'utente (colonne `card_label_flag` bool + `card_label_flagged_at` timestamp su `users`, auto-sincronizzate in `User::booted()`). Aggiunti in Filament: colonna badge Sì/No, filtro ternario e azione riga per spuntare/togliere il flag, sia in **Utenti** (`UserResource`) sia in **Profili utenti** (`MemberProfileResource`, via relazione `user`). In produzione eseguire `card_label_flag.sql` in phpMyAdmin. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-07-27 — Fix menu principale (desktop): le voci ("K-Members", "One-to-one", ecc.) andavano a capo dentro il singolo link. Causa: la classe Tailwind `.whitespace-nowrap` non è presente nel bundle CSS compilato in produzione (`public/build/assets/app-*.css` disallineato rispetto ai componenti Blade — verificato via fetch del bundle live su kommunity.it). Fix in `public/css/kommunity.css`: reintegrata `.whitespace-nowrap { white-space: nowrap; }` + regola `nav .space-x-8` con `flex-wrap: nowrap` e `overflow-x: auto` come fallback su schermi molto stretti. Nessuna modifica ai file Blade. Dettagli in `CHANGELOG_AI.md`.

Data: 2026-07-20 — Card `/card/{slug}`: riscritti i testi della sezione ammissione ospiti nelle 6 lingue inline. Nuovo concetto: "non ci si iscrive, ci si propone", eyebrow "Accesso su valutazione", titolo "Chiedi di entrare in Kommunity", presentatore ":name potrà presentarti, ma sarai ammesso solo se la posizione richiesta sarà libera". Lessico candidatura→proposta su bottoni/form/conferma. Solo card (homepage invariata su scelta utente). Dettagli in `CHANGELOG_AI.md`.

Data precedente: 2026-07-09 — Candidature di ammissione (`MembershipApplication`): form pubblico premium su card (`/card/{slug}`, sezione @guest in 6 lingue) e homepage (#candidatura, campo "chi ti ha fatto conoscere"), rotta `POST /candidatura` (throttle+honeypot), approvazione/rifiuto in Filament `/admin/membership-applications` (approva = crea User verificato + iscrive al Pianeta scelto + email "imposta password"; pianeta di default: attivo del proprietario card, o Kosmos da home). Nuova tabella `membership_applications` (in produzione: eseguire `membership_applications.sql` in phpMyAdmin). Lang: `application.php` (it/en) + chiavi `push.membership_application_*`. Dettagli in `CHANGELOG_AI.md`.

## Ultima analisi
- 2026-12-28: email per ogni attività (`ActivityNotification` con testi in `lang/*/activity.php`, inviata con `App\Services\Activity`; `EventObserver` e `OutcomeObserver` avvisano anche per le modifiche da /admin) e riepilogo del giorno (`daily_digest`). Ogni nuova notifica va aggiunta a `EmailPreferences::MAP`.
Data: 2026-06-10
Cosa è stato analizzato: struttura completa del progetto (46 modelli, controller, 30 risorse Filament, enums, policies, services, observers, rotte, viste, 42 migrazioni)
Decisioni prese: file di contesto AI aggiornati con dati reali scansionati dal repository
File importanti:
- `CLAUDE.md` — istruzioni operative complete
- `routes/web.php` — tutte le rotte
- `public/css/kommunity.css` — design system (.km-*)
- `app/helpers.php` — helper globali (autoloaded)
- `.cpanel.yml` — deploy automation
- `public/sw.js` — service worker PWA/push
- `public/manifest.json` — PWA manifest

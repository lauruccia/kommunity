# Changelog AI — Kommunity

Log delle modifiche effettuate con assistenza AI. Aggiornare ad ogni sessione.

## Formato entry

```
### YYYY-MM-DD — Descrizione breve
- File modificati: ...
- Cosa è cambiato: ...
- Motivazione: ...
- SQL eseguito: sì/no
- Note: ...
```

---

## 2026-12-29 — "Il mio abbonamento" sempre in vista nella barra laterale
- File modificati: `layouts/sidebar`, `MemberNavigation`, `SubscriptionPlan`, `MemberAnalyticsService`, `partials/dashboard-analytics`, `lang/{it,en}/dashboard.php`, test
- Cosa è cambiato: la voce sta subito sotto Dashboard, fuori dalle sezioni che si chiudono. In "Le tue performance" chi ha l'abbonamento gratuito non legge più "Attiva un abbonamento"; il ROI usa il costo annuale pagato davvero.
- SQL eseguito: nessuno

## 2026-12-29 — "Il mio abbonamento" visibile a chi era già iscritto
- File modificati: `MemberNavigation`, `Activation`, `subscriptions/index`, `lang/{it,en}/nav.php`, test
- Cosa è cambiato: chi ha l'anno gratuito vede nel menu "Il mio abbonamento", con "Gratuito" e la scadenza. Prima la voce era nascosta.
- SQL eseguito: nessuno

## 2026-12-29 — Funzioni incluse in ogni piano
- File NUOVI: `app/Support/PlanAbilities.php`, `resources/views/subscriptions/_features.blade.php`, migration `2026_12_29_400001_add_blocked_abilities_to_subscription_plans`, `funzioni_dei_piani.sql`, `tests/Feature/PlanAbilitiesTest.php`
- File modificati: `SubscriptionPlan`, `SubscriptionPlanResource`, `EnsureSubscriptionActive`, `Features`, `KMatchService`, `NextMove`, `MemberNavigation`, `DashboardController`, `ConversationController`, `OneToOneController`, `OneToOnePageController`, `AdminHelp`, viste `dashboard`, `layouts/app`, `subscriptions/index`, testi
- Cosa è cambiato: in Piani abbonamento si sceglie cosa possono fare i membri, tutto attivo di partenza. Una funzione spenta sparisce da menu e pulsanti e la pagina non si apre. Quelle attive compaiono fra le caratteristiche del piano. Admin e leader non hanno limiti.
- Motivazione: richiesta di Laura
- SQL eseguito: DA ESEGUIRE `funzioni_dei_piani.sql`

## 2026-12-29 — Iscrizione e abbonamento più semplici
- File NUOVI: `app/Services/Activation.php`, `app/Http/Middleware/EnsureSubscriptionActive.php`, migration `2026_12_29_300001_require_subscription_for_new_members`, `abbonamento_nuovi_iscritti.sql`
- File eliminati: `resources/views/directory/no-subscription.blade.php`
- File modificati: `DiscountCodes`, `SubscriptionController`, `RegisteredUserController`, `VerifyEmailController`, `PlanetMembership`, `PlanetAdminController`, `DirectoryController`, `MembershipApprovedMail`, `MemberSubscription`, `SubscriptionPlan`, `MemberNavigation`, pagine admin (codici, abbonamenti, impostazioni sito, widget), viste, testi, `routes/web.php`, test
- Cosa è cambiato: un solo codice al mese per sconto, uguale per tutti i Pianeti. Il codice si scrive già nella registrazione. Chi si iscrive da ora si attiva pagando (un admin verifica) o con un codice; il 100% attiva subito. I candidati lo fanno solo dopo l'ammissione. Fino ad allora il membro vede solo la pagina dell'abbonamento e non compare in K-Members. Chi era già iscritto ha un anno gratuito già attivo, senza notifiche, e non vede la voce Abbonamento; dopo l'anno non succede nulla finché un admin non mette una data in Impostazioni sito, dove si scrivono anche le istruzioni di pagamento.
- Motivazione: richiesta di Laura
- SQL eseguito: DA ESEGUIRE `abbonamento_nuovi_iscritti.sql`

## 2026-12-29 — Il link del codice sconto porta all'iscrizione
- File modificati: `DiscountCodes`, `SubscriptionController`, `RegisteredUserController`, `VerifyEmailController`, `PlanetAdminController`, `DiscountCodesPage`, viste `auth/register`, `subscriptions/index`, `planet-admin/_codici`, `filament/pages/discount-codes`, `routes/web.php`, testi, test
- Cosa è cambiato: il link mandato su WhatsApp è `/sconto/{codice}?da={referral}`. Chi non è iscritto va alla registrazione su invito, nel Pianeta del codice, e ritrova il codice nell'abbonamento anche se conferma l'email da un altro browser. Chi è iscritto va all'abbonamento. Prima finiva al login.
- SQL eseguito: nessuno

## 2026-12-29 — Codici sconto per l'abbonamento
- File NUOVI: migration `2026_12_29_200001_create_subscription_discount_codes`, `codici_sconto_abbonamento.sql`, `app/Models/SubscriptionDiscountCode.php`, `app/Services/DiscountCodes.php`, `app/Filament/Pages/DiscountCodesPage.php`, viste `planet-admin/_codici`, `filament/pages/discount-codes`, `partials/copy-discount-code`, `lang/{it,en}/discount_codes.php`, `tests/Feature/DiscountCodesTest.php`
- File modificati: `SubscriptionController`, `PlanetAdminController`, `MemberSubscriptionResource`, `MemberSubscription`, `SubscriptionPlan`, `PlanetAccess`, `PlanetRole`, `MemberNavigation`, `AdminHelp`, `sidebar`, `subscriptions/index`, `routes/web.php`, testi `nav`, `planet_admin`, `subscription`
- Cosa è cambiato: ogni mese un codice per Pianeta e per sconto (25, 50, 75, 100%), creato da solo alla prima apertura della pagina, valido fino a fine mese e riutilizzabile. Leader: Gestione Pianeta › Codici sconto. Admin: /admin/codici-sconto, con in più i codici generali. Nuovo permesso `discounts.manage`. Lo sconto vale solo sul prezzo annuale; prezzo, sconto e importo restano scritti sulla richiesta, che un admin approva come prima (scadenza proposta: un anno).
- Corretto: l'elenco admin degli abbonamenti dava errore 500 con una richiesta senza scadenza; un piano solo annuale compariva come "Gratuito" al mese; titolo illeggibile nella pagina abbonamento.
- Motivazione: richiesta di Laura
- SQL eseguito: DA ESEGUIRE `codici_sconto_abbonamento.sql`

## 2026-12-29 — Anche "match" da solo diventa K-Meet
- File NUOVI: migration `2026_12_29_100001_replace_match_with_kmeet_in_texts`, `nome_kmeet_2.sql`
- File modificati: testi in `lang/{it,en}`, pagine Filament, `AdminHelp`, `FeatureUsage`, `KMatchService`, prompt di `KMatchProfileCoach`, vista `filament/match-funnel`, test
- Cosa è cambiato: la parola "match" non compare più nei testi per membri, leader e admin; al plurale "i K-Meet" in italiano e "K-Meets" in inglese. Restano "Business matching" (tipo di evento) e i messaggi inglesi di errore dei moduli. `KMeetRenameTest` fallisce se la parola torna.
- Motivazione: richiesta di Laura
- SQL eseguito: DA ESEGUIRE `nome_kmeet_2.sql` (comprende `nome_kmeet.sql`)

## 2026-12-28 — K-Match diventa K-Meet
- File NUOVI: migration `2026_12_28_400001_rename_kmatch_to_kmeet`, `nome_kmeet.sql`, `tests/Feature/KMeetRenameTest.php`
- File modificati: testi in `lang/{it,en}`, viste, notifiche, pagine Filament, commenti e test; `routes/web.php`
- Cosa è cambiato: il servizio si chiama K-Meet ovunque lo vedano membri e admin, in italiano e in inglese. Gli indirizzi passano da `/k-match/...` a `/k-meet/...`; i vecchi portano alla pagina nuova (307, vale anche per i moduli).
- I nomi interni restano: classi `KMatch*`, tabelle `kmatch_*`, flag `kmatch_*` e `ai_matching`, nomi delle route `kmatch.*`, file di lingua `kmatch*.php`. Migration e SQL precedenti non sono stati toccati. Nei testi nuovi scrivere sempre K-Meet.
- Motivazione: richiesta di Laura, cambia il nome del servizio
- SQL eseguito: DA ESEGUIRE `nome_kmeet.sql` (nomi in Feature flags e notifiche già ricevute)

## 2026-12-28 — Email per ogni attività e riepilogo del giorno
- File NUOVI: `app/Notifications/{ActivityNotification,DailyActivityNotification}.php`, `app/Services/{Activity,DailyActivity}.php`, `app/Observers/{EventObserver,OutcomeObserver}.php`, `app/Console/Commands/SendDailyActivity.php`, `lang/{it,en}/activity.php`, migration `2026_12_28_300001_add_daily_digest_flag`, `riepilogo_del_giorno.sql`, `tests/Feature/ActivityEmailsTest.php`
- File modificati: `EmailPreferences`, `PlanetDigest`, `EventGuests`, `EventAcquaintances`, `AppServiceProvider`, controller di messaggi, forum, eventi, profilo, abbonamenti e favori, `KMatchMaintenance`, `SendWeeklyDigest`, notifiche di messaggi, forum, referenze, primi passi, eventi e riepilogo settimanale, viste `profile/notifications` e `planet-admin/_comunicazioni`, `routes/console.php`, file di lingua, `NetworkingFeaturesTest`, `FirstStepsTest`
- Cosa è cambiato: email immediata per il primo messaggio non letto di una conversazione (prima, con il riepilogo settimanale acceso, solo a chi lo chiedeva); email per referenza presa in carico, conclusa, confermata, annullata; conferma di iscrizione, cambio di data o luogo e annullamento degli eventi anche da /admin; risposte nel forum a chi ha partecipato; risposta allo scambio video; primi passi; proposte, suggerimenti e abbonamenti (richiesta agli admin, esito al membro); match da approvare e richieste sui favori agli admin.
- Riepilogo del giorno (flag `daily_digest`, `kommunity:daily-activity` alle 18:30): chat, forum, bacheca, eventi, nuovi membri, iscrizioni ai propri eventi. Solo ciò che è successo dopo l'ultima visita, massimo una email al giorno, categoria `daily`.
- Restano senza email per riservatezza: "Mi interessa" non ricambiato, match rifiutato, "Regala un incontro" rifiutato.
- Motivazione: richiesta di Laura
- SQL eseguito: DA ESEGUIRE `riepilogo_del_giorno.sql` (solo per il riepilogo del giorno)

## 2026-12-28 — La tua rete: di nuovo tutta la rete nel disegno
- File modificati: `NetworkMap`, `KMatchNetworkController`, vista `kmatch/network`, `lang/{it,en}/kmatch_network.php`, `KMatchNetworkTest`
- Cosa è cambiato: tornano i tre cerchi sempre visibili e i tre numeri a lato. Chi si conosce ha sempre la foto grande con "+N" persone che apre; le altre foto entrano finché c'è posto, poi ogni persona è un punto. Toccando chi si conosce si accende tutto il suo ramo, toccando gli altri la strada per raggiungerli. Schede, consigliati, elenco e filtri non cambiano.
- Motivazione: Laura preferiva il disegno di prima, che dà l'idea del moltiplicatore di relazioni
- SQL eseguito: no, non serve

## 2026-12-28 — La tua rete: leggibile anche con centinaia di membri
- File NUOVI: vista `kmatch/_network_via`
- File modificati: `KMatchNetworkController`, `NetworkMap`, `PersonCards` (`reasons()` pubblico), viste `kmatch/network`, `one-to-ones/show`, `lang/{it,en}/kmatch_network.php`, `KMatchNetworkTest`
- Cosa è cambiato: i tre livelli sono schede e se ne apre uno alla volta (`?livello=1|2|3`, si parte da "Ti possono presentare"). In cima 6 consigliati in base alle professioni e ai clienti cercati, poi elenco a righe, 20 alla volta con "Mostra altri" (`?mostra=`). Filtri validi per tutti i livelli, con in più "Chi te la presenta". Il disegno mostra solo chi si conosce già (massimo 10 posti), con il numero di persone che può presentare: toccandolo compaiono fino a 18 di loro. "Attraverso chi" diventa "Chi può presentarti altre persone".
- Motivazione: richiesta di Laura
- SQL eseguito: no, non serve

## 2026-12-28 — Messaggi: pagina tagliata
- File modificati: viste `conversations/{index,show}`
- Cosa è cambiato: la colonna di destra scorre e si legge fino in fondo (prima `.km-chat-panel{overflow:hidden}` annullava lo scorrimento), ed è più compatta. Conversazione e campo del messaggio stanno nella finestra anche su schermi bassi. Barre di scorrimento sottili e scure, nessuna barra se la conversazione è vuota. Sul telefono, dentro una conversazione, il pulsante della chat del Pianeta è nascosto perché copriva il tasto Invia. Su computer tolta la freccia "indietro" (l'elenco è già accanto) e corrette le icone di Invia e Cerca, troppo piccole.
- Motivazione: segnalazione di Laura
- SQL eseguito: no, non serve

## 2026-12-28 — Regala un incontro: invito per email e link a tempo
- File NUOVI: `GiftGuests` (persona invitata), `GiftGuestController`, `GiftGuestNotification`, `GiftEmailBlock`, comando `kommunity:gift-meetings` (ogni ora, 9-20), viste `gift-guest/*`, `lang/{it,en}/gift_guest.php`, migration `2026_12_28_300001_gift_meeting_by_email`, `regala_un_incontro_con_email.sql`, `tests/Feature/GiftMeetingTest.php`
- File modificati: `GiftMeetings`, `GiftInvite`, `GiftMeetingController`, `GiftMeetingNotification`, `KMatchPresentations`, `MemberIntroduction`, `KMatchController`, `OneToOneBooking`, `OneToOneController`, `NextMove`, `PersonalCalendarFeed`, `IcsCalendar`, `RegisteredUserController`, `KMatchMaintenance`, pagina admin "Cosa funziona", viste `kmatch/gift_meetings`, `one-to-ones/index`, `auth/register`, testi IT/EN, rotte
- Cosa è cambiato: chi invita inserisce anche l'email. Dopo il sì del membro la persona riceve un link personale (30 giorni, `giorni` nel flag) con cui vede solo quel membro e fissa, sposta o annulla una sola videochiamata, senza account. Può iscriversi dallo stesso link: il 1:1 passa nelle due agende. Alla scadenza il link si chiude; i dati si cancellano 30 giorni dopo e resta un'impronta dell'email per i limiti. Email di un membro già iscritto = "Vi presento", senza dirlo a chi invita. Tolto il messaggio da copiare per WhatsApp.
- Motivazione: richiesta di Laura del 28/12/2026
- SQL eseguito: no, da lanciare `regala_un_incontro_con_email.sql` prima dell'update
- Note: il link della videochiamata va solo per email; gli incontri con gli ospiti occupano gli orari del membro (`OneToOneBooking::guestMeetings`)

## 2026-12-28 — Messaggio diretto: destinatario già scelto anche se di un altro Pianeta
- File NUOVI: `tests/Feature/DirectMessageLinkTest.php`
- File modificati: `ConversationController`, viste `conversations/{index,show}`, `members/_interactions`
- Cosa è cambiato: `/conversations?to=ID` apre la conversazione già esistente con quella persona, con il cursore nel campo del messaggio; se non c'è, apre "Nuovo messaggio" con il destinatario fisso (senza elenco) anche quando non è del Pianeta attivo. L'elenco resta solo per il pulsante "Nuovo messaggio" e mostra le stesse persone di K-Members: attive, visibili e del Pianeta attivo. Nel profilo membro "Apri" (sezione messaggi) porta alla conversazione e non più alla lista.
- Motivazione: segnalazione di Laura (dal profilo di Federico Drago chiedeva di selezionare un utente)
- SQL eseguito: no, non serve

## 2026-12-28 — Logo al posto delle iniziali in tutte le pagine
- File modificati: `NetworkMap`, `LeaderStats`, `CardController`, `EventCheckinController`, `MyContactsController`, `OpportunityBoardController`, `PlanetChatController`, viste `kmatch/_avatar`, `components/{person-card,dashboard/one-to-one-row}`, `dashboard`, `layouts/sidebar`, `conversations/{index,show}`, `one-to-ones/{index,show,book}`, `board/index`, `card/show`, `events/checkin`, `forum/index`, `leader-stats/index`, `NetworkingFeaturesTest`
- Cosa è cambiato: ovunque si mostra un membro si usa `MemberProfile::displayImageUrl()` (foto profilo o, se manca, logo). Nel modulo del profilo foto e logo restano separati; il completamento profilo chiede ancora la foto.
- Motivazione: segnalazione di Laura su "La tua rete" (prima era corretto solo l'elenco K-Members)
- SQL eseguito: no, non serve
- Note: chi carica solo alcune colonne del profilo deve includere sia `avatar` sia `logo`

## 2026-12-28 — K-Match: una sola ricerca al posto di "Di cosa hai bisogno?"
- File modificati: `NeedFinder`, `KMatchHelp`, `MissingNeeds`, `KMatchNetworkController`, `KMatchHelpController`, viste `kmatch/{need,_need_form}`, `lang/{it,en}/kmatch_network.php`, `KMatchNetworkTest`
- Cosa è cambiato: tolta la scelta "Chi può presentarmi qualcuno", ripetizione dell'altra ricerca. Titolo "Trova chi può aiutarti" con una riga di spiegazione. I risultati della ricerca rimasta non cambiano. Le richieste di aiuto già inviate restano com'erano.
- Motivazione: richiesta di Laura
- SQL eseguito: no, non serve

## 2026-12-28 — Ospiti agli eventi e pagina admin "Cosa funziona"
- File NUOVI: `app/Services/{EventGuests,FeatureUsage}.php`, `app/Models/EventGuest.php`, `app/Http/Controllers/EventGuestController.php`, `app/Notifications/EventGuestNotification.php`, `app/Console/Commands/EventGuestEmails.php`, `app/Filament/Pages/FeatureUsagePage.php`, viste `event-guests/*` e `filament/pages/feature-usage`, `lang/{it,en}/event_guests.php`, migration `2026_12_28_200001_create_event_guests`, `ospiti_agli_eventi.sql`, `tests/Feature/EventGuestsAndFeatureUsageTest.php`
- File modificati: `Event`, `EventController`, `MembershipApplication`, `MembershipApplicationController`, `MonthlyMeeting`, `EventResource`, `MembershipApplicationResource`, `AdminHelp`, `routes/{web,console}.php`, `events/show`, `AdminPagesSmokeTest`
- Ospiti (flag `event_guests`, spento): chi gestisce apre l'evento (`events.guests_open`), i membri hanno un messaggio pronto con il proprio link (`/evento/{slug}?da=codice`), l'ospite lascia nome, email e professione. Il link dell'incontro arriva solo per email. `kommunity:event-guests` (ogni ora, 9-20): promemoria del giorno prima, candidatura già compilata il giorno dopo (solo a chi è venuto, se le presenze sono segnate), cancellazione dopo 90 giorni. Gli ospiti occupano i posti dell'evento. Candidature con origine `event`, presentate da chi ha invitato.
- Riservatezza: se l'email è di un membro la pagina risponde come sempre e lo spiega solo per email.
- "Cosa funziona" (solo admin, nessun flag, nessun SQL): percorso degli iscritti con chi è fermo a ogni passo e uso di ogni funzione negli ultimi 30 giorni. Usa solo dati già presenti; pagine da leggere ed email automatiche risultano "Non si misura".
- Motivazione: richiesta di Laura (punti 1 e 2)
- SQL eseguito: DA ESEGUIRE `ospiti_agli_eventi.sql`, dopo `favori_regali_e_incontro_mensile.sql` e prima dell'aggiornamento

## 2026-12-28 — Ricambia il favore, Regala un incontro, Il tuo prossimo match, incontro online del mese
- File NUOVI: `app/Services/KMatch/{ReturnFavor,GiftMeetings,MatchRhythm}.php`, `app/Services/MonthlyMeeting.php`, `app/Models/{KMatchFavor,GiftInvite}.php`, `app/Http/Controllers/{KMatchFavorController,GiftMeetingController,MatchRhythmController}.php`, `app/Notifications/{GiftMeetingNotification,KMatchNextDateNotification}.php`, `app/Console/Commands/PlanMonthlyMeeting.php`, `app/Filament/Resources/KMatchFavors/*`, viste `kmatch/{favors,gift_meetings,rhythm}` e `emails/kmatch-next-date`, `lang/{it,en}/{kmatch_favor,gift_meeting,kmatch_rhythm,monthly_meeting}.php`, migration `2026_12_28_100001_favors_gifts_rhythm_and_monthly_meeting`, `favori_regali_e_incontro_mensile.sql`, `tests/Feature/FavorsGiftsAndRhythmTest.php`
- File modificati: `KMatchService`, `KMatchPresentations`, `NextMove`, `EmailPreferences`, `KMatchMaintenance`, `MemberProfile`, `RegisteredUserController`, `AdminHelp`, `routes/{web,console}.php`, viste `kmatch/{index,introductions}` ed `events/show`, `lang/{it,en}/next_move.php`
- Cosa è cambiato, i quattro flag spenti all'inizio: `kmatch_favors` (`/k-match/ricambia`: dopo una referenza confermata o una presentazione che ha portato a un incontro, negli ultimi 60 giorni, propone fino a 6 contatti da presentare; se non c'è nessuno la richiesta va in Admin › Favori da ricambiare; nessuna email); `gift_meeting` (`/regala-un-incontro`: messaggio pronto per una persona non iscritta, con il nome del membro solo dopo il suo sì; il sito non scrive mai alla persona invitata); `kmatch_next_date` (email dopo un match, da quando può arrivarne un altro, massimo una ogni 28 giorni, pagina `/k-match/ritmo` con conferma); `monthly_meeting` (`kommunity:monthly-meeting`, ogni giorno alle 7:30: un evento online al mese per tutti).
- Riservatezza: un no a "Regala un incontro" resta "in attesa" per chi invita; della persona non iscritta si tengono solo nome e lavoro, cancellati dopo 90 giorni senza iscrizione.
- La descrizione degli eventi ora rispetta gli a capo.
- Motivazione: richiesta di Laura (punti da 1 a 4)
- SQL eseguito: DA ESEGUIRE `favori_regali_e_incontro_mensile.sql` prima dell'aggiornamento

## 2026-12-23 — La tua rete: nuova grafica
- File NUOVI: `app/Services/KMatch/NetworkMap.php`
- File modificati: `KMatchNetworkController`, `resources/views/kmatch/network.blade.php`, `lang/{it,en}/kmatch_network.php`, `tests/Feature/KMatchNetworkTest.php`
- Cosa è cambiato: nel disegno ci sono foto o iniziali e le linee di chi può presentare chi; toccando una persona si accende la strada per raggiungerla, con il collegamento alla sua scheda. Numeri, professioni e "attraverso chi" compatti accanto al disegno. Schede con il colore del cerchio, pagina larga come la barra in alto.
- Motivazione: richiesta di Laura
- SQL eseguito: no, non serve

## 2026-12-23 — K-Match in un minuto e La tua prossima mossa
- File NUOVI: `app/Services/KMatch/{QuickSetup,PickerOptions}.php`, `app/Services/NextMove.php`, `app/Http/Controllers/QuickSetupController.php`, viste `kmatch/{quick_setup,_picker,_picker_assets}`, `lang/{it,en}/{quick_setup,next_move}.php`, migration `2026_12_23_500001_kmatch_quick_setup_and_next_move`, `un_minuto_e_prossima_mossa.sql`, `tests/Feature/QuickSetupAndNextMoveTest.php`
- File modificati: `DashboardController`, `ProfileEssentialsController`, `KMatchController`, `KMatchNetworkController`, `MemberProfile`, viste dashboard, `kmatch/index`, `kmatch/can_introduce`, `routes/web.php`; in `aiuto_e_seguito_presentazioni.sql` corretto solo il controllo finale (errore #1109 di phpMyAdmin)
- Cosa è cambiato, i due flag spenti all'inizio: `kmatch_quick_setup` (pagina `/k-match/un-minuto`: professionisti da conoscere, clienti tipo, orari per i 1:1; si chiede solo quello che manca, le scelte già fatte non si toccano; compare dopo il primo profilo, in dashboard e in K-Match; "Più tardi" o una risposta parziale = 14 giorni di pausa); `dashboard_next_move` (in dashboard una sola cosa da fare, prima le persone che aspettano una risposta, solo dalle funzioni accese).
- Motivazione: richiesta di Laura (punti 2 e 5 dell'ultimo elenco)
- SQL eseguito: DA ESEGUIRE `un_minuto_e_prossima_mossa.sql` prima dell'aggiornamento

## 2026-12-23 — K-Match: chi manca, seguito delle presentazioni, rete cresciuta, richieste di aiuto, conosciuti a un evento
- File NUOVI: `app/Services/KMatch/{MissingNeeds,IntroductionOutcomes,KMatchHelp,EventAcquaintances}.php`, `app/Models/{KMatchMissingNeed,KMatchHelpRequest,KMatchHelpReply,EventAcquaintance}.php`, `app/Http/Controllers/KMatchHelpController.php`, `app/Notifications/{KMatchHelpNotification,EventAcquaintanceNotification}.php`, `app/Filament/Resources/MissingNeeds/*`, `IntroductionFunnelWidget`, viste `kmatch/{help,_event_met}` e `filament/introduction-funnel`, `lang/{it,en}/{kmatch_help,kmatch_events}.php`, migration `2026_12_23_400001_kmatch_help_outcomes_and_events`, `aiuto_e_seguito_presentazioni.sql`, `tests/Feature/KMatchHelpAndOutcomesTest.php`
- File modificati: `MemberNetwork`, `NeedFinder`, `KMatchService`, `KMatchReliability`, `PlanetDigest`, `SendWeeklyDigest`, `WeeklyDigestNotification`, `KMatchMaintenance`, controller e viste K-Match, 1:1, eventi, `AdminHelp`, `EmailPreferences`, `routes/web.php`, testi
- Cosa è cambiato, ogni flag spento all'inizio: `kmatch_missing` (le ricerche senza risultati arrivano al team senza il nome di chi cercava, email e telefoni tolti dal testo); `kmatch_intro_outcome` (chi presenta sa se le due persone si sono incontrate e se è nata una referenza, +5 di affidabilità per incontro, massimo +15); `kmatch_network_growth` (dopo un 1:1 e nel riepilogo settimanale: chi ti può presentare la persona incontrata); `kmatch_help` (la richiesta va, con il consenso di chi cerca, a massimo 5 persone adatte, aperta 14 giorni); `kmatch_event_network` ("ci siamo conosciuti" entro 30 giorni dall'evento, vale solo se confermano entrambi). In Admin › K-Match c'è sempre il riquadro "Le presentazioni".
- Riservatezza: a chi cerca non si dice chi ha risposto "Non questa volta"; a chi aspetta una conferma non si dice "Non ricordo"; chi viene presentato legge che cosa saprà chi fa la presentazione. All'accensione non partono avvisi per incontri di più di 14 giorni prima.
- Sistemata anche la pagina evento sul telefono: la tabella delle risposte allargava la pagina e tagliava i riquadri.
- Motivazione: richiesta di Laura ("Tutti e sei" i nuovi punti)
- SQL eseguito: DA ESEGUIRE `aiuto_e_seguito_presentazioni.sql` prima dell'aggiornamento e dopo `vi_presento_e_rete.sql`

## 2026-12-23 — K-Match attraverso le persone: Vi presento, La tua rete, Di cosa hai bisogno?, primi passi e pausa
- File NUOVI: `app/Services/KMatch/{MemberNetwork,KMatchPresentations,NeedFinder}.php`, `app/Http/Controllers/KMatchNetworkController.php`, `resources/views/kmatch/{network,_network_person,can_introduce,need,_need_form,_ask_intro,_pause_box}.blade.php`, `resources/views/one-to-ones/commitments.blade.php`, `lang/{it,en}/kmatch_network.php`, `database/migrations/2026_12_23_300001_kmatch_presentations_and_network.php`, `vi_presento_e_rete.sql`, `tests/Feature/KMatchNetworkTest.php`
- File modificati: `KMatchService`, `KMatchScorer`, `KMatchController`, `OneToOnePageController`, `EmailPreferencesController`, `OneToOneCommitments`, `OneToOneGuide`, `MemberIntroduction`, `MemberProfile`, `KMatchIntroductionNotification`, viste K-Match, 1:1, profilo e preferenze, `routes/web.php`, `lang/{it,en}/{kmatch,kmatch_intro,oto,directory}.php`
- Cosa è cambiato, ogni flag spento all'inizio: `kmatch_present` (chi conosce due persone le presenta, il match nasce solo se accettano entrambe); `kmatch_can_introduce` (professioni e clienti che si possono presentare, +8 o +12 punti); `kmatch_network` (tre cerchi, per professione, attraverso chi, filtri); `kmatch_need` (chi risolve un problema o chi può presentarmi qualcuno, con la zona); `kmatch_doors` (a parità di affinità viene prima chi avvicina più persone nuove); `kmatch_pause_box` (pausa e frequenza in cima ai K-Match). Con `one_to_one_commitments` acceso c'è anche la pagina `/one-to-one/primi-passi`.
- Chi conosce chi: 1:1, messaggi con risposta in conversazioni a due (si tolgono con `kmatch_network` › `conta_messaggi` = 0), presentazioni accettate, referenze, inviti, "Ci conosciamo già". Il tipo di legame lo vedono solo i due interessati. `member_profiles.match_bridge`: chi lo toglie non compare tra chi può presentare.
- Motivazione: richiesta di Laura (proposte 4, 5, 6, 7 del video e sei proposte dalle schermate)
- SQL eseguito: DA ESEGUIRE `vi_presento_e_rete.sql` prima dell'aggiornamento
- Note: "Non ho saputo più nulla" non si mostra mai all'autore, nemmeno nella pagina dei primi passi. In Blade non mescolare `@php(...)` in linea con un blocco `@php … @endphp` più sotto nello stesso file: si rompe la compilazione.

## 2026-12-23 — Email al leader quando entra un nuovo iscritto nel Pianeta
- File NUOVI: `app/Notifications/PlanetNewMemberNotification.php`, `tests/Feature/PlanetNewMemberTest.php`
- File modificati: `app/Services/PlanetMembership.php`, `app/Support/PlanetLeaders.php`, `app/Models/ChapterInvitation.php`, `app/Filament/Resources/Chapters/RelationManagers/JoinRequestsRelationManager.php`, `lang/{it,en}/planet_admin.php`
- Cosa è cambiato: i leader del Pianeta ricevono email, campanella e push quando una persona entra con link d'invito, invito via email, candidatura approvata, lista d'attesa o proposta di altro Pianeta. Non la riceve chi lo sa già (chi ha approvato, chi ha invitato via email e riceve "ha accettato il tuo invito"). Con Pianeta al completo resta l'avviso "in attesa di una decisione".
- Motivazione: richiesta di Laura
- SQL eseguito: no, non serve
- Note: gli inserimenti a mano dal pannello admin (Aggiungi al Pianeta, modifica profilo) non avvisano il leader.

## 2026-12-23 — Match: primo passo scritto, traccia dell'incontro, motore che impara e numeri del percorso
- File NUOVI: `app/Models/OneToOneCommitment.php`, `app/Services/OneToOne/{OneToOneCommitments,OneToOneGuide}.php`, `app/Services/KMatch/{KMatchLearning,KMatchFunnel}.php`, `app/Notifications/OneToOneCommitmentNotification.php`, `app/Console/Commands/SendCommitmentReminders.php`, `app/Filament/Resources/MemberMatches/Widgets/MatchFunnelWidget.php`, `resources/views/one-to-ones/{_commitments,_guide}.blade.php`, `resources/views/filament/match-funnel.blade.php`, `database/migrations/2026_12_23_200001_create_one_to_one_commitments.php`, `primi_passi_1to1.sql`, `tests/Feature/{FirstStepsTest,KMatchLearningTest,OneToOneJourneyTestCase}.php`
- File modificati: `OneToOnePageController`, `KMatchService`, `KMatchReliability`, `EmailPreferences`, pagine admin K-Match e Match da approvare, `AdminHelp`, `routes/{web,console}.php`, viste 1:1, `lang/{it,en}/{oto,kmatch_guide}.php`
- Cosa è cambiato: (1) flag `one_to_one_commitments` (spento): con 4 o 5 stelle il feedback chiede cosa farai ed entro quando (obbligatorio con 5), promemoria alla data, verifica chiesta all'altra persona dopo 7 giorni, i passi mantenuti alzano l'affidabilità (+5, massimo 15); "Non ho saputo più nulla" lo vedono solo gli admin. (2) flag `one_to_one_guide` (spento): traccia nella pagina del 1:1 prima dell'incontro. (3) `ai_matching` › `impara_dai_voti` = 1 (spento): voti, rifiuti e scarti degli ultimi 12 mesi correggono i punteggi (da −20 a +10) e bloccano le professioni concorrenti; si riammettono da Match da approvare (chiave `abbinamenti_riammessi`). (4) Admin › K-Match: percorso dei match in cinque numeri, sempre visibile.
- Motivazione: richiesta di Laura (proposte 1, 2, 3 e 8 dall'analisi del video)
- SQL eseguito: DA ESEGUIRE `primi_passi_1to1.sql` prima dell'aggiornamento
- Note: nessuna AI, solo regole. Il comando `kommunity:commitment-reminders` gira ogni giorno alle 9:15 con lo scheduler.

## 2026-12-23 — K-Members: titolo con il nome del Pianeta
- File modificati: `app/Http/Controllers/DirectoryController.php`, `resources/views/directory/index.blade.php`, `lang/{it,en}/directory.php`, `tests/Feature/NetworkingFeaturesTest.php`
- Cosa è cambiato: al posto della scritta fissa "Kommunity business interna" c'è "I professionisti del Pianeta <nome>"; senza Pianeta attivo "I professionisti di Kommunity".
- Motivazione: richiesta di Laura
- SQL eseguito: no, non serve

## 2026-12-23 — Pagina breve del profilo, candidati attivi e promemoria (spenti)
- File NUOVI: `app/Http/Controllers/ProfileEssentialsController.php`, `app/Services/{ProfileEssentials,ProfileReminders}.php`, `app/Console/Commands/SendProfileReminders.php`, `app/Notifications/ProfileIncompleteNotification.php`, `resources/views/profile/essentials.blade.php`, `lang/{it,en}/profile_essentials.php`, `database/migrations/2026_12_23_100001_add_profile_reminders.php`, `profilo_da_completare.sql`, `tests/Feature/ProfileEssentialsTest.php`
- Cosa è cambiato: chi non ha completato il profilo arriva su `/profile/essenziali` (professione, città e telefono se manca) invece che sul modulo lungo, e dopo il salvataggio torna alla sezione che stava aprendo. Chi entra da una candidatura approvata è attivo da subito (prima restava "In approvazione" per sempre). Nuovo flag `profile_reminders` (spento): massimo 3 promemoria a chi non finisce; con il flag acceso queste persone non ricevono più "Ci manchi".
- Motivazione: richiesta di Laura, 31 iscritti fuori da K-Match
- SQL eseguito: DA ESEGUIRE `profilo_da_completare.sql` prima dell'aggiornamento
- Note: `cities` ha una colonna di testo `province` che copre la relazione omonima: usare `getRelationValue('province')`.

## 2026-12-23 — K-Match legge i testi del profilo a regole (spento di default)
- File NUOVI: `app/Services/KMatch/ProfileTopics.php` (ambiti, parole e mestieri che si completano), `tests/Feature/KMatchProfileReadingTest.php`
- File modificati: `app/Services/KMatch/{KMatchScorer,KMatchService}.php`, `app/Filament/Resources/{FeatureFlags/FeatureFlagResource,MemberMatchSuggestions/MemberMatchSuggestionResource}.php`, `lang/{it,en}/kmatch.php`
- Cosa è cambiato: con Feature flags › ai_matching › `leggi_profili` = 1 il calcolo legge anche la bio, distingue cosa uno offre da chi cerca, riconosce lo stesso ambito detto con parole diverse, abbina professioni vicine o complementari e mette da parte i concorrenti. Accende anche `calcolo_migliorato`.
- Nessun servizio esterno: i testi non escono dal sito. Senza la chiave i punteggi restano quelli di prima.
- Motivazione: richiesta di Laura (qualità dei match, senza AI)
- SQL eseguito: no, non serve

## 2026-12-23 — Admin: spiegazione in alto su ogni pagina e righe dei match leggibili
- File NUOVI: `app/Filament/Support/AdminHelp.php` (tutti i testi), `resources/views/filament/{page-help,match-details}.blade.php`
- File modificati: `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/Resources/{MatchComparisons,MemberMatchSuggestions}/*`, `tests/Feature/AdminPagesSmokeTest.php`
- Cosa è cambiato: riquadro "A cosa serve questa pagina" (richiudibile) in bacheca, impostazioni e in tutti gli elenchi; in "Confronto calcoli" e "Match da approvare" righe basse con motivi brevi, e dettaglio completo cliccando la riga.
- Una nuova risorsa admin va aggiunta in `AdminHelp::TEXTS`: il test segnala quelle senza testo.
- Motivazione: richiesta di Laura
- SQL eseguito: no, non serve

## 2026-12-23 — Referenze: tra Pianeti diversi, un passaggio in meno, punti senza euro
- File NUOVI: `app/Services/ReferralContacts.php`, `tests/Feature/ReferralFlowTest.php`
- File modificati: `app/Http/Controllers/{ReferralController,MemberOnepageController}.php`, `app/Services/{ReferralScoreService,MemberAnalyticsService}.php`, `app/Services/KMatch/KMatchValue.php`, `app/Enums/ReferralStatus.php`, `app/Models/Referral.php`, `app/Filament/{Resources/Referrals/ReferralResource,Widgets/ReferralLeaderboardWidget}.php`, `app/Notifications/{ReferralValueDeclared,ReferralConfirmed,ReferralClientConfirmed,KMatchReminder}Notification.php`, `resources/views/referrals/index.blade.php`, `lang/{it,en}/{referrals,push,email_prefs}.php`
- Cosa è cambiato: si può segnalare anche chi si è incontrato in un 1:1 o conosciuto con K-Match fuori dai propri Pianeti; la conferma del cliente chiude la referenza e dà subito i punti (l'admin è avvisato e può annullarla, o confermare se il cliente non risponde); importo facoltativo; 50 punti a referenza, niente punti per gli euro. Gli importi degli altri non compaiono in classifica.
- Lo stato storico `client_confirmed` ora vale come `confirmed`.
- Motivazione: richiesta di Laura
- SQL eseguito: no, non serve

## 2026-12-23 — Profilo: "Seleziona tutti" nelle professioni da conoscere
- File NUOVI: `tests/Feature/SelectAllProfessionsTest.php`
- File modificati: `resources/views/profile/partials/{_multiselect,update-profile-information-form}.blade.php`, `app/Models/Profession.php`, `app/Services/KMatch/{KMatchService,KMatchProfileCoach,KMatchProfileApplier}.php`, `app/Http/Controllers/ProfileController.php`, `lang/{it,en}/profile.php`
- Cosa è cambiato: voce "Seleziona tutti" (con una ricerca agisce solo sui risultati). Chi sceglie almeno l'80% delle professioni attive vale "nessuna preferenza" in K-Match e nell'affinità; ai testi AI arriva "tutte le professioni" invece dell'elenco.
- Motivazione: richiesta di Laura; senza la seconda parte chi le seleziona tutte prenderebbe i punti "professione cercata" con chiunque.
- SQL eseguito: no, non serve

## 2026-12-23 — Admin: errore 500 su Disponibilità
- File NUOVI: `app/Policies/AvailabilitySlotPolicy.php`, `tests/Feature/AdminPagesSmokeTest.php`
- File modificati: `app/Policies/OneToOnePolicy.php`, `app/Providers/AppServiceProvider.php`
- Cosa è cambiato: gli slot hanno una policy propria; elenco e modifica si aprono e gli admin possono gestire gli slot di tutti. Dal sito ognuno elimina solo i propri, come prima.
- Motivazione: segnalazione di Laura; gli slot usavano la policy dei one-to-one, che accetta solo richieste one-to-one.
- SQL eseguito: no, non serve

## 2026-12-23 — Uscita dall'impersonificazione (404)
- File NUOVI: `tests/Feature/ImpersonateTest.php`
- File modificati: `routes/web.php`, `app/Http/Controllers/Admin/ImpersonateController.php`, `app/Filament/Resources/Users/UserResource.php`, `resources/views/layouts/app.blade.php`, `public/css/kommunity.css`, `lang/{it,en}/nav.php`
- Cosa è cambiato: "Esci dall'impersonificazione" riporta al proprio account admin; funziona anche da un membro con email non verificata; passando da un account all'altro il pannello admin non disconnette più; barra leggibile e tradotta.
- Motivazione: segnalazione di Laura; la rotta `/admin/impersonate/{user}` intercettava `/admin/impersonate/stop`.
- SQL eseguito: no, non serve

## 2026-12-23 — Messaggi di errore di accesso e recupero password
- File NUOVI: `lang/{it,en}/passwords.php`
- File modificati: `lang/{it,en}/auth.php`, `lang/it/validation.php`, `app/Http/Requests/Auth/LoginRequest.php`, `resources/views/auth/{forgot-password,reset-password,confirm-password,verify-email}.blade.php`, `resources/views/layouts/guest.blade.php`, `tests/Feature/Auth/{AuthenticationTest,PasswordResetTest}.php`
- Cosa è cambiato: al posto di `passwords.user` compare una frase chiara; il blocco dopo troppi tentativi indica i minuti (limite invariato: 5 tentativi, 15 minuti); titoli ed errori leggibili sul fondo scuro.
- Motivazione: segnalazione di Laura; mancava il file di traduzione `passwords`.
- SQL eseguito: no, non serve

## 2026-12-22 — K-Members: logo al posto dell'iniziale se manca la foto
- File modificati: `app/Models/MemberProfile.php`, `resources/views/directory/index.blade.php`, `resources/views/members/show.blade.php`, `tests/Feature/NetworkingFeaturesTest.php`
- Cosa è cambiato: l'elenco usa la stessa immagine della scheda membro (foto profilo o, se manca, logo aziendale), con `MemberProfile::displayImageUrl()`.
- Motivazione: chi aveva caricato la foto solo nel campo logo si vedeva nella scheda ma non nell'elenco.
- SQL eseguito: no, non serve

## 2026-12-22 — K-Match: calcolo reciproco e confronto (fase 2 di Smart Match)
- File NUOVI: `app/Services/KMatch/PairPlanner.php`, `app/Filament/Resources/MatchComparisons/*`, `tests/Feature/KMatchReciprocalTest.php`
- File modificati: `app/Services/KMatch/{KMatchService,KMatchScorer}.php`, `app/Models/MemberMatchSuggestion.php`, `app/Filament/Resources/{MemberMatchSuggestions/MemberMatchSuggestionResource,FeatureFlags/FeatureFlagResource}.php`, `lang/{it,en}/kmatch.php`
- Cosa è cambiato: nuovo calcolo che valuta quanto A serve a B e quanto B serve ad A (il lato più debole pesa il 70%), propone solo coppie con un motivo professionale, tiene l'affidabilità fuori dalla percentuale (vale solo a parità di punti) e abbina più persone possibile dando la precedenza a chi aspetta da più tempo. Si comanda da `ai_matching` › `calcolo_reciproco`: vuoto o 0 = spento (default); `confronto` = gira accanto a quello attuale senza inviare nulla (serve `approvazione_admin` = 1) e gli admin giudicano le coppie in "Confronto calcoli"; 1 = sostituisce quello attuale, anche per le percentuali in directory.
- Motivazione: fase 2 approvata da Laura.
- SQL eseguito: no, non serve (le coppie di prova usano `member_match_suggestions` con stati `trial*`)
- Note: le coppie `trial*` non contano come match aperti né per la frequenza; quelle bocciate (`trial_bad`) non vengono più proposte da nessuno dei due calcoli.

## 2026-12-22 — K-Match: motore sicuro (fase 1 di Smart Match)
- File modificati: `app/Services/KMatch/{KMatchService,KMatchScorer}.php`, `app/Services/{Features,DirectorySearch,PersonCards,PlanetDigest,MonthlyRecap}.php`, `app/Models/MemberMatchSuggestion.php`, `app/Filament/Resources/{MemberMatchSuggestions/MemberMatchSuggestionResource,FeatureFlags/FeatureFlagResource}.php`, `lang/{it,en}/directory.php`, `tests/Feature/{KMatchTest,KMatchSafeEngineTest}.php`
- Cosa è cambiato (subito): lo storico non legge più `member_profiles.sector_id` (colonna tolta ad aprile, su MySQL bloccava il giro) ma le categorie; nessuno riceve più match di quanti ne ha chiesti nello stesso giro, e la frequenza vale anche per chi viene scelto; "Approva e invia" ricontrolla le due persone e, se una non è più disponibile, annulla il suggerimento (stato `cancelled`, la coppia può essere riproposta) senza inviare nulla.
- Cosa è cambiato (spento, si accende con `calcolo_migliorato` = 1 nel flag `ai_matching`): riconosce SEO, HR, AI e singolari/plurali, +15 punti a chi si cerca a vicenda, categoria in comune 10 punti invece di 5.
- Novità per tutti i flag: impostazione `pubblico` = `tutti` (default) | `admin` | `volontari`, con `volontari` = email o ID separati da virgola.
- Motivazione: difetti trovati nell'analisi Smart Match; fase 1 approvata da Laura.
- SQL eseguito: no, non serve
- Note: SQLite accetta in silenzio le colonne inesistenti, quindi i test non vedono questo tipo di errore: provare le query nuove anche su MySQL/MariaDB.

## 2026-12-22 — Gestione Pianeta: avvisi, ruoli, storico, comunicazioni programmate, esportazione
- File NUOVI: `app/Models/PlanetLog.php`, `app/Services/{PlanetAnnouncements,PlanetReminders}.php`, `app/Notifications/PlanetNoticeNotification.php`, `app/Console/Commands/{SendPlanetAnnouncements,RemindPlanetRequests}.php`, vista `planet-admin/_storico`, migration `2026_12_22_600001`, `gestione_pianeta_2.sql`, `tests/Feature/{PlanetExtrasTest,PlanetAdminTestCase}.php`
- Cosa è cambiato: chi viene tolto (da leader o admin) riceve un avviso con motivo facoltativo; posto libero segnalato a leader e admin con il primo in lista; promemoria per richieste senza risposta (3 giorni ai leader, 7 agli admin); pulsanti evento e invito già sul Pianeta gestito; permessi letti una volta per pagina; il leader assegna i ruoli (permesso `roles.assign`), mai con più permessi dei suoi né un ruolo Leader; storico delle decisioni; comunicazioni programmate, per professione e con letture; ricerca ed Excel dei membri; proposta di un altro Pianeta a chi è in attesa.
- Motivazione: ottimizzazioni proposte e approvate da Laura.
- SQL eseguito: no → `gestione_pianeta_2.sql`, dopo `gestione_pianeta.sql` e prima del deploy
- Note: con un limite attivo, un posto libero spetta a chi è già in lista: chi arriva dopo si mette in fila. Nuovi comandi pianificati `kommunity:planet-announcements` (ogni 5 minuti) e `kommunity:planet-requests` (ogni ora, 8-20): usano il cron già attivo.

## 2026-12-22 — Gestione Pianeta per i leader, permessi per leader e limite di membri

- File NUOVI: `app/Support/PlanetAccess.php`, `app/Services/PlanetMembership.php`, `app/Http/Controllers/PlanetAdminController.php`, `app/Models/PlanetAnnouncement.php`, `app/Notifications/{PlanetJoinRequest,PlanetJoinDecision,PlanetAnnouncement}Notification.php`, viste `planet-admin/*` e `events/edit`, lang `planet_admin` (it/en), migration `2026_12_22_100001`, `gestione_pianeta.sql`, `tests/Feature/PlanetAdminTest.php`
- Cosa è cambiato: `chapters.max_members` (vuoto = nessun limite); oltre il limite l'account si crea e la richiesta va in lista d'attesa, decide admin o leader. Pannello `/pianeta/gestione` con richieste, membri, eventi (anche modifica e bozze), comunicazioni, limiti e scheda. Permessi del singolo leader in Pianeti › Leader › Permessi (`chapter_leaders.permissions`, NULL = tutti); i permessi dei Ruoli Pianeta ora hanno effetto.
- Motivazione: richiesta di Laura (punti 5 e 6 del 22/12)
- SQL eseguito: no → `gestione_pianeta.sql`, prima del deploy
- Note: approvazione/rifiuto di candidature e richieste passa sempre da `PlanetMembership`; i controlli sui permessi sempre da `PlanetAccess`.

## 2026-12-22 — K-Members: ordinamento per cognome A-Z / Z-A in un select
- File modificati: `app/Http/Controllers/DirectoryController.php`, `app/Services/DirectorySearch.php`, `resources/views/directory/index.blade.php`, `lang/{it,en}/directory.php`, `tests/Feature/NetworkingFeaturesTest.php`
- Cosa è cambiato: al posto dei pulsanti c'è un select "Ordina" con Cognome A-Z, Cognome Z-A e Più affini a me. Il cognome si ricava dal nome completo: ultima parola più eventuali particelle (De Luca, La Rosa).
- Motivazione: richiesta di Laura.
- SQL eseguito: no
- Note: non esiste un campo cognome separato; doppi cognomi e nomi scritti "Cognome Nome" finiscono sotto l'ultima parola.

## 2026-12-22 — K-Members: ordine casuale non mostrato e ordinamento A-Z
- File modificati: `app/Http/Controllers/DirectoryController.php`, `app/Services/DirectorySearch.php`, `resources/views/directory/index.blade.php`, `lang/{it,en}/directory.php`, `tests/Feature/NetworkingFeaturesTest.php`
- Cosa è cambiato: l'elenco resta in ordine casuale se non si sceglie un ordinamento, ma la voce "Casuale" non compare più; nuovo ordinamento "A-Z" per nome. L'ordine casuale è diverso per ogni persona e resta fisso mentre sfoglia le pagine (seme in sessione, rinnovato dopo 60 minuti riaprendo la prima pagina). Il filtro "Nuovi membri" passa da 30 a 7 giorni; nelle statistiche leader "Nuovo" resta 30 giorni.
- Motivazione: richiesta di Laura. Prima l'ordine era in cache per Pianeta e, se scadeva tra una pagina e l'altra, qualcuno poteva ripetersi o mancare.
- SQL eseguito: no

## 2026-12-22 — Accettazione dello Statuto in registrazione e candidatura
- File nuovi: `app/Services/Statute.php`, `app/Models/StatuteVersion.php`, `resources/views/components/statute-consent.blade.php`, `lang/{it,en}/statute.php`, migrazione `2026_12_22_500001_add_statute_acceptance`, `accettazione_statuto.sql`, `tests/Feature/StatuteAcceptanceTest.php`.
- File modificati: `RegisteredUserController`, `MembershipApplicationController`, `User`, `MembershipApplication`, risorse Filament Utenti/Candidature/Pagine, viste `auth/register`, `partials/membership-apply-home`, `card/show`.
- Cosa è cambiato: casella obbligatoria "accetto lo Statuto" su registrazione da invito, homepage e card. Il testo è la pagina CMS con slug `statuto`: finché non è pubblicata e compilata la casella non compare. Si salvano data e copia del testo accettato (`statute_versions`); all'approvazione della candidatura passano all'utente.
- Motivazione: richiesta di Laura; lo statuto è ancora da scrivere.
- SQL eseguito: no → lanciare `accettazione_statuto.sql` prima del deploy.

## 2026-12-17 — K-Match (match automatici), preferenze email, template email, .ics e link video 1:1
- File nuovi: `app/Services/KMatch/{KMatchScorer,KMatchService}.php`, `app/Models/{MemberMatch,MemberMatchRun}.php`, `app/Http/Controllers/{KMatchController,EmailPreferencesController,CalendarController}.php`, `app/Services/{EmailPreferences,Calendar/IcsCalendar}.php`, `app/Notifications/{KMatchProposedNotification,KMatchReminderNotification,KMatchText}.php`, `app/Notifications/Channels/KommunityMailChannel.php`, `app/Notifications/Listeners/BlockOptedOutEmails.php`, `app/Notifications/Concerns/AttachesOneToOneCalendar.php`, `app/Console/Commands/{RunKMatch,KMatchMaintenance}.php`, `app/Filament/Resources/MemberMatches/*`, viste `kmatch/*`, `profile/notifications`, `email/unsubscribe`, `vendor/mail/*`, `vendor/notifications/email`, lang `kmatch`, `email_prefs`, `calendar` (it/en), 3 test Feature.
- Cosa è cambiato: K-Match settimanale (lunedì 8:00) con affinità 0-100 e motivazioni, notifiche email/push/campanella, pagina match con 1:1 sugli slot interni, messaggio, "non fa per me", feedback; manutenzione giornaliera 9:00 (promemoria 7/14 gg, scadenza 21 gg con sostituto, feedback dopo 1:1 completato); admin Filament K-Match con statistiche, "Match del concierge" e "Calcola ora". Pagina Profilo › Notifiche e K-Match (preferenze per categoria + K-Match). Link di disiscrizione firmato + List-Unsubscribe. Template email con logo e colori Kommunity. 1:1 online: link Jitsi automatico; .ics + Google/Outlook su 1:1 accettati ed eventi, .ics allegato alle email di conferma. Fix: `OneToOneController@store` non va più in errore se manca `requested_at`.
- SQL eseguito: sì → `kmatch_e_preferenze_email.sql` (prima del deploy). Il flag `ai_matching` resta spento finché non lo accende l'admin.
- Note: serve il cron `schedule:run` attivo. `JITSI_DOMAIN` facoltativo in `.env` (default meet.jit.si).

## 2026-11-30 — Incidente di sicurezza: spam SEO (slot/togel) in public_html

- File modificati: `CHANGELOG_AI.md` (solo nota di registro, nessuna modifica al codice applicativo)
- Cosa è successo: in `public_html` trovati file estranei (`login`, `forgot-password`, `member/`, `pagina/`, `robots.txt`/`sitemap.xml` alterati, due file `google*.html` di verifica Search Console). Possibile `.htaccess` rinominato in `.htaccess22` il 28/11. Il repo sul server risultava con modifiche non committate (Deploy HEAD bloccato).
- Azioni: file spam rimossi a mano; da fare: cambio password cPanel/FTP/DB, verifica cron/FTP/hook git, confronto server vs repo, controllo Search Console.
- SQL eseguito: no
- Note: HEAD locale e server allineati a `cdaeef6`.

## 2026-07-27 — Nuovo flag "Card (etichetta)" per utente + colonna/filtro in elenco Utenti e Profili utenti

- File NUOVI: `database/migrations/2026_07_27_000001_add_card_label_flag_to_users_table.php`, `card_label_flag.sql` (root, per phpMyAdmin)
- File modificati: `app/Models/User.php`, `app/Filament/Resources/Users/UserResource.php`, `app/Filament/Resources/MemberProfiles/MemberProfileResource.php`
- Cosa è cambiato:
  1. **Nuove colonne su `users`**: `card_label_flag` (boolean, default false) e `card_label_flagged_at` (timestamp nullable, sincronizzato automaticamente in `User::booted()` ogni volta che `card_label_flag` cambia — da form, azione elenco, bulk, tinker, ecc.).
  2. **Filament → Utenti**: nuova colonna "Card (etichetta)" (badge Sì/No, sempre visibile, ordinabile), nuovo filtro `TernaryFilter` "Card (etichetta)" (Tutti/Sì/No), nuova azione riga "Flag Card (etichetta)" / "Rimuovi flag Card" (con conferma) per spuntare/togliere il flag direttamente dall'elenco, toggle nel form utente, colonna aggiunta anche all'export CSV.
  3. **Filament → Profili utenti**: stessa colonna "Card (etichetta)" (badge Sì/No, letta da `user.card_label_flag`), stesso filtro ternario (via `whereHas('user', ...)`) e stessa azione riga per flaggare/rimuovere, aggiunto `modifyQueryUsing(...)->with('user')` per evitare N+1.
- Motivazione: richiesta utente — poter spuntare per ogni utente un flag "Card (etichetta)" quando avviene un evento offline (es. consegna della card fisica), vederlo come Sì/No in entrambi gli elenchi admin (Utenti e Profili utenti) e poterlo filtrare.
- SQL eseguito: NO in locale (eseguire `php artisan migrate` in locale). **In produzione eseguire `card_label_flag.sql` in phpMyAdmin** prima del deploy (aggiunge le colonne e registra la migrazione).
- Note: backup `.bak.20260727` per `User.php`/`UserResource.php`/`MemberProfileResource.php`. Azione visibile solo a chi ha il permesso `gestire-utenti` (stesso permesso già usato per "Attiva utenti"). Nessuna stringa in `lang/`: il pannello Filament di questo progetto è interamente in italiano (nessun pattern bilingue esistente sulle altre risorse admin), quindi coerente non tradurlo.

## 2026-07-27 — Fix menu principale: le voci andavano a capo (K-Members, One-to-one)

- File modificati: `public/css/kommunity.css`
- Cosa è cambiato: aggiunta una nuova regola nella sezione "2. Reset / utilities": `.whitespace-nowrap { white-space: nowrap; }` (ricrea l'utility Tailwind mancante) + `nav .space-x-8 { flex-wrap: nowrap; overflow-x: auto; ... }` con `flex-shrink: 0` sui link, così il menu desktop non impila mai le voci e al limite scorre in orizzontale su schermi molto stretti.
- Motivazione: su `kommunity.it/directory` (e presumibilmente su tutte le pagine con la nav standard) le voci del menu andavano a capo dentro il singolo link (es. "K-" / "Members" su due righe). Verificato via browser (computed style live su kommunity.it): la classe `whitespace-nowrap` è presente nel markup di `components/nav-link.blade.php` ma **assente** dal bundle CSS compilato servito in produzione (`/build/assets/app-Do-KdZgF.css`) — build Vite non più allineata ai componenti Blade più recenti. Poiché il design system usa apposta `kommunity.css` per evitare dipendenze da npm/Vite in produzione (niente terminale su hosting condiviso), la correzione è stata fatta lì invece di forzare un rebuild Vite.
- SQL eseguito: NO.
- Note: backup `kommunity.css.bak.20260727`. Nessuna modifica ai file Blade. Il problema di fondo (bundle Vite disallineato) potrebbe riguardare anche altre classi Tailwind non usate qui — se in futuro altre utility sembrano "non funzionare" nonostante la classe sia nel markup, sospettare lo stesso disallineamento e verificare se conviene rieseguire `npm run build` in locale e ridistribuire, oppure aggiungere l'override qui.

## 2026-07-20 — Card: nuovi testi sezione ammissione ("non ci si iscrive, ci si propone")

- File modificati: `resources/views/card/show.blade.php`
- Cosa è cambiato: riscritti i testi della sezione candidatura per ospiti in tutte le 6 lingue inline (it/en/fr/es/de/ro). Nuovo messaggio: eyebrow "Accesso su selezione" → "Accesso su valutazione"; titolo "Entra in Kommunity" → "Chiedi di entrare in Kommunity"; testo intro → "Kommunity è a numero chiuso: professionisti e aziende, uno ad uno. Non ci si iscrive, ci si propone."; frase presentatore → ":name potrà presentarti, ma sarai ammesso solo se la posizione richiesta sarà libera." (rimosso il riferimento al Pianeta). Lessico "candidatura" → "proposta" anche su bottone ("Proponiti ora"), campo tipo ("Ti proponi come"), submit ("Invia la tua proposta"), privacy e messaggio di conferma ("Proposta ricevuta").
- Motivazione: richiesta utente — il senso deve essere "non ci si iscrive, ci si propone", accesso su valutazione (non selezione), ammissione condizionata alla disponibilità della posizione.
- SQL eseguito: NO.
- Note: backup `show.blade.php.bak.20260720`. Modificata SOLO la card: i testi analoghi della homepage (`lang/{it,en}/application.php`) sono rimasti invariati su scelta esplicita dell'utente. Nessun cambio di logica/route/JS: solo stringhe nell'array `$translations`.

## 2026-07-10 — Card: layout compatto per smartphone (niente scroll)

- File modificati: `resources/views/card/show.blade.php`
- Cosa è cambiato: (1) sezione candidatura compressa — da chiusa mostra solo eyebrow "Accesso su selezione" + bottone "Entra in Kommunity"; testo, presentatore e form si aprono al tocco (wrapper `#kc-join-more`). (2) Compattazione verticale generale per far stare la card in un viewport smartphone senza scroll: hero più basso (padding ridotto, avatar 72→58px, font ridotti), righe contatti più strette, e i tre bottoni Condividi / Salva biglietto / Aggiungi a Home riuniti in un'unica riga a griglia (`.kc-actions`, 2 colonne; "Aggiungi a Home" a riga piena quando appare). Social ridotti a 36px. Aggiornata anche la headline homepage: "Non cerchiamo iscritti. Costruiamo relazioni che contano." (`lang/{it,en}/application.php`).
- Motivazione: richiesta utente — la card superava l'altezza dello schermo del telefono.
- SQL eseguito: NO.
- Note: backup `show.blade.php.bak.20260709_v2` (pre-compattazione) e `.bak.20260709_v3` (pre-riduzione). Il salvataggio come immagine è invariato: la griglia azioni ha `data-noexport`.

## 2026-07-09 — Candidature di ammissione: form pubblico su card + homepage, approvazione admin

- File NUOVI: `app/Models/MembershipApplication.php`, `app/Http/Controllers/MembershipApplicationController.php`, `app/Filament/Resources/MembershipApplications/MembershipApplicationResource.php` (+ `Pages/ListMembershipApplications.php`), `app/Mail/MembershipApplicationReceivedMail.php`, `app/Mail/MembershipApprovedMail.php`, `app/Mail/MembershipRejectedMail.php`, `app/Notifications/NewMembershipApplicationNotification.php`, `resources/views/emails/membership-{received,approved,rejected}.blade.php`, `resources/views/partials/membership-apply-home.blade.php`, `lang/it/application.php`, `lang/en/application.php`, `database/migrations/2026_07_09_000001_create_membership_applications.php`, `membership_applications.sql` (root, per phpMyAdmin)
- File modificati: `routes/web.php`, `resources/views/card/show.blade.php`, `resources/views/welcome.blade.php`, `lang/it/push.php`, `lang/en/push.php`
- Cosa è cambiato:
  1. **Nuova entità `MembershipApplication`** (tabella `membership_applications`): candidatura di ammissione da visitatori NON registrati. Campi: nome, email, telefono, tipo privato/azienda, P.IVA (obbligatoria per aziende), professione/attività, "chi ti ha fatto conoscere Kommunity" (solo form home), source (card/home), presentatore (card), pianeta proposto, status pending/approved/rejected + dati revisione. Diversa da `ChapterJoinRequest` (che è per utenti già registrati).
  2. **Rotta pubblica** `POST /candidatura` (`membership.apply`, throttle 5/min, honeypot anti-bot `company_website`). Dalla **card** di un membro il pianeta proposto è il pianeta attivo del proprietario (che risulta presentatore); dalla **homepage** il pianeta è **Kosmos** (slug `kosmos`, fallback su nome LIKE). Blocco duplicati: email già utente o candidatura già pending → errore dedicato.
  3. **Card** (`card/show.blade.php`): nuova sezione premium "Accesso su selezione / Entra in Kommunity" visibile SOLO agli ospiti (@guest, `data-noexport` così non finisce nell'immagine salvata), tradotta nelle 6 lingue inline (it/en/fr/es/de/ro), con form a comparsa (nome, email, telefono, privato/azienda, P.IVA, professione). P.IVA required dinamico via JS quando si sceglie "Azienda".
  4. **Homepage** (`welcome.blade.php` + partial `membership-apply-home.blade.php`): sezione #candidatura con copy elitario ("Non cerchiamo iscritti. Scegliamo persone.") + form con campo extra "Chi ti ha fatto conoscere Kommunity?". CTA aggiornate: link nav "Candidati", bottone header, CTA primaria hero e doppio bottone nella sezione CTA finale. Testi in `lang/{it,en}/application.php`.
  5. **Admin Filament** `/admin/membership-applications` (badge count pending, gruppo Kommunity, solo super-admin/admin-community). Azione **Approva**: modale con select "Pianeta di destinazione" precompilato ma modificabile → in transazione crea User (email verificata, password casuale, invited_by = presentatore o referrer), ruolo `membro`, completa il profilo creato da UserObserver (phone, profession_other, active_chapter_id con override admin), iscrive in `chapter_members`, poi invia `MembershipApprovedMail` con link "imposta password" (token reset Laravel; l'email spiega di usare "Password dimenticata" se scaduto). Azione **Rifiuta**: motivo interno opzionale + toggle email di cortesia (con opzione per includere il motivo).
  6. **Email/notifiche**: conferma ricezione al candidato (nella sua lingua it/en via `->locale()`), notifica admin `NewMembershipApplicationNotification` (mail + campanella + push PWA, chiavi `push.membership_application_*`), benvenuto all'approvazione, rifiuto opzionale. Template in stile `chapter-invitation`.
- Motivazione: richiesta utente — permettere la candidatura dall'esterno (card e homepage) con tono "elite/selezione", approvazione admin e assegnazione automatica al pianeta del presentatore (o Kosmos da home) con possibilità per l'admin di cambiare pianeta.
- SQL eseguito: NO in locale (eseguire `php artisan migrate` in locale). **In produzione eseguire `membership_applications.sql` in phpMyAdmin** prima del deploy.
- Note: backup `.bak.20260709` per i 5 file modificati. Nessun asset statico nuovo (CSS inline nelle view) → nessuna modifica a `.cpanel.yml` né rebuild Vite necessario per questa feature.

## 2026-07-08 — Directory: sidebar mostra solo professioni con almeno un membro

- File modificati: `app/Http/Controllers/DirectoryController.php`
- Cosa è cambiato: la query `$professions` ora aggiunge `whereHas('memberProfiles', …)` con gli stessi filtri dell'elenco membri (`is_active`, `is_visible_in_directory` e scope Pianeta attivo via `chapter_members`). La sidebar "Professioni" della directory elenca quindi solo le professioni con almeno un utente registrato visibile nel Pianeta corrente.
- Motivazione: richiesta utente — la sidebar mostrava tutte le professioni attive, anche vuote.
- SQL eseguito: NO.
- Note: backup `DirectoryController.php.bak`. Nessuna stringa nuova (niente lang). Nessun rebuild Vite.

## 2026-07-08 — Fix "Sessione scaduta" (419) dopo login da mobile

- File modificati: `bootstrap/app.php`, `resources/views/layouts/guest.blade.php`, `lang/it/auth.php`, `lang/en/auth.php`
- Cosa è cambiato:
  1. **Bug root**: in Laravel 12 `prepareException()` converte `TokenMismatchException` in `HttpException(419)` PRIMA dei render callback → il callback registrato su `TokenMismatchException` non scattava mai e veniva mostrata la pagina `errors/419.blade.php` come vicolo cieco. Il callback ora è registrato su `HttpException` con check `getStatusCode() === 419`: redirect a `/admin/login` o `route('login')` con warning bilingue (`auth.session_expired`). Se l'utente è già autenticato (doppio submit o cookie "ricordami") il middleware guest lo porta in dashboard.
  2. **Prevenzione su mobile**: in `layouts/guest.blade.php` aggiunto listener `pageshow` — se la pagina di login viene ripristinata dalla back/forward cache (tab riaperta dopo ore, tipico su mobile) il token CSRF è stantio → reload automatico dal server per ottenere un token fresco.
  3. Nuova chiave lang `auth.session_expired` (IT + EN).
- Motivazione: da mobile, dopo il login compariva sempre la schermata "Sessione scaduta" anche se l'accesso era di fatto riuscito (dashboard accessibile).
- SQL eseguito: NO.
- Note: backup `.bak` per tutti e 4 i file. `errors/419.blade.php` resta come fallback (ora quasi irraggiungibile). Il deploy `.cpanel.yml` svuota già le view compilate in `storage/framework/views/`.

## 2026-07-08 — Profilo: limite massimo 3 professioni + fix campo professioni admin (era rotto)

- File modificati: `app/Http/Requests/ProfileUpdateRequest.php`, `app/Http/Controllers/ProfileController.php`, `app/Models/Profession.php`, `app/Filament/Resources/MemberProfiles/MemberProfileResource.php`, `app/Filament/Resources/MemberProfiles/Pages/EditMemberProfile.php`, `app/Filament/Resources/MemberProfiles/Pages/CreateMemberProfile.php`, `resources/views/profile/partials/update-profile-information-form.blade.php`, `resources/views/profile/partials/_multiselect.blade.php`, `lang/it/profile.php`, `lang/en/profile.php`
- Cosa è cambiato:
  1. **Limite lato utente**: `profession_ids` con regola `max:3` + messaggio bilingue (`profile.professions_max_error`). Il componente Alpine `kmMultiSelect` accetta un 4° parametro opzionale `maxSelected` (=3 per "In quale settore lavori"): al limite, le opzioni non selezionate sono disabilitate/attenuate. Hint sotto la label (`profile.professions_max_hint`). Il multi-select "professionisti da conoscere" resta illimitato.
  2. **Fix bug admin Filament**: il select "Professioni (selezione multipla)" in MemberProfileResource era NON funzionante — senza `->relationship()` né sync: non caricava le professioni dal DB e scartava silenziosamente la selezione al salvataggio. Ora: idratazione via `afterStateHydrated` + `dehydrated(false)` + sync manuale in `EditMemberProfile`/`CreateMemberProfile` (pattern admin_planets), con `maxItems(3)`.
  3. **Helper centralizzati** in `Profession`: `expandWithAncestors()` (auto-include padri gerarchici, prima inline in ProfileController) e `stripAncestors()` (rimuove i padri auto-inclusi per la pre-selezione nei form, così il limite 3 vale solo sulle scelte effettive dell'utente — evita il lockout di profili con 3 figlie + padri in DB).
- Motivazione: richiesta utente — prima si potevano selezionare infinite professioni; verifica admin ha rivelato il campo rotto.
- SQL eseguito: NO (nessuna modifica di schema).
- Note: backup `.bak` per tutti i file. In DB restano possibili >3 righe pivot per via dei padri auto-inclusi (comportamento voluto, utile ai filtri directory).

## 2026-07-07 — Sicurezza: blocco esecuzione PHP in media/ + pulizia script legacy (post-attacco)

- File modificati: `public/media/.htaccess`, `.cpanel.yml`
- Contesto: secondo giorno consecutivo di sito giù con file mancanti in `public_html/` (vedi incidente 2026-07-05: `index.php` sparito, probabile quarantena antivirus hosting → sospetta webshell/malware nell'account).
- Cosa è cambiato:
  1. `public/media/.htaccess`: aggiunto blocco esecuzione script (`FilesMatch` deny su .php/.phtml/.phar/ecc. + `RemoveHandler` + `php_flag engine off`). `media/` è l'unica cartella scrivibile dal web (upload utenti): ora qualsiasi script piazzato lì è inerte.
  2. `.cpanel.yml`: rimossa la copia di `migrate-media.php` in deploy; aggiunto `rm -f` dei legacy script (`migrate-media.php`, `deploy_view.php`, `opcache-reset.php`, `deploy_content.txt`) da `public_html/` a ogni deploy.
- SQL eseguito: NO.
- Note: backup `.htaccess.bak` e `.cpanel.yml.bak2`. Azioni server-side raccomandate (manuali): cambio password cPanel/FTP + 2FA, scansione malware hosting, ModSecurity ON, Cloudflare davanti al dominio, verifica cron job e FTP account sconosciuti.

## 2026-06-23 — Profilo: riepilogo errori visibile + log validazione (diagnosi "profilo non salva")

- File modificati: `resources/views/profile/partials/update-profile-information-form.blade.php`, `app/Http/Requests/ProfileUpdateRequest.php`, `lang/it/profile.php`, `lang/en/profile.php`
- Contesto: un cliente riferiva che, dopo aver compilato il profilo 2 volte, la sua pagina di modifica restava **vuota** ("non salva"). Sintomo confermato: al salvataggio la pagina si ricarica senza messaggi e i dati non vengono salvati. Causa: la validazione di `ProfileUpdateRequest` fallisce su un campo **obbligatorio** (`profession_ids` min:1, `city_id`/`region_id`/`province_id`, `phone`) e l'utente viene rimandato indietro **senza alcun errore in evidenza** — il form aveva solo i piccoli `<x-input-error>` accanto ai singoli campi, nessun riepilogo in cima. Quindi l'utente non capiva cosa bloccasse il salvataggio.
- Cosa è cambiato:
  1. **Banner riepilogo errori** in cima al form di modifica profilo: mostra `$errors->all()` quando la validazione fallisce, così il campo bloccante è immediatamente visibile.
  2. **Log di validazione**: override di `failedValidation()` in `ProfileUpdateRequest` → scrive in `storage/logs/laravel.log` `user_id`, `email` e l'elenco dei campi falliti. Permette di identificare in produzione quale campo blocca il singolo cliente.
- Bilingue: nuova chiave `validation_summary_title` aggiunta a `lang/it/profile.php` e `lang/en/profile.php`.
- SQL eseguito: NO (nessuna modifica di schema).
- Note: backup pre-modifica `.bak` per tutti e 4 i file. Nessun rebuild Vite necessario (solo Blade + lang + PHP). Possibile concausa da verificare lato dati: account duplicato/omonimo (vedi entry card sotto) — controllare se il cliente ha più di un profilo.

## 2026-06-23 — Card: irrobustimento risoluzione profilo (anti card vuota)

- File modificati: `app/Http/Controllers/CardController.php`, `resources/views/card/show.blade.php`
- Contesto: la card pubblica `/card/{slug}` mostrava un biglietto **vuoto** (solo nome + iniziali, nessun contatto) per Linda Gean. Causa reale: **account duplicato** — un secondo utente omonimo (`user_id 7`, linda@kommunity.it) senza profilo. Il doppione vuoto è stato eliminato (mantenuto `user_id 10` con profilo completo e card `linda-gean-2`). Per evitare il ripetersi del problema in futuro (duplicati / omonimie / onboarding incompleto), irrobustita la card.
- Cosa è cambiato:
  1. **Risoluzione deterministica del profilo**: nuovo metodo privato `CardController::resolveProfile()` usato sia in `show()` sia in `vcard()`. Non si affida più alla relazione `User::memberProfile()` (hasOne non filtrata, non deterministica con righe multiple): seleziona sempre `MemberProfile` per `user_id` ordinando `is_active DESC, id DESC` → preferisce la riga attiva e più recente, mai una vuota/inattiva.
  2. **Fallback "profilo in allestimento"**: nuovo flag `$hasProfileData` (true solo se il profilo ha avatar/telefono/sito/azienda/città/professione/social/email visibile). Se falso, la view mostra un placeholder pulito e centrato (icona + titolo + testo) invece della card senza dati; per l'utente proprietario loggato compare il bottone "Modifica profilo".
  3. Disattivato l'auto-download della vCard quando `$hasProfileData` è false (niente contatto col solo nome).
- Bilingue: nuove chiavi `incomplete_title`, `incomplete_text` aggiunte a tutte e 6 le lingue dell'array `$translations` in `show.blade.php` (it, en, fr, es, de, ro).
- SQL eseguito: NO (nessuna modifica di schema). Bonifica dati: eliminato `user_id 7` dal pannello admin.
- Note: backup pre-modifica `app/Http/Controllers/CardController.php.bak` e `resources/views/card/show.blade.php.bak.20260623`. Nessun rebuild Vite necessario (CSS inline nella view standalone).

---

## 2026-06-23 — Card: rimosso auto-download vCard, bottone "Salva biglietto da visita"

- File modificati: `resources/views/card/show.blade.php`
- Cosa è cambiato:
  1. **Rimosso del tutto il download automatico della vCard** all'apertura della card (eliminato lo script con iframe + sessionStorage). Ora il `.vcf` si scarica SOLO se il visitatore preme manualmente "Aggiungi ai contatti" (bottone già esistente, invariato).
  2. Il bottone immagine è stato rinominato da "Salva come immagine" a **"Salva biglietto da visita"** in tutte e 6 le lingue (chiave `save_image`): salva il PNG del biglietto nelle immagini/galleria.
- SQL eseguito: NO. Vendor: nessun aggiornamento. Backup: `show.blade.php.bak.<timestamp>`.

## 2026-06-23 — Card: salva come immagine + Aggiungi a Home (PWA offline)

- File creati: `public/card-sw.js`
- File modificati: `app/Http/Controllers/CardController.php`, `routes/web.php`, `resources/views/card/show.blade.php`, `.cpanel.yml`
- Cosa è cambiato:
  1. **Salva come immagine**: nuovo bottone "Salva come immagine" sulla card che genera un PNG del biglietto con html2canvas (caricato da CDN solo al click). Gli elementi interattivi (bottoni, footer) sono marcati `data-noexport` ed esclusi dall'immagine; resta avatar/nome/professione/azienda/contatti/social. Avatar è same-origin → nessun problema CORS.
  2. **Aggiungi a Home (PWA)**: `card-sw.js` è un service worker dedicato con scope `/card/` (non tocca l'app autenticata né il push `sw.js`), che cacha la pagina (network-first) e gli asset (cache-first) → la card è disponibile **offline** dopo la prima apertura. Aggiunto `CardController::manifest()` + route `card.manifest` (`/card/{slug}/manifest.webmanifest`) per installazione standalone su Android. Su iOS i meta `apple-*` + istruzioni "Aggiungi alla schermata Home".
  3. `.cpanel.yml`: aggiunta copia di `public/card-sw.js` in `public_html/`.
- Bilingue: nuove chiavi `save_image`, `add_to_home`, `ios_hint` aggiunte a tutte e 6 le lingue dell'array `$translations` in `show.blade.php` (it, en, fr, es, de, ro).
- SQL eseguito: NO
- Note: nessun aggiornamento `vendor` necessario. Service worker registrabile solo su HTTPS/localhost (in produzione kommunity.it è HTTPS). Backup: `.bak` di controller, routes, view, .cpanel.yml.

## 2026-06-19 — One-to-one: fix riprogrammazione, completamento, UI

- File creati: `database/migrations/2026_06_19_000001_add_rescheduled_by_to_one_to_one_requests.php`
- File modificati: `app/Http/Controllers/OneToOneController.php`, `app/Models/OneToOneRequest.php`, `resources/views/one-to-ones/index.blade.php`, `resources/views/components/dashboard/one-to-one-row.blade.php`, `public/css/kommunity.css`, `resources/views/auth/verify-email.blade.php`
- Cosa è cambiato:
  1. Dopo la conferma di completamento (anche di un solo partecipante) spariscono "Proponi nuovo orario", il modale di riprogrammazione e il box "Annulla richiesta" (guard sia lato vista sia lato controller via `completionStarted()`).
  2. Riprogrammazione: aggiunta colonna `rescheduled_by` per tracciare chi propone. Ora a confermare la nuova proposta è la CONTROPARTE; quando conferma, l'incontro passa subito ad "Accettato" senza attendere il proponente. Pulsante "Accetta" mostrato a chi deve rispondere anche in lista e in dashboard (`canRespondTo()`).
  3. CSS: fix hover del pulsante `.km-button-secondary` su tema scuro (era bianco su bianco, illeggibile) — override in `kommunity.css` scoped a `body.km-bg-dark` (nessun build necessario).
  4. Schermata verifica email post-registrazione semplificata.
  5. Modale "Nuova richiesta": campo "Oppure proponi data e ora" reso sempre visibile (riquadro etichettato) anche quando l'utente ha slot; slot disponibilità mostrati in griglia multi-colonna invece di uno per riga.

## 2026-06-19 — Terminologia: "membro/membri" → "utente/utenti"

- Cosa è cambiato: sostituito il testo visibile "membro/membri" con "utente/utenti" in tutto il sito utente E nel pannello admin (label Filament, notifiche, email, enum, messaggi flash, lang/it). Gestita l'elisione degli articoli (es. "del membro"→"dell'utente", "ai membri"→"agli utenti", "il membro"→"l'utente").
- NON modificati (per non rompere nulla): il ruolo Spatie `'membro'` (assegnato alla registrazione, controllato dalle policy), i seed degli slug/referral (`'membro-'.id`, `?: 'membro'`), le chiavi permessi (`members.*`), gli identificatori interni (es. action key `aggiungi_membro`) e i commenti nel codice.
- File: ~70 file tra `app/Filament`, `app/Notifications`, `app/Http/Controllers`, `app/Models`, `app/Enums`, `app/Observers`, `resources/views/**`, `lang/it/**`.
- Nota tecnica: `resources/views/one-to-ones/index.blade.php` conteneva un byte UTF-8 troncato (in una riga di commento decorativa `─`) che aveva causato un troncamento del file in coda durante un'edit precedente; coda ripristinata dal backup di inizio sessione e file reso UTF-8 valido. Backup: `.bak.*`, `.bak2.*`, `.bak3.*`, `.truncated.*`.
- SQL eseguito: NO
- Bilingue: invariate le stringhe EN (`lang/en/`) che usano già "member/members".
- Bug "completare un 1:1 ne completa un altro": INDAGATO. L'unico codice che scrive `*_completed_at`/`status=completed` è `OneToOneController::updateStatus`, che opera sul singolo record vincolato dalla route `{oneToOneRequest}`. Nessun update massivo / observer / comando schedulato / azione Filament tocca più record. Non riproducibile via codice (probabile dato pregresso o incontri reciproci). Nessuna modifica necessaria.
- Motivazione: richieste utente (Laura) test one-to-one
- SQL eseguito: NO — eseguire manualmente in phpMyAdmin:
  ```sql
  ALTER TABLE `one_to_one_requests`
    ADD COLUMN `rescheduled_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `status`,
    ADD CONSTRAINT `one_to_one_requests_rescheduled_by_foreign`
      FOREIGN KEY (`rescheduled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
  ```
- Note: `public/build/` NON rigenerato (fix CSS in kommunity.css non lo richiede). I file `.bak.20260619_094313` sono i backup pre-modifica.

---

## 2026-06-15 — Chat di gruppo Pianeta

- File creati: `database/migrations/2026_06_15_000001_create_planet_chat_messages.php`, `app/Models/PlanetChatMessage.php`, `app/Http/Controllers/PlanetChatController.php`, `resources/views/planet-chat/show.blade.php`, `lang/it/planet_chat.php`, `lang/en/planet_chat.php`
- File modificati: `routes/web.php`, `app/Support/MemberNavigation.php`, `lang/it/nav.php`, `lang/en/nav.php`, `AI_CONTEXT.md`
- Cosa è cambiato: aggiunta chat di gruppo per pianeta (polling 3s + push notification PWA). Ogni pianeta ha la propria chat, accessibile solo ai membri attivi (`chapter_members.status=active`). Voce "Chat Pianeta" aggiunta al menu di navigazione con redirect automatico al pianeta dell'utente.
- Motivazione: richiesta utente per comunicazione di gruppo all'interno del pianeta
- SQL eseguito: NO — eseguire manualmente in phpMyAdmin:
  ```sql
  CREATE TABLE planet_chat_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    chapter_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX planet_chat_messages_chapter_id_id_index (chapter_id, id),
    CONSTRAINT fk_pcm_chapter FOREIGN KEY (chapter_id) REFERENCES chapters(id) ON DELETE CASCADE,
    CONSTRAINT fk_pcm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
  ```
- Note: architettura polling pura (no WebSocket) — compatibile con hosting condiviso cPanel. Push notification via WebPushService esistente.

---

## 2026-06-10 — Setup file di contesto AI

- File creati: `AI_CONTEXT.md`, `PROJECT_MAP.md`, `CHANGELOG_AI.md`, `AGENTS.md`
- Cosa è cambiato: aggiunti file di orientamento per sessioni AI future
- Motivazione: facilitare il lavoro AI con contesto persistente sul progetto
- SQL eseguito: no
- Note: nessuna modifica al codice applicativo

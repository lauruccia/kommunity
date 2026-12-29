<?php

use App\Http\Controllers\ConversationController;
use App\Http\Controllers\BannerClickController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MemberOnepageController;
use App\Http\Controllers\OneToOneController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileVideoAccessController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Admin\CacheController;
use App\Http\Controllers\Admin\BannerReportController;
use App\Http\Controllers\Admin\ImpersonateController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\ChapterInviteController;
use App\Http\Controllers\MembershipApplicationController;
use App\Http\Controllers\MyInvitesController;
use App\Http\Controllers\PlanetAdminController;
use App\Http\Controllers\PlanetChatController;
use App\Http\Controllers\PlanetContextController;
use App\Http\Controllers\EmailPreferencesController;
use App\Http\Controllers\EventGuestController;
use App\Http\Controllers\GiftGuestController;
use App\Http\Controllers\GiftMeetingController;
use App\Http\Controllers\KMatchController;
use App\Http\Controllers\KMatchFavorController;
use App\Http\Controllers\MatchRhythmController;
use App\Http\Controllers\KMatchHelpController;
use App\Http\Controllers\KMatchNetworkController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\EventCheckinController;
use App\Http\Controllers\LeaderStatsController;
use App\Http\Controllers\OpportunityBoardController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\QrCardController;
use Illuminate\Support\Facades\Route;

// ── App sul telefono (PWA): serviti da Laravel, così bastano "Update from Remote" ──
Route::get('/app.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/app-sw.js', [PwaController::class, 'serviceWorker'])->name('pwa.sw');
Route::get('/pwa/{file}', [PwaController::class, 'icon'])->where('file', '[a-z0-9\-]+\.png')->name('pwa.icon');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');

// ── Cambio lingua (disponibile anche senza auth) ──────────────────────────────
Route::get('/lingua/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

// ── Inviti Pianeta (pubblici: funzionano anche senza login) ───────────────────
// Link con il codice sconto: iscrizione su invito, oppure abbonamento per chi è già iscritto
Route::get('/sconto/{code}', [SubscriptionController::class, 'open'])->middleware('throttle:30,1')->name('discount-codes.open');
Route::get('/invita/{token}', [ChapterInviteController::class, 'show'])->name('chapter.invite');
Route::post('/invita/{token}/accetta', [ChapterInviteController::class, 'accept'])
    ->middleware('auth')
    ->name('chapter.invite.accept');

Route::get('/', function () {
    // Utenti già autenticati → dashboard
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    // Passa capitoli e pagine CMS alla homepage
    $chapters  = \App\Models\Chapter::with('city')
        ->where('is_active', true)
        ->orderBy('name')
        ->get();
    $navPages  = \App\Models\Page::forNav();
    $footerPages = \App\Models\Page::forFooter();
    return view('welcome', compact('chapters', 'navPages', 'footerPages'));
})->name('home');

// ── Newsletter iscrizione ─────────────────────────────────────────────────────
Route::post('/newsletter', [PageController::class, 'newsletter'])
    ->middleware('throttle:5,1')
    ->name('newsletter.subscribe');

// ── Ospiti agli eventi (pagine pubbliche, flag event_guests) ──────────────────
Route::get('/evento/{event:slug}', [EventGuestController::class, 'show'])->name('event-guests.show');
Route::post('/evento/{event:slug}', [EventGuestController::class, 'store'])->middleware('throttle:6,10')->name('event-guests.store');
Route::get('/ospite/{guest:token}', [EventGuestController::class, 'mine'])->name('event-guests.mine');
Route::delete('/ospite/{guest:token}', [EventGuestController::class, 'leave'])->middleware('throttle:10,1')->name('event-guests.leave');
Route::get('/ospite/{guest:token}/candidatura', [EventGuestController::class, 'apply'])->name('event-guests.apply');

// ── Regala un incontro: pagina personale di chi è stato invitato (flag gift_meeting) ──
Route::prefix('/incontro/{gift:token}')->name('gift-guest.')->controller(GiftGuestController::class)->group(function (): void {
    Route::get('/', 'show')->name('show');
    Route::get('/non-scrivermi', 'stopForm')->name('stop');
    Route::middleware('throttle:20,1')->group(function (): void {
        Route::post('/', 'book')->name('book');
        Route::post('/proponi', 'propose')->name('propose');
        Route::post('/annulla', 'cancel')->name('cancel');
        Route::post('/non-mi-interessa', 'decline')->name('decline');
        Route::post('/non-scrivermi', 'stop')->name('stop.store');
    });
});

// ── Candidatura di ammissione (pubblica: da card membro e da homepage) ────────
Route::post('/candidatura', [MembershipApplicationController::class, 'store'])
    ->middleware('throttle:membership-apply')
    ->name('membership.apply');

// ── Pagine CMS pubbliche ──────────────────────────────────────────────────────
Route::get('/pagina/{slug}', [PageController::class, 'show'])->name('page.show');

Route::get('/media/{path}', [MediaController::class, 'show'])
    ->where('path', '.*')
    ->name('media.show');

Route::get('/banner/{bannerCampaign}/click', BannerClickController::class)
    ->middleware('auth')
    ->name('banners.click');

// ── Pagine membro pubbliche: visibili anche da link condiviso senza login ────
Route::get('/member/{slug}', [MemberOnepageController::class, 'show'])->name('members.show');
Route::get('/member/{slug}/referenze', [MemberOnepageController::class, 'referrals'])->name('members.referrals');
Route::get('/member/{slug}/recensioni', [MemberOnepageController::class, 'reviews'])->name('members.reviews');

// ── Biglietto da visita digitale (pubblico, nessun layout app) ───────────────
Route::get('/card/{slug}', [CardController::class, 'show'])->name('card.show');

// Successi condivisi su LinkedIn (flag share_success): pagina pubblica con link firmato + immagine
Route::get('/condividi/{type}/{id}/{user}/{sig}', [\App\Http\Controllers\ShareController::class, 'show'])
    ->where(['type' => 'referral|star|event', 'id' => '[0-9]+', 'user' => '[0-9]+', 'sig' => '[a-f0-9]{20}'])
    ->middleware('throttle:60,1')
    ->name('share.show');
Route::get('/condividi/{type}/{id}/{user}/{sig}/immagine.png', [\App\Http\Controllers\ShareController::class, 'image'])
    ->where(['type' => 'referral|star|event', 'id' => '[0-9]+', 'user' => '[0-9]+', 'sig' => '[a-f0-9]{20}'])
    ->middleware('throttle:60,1')
    ->name('share.image');

// Calendario personale sincronizzato (flag calendar_feed): link segreto letto da Google/Outlook/iPhone
Route::get('/calendario/{token}.ics', [CalendarController::class, 'feed'])
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->middleware('throttle:60,1')
    ->name('calendar.feed');
Route::get('/card/{slug}/vcard', [CardController::class, 'vcard'])->name('card.vcard');
Route::get('/card/{slug}/manifest.webmanifest', [CardController::class, 'manifest'])->name('card.manifest');

// ── Dashboard e onboarding: accessibili senza onboarding completato ─────────
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/onboarding/step', [OnboardingController::class, 'saveStep'])->name('onboarding.step');
    Route::post('/onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');
    Route::view('/faq', 'faq')->name('faq');
});

// ── Profilo: accessibile anche senza onboarding completato ───────────────────
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Pagina breve: solo professione, città e telefono
    Route::get('/profile/essenziali', [\App\Http\Controllers\ProfileEssentialsController::class, 'edit'])->name('profile.essentials');
    Route::patch('/profile/essenziali', [\App\Http\Controllers\ProfileEssentialsController::class, 'update'])->middleware('throttle:20,1')->name('profile.essentials.update');
    Route::get('/profile/essenziali/citta', [\App\Http\Controllers\ProfileEssentialsController::class, 'cities'])->middleware('throttle:120,1')->name('profile.essentials.cities');
    Route::post('/profile/suggestions', [ProfileController::class, 'storeSuggestion'])->name('profile.suggestions.store');
    Route::delete('/profile/gallery/{memberGalleryImage}', [ProfileController::class, 'destroyGalleryImage'])->name('profile.gallery.destroy');
    Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::delete('/profile/banner', [ProfileController::class, 'destroyBanner'])->name('profile.banner.destroy');
    Route::delete('/profile/video', [ProfileController::class, 'destroyVideo'])->name('profile.video.destroy');
    Route::patch('/profile/video-visibility', [ProfileController::class, 'updateVideoVisibility'])->name('profile.video-visibility.update');
Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    // Preferenze email + K-Meet
    Route::get('/profile/notifiche', [EmailPreferencesController::class, 'edit'])->name('profile.notifications.edit');
    Route::patch('/profile/notifiche', [EmailPreferencesController::class, 'update'])->name('profile.notifications.update');
    Route::post('/profile/calendario/rigenera', [CalendarController::class, 'regenerate'])->middleware('throttle:5,1')->name('calendar.feed.regenerate');
});

// ── Disiscrizione email: link firmato, senza login ───────────────────────────
Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('/email/disiscrizione/{user}/{category}', [EmailPreferencesController::class, 'confirmUnsubscribe'])->name('email.unsubscribe');
    Route::post('/email/disiscrizione/{user}/{category}', [EmailPreferencesController::class, 'unsubscribe'])->name('email.unsubscribe.store');
});

// ── Notifiche e push: auth+verified ma NON richiedono onboarding completato ──
// (campanella sempre funzionante anche durante l'onboarding)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');

    // Push subscriptions (PWA): registrazione service worker appena dopo login
    Route::get('/push/vapid-public-key', [PushSubscriptionController::class, 'vapidPublicKey'])->name('push.vapid');
    Route::post('/push/subscribe',   [PushSubscriptionController::class, 'subscribe'])->middleware('throttle:30,1')->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'unsubscribe'])->middleware('throttle:30,1')->name('push.unsubscribe');
    Route::post('/push/test',        [PushSubscriptionController::class, 'test'])->middleware('throttle:5,1')->name('push.test');

    // Abbonamenti: accessibili prima del completamento onboarding
    Route::get('/abbonamento', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::post('/abbonamento', [SubscriptionController::class, 'request'])->middleware('throttle:20,1')->name('subscriptions.request');
    Route::post('/abbonamento/codice', [SubscriptionController::class, 'quote'])->middleware('throttle:20,1')->name('subscriptions.quote');
    Route::delete('/abbonamento/{subscription}', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');

    // ── Chat di gruppo Pianeta (no onboarding required: accesso gestito dal controller) ──
    Route::get('/pianeta/chat', [PlanetChatController::class, 'redirect'])->name('planet.chat.redirect');
    Route::get('/pianeta/{chapter}/chat', [PlanetChatController::class, 'show'])->name('planet.chat.show');
    Route::post('/pianeta/{chapter}/chat', [PlanetChatController::class, 'store'])->name('planet.chat.store');
    Route::get('/pianeta/{chapter}/chat/poll', [PlanetChatController::class, 'poll'])->name('planet.chat.poll');
});

// ── Sezioni riservate: richiede onboarding completato ────────────────────────
Route::middleware(['auth', 'verified', 'onboarding'])->group(function () {
    // ── Switch Pianeta attivo ─────────────────────────────────────────────
    Route::post('/pianeta/{chapter}/switch', PlanetContextController::class . '@switch')
        ->name('planet.switch');

    Route::get('/directory', DirectoryController::class)->name('directory.index');
    Route::post('/members/{user}/video-access', [ProfileVideoAccessController::class, 'store'])->name('profile-video-access.store');
    Route::patch('/video-access/{profileVideoAccessRequest}', [ProfileVideoAccessController::class, 'respond'])->name('profile-video-access.respond');
    Route::delete('/video-access/{profileVideoAccessRequest}', [ProfileVideoAccessController::class, 'revoke'])->name('profile-video-access.revoke');

    Route::get('/members/search', [OneToOneController::class, 'searchMembers'])->name('members.search');
    Route::get('/members/{user}/slots', [OneToOneController::class, 'memberSlots'])->name('members.slots');

    Route::get('/one-to-one', [OneToOneController::class, 'index'])->name('one-to-ones.index');
    // Percorso 1:1: prenotazione unica, pagina del singolo incontro, feedback
    Route::get('/one-to-one/prenota/{user}', [\App\Http\Controllers\OneToOnePageController::class, 'book'])->whereNumber('user')->name('one-to-ones.book');
    Route::get('/one-to-one/primi-passi', [\App\Http\Controllers\OneToOnePageController::class, 'commitments'])->name('one-to-ones.commitments');
    Route::get('/one-to-one/{oneToOneRequest}', [\App\Http\Controllers\OneToOnePageController::class, 'show'])->whereNumber('oneToOneRequest')->name('one-to-ones.show');
    Route::post('/one-to-one/{oneToOneRequest}/feedback', [\App\Http\Controllers\OneToOnePageController::class, 'feedback'])->whereNumber('oneToOneRequest')->middleware('throttle:10,1')->name('one-to-ones.feedback');
    Route::post('/one-to-one/{oneToOneRequest}/primo-passo/{commitment}', [\App\Http\Controllers\OneToOnePageController::class, 'commitment'])->whereNumber(['oneToOneRequest', 'commitment'])->middleware('throttle:20,1')->name('one-to-ones.commitment');
    Route::get('/one-to-one/{oneToOneRequest}/calendario.ics', [CalendarController::class, 'oneToOne'])->name('one-to-ones.ics');
    Route::post('/one-to-one', [OneToOneController::class, 'store'])->middleware('throttle:10,1')->name('one-to-ones.store');
    Route::patch('/one-to-one/{oneToOneRequest}/status', [OneToOneController::class, 'updateStatus'])->name('one-to-ones.status');
    Route::post('/one-to-one/availability', [OneToOneController::class, 'storeAvailability'])->name('one-to-ones.availability.store');
    Route::delete('/one-to-one/availability/{availabilitySlot}', [OneToOneController::class, 'destroyAvailability'])->name('one-to-ones.availability.destroy');

    Route::get('/events', [EventController::class, 'index'])->name('events.index');
    Route::post('/events', [EventController::class, 'store'])->middleware('throttle:10,1')->name('events.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::get('/events/{event}/calendario.ics', [CalendarController::class, 'event'])->name('events.ics');
    Route::post('/events/{event}/register', [EventController::class, 'register'])->name('events.register');
    Route::delete('/events/{event}/register', [EventController::class, 'unregister'])->name('events.unregister');
    Route::post('/events/{event}/invite', [EventController::class, 'invite'])->name('events.invite');
    Route::get('/events/{event}/modifica', [EventController::class, 'edit'])->name('events.edit');
    Route::patch('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::patch('/events/{event}/ospiti', [EventGuestController::class, 'toggle'])->name('events.guests.toggle');
    Route::post('/events/{event}/ospiti/{guest}', [EventGuestController::class, 'attended'])->name('events.guests.attended');
    Route::delete('/events/{event}/ospiti/{guest}', [EventGuestController::class, 'destroy'])->name('events.guests.destroy');
    Route::patch('/events/{event}/cancel', [EventController::class, 'cancel'])->name('events.cancel');

    Route::get('/forum', [ForumController::class, 'index'])->name('forum.index');
    Route::post('/forum', [ForumController::class, 'store'])->middleware('throttle:10,1')->name('forum.store');
    Route::post('/forum/category-proposals', [ForumController::class, 'storeCategoryProposal'])->name('forum.category-proposals.store');
    Route::get('/forum/{thread}', [ForumController::class, 'show'])->name('forum.show');
    Route::post('/forum/{thread}/reply', [ForumController::class, 'reply'])->middleware('throttle:20,1')->name('forum.reply');

    Route::get('/conversations', [ConversationController::class, 'index'])->name('conversations.index');
    Route::post('/conversations', [ConversationController::class, 'start'])->middleware('throttle:20,1')->name('conversations.start');
    Route::get('/conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
    Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'storeMessage'])->middleware('throttle:30,1')->name('conversations.messages.store');

    Route::get('/i-miei-inviti', [MyInvitesController::class, 'index'])->name('my.invites');
    Route::post('/i-miei-inviti/invita', [MyInvitesController::class, 'invite'])->middleware('throttle:10,1')->name('my.invites.invite');
    Route::delete('/i-miei-inviti/invita/{invitation}', [MyInvitesController::class, 'revoke'])->name('my.invites.revoke');

    // ── K-Meet ──────────────────────────────────────────────────────────────
    Route::get('/k-meet', [KMatchController::class, 'index'])->name('kmatch.index');
    Route::get('/k-meet/guida', [KMatchController::class, 'guide'])->name('kmatch.guide');
    Route::post('/k-meet/pausa', [KMatchController::class, 'pause'])->middleware('throttle:20,1')->name('kmatch.pause');
    Route::get('/k-meet/scopri', [KMatchController::class, 'discover'])->name('kmatch.discover');
    Route::get('/k-meet/tavoli', [KMatchController::class, 'tables'])->name('kmatch.tables');
    Route::post('/k-meet/tavoli/{table}', [KMatchController::class, 'tableRespond'])->middleware('throttle:10,1')->name('kmatch.tables.respond');
    Route::post('/k-meet/obiettivo', [KMatchController::class, 'goal'])->middleware('throttle:10,1')->name('kmatch.goal');
    Route::post('/events/{event}/incontra/{user}', [KMatchController::class, 'eventMeet'])->middleware('throttle:10,1')->name('kmatch.event-meet');
    Route::post('/k-meet/scopri/{user}', [KMatchController::class, 'decide'])->middleware('throttle:30,1')->name('kmatch.decide');
    Route::get('/k-meet/presentazioni', [KMatchController::class, 'introductions'])->name('kmatch.introductions');
    Route::post('/k-meet/presentazioni', [KMatchController::class, 'requestIntroduction'])->middleware('throttle:5,1')->name('kmatch.introductions.store');
    Route::post('/k-meet/presentazioni/{memberIntroduction}/rispondi', [KMatchController::class, 'respondIntroduction'])->middleware('throttle:10,1')->name('kmatch.introductions.respond');
    Route::post('/k-meet/presentazioni/proponi', [KMatchNetworkController::class, 'offer'])->middleware('throttle:10,1')->name('kmatch.presentations.offer');
    Route::post('/k-meet/presentazioni/{memberIntroduction}/scelta', [KMatchNetworkController::class, 'answer'])->middleware('throttle:10,1')->name('kmatch.presentations.answer');
    Route::get('/k-meet/rete', [KMatchNetworkController::class, 'network'])->name('kmatch.network');
    Route::get('/k-meet/posso-presentare', [KMatchNetworkController::class, 'editIntroductions'])->name('kmatch.can-introduce');
    Route::put('/k-meet/posso-presentare', [KMatchNetworkController::class, 'updateIntroductions'])->middleware('throttle:20,1')->name('kmatch.can-introduce.update');
    Route::get('/k-meet/un-minuto', [\App\Http\Controllers\QuickSetupController::class, 'edit'])->name('kmatch.quick-setup');
    Route::post('/k-meet/un-minuto', [\App\Http\Controllers\QuickSetupController::class, 'update'])->middleware('throttle:20,1')->name('kmatch.quick-setup.update');
    Route::get('/k-meet/ricambia', [KMatchFavorController::class, 'index'])->name('kmatch.favors');
    Route::post('/k-meet/ricambia/{user}', [KMatchFavorController::class, 'store'])->middleware('throttle:20,1')->name('kmatch.favors.store');
    Route::get('/k-meet/ritmo', [MatchRhythmController::class, 'edit'])->name('kmatch.rhythm');
    Route::post('/k-meet/ritmo', [MatchRhythmController::class, 'update'])->middleware('throttle:20,1')->name('kmatch.rhythm.update');
    Route::get('/regala-un-incontro', [GiftMeetingController::class, 'index'])->name('gift-meetings.index');
    Route::post('/regala-un-incontro', [GiftMeetingController::class, 'store'])->middleware('throttle:10,1')->name('gift-meetings.store');
    Route::post('/regala-un-incontro/{giftInvite}/rispondi', [GiftMeetingController::class, 'answer'])->middleware('throttle:20,1')->name('gift-meetings.answer');
    Route::post('/regala-un-incontro/{giftInvite}/incontro', [GiftMeetingController::class, 'meeting'])->middleware('throttle:20,1')->name('gift-meetings.meeting');
    Route::delete('/regala-un-incontro/{giftInvite}', [GiftMeetingController::class, 'destroy'])->name('gift-meetings.destroy');
    Route::get('/k-meet/cerca', [KMatchNetworkController::class, 'need'])->name('kmatch.need');
    Route::post('/k-meet/cerca', [KMatchNetworkController::class, 'search'])->middleware('throttle:20,1')->name('kmatch.need.search');
    Route::get('/k-meet/aiuto', [KMatchHelpController::class, 'index'])->name('kmatch.help');
    Route::post('/k-meet/aiuto', [KMatchHelpController::class, 'store'])->middleware('throttle:10,1')->name('kmatch.help.store');
    Route::post('/k-meet/aiuto/{reply}/rispondi', [KMatchHelpController::class, 'answer'])->middleware('throttle:20,1')->name('kmatch.help.answer');
    Route::post('/k-meet/aiuto/{helpRequest}/chiudi', [KMatchHelpController::class, 'close'])->middleware('throttle:20,1')->name('kmatch.help.close');
    Route::post('/events/{event}/conosciuti', [KMatchHelpController::class, 'eventMet'])->middleware('throttle:60,1')->name('kmatch.event-met');
    Route::post('/k-meet/guida/consigli-ai', [KMatchController::class, 'coach'])->middleware('throttle:3,1')->name('kmatch.coach');
    Route::post('/k-meet/guida/applica', [KMatchController::class, 'applyPropose'])->middleware('throttle:3,1')->name('kmatch.apply');
    Route::get('/k-meet/guida/anteprima', [KMatchController::class, 'applyPreview'])->name('kmatch.apply.preview');
    Route::post('/k-meet/guida/anteprima', [KMatchController::class, 'applySave'])->middleware('throttle:10,1')->name('kmatch.apply.save');
    Route::post('/k-meet/guida/ripristina', [KMatchController::class, 'applyRestore'])->middleware('throttle:5,1')->name('kmatch.apply.restore');
    Route::get('/k-meet/{memberMatch}', [KMatchController::class, 'show'])->whereNumber('memberMatch')->name('kmatch.show');
    Route::post('/k-meet/{memberMatch}/rifiuta', [KMatchController::class, 'decline'])->middleware('throttle:10,1')->name('kmatch.decline');
    Route::post('/k-meet/{memberMatch}/feedback', [KMatchController::class, 'feedback'])->middleware('throttle:10,1')->name('kmatch.feedback');
    Route::post('/k-meet/{memberMatch}/posticipa', [KMatchController::class, 'postpone'])->middleware('throttle:10,1')->name('kmatch.postpone');
    Route::post('/k-meet/{memberMatch}/nessuna-risposta', [KMatchController::class, 'noResponse'])->middleware('throttle:10,1')->name('kmatch.no-response');

    Route::get('/referenze', [ReferralController::class, 'index'])->name('referrals.index');
    Route::post('/referenze', [ReferralController::class, 'store'])->middleware('throttle:10,1')->name('referrals.store');
    Route::patch('/referenze/{referral}/status', [ReferralController::class, 'updateStatus'])->name('referrals.status');
    Route::patch('/referenze/{referral}/acknowledge', [ReferralController::class, 'acknowledge'])->name('referrals.acknowledge');
    Route::patch('/referenze/{referral}/dichiara-valore', [ReferralController::class, 'declareValue'])->name('referrals.declare');
    Route::patch('/referenze/{referral}/conferma-cliente', [ReferralController::class, 'clientConfirm'])->name('referrals.client-confirm');
    Route::patch('/referenze/{referral}/valida-valore', [ReferralController::class, 'validateValue'])->name('referrals.validate');
    Route::patch('/referenze/{referral}/toggle-public', [ReferralController::class, 'togglePublic'])->name('referrals.toggle-public');
    Route::delete('/referenze/{referral}', [ReferralController::class, 'destroy'])->name('referrals.destroy');

    // ── Biglietto da visita QR (flag qr_business_card) ──
    Route::get('/il-mio-qr', [QrCardController::class, 'show'])->name('qrcard.show');
    Route::get('/il-mio-qr/qr.svg', [QrCardController::class, 'download'])->name('qrcard.download');

    // ── Check-in eventi con QR (flag event_checkin) ──
    Route::get('/events/{event}/check-in', [EventCheckinController::class, 'manage'])->name('events.checkin');
    Route::get('/events/{event}/check-in/qr', [EventCheckinController::class, 'qr'])->name('events.checkin.qr');
    Route::post('/events/{event}/check-in/{user}', [EventCheckinController::class, 'toggle'])->middleware('throttle:60,1')->name('events.checkin.toggle');
    Route::get('/events/{event}/presenza/{code}', [EventCheckinController::class, 'self'])->middleware('throttle:20,1')->name('events.checkin.self');

    // ── I miei contatti: rubrica personale (flag my_contacts) ──
    Route::get('/contatti', [\App\Http\Controllers\MyContactsController::class, 'index'])->name('contacts.index');
    Route::post('/contatti', [\App\Http\Controllers\MyContactsController::class, 'store'])->middleware('throttle:30,1')->name('contacts.store');
    Route::post('/contatti/membro/{user}', [\App\Http\Controllers\MyContactsController::class, 'saveMember'])->middleware('throttle:30,1')->name('contacts.member.save');
    Route::patch('/contatti/{contact}', [\App\Http\Controllers\MyContactsController::class, 'update'])->middleware('throttle:30,1')->name('contacts.update');
    Route::delete('/contatti/{contact}', [\App\Http\Controllers\MyContactsController::class, 'destroy'])->name('contacts.destroy');

    // ── Bacheca opportunità del Pianeta (flag opportunity_board) ──
    Route::get('/bacheca', [OpportunityBoardController::class, 'index'])->name('board.index');
    Route::post('/bacheca', [OpportunityBoardController::class, 'store'])->middleware('throttle:10,1')->name('board.store');
    Route::post('/bacheca/{post}/rispondi', [OpportunityBoardController::class, 'reply'])->middleware('throttle:20,1')->name('board.reply');
    Route::post('/bacheca/{post}/chiudi', [OpportunityBoardController::class, 'close'])->name('board.close');
    Route::delete('/bacheca/{post}', [OpportunityBoardController::class, 'destroy'])->name('board.destroy');

    // ── Gestione Pianeta: leader e collaboratori, secondo i permessi dati dall'admin ──
    Route::get('/pianeta/gestione', [PlanetAdminController::class, 'index'])->name('planet-admin.index');
    Route::get('/pianeta/codici-sconto', [PlanetAdminController::class, 'discounts'])->name('discount-codes.index');
    Route::prefix('/pianeta/{chapter}/gestione')->whereNumber('chapter')->name('planet-admin.')->group(function () {
        Route::get('/{section?}', [PlanetAdminController::class, 'show'])
            ->whereIn('section', PlanetAdminController::SECTIONS)->name('show');
        Route::post('/richieste/{joinRequest}/{decision}', [PlanetAdminController::class, 'decideRequest'])
            ->whereIn('decision', ['accetta', 'rifiuta'])->name('requests.decide');
        Route::post('/richieste/{joinRequest}/proponi', [PlanetAdminController::class, 'propose'])->name('requests.propose');
        Route::post('/candidature/{application}/{decision}', [PlanetAdminController::class, 'decideApplication'])
            ->whereIn('decision', ['accetta', 'rifiuta'])->name('applications.decide');
        Route::get('/membri/esporta', [PlanetAdminController::class, 'exportMembers'])->middleware('throttle:10,1')->name('members.export');
        Route::patch('/membri/{user}/ruolo', [PlanetAdminController::class, 'updateRole'])->name('members.role');
        Route::delete('/membri/{user}', [PlanetAdminController::class, 'removeMember'])->name('members.remove');
        Route::post('/comunicazioni', [PlanetAdminController::class, 'announce'])->middleware('throttle:10,60')->name('announcements.store');
        Route::delete('/comunicazioni/{announcement}', [PlanetAdminController::class, 'destroyAnnouncement'])->name('announcements.destroy');
        Route::post('/codici/{code}/cambia', [PlanetAdminController::class, 'replaceDiscount'])->middleware('throttle:20,1')->name('discounts.replace');
        Route::patch('/limiti', [PlanetAdminController::class, 'updateLimits'])->name('limits.update');
        Route::patch('/scheda', [PlanetAdminController::class, 'updateDetails'])->name('details.update');
    });
    Route::post('/pianeta/proposta/{joinRequest}/{answer}', [PlanetAdminController::class, 'answerProposal'])
        ->whereIn('answer', ['accetta', 'rifiuta'])->name('planet.proposal.answer');
    Route::get('/pianeta/{chapter}/comunicazioni', [PlanetAdminController::class, 'announcements'])
        ->whereNumber('chapter')->name('planet.announcements');

    // ── Statistiche per i leader di Pianeta (flag leader_stats) ──
    Route::get('/pianeta/statistiche', [LeaderStatsController::class, 'index'])->name('leader-stats.index');
});

// ── Admin: gestione cache (riservata ad admin / leader-capitolo) ──────────────
Route::middleware([
        'auth',
        'verified',
        'role:super-admin|admin-community|leader-capitolo',
    ])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/cache', [CacheController::class, 'index'])->name('cache.index');
        Route::post('/cache/clear', [CacheController::class, 'clear'])->name('cache.clear');
        Route::get('/banner-campaigns/{bannerCampaign}/export', [BannerReportController::class, 'export'])
            ->name('banner-campaigns.export');
    });

// ── Admin: impersona utente (start: solo super-admin | stop: qualsiasi auth) ──
// "stop" va dichiarata PRIMA di "{user}", altrimenti "stop" viene cercato come utente (404).
// Niente "verified" su stop: si deve poter uscire anche da un membro con email non verificata.
Route::prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::post('/impersonate/stop', [ImpersonateController::class, 'stop'])
            ->name('impersonate.stop')
            ->middleware('auth');
        Route::post('/impersonate/{user}', [ImpersonateController::class, 'start'])
            ->name('impersonate.start')
            ->middleware(['auth', 'verified', 'role:super-admin']);
    });

require __DIR__.'/auth.php';

// Il servizio si chiamava K-Match: i link nelle email e nelle notifiche già inviate portano alla pagina nuova.
Route::any('/k-match/{path?}', function (\Illuminate\Http\Request $request, string $path = '') {
    $query = $request->getQueryString();

    return redirect()->to(rtrim('/k-meet/' . $path, '/') . ($query ? '?' . $query : ''), 307);
})->where('path', '.*')->name('kmatch.legacy');

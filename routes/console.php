<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Promemoria eventi: controlla ogni ora, invia se l'evento inizia tra ~24h ──
Schedule::command('kommunity:send-event-reminders')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// ── Promemoria 1:1: 24h e 1h prima ────────────────────────────────────────────
// Il comando è gated dalla feature flag reminders_one_to_one — se disattivata
// torna SUCCESS senza inviare nulla.
Schedule::command('kommunity:send-one-to-one-reminders')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// ── One-to-One: promemoria dopo l'incontro (+2 ore e +3 giorni) → conferma e feedback ──
// Gated dal feature flag one_to_one_followup.
Schedule::command('kommunity:one-to-one-followup')
    ->hourlyAt(20)
    ->withoutOverlapping()
    ->runInBackground();

// ── Primi passi dopo il 1:1: promemoria e verifica (flag one_to_one_commitments) ──
Schedule::command('kommunity:commitment-reminders')
    ->dailyAt('09:15')
    ->withoutOverlapping()
    ->runInBackground();

// ── One-to-One: richieste senza risposta → "Scaduta" (data passata o 14 giorni) ──
Schedule::command('kommunity:one-to-one-expire')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// ── K-Match: calcolo il lunedì alle 8:00, manutenzione ogni giorno alle 9:00 ─
// Entrambi gated dal feature flag ai_matching (spento = non fanno nulla).
Schedule::command('kommunity:kmatch-run')
    ->weeklyOn(1, '08:00')
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('kommunity:kmatch-maintenance')
    ->dailyAt('09:00')
    ->withoutOverlapping()
    ->runInBackground();

// ── "Il tuo mese": il primo del mese alle 9:30, riepilogo del mese passato ──
Schedule::command('kommunity:monthly-recap')
    ->monthlyOn(1, '09:30')
    ->withoutOverlapping()
    ->runInBackground();

// ── Stella del Pianeta (1° del mese 8:00) e Tavolo da 4 (1° del mese 10:00) ──
// Entrambi gated dai feature flag planet_star e kmatch_tables.
Schedule::command('kommunity:planet-star')
    ->monthlyOn(1, '08:00')
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('kommunity:kmatch-tables')
    ->monthlyOn(1, '10:00')
    ->withoutOverlapping()
    ->runInBackground();

// ── Riepilogo settimanale del Pianeta: il venerdì alle 9:00 (flag weekly_digest) ──
Schedule::command('kommunity:weekly-digest')
    ->weeklyOn(5, '09:00')
    ->withoutOverlapping()
    ->runInBackground();

// ── Riepilogo del giorno: ogni sera alle 18:30, solo con novità non ancora viste (flag daily_digest) ──
Schedule::command('kommunity:daily-activity')
    ->dailyAt('18:30')
    ->withoutOverlapping()
    ->runInBackground();

// ── Incontro online del mese: ogni giorno controlla se è ora di creare l'evento (flag monthly_meeting) ──
Schedule::command('kommunity:monthly-meeting')
    ->dailyAt('07:30')
    ->withoutOverlapping()
    ->runInBackground();

// ── Ospiti agli eventi: promemoria, candidatura dopo l'evento, pulizia (flag event_guests) ──
Schedule::command('kommunity:event-guests')
    ->hourlyAt(35)
    ->between('9:00', '20:00')
    ->withoutOverlapping()
    ->runInBackground();

// ── Regala un incontro: promemoria alle persone invitate, pulizia dei dati (flag gift_meeting) ──
Schedule::command('kommunity:gift-meetings')
    ->hourlyAt(45)
    ->between('9:00', '20:00')
    ->withoutOverlapping()
    ->runInBackground();

// ── Riattivazione membri silenziosi: ogni giorno alle 10:00 (flag member_reactivation) ──
Schedule::command('kommunity:member-reactivation')
    ->dailyAt('10:00')
    ->withoutOverlapping()
    ->runInBackground();

// ── Profilo da completare: ogni giorno alle 10:30, massimo 3 messaggi (flag profile_reminders) ──
Schedule::command('kommunity:profile-reminders')
    ->dailyAt('10:30')
    ->withoutOverlapping()
    ->runInBackground();

// ── Promemoria della rubrica "I miei contatti": ogni giorno alle 8:30 (flag my_contacts) ──
Schedule::command('kommunity:contact-reminders')
    ->dailyAt('08:30')
    ->withoutOverlapping()
    ->runInBackground();

// ── Comunicazioni programmate dai leader: ogni 5 minuti ──
Schedule::command('kommunity:planet-announcements')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// ── Posti liberi e richieste senza risposta: ogni ora, solo di giorno ──
Schedule::command('kommunity:planet-requests')
    ->hourlyAt(25)
    ->between('8:00', '20:00')
    ->withoutOverlapping()
    ->runInBackground();

// ── Chat Pianeta temporanea: ogni notte cancella i messaggi oltre 30 giorni ──
Schedule::command('kommunity:planet-chat-prune --days=30')
    ->dailyAt('03:40')
    ->withoutOverlapping()
    ->runInBackground();

// ── Backup DB giornaliero (alle 03:15) ─────────────────────────────────────────
// Mantiene 7 backup in storage/app/backups/. Per cPanel senza scheduler PHP
// configurato, schedulare direttamente "php artisan app:db-backup" via cron
// (vedi DEPLOY_CHECKLIST_2026-04-30.md).
Schedule::command('app:db-backup --keep=7')
    ->dailyAt('03:15')
    ->withoutOverlapping()
    ->runInBackground();

// ── Queue worker: una passata ogni minuto, si ferma a coda vuota ──────────────
// Compatibile con cron cPanel. In alternativa configurare un cron diretto su
// "php artisan queue:work --stop-when-empty --max-time=55".
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=3')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();


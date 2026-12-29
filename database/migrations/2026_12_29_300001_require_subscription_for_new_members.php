<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Da ora l'abbonamento serve a chi si iscrive (App\Services\Activation). Si cambia in Impostazioni sito.
 * Chi è già iscritto riceve un anno gratuito già attivo, senza notifiche (scrittura diretta, niente eventi).
 */
return new class extends Migration
{
    private const NOTE = 'Anno gratuito: iscritto prima dell\'abbonamento obbligatorio';

    public function up(): void
    {
        // Mai prima dell'ultimo iscritto, anche se l'orologio del database è indietro
        $last = DB::table('users')->max('created_at');
        $since = $last && $last >= now()->toDateTimeString() ? \Illuminate\Support\Carbon::parse($last)->addSecond() : now();
        DB::table('site_settings')->insertOrIgnore([
            'key' => 'subscription_required_since', 'value' => $since->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $since = DB::table('site_settings')->where('key', 'subscription_required_since')->value('value');
        $plan = DB::table('subscription_plans')->where('is_active', true)
            ->orderByRaw('CASE WHEN price_yearly > 0 THEN 0 ELSE 1 END')->orderBy('sort_order')->orderBy('id')->first();
        if (! $since || ! $plan) {
            return;
        }

        DB::table('users')
            ->where(fn ($q) => $q->whereNull('created_at')->orWhere('created_at', '<', $since))
            ->whereNotExists(fn ($q) => $q->from('member_subscriptions')->whereColumn('user_id', 'users.id')->where('status', 'active')
                ->where(fn ($e) => $e->whereNull('ends_at')->orWhere('ends_at', '>', now())))
            ->orderBy('id')->pluck('id')->chunk(200)->each(fn ($ids) => DB::table('member_subscriptions')->insert($ids->map(fn ($id) => [
                'user_id' => $id, 'plan_id' => $plan->id, 'status' => 'active', 'payment_method' => 'free', 'billing' => 'yearly',
                'list_price' => $plan->price_yearly, 'amount_due' => 0, 'starts_at' => now(), 'ends_at' => now()->addYear(), 'approved_at' => now(),
                'admin_notes' => self::NOTE, 'created_at' => now(), 'updated_at' => now(),
            ])->all()));
    }

    public function down(): void
    {
        DB::table('member_subscriptions')->where('admin_notes', self::NOTE)->delete();
        DB::table('site_settings')->where('key', 'subscription_required_since')->delete();
    }
};

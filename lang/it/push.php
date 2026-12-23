<?php

return [
    /*
    |----------------------------------------------------------------------
    | Push Notification — Italiano
    |----------------------------------------------------------------------
    | Usato da toWebPush() nelle Notification e nel banner consenso.
    */

    // Banner consenso
    'banner_title'    => '🔔 Notifiche immediate',
    'banner_body'     => 'Vuoi essere avvisata subito di nuove richieste 1:1, messaggi e referral? Puoi disattivarle quando vuoi dal tuo profilo.',
    'banner_enable'   => 'Attiva',
    'banner_later'    => 'Più tardi',
    'banner_never'    => 'Mai',
    'banner_aria'     => 'Attiva notifiche push',
    'banner_enabling' => 'Attivazione in corso…',
    'banner_enabled'  => '✓ Notifiche attivate.',
    'banner_failed'   => 'Non è stato possibile attivare',

    // OneToOneReceived
    'one_to_one_received_title' => '🤝 Nuova richiesta 1:1',
    'one_to_one_received_body'  => 'Da :name — :goal',

    // OneToOneReminder
    'one_to_one_reminder_1h_title'  => '⏰ 1:1 fra un\'ora',
    'one_to_one_reminder_24h_title' => '📅 1:1 domani',
    'one_to_one_reminder_body'      => 'Con :name:when',
    'one_to_one_reminder_at'        => ' alle :time',

    // ReferralReceived
    'referral_received_title' => '🔗 Nuovo referral da :name',

    // ReferralClientReferred
    'referral_client_referred_title' => '🙌 Sei stato segnalato',
    'referral_client_referred_body'  => ':sender ti ha consigliato a :pro',

    // ReferralClientConfirmed
    'referral_client_confirmed_title' => '✅ Cliente ha confermato il servizio',
    'referral_client_confirmed_body'  => ':client ha confermato la consulenza ricevuta',

    // ReferralValueDeclared
    'referral_declared_title' => '🤝 Lavoro concluso',
    'referral_declared_body'  => ':pro ha segnato il lavoro come concluso: manca solo la conferma del cliente',
    'referral_declared_body_client' => ':pro ha segnato il lavoro come concluso. Confermi di averlo ricevuto?',

    // ReferralConfirmed
    'referral_confirmed_title' => '🏆 Referenza confermata',
    'referral_confirmed_body'  => 'Referenza per :client confermata: hai guadagnato :points punti',

    // SubscriptionApproved
    'subscription_approved_title' => '🎉 Abbonamento approvato',
    'subscription_approved_body'  => 'Il tuo abbonamento :plan è stato approvato.',

    // EventReminder
    'event_reminder_title' => '📅 Domani: :title',

    // NewMembershipApplication (candidatura da approvare)
    'membership_application_title' => '📥 Nuova candidatura Kommunity',
    'membership_application_body'  => 'Da valutare: :name',

    // NewMemberConciergeAlert
    'new_member_concierge_title' => '🟢 Nuovo utente Kommunity',
    'new_member_concierge_body'  => 'Concierge entro 24h: :name',
];

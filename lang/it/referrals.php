<?php

return [
    'auto_title' => 'Segnalazione per :client',

    'status' => [
        'sent'             => 'Inviata',
        'in_progress'      => 'In corso',
        'completed'        => 'Conclusa (attesa conferma cliente)',
        'confirmed'        => 'Confermata',
        'cancelled'        => 'Annullata',
        'rejected'         => 'Non valida',
    ],

    'tabs' => [
        'received'    => 'Ricevute (sono il professionista)',
        'sent'        => 'Inviate (ho segnalato)',
        'client'      => 'Sono stato segnalato',
        'archive'     => 'Archivio',
        'leaderboard' => 'Classifica',
        'moderation'  => 'Moderazione',
    ],

    'roles' => [
        'sender'       => 'Segnalatore',
        'professional' => 'Professionista',
        'client'       => 'Cliente segnalato',
    ],

    'form' => [
        'title'             => 'Nuova segnalazione',
        'intro'             => 'Collega un cliente che ha bisogno di un servizio a un professionista della Kommunity.',
        'professional'      => 'Professionista (chi offre il servizio)',
        'professional_ph'   => 'Seleziona professionista',
        'professional_help' => 'Scrivi almeno 2 lettere. Trovi i membri dei tuoi Pianeti e chi hai incontrato in un One-to-One o con K-Match, in tutta Italia.',
        'client'            => 'Cliente (chi ha bisogno del servizio)',
        'client_ph'         => 'Seleziona cliente',
        'client_help'       => 'Il membro che stai segnalando (es. il tuo amico Fabbro).',
        'submit'            => 'Invia segnalazione',
        'prefill_banner'    => 'Registra la referenza nata con :name: scegli il cliente e invia.',
        'empty_title'       => 'Non hai ancora contatti da segnalare',
        'empty_text'        => 'Qui trovi i membri dei tuoi Pianeti e le persone che incontri in un One-to-One o con K-Match.',
    ],

    'actions' => [
        'manage_hint'          => 'Quando il lavoro è finito usa il pulsante ":action".',
        'view'                 => 'Vedi referenza',
        'acknowledge'          => 'Prendi in carico',
        'declare_value'        => 'Lavoro concluso',
        'declare_submit'       => 'Segna come concluso',
        'client_confirm'       => 'Conferma servizio ricevuto',
        'client_confirm_help'  => 'Con la tua conferma la referenza è completa e chi ti ha segnalato riceve i punti.',
        'approve'              => 'Conferma al posto del cliente',
        'reject'               => 'Non valida',
        'cancel'               => 'Annulla referenza',
    ],

    'closed_hint' => 'Questa referenza è chiusa. Per correggerla scrivi a un admin.',

    'value' => [
        'estimated'      => 'Valore stimato',
        'declared'       => 'Valore dichiarato',
        'approved'       => 'Valore confermato',
        'amount_label'   => 'Valore del lavoro in € (facoltativo)',
        'amount_help'    => 'Serve solo alle statistiche: non dà punti e non compare in classifica.',
        'pending'        => 'In attesa del cliente',
    ],

    'leaderboard' => [
        'title'         => 'Classifica dei segnalatori',
        'subtitle'      => 'Chi aiuta di più gli altri membri con le proprie referenze.',
        'rank'          => '#',
        'member'        => 'Membro',
        'referrals'     => 'referenze confermate',
        'value'         => 'Valore generato',
        'points'        => 'Punti',
        'you'           => 'Tu',
        'empty'         => 'Ancora nessuna referenza confermata. Appena un cliente conferma, la referenza conta qui.',
        'my_points'     => 'I tuoi punti',
        'my_value'      => 'Valore che hai generato',
        'how_title'     => 'Come si calcolano i punti',
        'how_body'      => '50 punti per ogni referenza confermata dal cliente. L\'importo del lavoro non conta. A pari punti viene prima chi ci è arrivato prima.',
    ],

    'flash' => [
        'declared'         => 'Lavoro segnato come concluso. Ora basta la conferma del cliente.',
        'client_confirmed' => 'Grazie! Hai confermato il servizio: la referenza è completa.',
        'confirmed'        => 'Referenza confermata: ora conta per la classifica.',
        'rejected'         => 'Referenza segnata come non valida: non conta per la classifica.',
    ],
];

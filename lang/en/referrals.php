<?php

return [
    'auto_title' => 'Referral for :client',

    'status' => [
        'sent'             => 'Sent',
        'in_progress'      => 'In progress',
        'completed'        => 'Completed (awaiting client)',
        'confirmed'        => 'Confirmed',
        'cancelled'        => 'Cancelled',
        'rejected'         => 'Not valid',
    ],

    'tabs' => [
        'received'    => 'Received (I am the professional)',
        'sent'        => 'Sent (I referred)',
        'client'      => 'I was referred',
        'archive'     => 'Archive',
        'leaderboard' => 'Leaderboard',
        'moderation'  => 'Moderation',
    ],

    'roles' => [
        'sender'       => 'Referrer',
        'professional' => 'Professional',
        'client'       => 'Referred client',
    ],

    'form' => [
        'title'             => 'New referral',
        'intro'             => 'Connect a client who needs a service with a professional in the Kommunity.',
        'professional'      => 'Professional (who provides the service)',
        'professional_ph'   => 'Select professional',
        'professional_help' => 'Type at least 2 letters. You will find members of your Planets and people you met in a One-to-One or through K-Match, anywhere in Italy.',
        'client'            => 'Client (who needs the service)',
        'client_ph'         => 'Select client',
        'client_help'       => 'The member you are referring (e.g. your friend).',
        'submit'            => 'Send referral',
        'prefill_banner'    => 'Record the referral that came from meeting :name: choose the client and send.',
        'empty_title'       => 'You have no contacts to refer yet',
        'empty_text'        => 'Here you will find members of your Planets and people you meet in a One-to-One or through K-Match.',
    ],

    'actions' => [
        'manage_hint'          => 'When the work is finished, use the ":action" button.',
        'view'                 => 'View referral',
        'acknowledge'          => 'Take charge',
        'declare_value'        => 'Work completed',
        'declare_submit'       => 'Mark as completed',
        'client_confirm'       => 'Confirm service received',
        'client_confirm_help'  => 'Once you confirm, the referral is complete and the person who referred you gets the points.',
        'approve'              => 'Confirm on behalf of the client',
        'reject'               => 'Not valid',
        'cancel'               => 'Cancel referral',
    ],

    'closed_hint' => 'This referral is closed. To correct it, write to an admin.',

    'value' => [
        'estimated'      => 'Estimated value',
        'declared'       => 'Declared value',
        'approved'       => 'Confirmed value',
        'amount_label'   => 'Value of the work in € (optional)',
        'amount_help'    => 'For statistics only: it gives no points and is not shown in the leaderboard.',
        'pending'        => 'Awaiting the client',
    ],

    'leaderboard' => [
        'title'         => 'Referrers leaderboard',
        'subtitle'      => 'Who helps other members the most with their referrals.',
        'rank'          => '#',
        'member'        => 'Member',
        'referrals'     => 'confirmed referrals',
        'value'         => 'Value generated',
        'points'        => 'Points',
        'you'           => 'You',
        'empty'         => 'No confirmed referrals yet. As soon as a client confirms, the referral counts here.',
        'my_points'     => 'Your points',
        'my_value'      => 'Value you generated',
        'how_title'     => 'How points are calculated',
        'how_body'      => '50 points for each referral confirmed by the client. The value of the work does not count. With equal points, whoever got there first ranks higher.',
    ],

    'flash' => [
        'declared'         => 'Work marked as completed. Now only the client\'s confirmation is needed.',
        'client_confirmed' => 'Thank you! You confirmed the service: the referral is complete.',
        'confirmed'        => 'Referral confirmed: it now counts towards the leaderboard.',
        'rejected'         => 'Referral marked as not valid: it does not count towards the leaderboard.',
    ],
];

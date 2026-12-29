<?php

return [
    'title'              => "Subscription plans",
    'subtitle'           => "Choose the plan that best suits your presence in Kommunity.",
    'monthly'            => "Monthly",
    'yearly'             => "Yearly",
    'save_badge'         => "Save",
    'free'               => "Free",
    'per_month'          => "/month",
    'per_year'           => "/year",
    'trial_days'         => ":days days free trial",
    'includes_directory' => "Presence in the members directory",
    'includes_page'      => "Dedicated personal page",
    'full_plan'          => "Full plan",
    'request_plan'       => "Request this plan",
    'selected_plan'      => "Selected plan",
    'already_active'     => "You already have an active subscription",
    'payment_methods'    => "Accepted payment methods",
    'payment_note'       => "After submitting your request, make the payment and enter the reference in the form. The subscription will be activated after verification by the administrator.",
    'no_plans'           => "No plans available at the moment. Contact the administrator.",

    // Modal
    'modal_title'        => "Request: :plan",
    'modal_desc'         => "Choose a payment method and enter the details. The admin will activate the subscription after verification.",
    'payment_method'     => "Payment method",
    'payment_reference'  => "Payment reference (e.g. transfer ID, PayPal transaction ID)",
    'payment_notes'      => "Additional notes",
    'submit'             => "Submit request",
    'cancel'             => "Cancel",

    // Status
    'pending_note'       => "Your request is awaiting approval. We will notify you once we verify the payment.",
    'trial_note'         => "Trial period active until :date.",
    'active_note'        => "Active",
    'expires_on'         => "until :date",
    'no_expiry'          => "no expiration",
    'cancel_request'     => "Cancel request",

    // Flash
    'request_sent'       => "Request submitted! Your subscription will be activated after payment verification.",
    'request_cancelled'  => "Request cancelled.",
    'already_active_err' => "You already have an active subscription.",
    'already_pending_err'=> "You already have a pending request.",

    // Codici sconto
    'code_label' => "Discount code",
    'optional' => "optional",
    'code_apply' => "Apply",
    'code_invalid' => "Invalid or expired code. Ask the person who gave it to you for this month's code.",
    'code_not_for_plan' => "Discount codes only apply to the yearly subscription.",
    'code_ok' => ":percent% off: you pay :price instead of :full for one year.",
    'code_ok_free' => "One year free: you have nothing to pay.",
    'code_retry' => "We cannot check the code right now. Try again in a minute.",
    'code_from_link' => "You have the discount code :code. Choose a plan: it is already filled in.",
    'payment_method_missing' => "Choose a payment method.",
    'request_sent_free' => "Request submitted! You have nothing to pay: we will let you know as soon as your subscription is active.",
    'due' => "To pay: :price",
    'due_nothing' => "Nothing to pay",
    'due_discount' => "(:percent% off)",
    'pending_note_free' => "Your request is awaiting approval. We will let you know as soon as it is active.",
];

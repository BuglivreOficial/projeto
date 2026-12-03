<?php

/**
 * VIP subscription settings: a one-time PIX charge unlocks VIP for a period.
 *
 * The charge is created by the billing gateway (Stripe) and the VIP state is confirmed by the
 * provider webhook, so the amount/currency here are the single source of truth for the price.
 * Every value can be overridden through the BILLING_* / VIP_* / STRIPE_* environment variables.
 */
return [
    // "stripe" enables the real gateway; any other value makes the VIP checkout unavailable.
    'driver' => $_ENV['BILLING_DRIVER'] ?? 'stripe',
    'secret' => $_ENV['STRIPE_SECRET_KEY'] ?? '',
    'webhook_secret' => $_ENV['STRIPE_WEBHOOK_SECRET'] ?? '',
    // Price in the smallest currency unit (299 = R$ 2,99) and PIX only supports BRL.
    'amount' => (int) ($_ENV['VIP_PRICE_CENTS'] ?? 299),
    'currency' => $_ENV['VIP_CURRENCY'] ?? 'brl',
    // How many days of VIP a single paid charge grants.
    'duration_days' => (int) ($_ENV['VIP_DURATION_DAYS'] ?? 30),
];

<?php

return [
    /*
    | Frais de Protection Acheteur (SPEC.md §1.3) : pourcentage du prix + montant fixe, en XOF.
    */
    'buyer_protection_percent' => (float) env('BUYER_PROTECTION_PERCENT', 5),
    'buyer_protection_flat' => (int) env('BUYER_PROTECTION_FLAT', 300),

    /*
    | Frais de livraison fixes appliqués au checkout. 0 = remise en main propre.
    | Jamais fournis par le client.
    */
    'delivery_fee' => (int) env('DELIVERY_FEE', 0),

    'currency' => 'XOF',

    /*
    | Moyens de paiement proposés à l'acheteur (le premier est celui par défaut) : paystack, feexpay.
    | Un moyen non configuré (clés absentes) est ignoré.
    */
    'payment_providers' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAYMENT_PROVIDERS', 'paystack'))))),

    /*
    | Code PIN de livraison : nombre d'essais erronés autorisés par commande avant blocage.
    */
    'pin_max_attempts' => 5,
    'pin_lockout_minutes' => 60,

    /*
    | Une offre acceptée n'est valable que ce nombre d'heures après l'acceptation.
    */
    // Version des conditions d'utilisation et de la politique de confidentialité acceptées à l'inscription
    'terms_version' => env('TERMS_VERSION', '2026-12'),
    'offer_validity_hours' => (int) env('OFFER_VALIDITY_HOURS', 24),
    // Nombre maximal d'offres échangées (acheteur + vendeur) dans une conversation : 3 allers-retours
    'offer_max_per_conversation' => (int) env('OFFER_MAX_PER_CONVERSATION', 6),

    /*
    | Compte administrateur créé par AdminSeeder au démarrage. Le mot de passe vient UNIQUEMENT de
    | l'environnement (jamais du code) ; sans ADMIN_EMAIL et ADMIN_PASSWORD, aucun administrateur n'est créé.
    */
    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
        'name' => env('ADMIN_NAME', "Administrateur Flip'it"),
        'phone' => env('ADMIN_PHONE', '+2250000000000'),
    ],

    /* Retrait minimum du portefeuille vendeur, en XOF. */
    'min_withdrawal' => (int) env('MIN_WITHDRAWAL', 1000),

    /* Une commande payée non remise depuis ce nombre de jours est signalée à l'administrateur. */
    'stuck_order_days' => (int) env('STUCK_ORDER_DAYS', 3),

    /*
    | Notifications push Android (Firebase Cloud Messaging). FIREBASE_CREDENTIALS : clé JSON du compte de service,
    | brute ou en base64 ; uniquement dans l'environnement Render.
    | after_response : envoi après la réponse HTTP, pour ne jamais ralentir l'utilisateur.
    */
    'push' => [
        'firebase_credentials' => env('FIREBASE_CREDENTIALS'),
        'after_response' => (bool) env('PUSH_AFTER_RESPONSE', true),
    ],
];

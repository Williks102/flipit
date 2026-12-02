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
    | Code PIN de livraison : nombre d'essais erronés autorisés par commande avant blocage.
    */
    'pin_max_attempts' => 5,
    'pin_lockout_minutes' => 60,

    /*
    | Une offre acceptée n'est valable que ce nombre d'heures après l'acceptation.
    */
    'offer_validity_hours' => (int) env('OFFER_VALIDITY_HOURS', 24),
];

<?php

namespace App\Services;

use App\Models\User;

/** Prévient tous les administrateurs (notification push) d'un événement à traiter. Ne doit jamais faire échouer l'action appelante. */
class AdminAlerts
{
    public static function push(string $title, string $body, string $screen): void
    {
        try {
            $push = app(PushNotifier::class);
            User::where('is_admin', true)->pluck('id')->each(fn ($id) => $push->dispatchTo($id, "Flip'it • {$title}", $body, ['screen' => $screen]));
        } catch (\Throwable) {
            // une alerte manquée ne doit pas bloquer un paiement ou un remboursement
        }
    }
}

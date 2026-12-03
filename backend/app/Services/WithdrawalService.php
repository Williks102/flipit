<?php

namespace App\Services;

use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Retraits du portefeuille vendeur vers le Mobile Money. Le montant est retiré du solde dès la demande
 * (réservé) : il ne peut pas être dépensé deux fois. Un refus ou une annulation le rend au vendeur.
 * Le paiement lui-même est fait par l'administrateur, qui marque ensuite la demande « payée ».
 */
class WithdrawalService
{
    public function __construct(private readonly PushNotifier $push) {}

    public function request(User $user, int $amount, string $method, string $phone): Withdrawal
    {
        $withdrawal = DB::transaction(function () use ($user, $amount, $method, $phone) {
            // Verrou sur le vendeur : deux demandes simultanées ne peuvent pas dépasser le solde
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (Withdrawal::where('user_id', $locked->id)->where('status', 'requested')->exists()) {
                throw ValidationException::withMessages(['amount' => 'Vous avez déjà une demande de retrait en cours. Attendez son traitement ou annulez-la.']);
            }
            $min = (int) config('flipit.min_withdrawal');
            if ($amount < $min) {
                throw ValidationException::withMessages(['amount' => 'Le retrait minimum est de '.number_format($min, 0, ',', ' ').' FCFA.']);
            }
            if ($amount > (float) $locked->wallet_balance) {
                throw ValidationException::withMessages(['amount' => 'Montant supérieur à votre solde disponible.']);
            }

            $locked->decrement('wallet_balance', $amount);

            return Withdrawal::create([
                'user_id' => $locked->id, 'amount' => $amount, 'currency' => config('flipit.currency'),
                'method' => $method, 'phone' => $phone, 'status' => 'requested',
            ]);
        });

        // Les administrateurs sont prévenus qu'il y a un paiement à faire
        User::where('is_admin', true)->pluck('id')->each(fn ($id) => $this->push->dispatchTo(
            $id, "Flip'it • Retrait à payer", $this->label($amount).' à envoyer par '.Withdrawal::METHODS[$method]." ({$phone})", ['screen' => 'admin_withdrawals'],
        ));

        return $withdrawal;
    }

    /** Le vendeur annule sa demande tant qu'elle n'est pas traitée. */
    public function cancel(Withdrawal $withdrawal, User $user): Withdrawal
    {
        return $this->close($withdrawal, 'cancelled', fn (Withdrawal $w) => $w->user_id === $user->id, ['note' => 'Annulé par le vendeur']);
    }

    /** L'administrateur a envoyé l'argent. */
    public function markPaid(Withdrawal $withdrawal, User $admin, ?string $reference): Withdrawal
    {
        $paid = $this->close($withdrawal, 'paid', fn () => true, ['reference' => $reference, 'processed_by' => $admin->id], refund: false);
        $this->push->dispatchTo($paid->user_id, "Flip'it • Retrait envoyé", $this->label((float) $paid->amount).' envoyé par '.Withdrawal::METHODS[$paid->method].'.', ['screen' => 'wallet']);

        return $paid;
    }

    /** L'administrateur refuse : le solde est rendu au vendeur, avec la raison. */
    public function reject(Withdrawal $withdrawal, User $admin, string $reason): Withdrawal
    {
        $rejected = $this->close($withdrawal, 'rejected', fn () => true, ['note' => $reason, 'processed_by' => $admin->id]);
        $this->push->dispatchTo($rejected->user_id, "Flip'it • Retrait refusé", "{$reason} Votre solde vous a été rendu.", ['screen' => 'wallet']);

        return $rejected;
    }

    /** Passe une demande en attente à un état final, sous verrou, en rendant le solde si besoin. */
    private function close(Withdrawal $withdrawal, string $status, callable $allowed, array $fields, bool $refund = true): Withdrawal
    {
        return DB::transaction(function () use ($withdrawal, $status, $allowed, $fields, $refund) {
            $locked = Withdrawal::whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();

            if (! $allowed($locked)) {
                throw ValidationException::withMessages(['withdrawal' => 'Action non autorisée.']);
            }
            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages(['withdrawal' => "Cette demande n'est plus en attente."]);
            }

            if ($refund) {
                User::whereKey($locked->user_id)->lockForUpdate()->firstOrFail()->increment('wallet_balance', $locked->amount);
            }
            $locked->update($fields + ['status' => $status, 'processed_at' => now()]);

            return $locked->fresh();
        });
    }

    private function label(float|int $amount): string
    {
        return number_format((float) $amount, 0, ',', ' ').' FCFA';
    }
}

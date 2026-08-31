<?php

namespace App\Services\Paiement;

use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Point de passage unique pour clore une tentative. Le panneau de
 * demonstration et, plus tard, la notification d'un operateur reel appellent
 * tous deux ce service : le code qui marque une commande payee est donc
 * reellement exerce par la demonstration, jamais contourne.
 */
class ConfirmationPaiement
{
    public function appliquer(Payment $paiement, string $statut): void
    {
        if (! in_array($statut, Payment::STATUTS_TERMINAUX, true)) {
            throw new RuntimeException("Statut de paiement invalide : {$statut}");
        }

        // Une tentative deja close ne se rejoue pas : une notification peut
        // arriver deux fois.
        if ($paiement->estTerminal()) {
            return;
        }

        if ($paiement->estExpire()) {
            Log::warning('Confirmation recue pour une tentative de paiement expiree', [
                'payment_id' => $paiement->id,
                'statut_demande' => $statut,
            ]);

            $paiement->update(['status' => 'expire']);

            return;
        }

        DB::transaction(function () use ($paiement, $statut) {
            $paiement->update(['status' => $statut]);

            // paid_at reste la source de verite et ne s'ecrase jamais : une
            // commande deja payee le reste.
            if ($statut === 'reussi' && ! $paiement->order->isPaid()) {
                $paiement->order->update(['paid_at' => now()]);
            }
        });
    }
}

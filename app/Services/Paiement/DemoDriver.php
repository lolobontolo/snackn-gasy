<?php

namespace App\Services\Paiement;

use App\Models\Payment;

/**
 * Simule le parcours sans contrat marchand. L'issue est choisie a la main
 * depuis le panneau de demonstration, qui appelle le meme service de
 * confirmation que la notification d'un operateur reel.
 */
class DemoDriver implements PasserellePaiement
{
    public function nom(): string
    {
        return 'demo';
    }

    public function initier(Payment $paiement): Instruction
    {
        return Instruction::attente();
    }

    public function verifier(Payment $paiement): string
    {
        return $paiement->status;
    }
}

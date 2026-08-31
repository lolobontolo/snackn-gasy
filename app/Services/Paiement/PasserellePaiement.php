<?php

namespace App\Services\Paiement;

use App\Models\Payment;

interface PasserellePaiement
{
    public function nom(): string;

    /** Demarre le paiement chez l'operateur et dit quoi faire du client. */
    public function initier(Payment $paiement): Instruction;

    /** Renvoie l'un des Payment::STATUTS. */
    public function verifier(Payment $paiement): string;
}

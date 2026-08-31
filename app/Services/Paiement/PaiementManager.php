<?php

namespace App\Services\Paiement;

use RuntimeException;

class PaiementManager
{
    /** @var array<string, class-string<PasserellePaiement>> */
    private const PILOTES = [
        'demo' => DemoDriver::class,
    ];

    public function pilote(): PasserellePaiement
    {
        $nom = config('snack.paiement_driver');

        if (! isset(self::PILOTES[$nom])) {
            throw new RuntimeException("Pilote de paiement inconnu : {$nom}");
        }

        return app(self::PILOTES[$nom]);
    }

    public function estDemo(): bool
    {
        return config('snack.paiement_driver') === 'demo';
    }

    /**
     * Une demonstration marque des commandes payees sans qu'aucun argent ne
     * circule. La laisser tourner en production par oubli d'une variable
     * d'environnement serait grave : on refuse de demarrer.
     */
    public function verifierGardeFou(): void
    {
        if ($this->estDemo() && app()->environment('production')) {
            throw new RuntimeException(
                'Le pilote de paiement « demo » ne peut pas tourner en production. '.
                'Renseignez PAIEMENT_DRIVER avec un pilote reel.'
            );
        }
    }
}

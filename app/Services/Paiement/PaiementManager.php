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
     * circule. On autorise explicitement les seuls environnements de travail
     * plutot que d'interdire « production » : « prod », « live » ou une
     * preproduction servant de vrais clients passeraient une liste noire.
     */
    public function verifierGardeFou(): void
    {
        if ($this->estDemo() && ! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'Le pilote de paiement « demo » ne peut tourner qu\'en local ou en test. '.
                'Environnement detecte : '.app()->environment().'. '.
                'Renseignez PAIEMENT_DRIVER avec un pilote reel.'
            );
        }
    }
}

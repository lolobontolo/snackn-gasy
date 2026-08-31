<?php

namespace App\Services\Paiement;

/**
 * Ce que le pilote demande de faire du client apres l'initiation.
 *
 * Deux formes, parce que les operateurs different : MVola notifie le serveur
 * en arriere-plan et le client reste sur place ; Orange Money redirige le
 * client vers une page hebergee. Une interface unique doit exprimer les deux.
 */
final class Instruction
{
    private function __construct(
        public readonly string $type,
        public readonly ?string $url,
    ) {}

    public static function attente(): self
    {
        return new self('attente', null);
    }

    public static function redirection(string $url): self
    {
        return new self('redirection', $url);
    }
}

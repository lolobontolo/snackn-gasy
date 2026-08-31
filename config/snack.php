<?php

/**
 * Les numeros de paiement viennent de l'environnement : ils changent, et le
 * depot est public. Un mode dont le numero n'est pas renseigne est absent de
 * ce tableau, donc ni propose au client ni accepte a la validation.
 */
$modes = [
    'mvola' => ['libelle' => 'MVola', 'numero' => env('MVOLA_NUMBER')],
    'orange_money' => ['libelle' => 'Orange Money', 'numero' => env('ORANGE_MONEY_NUMBER')],
    'airtel_money' => ['libelle' => 'Airtel Money', 'numero' => env('AIRTEL_MONEY_NUMBER')],
];

return [
    'paiements' => array_merge(
        array_filter($modes, fn (array $mode) => filled($mode['numero'])),
        ['especes' => ['libelle' => 'Espèces', 'numero' => null]],
    ),

    // Pilote de passerelle. « demo » simule le parcours sans contrat marchand.
    'paiement_driver' => env('PAIEMENT_DRIVER', 'demo'),

    // Modes qui passent par le paiement en ligne. Ce n'est pas une variable
    // d'environnement : c'est une propriete du code, pas du deploiement.
    'modes_en_ligne' => ['mvola', 'orange_money'],
];

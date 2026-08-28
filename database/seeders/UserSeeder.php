<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    /**
     * Crée les comptes de base : un administrateur et un client.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'lolobontolo@gmail.com'],
            [
                'name' => 'Administrateur',
                'password' => $this->motDePasse('ADMIN_PASSWORD'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'usertest@gmail.mg'],
            [
                'name' => 'User Test',
                'password' => $this->motDePasse('USER_PASSWORD'),
                'role' => 'client',
                'email_verified_at' => now(),
            ]
        );
    }

    /**
     * Refuse de créer un compte avec un mot de passe par défaut : le dépôt est
     * public et les adresses des comptes y sont documentées.
     */
    private function motDePasse(string $cle): string
    {
        $valeur = env($cle);

        if (blank($valeur)) {
            throw new RuntimeException(
                "La variable d'environnement {$cle} est absente ou vide. ".
                'Renseignez-la dans .env avant de lancer le seeder.'
            );
        }

        return $valeur;
    }
}

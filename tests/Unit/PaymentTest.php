<?php

namespace Tests\Unit;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_tentative_neuve_est_en_attente(): void
    {
        $paiement = Payment::factory()->create();

        $this->assertSame('en_attente', $paiement->status);
        $this->assertTrue($paiement->estEnAttente());
        $this->assertFalse($paiement->estTerminal());
    }

    public function test_une_tentative_dont_la_date_est_passee_est_expiree(): void
    {
        $paiement = Payment::factory()->create(['expires_at' => now()->subMinute()]);

        $this->assertTrue($paiement->estExpire());
    }

    public function test_une_tentative_encore_valide_n_est_pas_expiree(): void
    {
        $paiement = Payment::factory()->create(['expires_at' => now()->addMinutes(5)]);

        $this->assertFalse($paiement->estExpire());
    }

    public function test_les_statuts_terminaux_sont_reconnus(): void
    {
        foreach (['reussi', 'echoue', 'expire'] as $statut) {
            $paiement = Payment::factory()->create(['status' => $statut]);

            $this->assertTrue($paiement->estTerminal(), "{$statut} devrait être terminal");
            $this->assertFalse($paiement->estEnAttente());
        }
    }

    public function test_la_cle_de_route_est_le_jeton(): void
    {
        $this->assertSame('token', (new Payment)->getRouteKeyName());
    }

    public function test_la_tentative_appartient_a_une_commande(): void
    {
        $paiement = Payment::factory()->create();

        $this->assertNotNull($paiement->order);
        $this->assertSame($paiement->order_id, $paiement->order->id);
    }

    public function test_les_modes_en_ligne_sont_une_propriete_du_code(): void
    {
        // modes_en_ligne ne vient pas de l'environnement : il est donc sur a
        // asserter. Le pilote, lui, depend du .env du poste et n'est pas
        // asserte ici ; phpunit.xml le fixe a « demo » pour toute la suite.
        $this->assertSame(['mvola', 'orange_money'], config('snack.modes_en_ligne'));
    }
}

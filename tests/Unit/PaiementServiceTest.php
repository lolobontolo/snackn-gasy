<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Paiement\ConfirmationPaiement;
use App\Services\Paiement\DemoDriver;
use App\Services\Paiement\Instruction;
use App\Services\Paiement\PaiementManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PaiementServiceTest extends TestCase
{
    use RefreshDatabase;

    private function confirmation(): ConfirmationPaiement
    {
        return app(ConfirmationPaiement::class);
    }

    public function test_le_pilote_demo_demande_au_client_d_attendre(): void
    {
        $paiement = Payment::factory()->create();

        $instruction = (new DemoDriver)->initier($paiement);

        $this->assertSame('attente', $instruction->type);
        $this->assertNull($instruction->url);
    }

    public function test_une_instruction_de_redirection_porte_son_url(): void
    {
        $instruction = Instruction::redirection('https://exemple.test/payer');

        $this->assertSame('redirection', $instruction->type);
        $this->assertSame('https://exemple.test/payer', $instruction->url);
    }

    public function test_le_gestionnaire_resout_le_pilote_configure(): void
    {
        config()->set('snack.paiement_driver', 'demo');

        $this->assertInstanceOf(DemoDriver::class, app(PaiementManager::class)->pilote());
        $this->assertTrue(app(PaiementManager::class)->estDemo());
    }

    public function test_un_pilote_inconnu_echoue_clairement(): void
    {
        config()->set('snack.paiement_driver', 'inexistant');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('inexistant');

        app(PaiementManager::class)->pilote();
    }

    public function test_le_garde_fou_refuse_la_demo_hors_local_et_test(): void
    {
        config()->set('snack.paiement_driver', 'demo');

        foreach (['production', 'prod', 'live', 'staging'] as $environnement) {
            app()->detectEnvironment(fn () => $environnement);

            try {
                app(PaiementManager::class)->verifierGardeFou();
                $this->fail("Le garde-fou aurait du refuser l'environnement {$environnement}.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($environnement, $e->getMessage());
            }
        }
    }

    public function test_le_garde_fou_laisse_passer_la_demo_hors_production(): void
    {
        config()->set('snack.paiement_driver', 'demo');

        app(PaiementManager::class)->verifierGardeFou();

        $this->assertTrue(true);
    }

    public function test_un_paiement_reussi_marque_la_commande_payee(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create(['order_id' => $order->id]);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertSame('reussi', $paiement->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_un_paiement_echoue_laisse_la_commande_impayee(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create(['order_id' => $order->id]);

        $this->confirmation()->appliquer($paiement, 'echoue');

        $this->assertSame('echoue', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_une_seconde_confirmation_n_ecrase_pas_la_premiere(): void
    {
        $paye = now()->subHour();
        $order = Order::factory()->create(['paid_at' => $paye]);
        $paiement = Payment::factory()->create(['order_id' => $order->id]);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertEquals($paye->timestamp, $order->fresh()->paid_at->timestamp);
    }

    public function test_une_tentative_deja_terminale_n_est_pas_retraitee(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create(['order_id' => $order->id, 'status' => 'echoue']);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertSame('echoue', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_une_tentative_expiree_refuse_la_confirmation(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create([
            'order_id' => $order->id,
            'expires_at' => now()->subMinute(),
        ]);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertSame('expire', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_un_statut_inconnu_est_refuse(): void
    {
        $paiement = Payment::factory()->create();

        $this->expectException(RuntimeException::class);

        $this->confirmation()->appliquer($paiement, 'peut_etre');
    }
}

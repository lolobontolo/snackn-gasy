<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaiementTest extends TestCase
{
    use RefreshDatabase;

    private function commande(array $remplace = []): Order
    {
        return Order::factory()->create(array_merge([
            'payment_method' => 'mvola',
            'paid_at' => null,
            'total' => 25000,
        ], $remplace));
    }

    public function test_initier_cree_une_tentative_et_mene_a_l_attente(): void
    {
        $order = $this->commande();

        $response = $this->post(route('paiement.initier', $order));

        $paiement = Payment::firstOrFail();
        $this->assertSame($order->id, $paiement->order_id);
        $this->assertSame('mvola', $paiement->payment_method);
        $this->assertSame('demo', $paiement->driver);
        $this->assertSame('en_attente', $paiement->status);
        $this->assertEquals(25000, $paiement->amount);

        $response->assertRedirect(route('paiement.attente', $paiement));
    }

    public function test_un_double_clic_ne_cree_pas_deux_tentatives(): void
    {
        $order = $this->commande();

        $this->post(route('paiement.initier', $order));
        $this->post(route('paiement.initier', $order));

        $this->assertSame(1, Payment::count());
    }

    public function test_reessayer_apres_un_echec_cree_une_seconde_tentative(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        Payment::firstOrFail()->update(['status' => 'echoue']);

        $this->post(route('paiement.initier', $order));

        $this->assertSame(2, Payment::count());
    }

    public function test_une_commande_deja_payee_ne_relance_pas_de_paiement(): void
    {
        $order = $this->commande(['paid_at' => now()]);

        $this->post(route('paiement.initier', $order))
            ->assertRedirect(route('commande.show', $order));

        $this->assertSame(0, Payment::count());
    }

    public function test_une_commande_en_especes_ne_passe_pas_par_le_paiement(): void
    {
        $order = $this->commande(['payment_method' => 'especes']);

        $this->post(route('paiement.initier', $order))
            ->assertRedirect(route('commande.show', $order));

        $this->assertSame(0, Payment::count());
    }

    public function test_l_ecran_d_attente_affiche_le_mode_et_le_bandeau_de_demonstration(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));

        $this->get(route('paiement.attente', Payment::firstOrFail()))
            ->assertOk()
            ->assertSee('MVola')
            ->assertSee('25 000 Ar')
            ->assertSee('DÉMONSTRATION')
            ->assertSee('aucun argent');
    }

    public function test_le_statut_est_renvoye_en_fragment_html(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));

        $this->get(route('paiement.statut', Payment::firstOrFail()))
            ->assertOk()
            ->assertSee('data-statut="en_attente"', false);
    }

    public function test_le_panneau_de_demonstration_valide_le_paiement(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        $paiement = Payment::firstOrFail();

        $this->post(route('paiement.demo', $paiement), ['issue' => 'reussi']);

        $this->assertSame('reussi', $paiement->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_le_panneau_de_demonstration_refuse_le_paiement(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        $paiement = Payment::firstOrFail();

        $this->post(route('paiement.demo', $paiement), ['issue' => 'echoue']);

        $this->assertSame('echoue', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_une_issue_inconnue_est_refusee(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));

        $this->post(route('paiement.demo', Payment::firstOrFail()), ['issue' => 'peut_etre'])
            ->assertSessionHasErrors('issue');
    }

    public function test_un_jeton_de_paiement_inconnu_renvoie_404(): void
    {
        $this->get('/paiement/'.str_repeat('x', 32).'/attente')->assertNotFound();
    }

    public function test_le_panneau_de_demonstration_est_refuse_sans_le_pilote_demo(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        $paiement = Payment::firstOrFail();

        // Les routes sont enregistrees au demarrage : changer la config ensuite
        // ne desenregistre rien. C'est le garde-fou du controller qui protege
        // reellement, la condition dans routes/web.php n'etant qu'une premiere
        // barriere au demarrage.
        config()->set('snack.paiement_driver', 'inexistant');

        $this->post(route('paiement.demo', $paiement), ['issue' => 'reussi'])
            ->assertNotFound();

        $this->assertSame('en_attente', $paiement->fresh()->status);
    }
}

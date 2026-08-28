<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    public function test_un_visiteur_ne_voit_pas_les_commandes(): void
    {
        $this->get(route('admin.orders.index'))->assertRedirect(route('login'));
    }

    public function test_un_client_ne_voit_pas_les_commandes(): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get(route('admin.orders.index'))->assertForbidden();
    }

    public function test_l_admin_voit_la_liste(): void
    {
        $order = Order::factory()->create(['customer_name' => 'Rakoto']);

        $this->actingAs($this->admin())
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($order->reference)
            ->assertSee('Rakoto');
    }

    public function test_le_detail_affiche_les_lignes_et_la_reference_de_paiement(): void
    {
        $order = Order::factory()->create([
            'payment_method' => 'mvola',
            'payment_reference' => '3947261',
        ]);
        $order->items()->create([
            'product_id' => null,
            'product_name' => 'Pizza Fromage',
            'unit_price' => 25000,
            'quantity' => 2,
            'subtotal' => 50000,
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.orders.show', $order->id))
            ->assertOk()
            ->assertSee('Pizza Fromage')
            ->assertSee('3947261')
            ->assertSee('50 000 Ar');
    }

    public function test_confirmer_le_paiement_renseigne_paid_at(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);

        $this->actingAs($this->admin())
            ->patch(route('admin.orders.paiement', $order->id))
            ->assertRedirect(route('admin.orders.show', $order->id));

        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_confirmer_un_paiement_deja_confirme_est_sans_effet(): void
    {
        $order = Order::factory()->create(['paid_at' => now()->subDay()]);
        $avant = $order->paid_at;

        $this->actingAs($this->admin())
            ->patch(route('admin.orders.paiement', $order->id))
            ->assertSessionHasNoErrors();

        $this->assertEquals($avant, $order->fresh()->paid_at);
    }

    public function test_une_transition_valide_avance_le_statut(): void
    {
        $order = Order::factory()->create(['status' => 'recue']);

        $this->actingAs($this->admin())
            ->patch(route('admin.orders.statut', $order->id), ['status' => 'en_preparation']);

        $this->assertSame('en_preparation', $order->fresh()->status);
    }

    public function test_on_ne_recule_pas_dans_le_cycle(): void
    {
        $order = Order::factory()->create(['status' => 'prete']);

        $this->actingAs($this->admin())
            ->patch(route('admin.orders.statut', $order->id), ['status' => 'recue'])
            ->assertSessionHas('error');

        $this->assertSame('prete', $order->fresh()->status);
    }

    public function test_un_statut_terminal_ne_transite_plus(): void
    {
        $order = Order::factory()->create(['status' => 'terminee']);

        $this->actingAs($this->admin())
            ->patch(route('admin.orders.statut', $order->id), ['status' => 'annulee'])
            ->assertSessionHas('error');

        $this->assertSame('terminee', $order->fresh()->status);
    }

    public function test_un_statut_inconnu_est_refuse(): void
    {
        $order = Order::factory()->create(['status' => 'recue']);

        $this->actingAs($this->admin())
            ->patch(route('admin.orders.statut', $order->id), ['status' => 'livree_par_drone'])
            ->assertSessionHasErrors('status');
    }

    public function test_le_tableau_de_bord_compte_les_commandes_du_jour(): void
    {
        Order::factory()->count(3)->create();

        // forceFill est indispensable : created_at n'est pas dans $fillable,
        // donc factory()->create(['created_at' => ...]) le laisserait tomber
        // en silence et les timestamps le remettraient a aujourd'hui — le test
        // compterait alors 4 et echouerait pour une mauvaise raison.
        Order::factory()->create()->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->actingAs($this->admin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('todayOrders', 3);
    }

    public function test_le_tableau_de_bord_mene_aux_commandes(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.dashboard'))
            ->assertSee(route('admin.orders.index'), false);
    }
}

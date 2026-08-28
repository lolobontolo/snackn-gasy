<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_commande_sans_paid_at_n_est_pas_payee(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);

        $this->assertFalse($order->isPaid());
    }

    public function test_une_commande_avec_paid_at_est_payee(): void
    {
        $order = Order::factory()->create(['paid_at' => now()]);

        $this->assertTrue($order->isPaid());
    }

    public function test_les_lignes_sont_liees_a_la_commande(): void
    {
        $order = Order::factory()->hasItems(2)->create();

        $this->assertCount(2, $order->items);
    }

    public function test_la_cle_de_route_publique_est_le_jeton(): void
    {
        $this->assertSame('public_token', (new Order)->getRouteKeyName());
    }

    public function test_les_transitions_de_statut_valides_sont_acceptees(): void
    {
        $order = Order::factory()->create(['status' => 'recue']);

        $this->assertTrue($order->peutPasserA('en_preparation'));
        $this->assertTrue($order->peutPasserA('annulee'));
    }

    public function test_on_ne_recule_pas_dans_le_cycle(): void
    {
        $order = Order::factory()->create(['status' => 'prete']);

        $this->assertFalse($order->peutPasserA('recue'));
        $this->assertFalse($order->peutPasserA('en_preparation'));
    }

    public function test_un_statut_terminal_ne_transite_plus(): void
    {
        foreach (['terminee', 'annulee'] as $terminal) {
            $order = Order::factory()->create(['status' => $terminal]);

            $this->assertFalse($order->peutPasserA('en_preparation'));
            $this->assertFalse($order->peutPasserA('annulee'));
        }
    }

    public function test_un_statut_inconnu_est_refuse(): void
    {
        $order = Order::factory()->create(['status' => 'recue']);

        $this->assertFalse($order->peutPasserA('livree_par_drone'));
    }

    public function test_modifier_le_prix_ne_reecrit_pas_la_commande(): void
    {
        $product = Product::factory()->create(['price' => 25000]);
        $order = Order::factory()->create(['total' => 50000]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 25000,
            'quantity' => 2,
            'subtotal' => 50000,
        ]);

        $product->update(['price' => 30000]);

        $ligne = $order->fresh()->items()->first();
        $this->assertEquals(25000, $ligne->unit_price);
        $this->assertEquals(50000, $ligne->subtotal);
        $this->assertEquals(50000, $order->fresh()->total);
    }

    public function test_supprimer_un_produit_conserve_la_ligne_figee(): void
    {
        $product = Product::factory()->create(['name' => 'Pizza Fromage', 'price' => 25000]);
        $order = Order::factory()->create();
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 2,
            'subtotal' => 50000,
        ]);

        $product->delete();

        $ligne = $order->items()->first();
        $this->assertNull($ligne->product_id);
        $this->assertSame('Pizza Fromage', $ligne->product_name);
        $this->assertEquals(50000, $ligne->subtotal);
    }
}

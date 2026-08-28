<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    public function test_ajouter_un_produit_renvoie_le_panneau(): void
    {
        $product = Product::factory()->create(['name' => 'Mofo baolina', 'price' => 1500]);

        $response = $this->post(route('panier.store', $product));

        $response->assertOk();
        $response->assertSee('Mofo baolina');
        $response->assertSee('1 500 Ar');
        $response->assertSee('data-cart-count="1"', false);
    }

    public function test_le_compteur_reflete_la_quantite_totale(): void
    {
        $product = Product::factory()->create();

        $this->post(route('panier.store', $product));
        $response = $this->post(route('panier.store', $product));

        $response->assertSee('data-cart-count="2"', false);
    }

    public function test_le_total_est_affiche(): void
    {
        $mofo = Product::factory()->create(['price' => 1500]);
        $coca = Product::factory()->create(['price' => 2000]);

        $this->post(route('panier.store', $mofo));
        $this->post(route('panier.store', $mofo));
        $response = $this->post(route('panier.store', $coca));

        $response->assertSee('5 000 Ar');
    }

    public function test_modifier_la_quantite(): void
    {
        $product = Product::factory()->create();
        $this->post(route('panier.store', $product));

        $response = $this->patch(route('panier.update', $product), ['quantity' => 4]);

        $response->assertOk();
        $response->assertSee('data-cart-count="4"', false);
    }

    public function test_une_quantite_a_zero_retire_la_ligne(): void
    {
        $product = Product::factory()->create();
        $this->post(route('panier.store', $product));

        $response = $this->patch(route('panier.update', $product), ['quantity' => 0]);

        $response->assertSee('Votre panier est vide');
    }

    public function test_une_quantite_invalide_est_refusee(): void
    {
        $product = Product::factory()->create();
        $this->post(route('panier.store', $product));

        $this->patchJson(route('panier.update', $product), ['quantity' => -1])
            ->assertStatus(422);

        $this->patchJson(route('panier.update', $product), ['quantity' => 'beaucoup'])
            ->assertStatus(422);
    }

    public function test_retirer_une_ligne(): void
    {
        $product = Product::factory()->create();
        $this->post(route('panier.store', $product));

        $response = $this->delete(route('panier.destroy', $product));

        $response->assertOk();
        $response->assertSee('Votre panier est vide');
    }

    public function test_vider_le_panier(): void
    {
        $premier = Product::factory()->create();
        $second = Product::factory()->create();
        $this->post(route('panier.store', $premier));
        $this->post(route('panier.store', $second));

        $response = $this->delete(route('panier.clear'));

        $response->assertOk();
        $response->assertSee('Votre panier est vide');
        $response->assertSee('data-cart-count="0"', false);
    }

    public function test_un_produit_inexistant_renvoie_404(): void
    {
        $this->post('/panier/ajouter/9999')->assertNotFound();
    }

    public function test_un_identifiant_non_numerique_renvoie_404(): void
    {
        $this->post('/panier/ajouter/abc')->assertNotFound();
    }

    public function test_depasser_99_plafonne_au_lieu_de_rediriger(): void
    {
        $product = Product::factory()->create();
        $this->post(route('panier.store', $product));

        $response = $this->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'text/html',
        ])->patch(route('panier.update', $product), ['quantity' => 150]);

        $response->assertOk();
        $response->assertSee('data-cart-count="99"', false);
        $response->assertDontSee('<!DOCTYPE', false);
    }

    public function test_le_panier_d_une_session_ne_fuit_pas_dans_une_autre(): void
    {
        $product = Product::factory()->create();
        $this->post(route('panier.store', $product))
            ->assertSee('data-cart-count="1"', false);

        $this->flushSession();
        $this->app->forgetInstance(\App\Services\Cart::class);

        $this->get(route('menu'))->assertSee('Votre panier est vide');
    }

    public function test_les_routes_du_panier_sont_publiques(): void
    {
        $product = Product::factory()->create();

        $this->assertGuest();
        $this->post(route('panier.store', $product))->assertOk();
    }
}

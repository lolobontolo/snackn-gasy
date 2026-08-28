<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_panier_vide_renvoie_au_menu(): void
    {
        $this->get(route('commande.create'))
            ->assertRedirect(route('menu'))
            ->assertSessionHas('error');
    }

    public function test_le_formulaire_s_affiche_avec_un_panier_rempli(): void
    {
        $product = Product::factory()->create(['name' => 'Pizza Fromage', 'price' => 25000]);
        $this->post(route('panier.store', $product));

        $this->get(route('commande.create'))
            ->assertOk()
            ->assertSee('Pizza Fromage')
            ->assertSee('25 000 Ar')
            ->assertSee('name="customer_name"', false)
            ->assertSee('name="customer_phone"', false)
            ->assertSee('name="address"', false)
            ->assertSee('name="payment_reference"', false);
    }

    public function test_les_modes_configures_sont_proposes(): void
    {
        config()->set('snack.paiements', [
            'mvola' => ['libelle' => 'MVola', 'numero' => '034 11 111 11'],
            'especes' => ['libelle' => 'Espèces', 'numero' => null],
        ]);

        $product = Product::factory()->create();
        $this->post(route('panier.store', $product));

        $this->get(route('commande.create'))
            ->assertSee('MVola')
            ->assertSee('034 11 111 11')
            ->assertSee('Espèces')
            ->assertDontSee('Orange Money');
    }
}

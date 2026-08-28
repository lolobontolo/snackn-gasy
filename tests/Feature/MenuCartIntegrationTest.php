<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuCartIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_menu_expose_le_jeton_csrf(): void
    {
        $this->get(route('menu'))->assertSee('name="csrf-token"', false);
    }

    public function test_le_menu_contient_le_panneau_du_panier(): void
    {
        $this->get(route('menu'))
            ->assertSee('id="cart-drawer"', false)
            ->assertSee('Votre panier est vide');
    }

    public function test_le_badge_est_masque_quand_le_panier_est_vide(): void
    {
        $this->get(route('menu'))->assertSee('id="cart-badge"', false);

        $this->assertStringContainsString(
            'hidden',
            $this->badgeMarkup($this->get(route('menu'))->getContent())
        );
    }

    public function test_le_badge_affiche_la_quantite_apres_un_ajout(): void
    {
        $product = Product::factory()->create();
        $this->post(route('panier.store', $product));
        $this->post(route('panier.store', $product));

        $content = $this->get(route('menu'))->getContent();

        $this->assertStringNotContainsString('hidden', $this->badgeMarkup($content));
        $this->assertStringContainsString('id="cart-badge-count">2<', $content);
    }

    public function test_la_page_filtree_par_categorie_contient_aussi_le_panneau(): void
    {
        $product = Product::factory()->create();

        $this->get(route('menu.filter', $product->category_id))
            ->assertSee('id="cart-drawer"', false);
    }

    /**
     * Isole la balise ouvrante du badge, pour tester la présence de « hidden »
     * sans dépendre du reste de la page.
     */
    private function badgeMarkup(string $html): string
    {
        $start = strpos($html, 'id="cart-badge"');
        $this->assertNotFalse($start, 'Le badge du panier est absent de la page.');

        $open = strrpos(substr($html, 0, $start), '<');

        return substr($html, $open, strpos($html, '>', $start) - $open + 1);
    }
}

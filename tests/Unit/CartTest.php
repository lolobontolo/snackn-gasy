<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Services\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    private function cart(): Cart
    {
        return app(Cart::class);
    }

    public function test_un_produit_ajoute_apparait_dans_le_panier(): void
    {
        $product = Product::factory()->create(['price' => 1500]);

        $this->cart()->add($product->id);

        $items = $this->cart()->items();
        $this->assertCount(1, $items);
        $this->assertSame($product->id, $items->first()->id);
        $this->assertSame(1, $items->first()->quantity);
        $this->assertEquals(1500, $items->first()->subtotal);
    }

    public function test_ajouter_deux_fois_le_meme_produit_cumule_la_quantite(): void
    {
        $product = Product::factory()->create(['price' => 1500]);

        $this->cart()->add($product->id);
        $this->cart()->add($product->id);

        $this->assertCount(1, $this->cart()->items());
        $this->assertSame(2, $this->cart()->items()->first()->quantity);
        $this->assertSame(2, $this->cart()->count());
    }

    public function test_la_quantite_est_plafonnee_a_99(): void
    {
        $product = Product::factory()->create();

        $this->cart()->add($product->id, 150);

        $this->assertSame(99, $this->cart()->count());
    }

    public function test_mettre_la_quantite_a_zero_retire_la_ligne(): void
    {
        $product = Product::factory()->create();
        $this->cart()->add($product->id, 3);

        $this->cart()->update($product->id, 0);

        $this->assertTrue($this->cart()->isEmpty());
        $this->assertSame(0, $this->cart()->count());
    }

    public function test_update_fixe_la_quantite_et_la_plafonne(): void
    {
        $product = Product::factory()->create();
        $this->cart()->add($product->id);

        $this->cart()->update($product->id, 5);
        $this->assertSame(5, $this->cart()->count());

        $this->cart()->update($product->id, 150);
        $this->assertSame(99, $this->cart()->count());
    }

    public function test_remove_et_clear_vident_le_panier(): void
    {
        $premier = Product::factory()->create();
        $second = Product::factory()->create();
        $this->cart()->add($premier->id);
        $this->cart()->add($second->id);

        $this->cart()->remove($premier->id);
        $this->assertCount(1, $this->cart()->items());

        $this->cart()->clear();
        $this->assertTrue($this->cart()->isEmpty());
    }

    public function test_le_total_additionne_les_sous_totaux(): void
    {
        $mofo = Product::factory()->create(['price' => 1500]);
        $coca = Product::factory()->create(['price' => 2000]);

        $this->cart()->add($mofo->id, 2);
        $this->cart()->add($coca->id);

        $this->assertSame(3, $this->cart()->count());
        $this->assertEquals(5000, $this->cart()->total());
    }

    public function test_un_produit_supprime_de_la_base_disparait_du_panier(): void
    {
        $reste = Product::factory()->create(['price' => 2000]);
        $supprime = Product::factory()->create(['price' => 1500]);

        $this->cart()->add($reste->id);
        $this->cart()->add($supprime->id, 4);

        $supprime->delete();

        $this->assertCount(1, $this->cart()->items());
        $this->assertSame(1, $this->cart()->count());
        $this->assertEquals(2000, $this->cart()->total());
    }

    public function test_les_lignes_gardent_l_ordre_d_insertion(): void
    {
        $premier = Product::factory()->create();
        $second = Product::factory()->create();

        $this->cart()->add($second->id);
        $this->cart()->add($premier->id);

        $this->assertSame(
            [$second->id, $premier->id],
            $this->cart()->items()->pluck('id')->all()
        );
    }
}

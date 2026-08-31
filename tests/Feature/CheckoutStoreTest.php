<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Services\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CheckoutStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('snack.paiements', [
            'mvola' => ['libelle' => 'MVola', 'numero' => '034 11 111 11'],
            'especes' => ['libelle' => 'Espèces', 'numero' => null],
        ]);
    }

    private function donnees(array $remplace = []): array
    {
        return array_merge([
            'customer_name' => 'Rakoto',
            'customer_phone' => '0341234567',
            'mode' => 'emporter',
            'payment_method' => 'especes',
        ], $remplace);
    }

    private function remplirPanier(): Product
    {
        $product = Product::factory()->create(['name' => 'Pizza Fromage', 'price' => 25000]);
        $this->post(route('panier.store', $product));
        $this->post(route('panier.store', $product));

        return $product;
    }

    public function test_une_commande_est_creee_avec_ses_lignes_figees(): void
    {
        $product = $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees());

        $order = Order::firstOrFail();
        $this->assertSame('Rakoto', $order->customer_name);
        $this->assertEquals(50000, $order->total);
        $this->assertSame('recue', $order->status);
        $this->assertNull($order->paid_at);

        $ligne = $order->items()->firstOrFail();
        $this->assertSame($product->id, $ligne->product_id);
        $this->assertSame('Pizza Fromage', $ligne->product_name);
        $this->assertEquals(25000, $ligne->unit_price);
        $this->assertSame(2, $ligne->quantity);
        $this->assertEquals(50000, $ligne->subtotal);
    }

    public function test_la_validation_redirige_vers_le_suivi_et_vide_le_panier(): void
    {
        $this->remplirPanier();

        $response = $this->post(route('commande.store'), $this->donnees());

        $order = Order::firstOrFail();
        $response->assertRedirect(route('commande.show', $order->public_token));
        $this->assertTrue(app(Cart::class)->isEmpty());
    }

    public function test_la_reference_est_generee_et_unique(): void
    {
        $this->remplirPanier();
        $this->post(route('commande.store'), $this->donnees());

        $this->remplirPanier();
        $this->post(route('commande.store'), $this->donnees());

        $references = Order::pluck('reference');
        $this->assertCount(2, $references);
        $this->assertCount(2, $references->unique());
        $this->assertMatchesRegularExpression('/^SG-\d{4}-\d{4}$/', $references->first());
    }

    public function test_un_panier_vide_est_refuse(): void
    {
        $this->post(route('commande.store'), $this->donnees())
            ->assertRedirect(route('menu'))
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());
    }

    public function test_l_adresse_est_requise_en_livraison(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees(['mode' => 'livraison']))
            ->assertSessionHasErrors('address');

        $this->assertSame(0, Order::count());
    }

    public function test_les_messages_de_validation_sont_en_francais(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees(['mode' => 'livraison']))
            ->assertSessionHasErrors(['address' => 'L’adresse est obligatoire pour une livraison.']);
    }

    public function test_l_adresse_est_enregistree_en_livraison(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees([
            'mode' => 'livraison',
            'address' => 'Lot II M 12 Antananarivo',
        ]));

        $this->assertSame('Lot II M 12 Antananarivo', Order::firstOrFail()->address);
    }

    public function test_la_reference_est_facultative_en_especes(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees())
            ->assertSessionHasNoErrors();
    }

    public function test_un_mode_de_paiement_non_configure_est_refuse(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees([
            'payment_method' => 'orange_money',
            'payment_reference' => '123456',
        ]))->assertSessionHasErrors('payment_method');
    }

    public function test_la_creation_de_commande_est_limitee_en_debit(): void
    {
        $this->assertContains(
            'throttle:10,1',
            Route::getRoutes()->getByName('commande.store')->gatherMiddleware()
        );
    }

    public function test_une_commande_a_plusieurs_lignes_distinctes(): void
    {
        $mofo = Product::factory()->create(['name' => 'Mofo baolina', 'price' => 1500]);
        $coca = Product::factory()->create(['name' => 'Coca 33cl', 'price' => 2000]);

        $this->post(route('panier.store', $mofo));
        $this->post(route('panier.store', $mofo));
        $this->post(route('panier.store', $coca));

        $this->post(route('commande.store'), $this->donnees());

        $order = Order::firstOrFail();
        $this->assertCount(2, $order->items);
        $this->assertEquals(5000, $order->total);

        $lignes = $order->items->keyBy('product_name');
        $this->assertSame(2, $lignes['Mofo baolina']->quantity);
        $this->assertEquals(3000, $lignes['Mofo baolina']->subtotal);
        $this->assertSame(1, $lignes['Coca 33cl']->quantity);
        $this->assertEquals(2000, $lignes['Coca 33cl']->subtotal);
    }

    public function test_l_adresse_est_ecartee_en_retrait_sur_place(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees([
            'mode' => 'emporter',
            'address' => 'Lot II M 12 Antananarivo',
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Order::firstOrFail()->address);
    }

    public function test_le_suivi_est_accessible_par_le_jeton(): void
    {
        $this->remplirPanier();
        $this->post(route('commande.store'), $this->donnees());
        $order = Order::firstOrFail();

        $this->get(route('commande.show', $order->public_token))
            ->assertOk()
            ->assertSee($order->reference)
            ->assertSee('Pizza Fromage')
            ->assertSee('50 000 Ar');
    }

    public function test_un_jeton_inconnu_renvoie_404(): void
    {
        $this->get('/commande/'.str_repeat('x', 32))->assertNotFound();
    }

    public function test_la_reference_lisible_ne_donne_pas_acces_au_suivi(): void
    {
        $this->remplirPanier();
        $this->post(route('commande.store'), $this->donnees());
        $order = Order::firstOrFail();

        $this->get('/commande/'.$order->reference)->assertNotFound();
    }

    public function test_une_commande_en_ligne_mene_a_l_ecran_de_paiement(): void
    {
        $this->remplirPanier();

        $response = $this->post(route('commande.store'), $this->donnees([
            'payment_method' => 'mvola',
        ]));

        $response->assertRedirect(route('paiement.initier', Order::firstOrFail()));

        // TestResponse::followRedirects() n'existe pas sur cette version de
        // Laravel (v12.49.0) : c'est une methode protegee du TestCase,
        // activee avant la requete via followingRedirects(). On suit donc la
        // chaine a la main, exactement comme le fait cette methode interne :
        // un GET vers l'en-tete Location, repete tant que la reponse est une
        // redirection (commande.store -> paiement.initier -> paiement.attente).
        while ($response->isRedirect()) {
            $response = $this->get($response->headers->get('Location'));
        }

        $response->assertOk()->assertSee('DÉMONSTRATION');
    }

    public function test_une_commande_en_especes_va_directement_au_suivi(): void
    {
        $this->remplirPanier();

        $response = $this->post(route('commande.store'), $this->donnees());

        $response->assertRedirect(route('commande.show', Order::firstOrFail()));
    }

    public function test_le_champ_reference_a_disparu_du_formulaire(): void
    {
        $this->remplirPanier();

        $this->get(route('commande.create'))
            ->assertOk()
            ->assertDontSee('name="payment_reference"', false)
            ->assertDontSee('Envoyez');
    }

    public function test_une_reference_envoyee_est_ignoree(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees([
            'payment_reference' => '3947261',
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Order::firstOrFail()->payment_reference);
    }
}

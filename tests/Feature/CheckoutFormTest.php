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
            ->assertDontSee('name="payment_reference"', false);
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

    public function test_le_fichier_de_config_ecarte_les_modes_sans_numero(): void
    {
        $cles = ['MVOLA_NUMBER', 'ORANGE_MONEY_NUMBER', 'AIRTEL_MONEY_NUMBER'];

        $sauvegarde = [];
        foreach ($cles as $cle) {
            $sauvegarde[$cle] = [$_ENV[$cle] ?? null, $_SERVER[$cle] ?? null, getenv($cle)];
        }

        // env() interroge $_ENV et $_SERVER avant putenv. Sans les vider, le
        // .env du poste piloterait ce test : il ne passait jusqu'ici que parce
        // que la cle en etait absente.
        $definir = function (string $cle, ?string $valeur): void {
            unset($_ENV[$cle], $_SERVER[$cle]);
            $valeur === null ? putenv($cle) : putenv("{$cle}={$valeur}");
        };

        $definir('MVOLA_NUMBER', '034 11 111 11');
        $definir('ORANGE_MONEY_NUMBER', null);
        $definir('AIRTEL_MONEY_NUMBER', null);

        try {
            $paiements = (require config_path('snack.php'))['paiements'];

            $this->assertArrayHasKey('mvola', $paiements);
            $this->assertSame('034 11 111 11', $paiements['mvola']['numero']);
            $this->assertArrayNotHasKey('orange_money', $paiements);
            $this->assertArrayNotHasKey('airtel_money', $paiements);
            $this->assertArrayHasKey('especes', $paiements);
            $this->assertNull($paiements['especes']['numero']);
        } finally {
            foreach ($sauvegarde as $cle => [$env, $server, $put]) {
                $env === null ? $_ENV = array_diff_key($_ENV, [$cle => null]) : $_ENV[$cle] = $env;
                $server === null ? $_SERVER = array_diff_key($_SERVER, [$cle => null]) : $_SERVER[$cle] = $server;
                $put === false ? putenv($cle) : putenv("{$cle}={$put}");
            }
        }
    }
}

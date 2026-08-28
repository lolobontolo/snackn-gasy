# Panier en session — Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rendre le bouton « Ajouter au panier » fonctionnel : au clic, le produit entre dans un panier en session et un panneau latéral s'ouvre à droite avec les lignes, les prix et le total, sans masquer les produits du menu.

**Architecture:** Un service `Cart` encapsule la session et n'y stocke que `id => quantité` ; les produits sont réhydratés depuis la base à chaque rendu. Un `CartController` mute le panier et renvoie systématiquement la partial Blade `cart._drawer` **déjà rendue en HTML** — le JS se contente de remplacer `innerHTML`, ce qui garde le formatage des prix à un seul endroit.

**Tech Stack:** Laravel 12, PHP 8.5, PostgreSQL, Blade, Tailwind CSS v3 (PostCSS), JavaScript natif, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-08-28-panier-session-design.md`

## Global Constraints

- **Langue :** tout le code, les libellés d'UI et les messages sont **en français**.
- **Format monétaire :** `number_format($valeur, 0, ',', ' ') . ' Ar'` — identique à `menu/index.blade.php:61`. Ce formatage n'existe **qu'en Blade**, jamais en JS.
- **Pas d'Alpine.js :** `layouts/menu.blade.php` ne charge que le CSS. Le JS du panier est natif, inline, dans le style du script de recherche existant (`menu/index.blade.php:77-87`).
- **Aucune migration.** Aucun changement de schéma.
- **Quantité :** minimum 1, maximum 99 par ligne.
- **Routes du panier :** publiques, sans middleware, comme le reste du menu.
- **Réponses serveur :** HTML rendu par Blade. Jamais de JSON.
- **Tests :** PostgreSQL, base `snackn_gasy_test`. Lancer `php artisan test`.
- **Formatage :** `./vendor/bin/pint <fichiers touchés>` avant chaque commit.
- **Tailwind v3 :** classes utilitaires uniquement, palette `orange-600` sur `gray-100`.

---

### Task 1 : Factories et service `Cart`

Le service est le cœur du panier : toute la logique de session, de plafonnement et de réhydratation y vit. Les factories sont créées ici parce que les tests de cette tâche en ont besoin — `database/factories/` ne contient aujourd'hui que `UserFactory`.

**Files:**
- Create: `database/factories/CategoryFactory.php`
- Create: `database/factories/ProductFactory.php`
- Create: `app/Services/Cart.php`
- Test: `tests/Unit/CartTest.php`

**Interfaces:**
- Consumes: `App\Models\Product`, `App\Models\Category` (existants).
- Produces: `App\Services\Cart` avec exactement ces méthodes publiques —
  `add(int $productId, int $quantity = 1): void`,
  `update(int $productId, int $quantity): void`,
  `remove(int $productId): void`,
  `clear(): void`,
  `items(): Illuminate\Support\Collection`,
  `count(): int`,
  `total(): float`,
  `isEmpty(): bool`.
  Chaque élément de `items()` est un `Product` portant deux attributs dynamiques supplémentaires : `quantity` (int) et `subtotal` (float).

- [ ] **Step 1 : Créer les deux factories**

`database/factories/CategoryFactory.php` :

```php
<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
        ];
    }
}
```

`database/factories/ProductFactory.php` :

```php
<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => fake()->words(2, true),
            'price' => fake()->numberBetween(500, 20000),
            'description' => fake()->sentence(),
            'image' => null,
        ];
    }
}
```

`categories.name` est en `unique()` dans la base, d'où le `unique()` du faker.

- [ ] **Step 2 : Écrire les tests du service**

`tests/Unit/CartTest.php`. Ce test touche la base (réhydratation des produits), il étend donc `Tests\TestCase` et non `PHPUnit\Framework\TestCase`.

```php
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
```

- [ ] **Step 3 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=Tests\\\\Unit\\\\CartTest`
Expected: FAIL — `Target class [App\Services\Cart] does not exist.`

- [ ] **Step 4 : Écrire le service**

`app/Services/Cart.php` :

```php
<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

class Cart
{
    private const SESSION_KEY = 'cart';

    private const MAX_QUANTITY = 99;

    /**
     * Lignes réhydratées, mémoïsées pour la durée de la requête.
     * Remise à null par toute mutation.
     */
    private ?Collection $hydrated = null;

    public function add(int $productId, int $quantity = 1): void
    {
        $lines = $this->raw();
        $lines[$productId] = min(($lines[$productId] ?? 0) + $quantity, self::MAX_QUANTITY);

        $this->write($lines);
    }

    public function update(int $productId, int $quantity): void
    {
        if ($quantity <= 0) {
            $this->remove($productId);

            return;
        }

        $lines = $this->raw();

        if (! array_key_exists($productId, $lines)) {
            return;
        }

        $lines[$productId] = min($quantity, self::MAX_QUANTITY);

        $this->write($lines);
    }

    public function remove(int $productId): void
    {
        $lines = $this->raw();
        unset($lines[$productId]);

        $this->write($lines);
    }

    public function clear(): void
    {
        session()->forget(self::SESSION_KEY);
        $this->hydrated = null;
    }

    /**
     * Produits du panier, chacun portant les attributs quantity et subtotal.
     * Les produits disparus de la base sont purgés de la session au passage.
     */
    public function items(): Collection
    {
        if ($this->hydrated !== null) {
            return $this->hydrated;
        }

        $lines = $this->raw();

        if ($lines === []) {
            return $this->hydrated = collect();
        }

        $products = Product::whereIn('id', array_keys($lines))->get()->keyBy('id');

        // array_intersect_key conserve l'ordre d'insertion des lignes.
        $valides = array_intersect_key($lines, $products->all());

        if (count($valides) !== count($lines)) {
            session()->put(self::SESSION_KEY, $valides);
        }

        return $this->hydrated = collect($valides)
            ->map(function (int $quantity, int $productId) use ($products) {
                $product = $products[$productId];
                $product->quantity = $quantity;
                $product->subtotal = $product->price * $quantity;

                return $product;
            })
            ->values();
    }

    public function count(): int
    {
        return (int) $this->items()->sum('quantity');
    }

    public function total(): float
    {
        return (float) $this->items()->sum('subtotal');
    }

    public function isEmpty(): bool
    {
        return $this->items()->isEmpty();
    }

    /**
     * Normalise les types : selon le pilote de session, les clés du tableau
     * peuvent revenir en string. Tout le reste du service suppose des int.
     *
     * @return array<int, int> productId => quantité
     */
    private function raw(): array
    {
        $lines = [];

        foreach (session()->get(self::SESSION_KEY, []) as $productId => $quantity) {
            $lines[(int) $productId] = (int) $quantity;
        }

        return $lines;
    }

    /**
     * @param  array<int, int>  $lines
     */
    private function write(array $lines): void
    {
        session()->put(self::SESSION_KEY, $lines);
        $this->hydrated = null;
    }
}
```

`count()` et `total()` s'appuient sur `items()`, donc sur les lignes **réhydratées** : un produit supprimé de la base est automatiquement exclu du compteur et du total.

- [ ] **Step 5 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=Tests\\\\Unit\\\\CartTest`
Expected: PASS — 9 tests.

- [ ] **Step 6 : Formater et commiter**

```bash
./vendor/bin/pint app/Services/Cart.php database/factories/ tests/Unit/CartTest.php
git add app/Services/Cart.php database/factories/ tests/Unit/CartTest.php
git commit -m "feat: service Cart pour le panier en session

Ne stocke que id => quantite en session, les produits sont rehydrates
depuis la base a chaque rendu. Un produit supprime disparait donc du
panier au lieu de laisser une ligne fantome, et un changement de prix
se repercute sur les paniers en cours.

Ajoute CategoryFactory et ProductFactory, absentes du projet."
```

---

### Task 2 : Routes, controller et panneau

Le panneau devient rendu par le serveur et atteignable par HTTP. Rien n'est encore visible dans l'interface — c'est la tâche suivante qui l'intègre au layout.

**Files:**
- Create: `app/Http/Controllers/CartController.php`
- Create: `resources/views/cart/_drawer.blade.php`
- Modify: `routes/web.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/CartTest.php`

**Interfaces:**
- Consumes: `App\Services\Cart` de la Task 1 (`add`, `update`, `remove`, `clear`, `items`, `count`, `total`, `isEmpty`).
- Produces:
  - Routes nommées `panier.store`, `panier.update`, `panier.destroy`, `panier.clear`.
  - La vue `cart._drawer`, qui attend trois variables fournies par un view composer : `$cartItems` (Collection), `$cartCount` (int), `$cartTotal` (float).
  - Un élément racine `#cart-drawer-content` portant `data-cart-count`, lu par le JS de la Task 4.
  - Attributs de données consommés par le JS de la Task 4 : `data-cart-close`, `data-cart-quantity` + `data-quantity`, `data-cart-remove`, `data-cart-clear`.

- [ ] **Step 1 : Écrire les tests des routes**

`tests/Feature/CartTest.php` :

```php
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

    public function test_les_routes_du_panier_sont_publiques(): void
    {
        $product = Product::factory()->create();

        $this->assertGuest();
        $this->post(route('panier.store', $product))->assertOk();
    }
}
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=Tests\\\\Feature\\\\CartTest`
Expected: FAIL — `Route [panier.store] not defined.`

- [ ] **Step 3 : Écrire le controller**

`app/Http/Controllers/CartController.php` :

```php
<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Cart;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly Cart $cart) {}

    public function store(Product $product): View
    {
        $this->cart->add($product->id);

        return view('cart._drawer');
    }

    public function update(Request $request, Product $product): View
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:0|max:99',
        ]);

        $this->cart->update($product->id, $validated['quantity']);

        return view('cart._drawer');
    }

    public function destroy(Product $product): View
    {
        $this->cart->remove($product->id);

        return view('cart._drawer');
    }

    public function clear(): View
    {
        $this->cart->clear();

        return view('cart._drawer');
    }
}
```

- [ ] **Step 4 : Déclarer les routes**

Dans `routes/web.php`, ajouter l'import en haut du fichier, à côté des autres :

```php
use App\Http\Controllers\CartController;
```

Puis, juste après les trois routes du menu en fin de fichier :

```php
Route::prefix('panier')->name('panier.')->group(function () {
    Route::post('ajouter/{product}', [CartController::class, 'store'])->name('store');
    Route::patch('{product}', [CartController::class, 'update'])->name('update');
    Route::delete('{product}', [CartController::class, 'destroy'])->name('destroy');
    Route::delete('/', [CartController::class, 'clear'])->name('clear');
});
```

Aucun middleware : ces routes sont publiques comme le reste du menu.

- [ ] **Step 5 : Enregistrer le singleton et le view composer**

`app/Providers/AppServiceProvider.php` — remplacer intégralement le contenu des deux méthodes :

```php
<?php

namespace App\Providers;

use App\Services\Cart;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Cart::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer(['layouts.menu', 'cart._drawer'], function ($view) {
            $cart = $this->app->make(Cart::class);

            $view->with([
                'cartItems' => $cart->items(),
                'cartCount' => $cart->count(),
                'cartTotal' => $cart->total(),
            ]);
        });
    }
}
```

Le singleton garantit que la réhydratation n'a lieu qu'une fois par requête, même si `items()`, `count()` et `total()` sont appelés séparément. Le composer évite d'avoir à passer ces variables depuis `MenuController` **et** `CartController`.

- [ ] **Step 6 : Écrire le panneau**

`resources/views/cart/_drawer.blade.php` :

```blade
<div id="cart-drawer-content" data-cart-count="{{ $cartCount }}" class="flex h-full flex-col">

    <div class="flex items-center justify-between border-b px-5 py-4">
        <h2 class="text-lg font-extrabold text-gray-800">Mon panier</h2>
        <button type="button" data-cart-close aria-label="Fermer le panier"
                class="text-3xl leading-none text-gray-400 hover:text-gray-700">&times;</button>
    </div>

    @if($cartItems->isEmpty())
        <div class="flex flex-1 items-center justify-center px-5 text-center text-gray-500">
            Votre panier est vide.
        </div>
    @else
        <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
            @foreach($cartItems as $item)
                <div class="flex gap-3">
                    @if($item->image)
                        <img src="{{ asset('storage/'.$item->image) }}" alt="{{ $item->name }}"
                             class="h-16 w-16 rounded-lg object-cover">
                    @else
                        <div class="flex h-16 w-16 items-center justify-center rounded-lg bg-gray-200 text-center text-xs text-gray-500">
                            Pas d’image
                        </div>
                    @endif

                    <div class="flex-1">
                        <p class="font-semibold text-gray-800">{{ $item->name }}</p>
                        <p class="text-sm text-gray-500">
                            {{ number_format($item->price, 0, ',', ' ') }} Ar
                        </p>

                        <div class="mt-2 flex items-center gap-2">
                            <button type="button"
                                    data-cart-quantity="{{ $item->id }}"
                                    data-quantity="{{ $item->quantity - 1 }}"
                                    aria-label="Diminuer la quantité"
                                    class="h-7 w-7 rounded border text-gray-600 hover:bg-gray-100">&minus;</button>

                            <span class="w-6 text-center text-sm font-semibold">{{ $item->quantity }}</span>

                            <button type="button"
                                    data-cart-quantity="{{ $item->id }}"
                                    data-quantity="{{ $item->quantity + 1 }}"
                                    aria-label="Augmenter la quantité"
                                    class="h-7 w-7 rounded border text-gray-600 hover:bg-gray-100">+</button>

                            <button type="button" data-cart-remove="{{ $item->id }}"
                                    class="ml-auto text-sm text-red-600 hover:underline">Retirer</button>
                        </div>
                    </div>

                    <p class="whitespace-nowrap font-bold text-orange-600">
                        {{ number_format($item->subtotal, 0, ',', ' ') }} Ar
                    </p>
                </div>
            @endforeach
        </div>

        <div class="border-t px-5 py-4">
            <div class="mb-4 flex items-center justify-between">
                <span class="font-semibold text-gray-700">Total</span>
                <span class="text-xl font-extrabold text-orange-600">
                    {{ number_format($cartTotal, 0, ',', ' ') }} Ar
                </span>
            </div>

            <div class="flex gap-3">
                <button type="button" data-cart-clear
                        class="flex-1 rounded-lg border border-gray-300 py-2 text-gray-700 transition hover:bg-gray-100">
                    Vider
                </button>
                <button type="button" data-cart-close
                        class="flex-1 rounded-lg bg-orange-600 py-2 text-white transition hover:bg-orange-700">
                    Continuer
                </button>
            </div>
        </div>
    @endif
</div>
```

Le bouton « − » porte `data-quantity="{{ $item->quantity - 1 }}"` : à une quantité de 1, il envoie 0, et `Cart::update` retire la ligne. Aucun cas particulier à traiter en JS.

- [ ] **Step 7 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=Tests\\\\Feature\\\\CartTest`
Expected: PASS — 10 tests.

- [ ] **Step 8 : Formater et commiter**

```bash
./vendor/bin/pint app/Http/Controllers/CartController.php app/Providers/AppServiceProvider.php routes/web.php tests/Feature/CartTest.php
git add app/Http/Controllers/CartController.php app/Providers/AppServiceProvider.php routes/web.php resources/views/cart/ tests/Feature/CartTest.php
git commit -m "feat: routes et panneau du panier

Chaque mutation renvoie la partial cart._drawer deja rendue en HTML,
jamais du JSON : le formatage des prix reste ecrit une seule fois, en
Blade. Le compteur voyage dans data-cart-count sur l'element racine.

Cart est enregistre en singleton et un view composer alimente
cartItems, cartCount et cartTotal, ce qui evite de les passer depuis
chaque controller."
```

---

### Task 3 : Intégration au layout public

Le panneau et le badge apparaissent dans l'interface, rendus par le serveur. Toujours aucun JavaScript : à la fin de cette tâche le panneau est présent dans le HTML mais reste fermé.

**Files:**
- Modify: `resources/views/layouts/menu.blade.php`
- Test: `tests/Feature/MenuCartIntegrationTest.php`

**Interfaces:**
- Consumes: la vue `cart._drawer` et les variables `$cartCount`, `$cartItems`, `$cartTotal` de la Task 2.
- Produces: les identifiants DOM `#cart-drawer`, `#cart-badge`, `#cart-badge-count`, et l'attribut `data-cart-open` — tous consommés par le JS de la Task 4. La balise `<meta name="csrf-token">`, lue par ce même JS.

- [ ] **Step 1 : Écrire le test d'intégration**

`tests/Feature/MenuCartIntegrationTest.php` :

```php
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
        $this->assertStringContainsString('>2<', $content);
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
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=MenuCartIntegrationTest`
Expected: FAIL — la page ne contient ni `csrf-token` ni `id="cart-drawer"`.

- [ ] **Step 3 : Ajouter la balise meta au `<head>`**

Dans `resources/views/layouts/menu.blade.php`, juste avant la ligne `@vite('resources/css/app.css')` :

```blade
    <meta name="csrf-token" content="{{ csrf_token() }}">
```

- [ ] **Step 4 : Ajouter le badge dans la navbar**

Toujours dans `resources/views/layouts/menu.blade.php`, remplacer le lien « Menu » existant :

```blade
        <!-- MENU -->
        <a href="{{ route('menu') }}"
           class="text-orange-600 font-semibold hover:underline">
            Menu
        </a>
```

par ce bloc, qui conserve le lien et ajoute le badge à côté :

```blade
        <!-- MENU + PANIER -->
        <div class="flex items-center gap-4">
            <a href="{{ route('menu') }}"
               class="text-orange-600 font-semibold hover:underline">
                Menu
            </a>

            <button type="button" id="cart-badge" data-cart-open
                    aria-label="Ouvrir le panier"
                    class="items-center gap-2 rounded-full bg-orange-600 px-4 py-2 font-semibold text-white transition hover:bg-orange-700 {{ $cartCount === 0 ? 'hidden' : 'flex' }}">
                <span aria-hidden="true">🛒</span>
                <span id="cart-badge-count">{{ $cartCount }}</span>
            </button>
        </div>
```

La classe bascule entre `hidden` et `flex` selon `$cartCount`, ce que le JS de la Task 4 reproduira côté client.

- [ ] **Step 5 : Ajouter le panneau en fin de `<body>`**

Toujours dans `resources/views/layouts/menu.blade.php`, juste avant `</body>` :

```blade
<!-- PANIER -->
<aside id="cart-drawer"
       role="dialog"
       aria-label="Panier"
       aria-hidden="true"
       class="fixed right-0 top-0 z-50 h-full w-full translate-x-full bg-white shadow-2xl transition-transform duration-300 sm:w-96">
    @include('cart._drawer')
</aside>
```

Pas de voile sombre : les produits restent visibles et cliquables pendant que le panneau est ouvert. Le panneau est dans le **layout**, il est donc présent sur `/menu` comme sur `/menu/category/{id}`.

- [ ] **Step 6 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=MenuCartIntegrationTest`
Expected: PASS — 5 tests.

- [ ] **Step 7 : Vérifier que rien n'a régressé**

Run: `php artisan test`
Expected: PASS — l'intégralité de la suite.

- [ ] **Step 8 : Commiter**

```bash
git add resources/views/layouts/menu.blade.php tests/Feature/MenuCartIntegrationTest.php
git commit -m "feat: panneau et badge du panier dans le layout public

Le panneau vit dans le layout et non dans menu/index, afin d'etre
present aussi bien sur /menu que sur /menu/category/{id}. Ajoute la
balise meta csrf-token, absente de ce layout et necessaire aux
requetes fetch."
```

---

### Task 4 : Bouton actif et JavaScript

Dernière tâche : le bouton devient cliquable et le panneau s'anime. Le JavaScript n'est pas couvert par des tests automatisés — la vérification est manuelle, guidée par la liste de l'étape 5.

**Files:**
- Modify: `resources/views/menu/index.blade.php:64-67`
- Modify: `resources/views/layouts/menu.blade.php`

**Interfaces:**
- Consumes: `#cart-drawer`, `#cart-badge`, `#cart-badge-count`, `data-cart-open` (Task 3) ; `#cart-drawer-content[data-cart-count]`, `data-cart-close`, `data-cart-quantity` + `data-quantity`, `data-cart-remove`, `data-cart-clear` (Task 2) ; les routes `panier.*` (Task 2).
- Produces: l'attribut `data-cart-add="{{ $product->id }}"` sur le bouton du menu.

- [ ] **Step 1 : Rendre le bouton du menu actif**

Dans `resources/views/menu/index.blade.php`, remplacer le bouton inerte des lignes 64-67 :

```blade
            <button
                class="mt-4 w-full bg-orange-600 hover:bg-orange-700 text-white py-2 rounded-lg transition">
                Ajouter au panier
            </button>
```

par :

```blade
            <button type="button"
                    data-cart-add="{{ $product->id }}"
                    class="mt-4 w-full bg-orange-600 hover:bg-orange-700 text-white py-2 rounded-lg transition">
                Ajouter au panier
            </button>
```

- [ ] **Step 2 : Ajouter le script du panier**

Dans `resources/views/layouts/menu.blade.php`, juste après le bloc `<aside id="cart-drawer">` et avant `</body>` :

```blade
<script>
(function () {
    const drawer = document.getElementById('cart-drawer');
    const badge = document.getElementById('cart-badge');
    const badgeCount = document.getElementById('cart-badge-count');
    const token = document.querySelector('meta[name="csrf-token"]').content;

    function open() {
        drawer.classList.remove('translate-x-full');
        drawer.setAttribute('aria-hidden', 'false');
    }

    function close() {
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
    }

    function isOpen() {
        return drawer.getAttribute('aria-hidden') === 'false';
    }

    // Le serveur renvoie le panneau deja rendu : on remplace, on ne reconstruit pas.
    async function send(url, method, body) {
        const response = await fetch(url, {
            method: method,
            headers: {
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/json',
                'Accept': 'text/html',
            },
            body: body ? JSON.stringify(body) : null,
        });

        if (!response.ok) {
            return;
        }

        drawer.innerHTML = await response.text();

        const count = drawer.querySelector('#cart-drawer-content').dataset.cartCount;
        badgeCount.textContent = count;
        badge.classList.toggle('hidden', count === '0');
        badge.classList.toggle('flex', count !== '0');
    }

    function flash(button) {
        const original = button.textContent;
        button.textContent = '✓ Ajouté';
        button.disabled = true;

        setTimeout(function () {
            button.textContent = original;
            button.disabled = false;
        }, 1000);
    }

    document.addEventListener('click', function (event) {
        const add = event.target.closest('[data-cart-add]');
        if (add) {
            flash(add);
            send('/panier/ajouter/' + add.dataset.cartAdd, 'POST').then(open);
            return;
        }

        if (event.target.closest('[data-cart-open]')) {
            open();
            return;
        }

        if (event.target.closest('[data-cart-close]')) {
            close();
            return;
        }

        const quantity = event.target.closest('[data-cart-quantity]');
        if (quantity) {
            send('/panier/' + quantity.dataset.cartQuantity, 'PATCH', {
                quantity: Number(quantity.dataset.quantity),
            });
            return;
        }

        const remove = event.target.closest('[data-cart-remove]');
        if (remove) {
            send('/panier/' + remove.dataset.cartRemove, 'DELETE');
            return;
        }

        if (event.target.closest('[data-cart-clear]')) {
            send('/panier', 'DELETE');
            return;
        }

        // Clic en dehors : ferme le panneau.
        if (isOpen() && !event.target.closest('#cart-drawer')) {
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && isOpen()) {
            close();
        }
    });
})();
</script>
```

La délégation d'événements sur `document` est indispensable : le contenu du panneau est remplacé à chaque requête, donc des écouteurs attachés directement aux boutons seraient perdus. Chaque branche se termine par `return`, ce qui évite qu'un clic sur un bouton déclenche aussi la fermeture par « clic en dehors ».

- [ ] **Step 3 : Vérifier que la suite passe toujours**

Run: `php artisan test`
Expected: PASS — l'intégralité de la suite.

- [ ] **Step 4 : Compiler les assets et démarrer**

```bash
npm run build
php artisan serve
```

- [ ] **Step 5 : Vérification manuelle dans le navigateur**

Sur http://127.0.0.1:8000/menu, dérouler cette liste — elle reprend le tableau des cas limites du §6 de la spec :

- [ ] Cliquer « Ajouter au panier » : le panneau glisse depuis la droite, le bouton affiche « ✓ Ajouté » pendant 1 s
- [ ] Les produits restent **visibles et cliquables** à gauche du panneau, sans voile sombre
- [ ] Taper « mofo » dans la recherche, puis ajouter un produit : la recherche reste tapée, la page ne remonte pas
- [ ] Le badge de la navbar affiche la bonne quantité totale
- [ ] Ajouter deux fois le même produit : une seule ligne, quantité à 2
- [ ] Les boutons − et + ajustent la quantité et le total suit
- [ ] Passer une quantité de 1 à 0 avec − : la ligne disparaît
- [ ] « Retirer » supprime la ligne ; « Vider » vide le panneau ; le badge se masque à 0
- [ ] Fermer par ✕, par Échap, puis par un clic en dehors du panneau
- [ ] Recharger la page : le panier est toujours là, le badge aussi
- [ ] Filtrer par catégorie : le panneau et le badge sont toujours présents
- [ ] Sur mobile (fenêtre étroite) : le panneau occupe toute la largeur
- [ ] Supprimer en admin un produit présent dans le panier, puis recharger `/menu` : la ligne a disparu et le total est recalculé
- [ ] Modifier en admin le prix d'un produit du panier, puis recharger : le nouveau prix s'affiche

- [ ] **Step 6 : Commiter**

```bash
git add resources/views/menu/index.blade.php resources/views/layouts/menu.blade.php
git commit -m "feat: bouton Ajouter au panier fonctionnel

Delegation d'evenements sur document, car le contenu du panneau est
remplace a chaque requete : des ecouteurs attaches aux boutons eux-memes
seraient perdus des la premiere mutation.

Clot le bouton inerte laisse en place depuis la premiere version du
menu."
```

---

## Vérification finale

- [ ] `php artisan test` — toute la suite passe
- [ ] `./vendor/bin/pint --test` — aucun écart de formatage
- [ ] La liste de vérification manuelle de la Task 4, Step 5, est intégralement cochée
- [ ] `git log --oneline` montre quatre commits, un par tâche

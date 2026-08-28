# Commande et paiement — Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Transformer le panier en commande : formulaire client sans inscription, mode de paiement déclaré, page de suivi par lien, et back-office de traitement — le tout derrière un `/admin` enfin protégé.

**Architecture:** Deux tables, `orders` et `order_items`, dont les lignes **figent** le nom et le prix des produits au moment de la validation — l'inverse du panier, qui les relit en base. Le cycle de vie repose sur deux axes indépendants : `status` pour l'avancement en cuisine, `paid_at` pour le paiement, parce qu'une chaîne unique ne peut pas exprimer à la fois le paiement d'avance (Mobile Money) et le paiement à la remise (espèces).

**Tech Stack:** Laravel 12, PHP 8.5, PostgreSQL, Blade, Tailwind CSS v3, JavaScript natif, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-08-28-commande-paiement-design.md`

## Global Constraints

- **Langue :** code, commentaires, libellés d'UI et messages flash **en français**.
- **Format monétaire :** `number_format($valeur, 0, ',', ' ') . ' Ar'`, uniquement en Blade.
- **Pas d'Alpine.js** sur les vues publiques : `layouts/menu.blade.php` ne charge que le CSS. JavaScript natif inline.
- **Vues admin :** `@extends('layouts.admin')` + `@section('content')`. Les flash `success`/`error` sont rendus par le layout, ne pas les réafficher.
- **Vues publiques :** `@extends('layouts.menu')`. Palette `orange-600` sur `gray-100`.
- **Controllers :** validation inline par `$request->validate()`, pas de FormRequest. Retour en `redirect()->route(...)->with('success'|'error', ...)`.
- **Aucun secret dans le code.** Les numéros de paiement viennent de `.env` via `config/snack.php`.
- **Tests :** PostgreSQL, base `snackn_gasy_test`, via `php artisan test`.
- **Formatage :** `./vendor/bin/pint <fichiers touchés>` avant chaque commit. 12 fichiers pré-existants violent déjà Pint — les ignorer.
- **Prix figés** dans `order_items`, jamais relus depuis `products`.

---

### Task 1 : Sécuriser le groupe `/admin`

Première tâche, avant toute migration. `routes/web.php:23` déclare le groupe admin sans aucun middleware. `AdminMiddleware` existe et est aliasé `'admin'` dans `bootstrap/app.php` mais n'a jamais été branché. Aucun test ne couvre ces routes aujourd'hui.

**Files:**
- Modify: `routes/web.php:23`
- Modify: `CLAUDE.md`
- Test: `tests/Feature/AdminAccessTest.php`

**Interfaces:**
- Consumes: `AdminMiddleware` (alias `'admin'`), `User::isAdmin()`, `users.role` (`admin` | `client`).
- Produces: toutes les routes `admin.*` exigent désormais `auth` puis `admin`. Les tâches suivantes ajoutent des routes dans ce groupe et en héritent.

- [ ] **Step 1 : Écrire les tests d'accès**

`tests/Feature/AdminAccessTest.php` :

```php
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public static function routesAdmin(): array
    {
        return [
            'tableau de bord' => ['admin.dashboard'],
            'catégories' => ['admin.categories.index'],
            'produits' => ['admin.products.index'],
        ];
    }

    /**
     * @dataProvider routesAdmin
     */
    public function test_un_visiteur_est_redirige_vers_la_connexion(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    /**
     * @dataProvider routesAdmin
     */
    public function test_un_client_connecte_recoit_403(string $route): void
    {
        $client = User::factory()->create(['role' => 'client']);

        $this->actingAs($client)->get(route($route))->assertForbidden();
    }

    /**
     * @dataProvider routesAdmin
     */
    public function test_un_admin_accede(string $route): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route($route))->assertOk();
    }
}
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=AdminAccessTest`
Expected: FAIL — les routes répondent 200 pour tout le monde, donc `assertRedirect` et `assertForbidden` échouent.

- [ ] **Step 3 : Brancher les middlewares**

Dans `routes/web.php`, remplacer :

```php
Route::prefix('admin')->name('admin.')->group(function () {
```

par :

```php
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.')->group(function () {
```

- [ ] **Step 4 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=AdminAccessTest`
Expected: PASS — 9 tests (3 routes × 3 rôles).

- [ ] **Step 5 : Vérifier que rien n'a régressé**

Run: `php artisan test`
Expected: PASS — toute la suite.

- [ ] **Step 6 : Mettre à jour la dette documentée**

Dans `CLAUDE.md`, remplacer le paragraphe d'avertissement :

```
⚠️ **Le groupe de routes `/admin` n'applique actuellement ni `auth` ni `admin`** — les CRUD sont ouverts à tous.
L'alias existe mais n'est jamais utilisé. À corriger avant toute mise en ligne :
`Route::prefix('admin')->middleware(['auth','admin'])->name('admin.')`.
```

par :

```
Le groupe `/admin` applique `['auth','admin']` : un visiteur est redirigé vers `/login`,
un utilisateur `client` connecté reçoit un 403. Couvert par `tests/Feature/AdminAccessTest.php`.
```

- [ ] **Step 7 : Commiter**

```bash
git add routes/web.php CLAUDE.md tests/Feature/AdminAccessTest.php
git commit -m "fix: protege le groupe de routes /admin

AdminMiddleware existait et etait aliase depuis le debut sans avoir
jamais ete branche : les CRUD categories et produits etaient ouverts a
tous. L'ecran des commandes qui arrive exposerait les coordonnees des
clients, d'ou cette correction en prealable.

Neuf tests couvrent les trois routes admin pour les trois roles."
```

---

### Task 2 : Tables, modèles et factories

**Files:**
- Create: `database/migrations/2026_08_28_100000_create_orders_table.php`
- Create: `database/migrations/2026_08_28_100001_create_order_items_table.php`
- Create: `app/Models/Order.php`
- Create: `app/Models/OrderItem.php`
- Create: `database/factories/OrderFactory.php`
- Create: `database/factories/OrderItemFactory.php`
- Test: `tests/Unit/OrderTest.php`

**Interfaces:**
- Consumes: `App\Models\Product` (existant), `ProductFactory` (existante).
- Produces:
  - `Order` avec les constantes `Order::STATUTS` (tableau ordonné), `Order::STATUTS_TERMINAUX`, les méthodes `isPaid(): bool`, `peutPasserA(string $statut): bool`, la relation `items()`, et `getRouteKeyName(): string` renvoyant `'public_token'`.
  - `OrderItem` avec `order()` et `product()`.
  - Colonnes de `orders` : `reference` (nullable, unique), `public_token`, `customer_name`, `customer_phone`, `mode`, `address`, `payment_method`, `payment_reference`, `status`, `paid_at`, `total`.
  - Colonnes de `order_items` : `order_id`, `product_id` (nullable), `product_name`, `unit_price`, `quantity`, `subtotal`.

- [ ] **Step 1 : Écrire les migrations**

`database/migrations/2026_08_28_100000_create_orders_table.php` :

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // Nullable par necessite : la reference derive de l'id, donc elle ne
            // peut etre ecrite qu'apres l'insertion, dans la meme transaction.
            $table->string('reference')->nullable()->unique();
            $table->string('public_token', 32)->unique();
            $table->string('customer_name');
            $table->string('customer_phone', 20);
            $table->string('mode');
            $table->text('address')->nullable();
            $table->string('payment_method');
            $table->string('payment_reference', 50)->nullable();
            $table->string('status')->default('recue');
            $table->timestamp('paid_at')->nullable();
            $table->decimal('total', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
```

`database/migrations/2026_08_28_100001_create_order_items_table.php` :

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // nullOnDelete et non restrict : supprimer un produit du menu ne doit
            // ni echouer ni effacer la trace des ventes passees.
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->decimal('unit_price', 10, 2);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('subtotal', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
```

- [ ] **Step 2 : Écrire les tests du modèle**

`tests/Unit/OrderTest.php` :

```php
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
```

- [ ] **Step 3 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=Tests\\\\Unit\\\\OrderTest`
Expected: FAIL — `Class "App\Models\Order" not found`.

- [ ] **Step 4 : Écrire les modèles**

`app/Models/Order.php` :

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    /**
     * L'avancement en cuisine, dans l'ordre. Le paiement est un axe distinct,
     * porte par paid_at : en especes le client paie a la remise, en Mobile
     * Money avant la preparation. Une chaine unique ne peut pas exprimer les deux.
     */
    public const STATUTS = ['recue', 'en_preparation', 'prete', 'terminee'];

    public const STATUTS_TERMINAUX = ['terminee', 'annulee'];

    protected $fillable = [
        'reference',
        'public_token',
        'customer_name',
        'customer_phone',
        'mode',
        'address',
        'payment_method',
        'payment_reference',
        'status',
        'paid_at',
        'total',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_token';
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * Une transition n'est valide que vers l'avant, et jamais depuis un etat
     * terminal. « annulee » est accessible depuis tout etat non terminal.
     */
    public function peutPasserA(string $statut): bool
    {
        if (in_array($this->status, self::STATUTS_TERMINAUX, true)) {
            return false;
        }

        if ($statut === 'annulee') {
            return true;
        }

        $actuel = array_search($this->status, self::STATUTS, true);
        $vise = array_search($statut, self::STATUTS, true);

        if ($actuel === false || $vise === false) {
            return false;
        }

        return $vise > $actuel;
    }
}
```

`app/Models/OrderItem.php` :

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'unit_price',
        'quantity',
        'subtotal',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
```

- [ ] **Step 5 : Écrire les factories**

`database/factories/OrderFactory.php` :

```php
<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'SG-'.now()->year.'-'.fake()->unique()->numberBetween(1000, 9999),
            'public_token' => Str::random(32),
            'customer_name' => fake()->name(),
            'customer_phone' => '034'.fake()->numerify('#######'),
            'mode' => 'emporter',
            'address' => null,
            'payment_method' => 'especes',
            'payment_reference' => null,
            'status' => 'recue',
            'paid_at' => null,
            'total' => fake()->numberBetween(5000, 100000),
        ];
    }
}
```

`database/factories/OrderItemFactory.php` :

```php
<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderItemFactory extends Factory
{
    public function definition(): array
    {
        $prix = fake()->numberBetween(1000, 30000);
        $quantite = fake()->numberBetween(1, 3);

        return [
            'order_id' => Order::factory(),
            'product_id' => Product::factory(),
            'product_name' => fake()->words(2, true),
            'unit_price' => $prix,
            'quantity' => $quantite,
            'subtotal' => $prix * $quantite,
        ];
    }
}
```

- [ ] **Step 6 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=Tests\\\\Unit\\\\OrderTest`
Expected: PASS — 10 tests.

- [ ] **Step 7 : Formater et commiter**

```bash
./vendor/bin/pint app/Models/Order.php app/Models/OrderItem.php database/factories/ database/migrations/ tests/Unit/OrderTest.php
git add app/Models/Order.php app/Models/OrderItem.php database/factories/OrderFactory.php database/factories/OrderItemFactory.php database/migrations/ tests/Unit/OrderTest.php
git commit -m "feat: tables et modeles des commandes

order_items fige product_name et unit_price a la validation, a l'inverse
du panier qui relit les prix en base : une commande est un engagement
date, changer un prix demain ne doit pas reecrire le montant d'hier.

product_id est en nullOnDelete et non restrict, pour que supprimer un
produit du menu n'efface pas la trace des ventes passees.

status et paid_at sont deux axes separes : en especes le client paie a
la remise, en Mobile Money avant la preparation."
```

---

### Task 3 : Configuration du paiement et formulaire de commande

Affiche le formulaire. La création est la tâche suivante.

**Files:**
- Create: `config/snack.php`
- Create: `app/Http/Controllers/CheckoutController.php`
- Create: `resources/views/checkout/create.blade.php`
- Modify: `routes/web.php`
- Modify: `.env.example`
- Test: `tests/Feature/CheckoutFormTest.php`

**Interfaces:**
- Consumes: `App\Services\Cart` — `items()`, `total()`, `isEmpty()` ; `layouts.menu`.
- Produces:
  - `config('snack.paiements')` : tableau `['mvola' => ['libelle' => 'MVola', 'numero' => '034 12 345 67'], ...]`, ne contenant **que** les modes dont le numéro est renseigné, plus toujours `especes` dont le `numero` vaut `null`.
  - Route nommée `commande.create` → `GET /commande`.
  - `CheckoutController::create()`.
  - La vue `checkout/create` avec les champs `customer_name`, `customer_phone`, `mode`, `address`, `payment_method`, `payment_reference`.

- [ ] **Step 1 : Écrire les tests du formulaire**

`tests/Feature/CheckoutFormTest.php` :

```php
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
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=CheckoutFormTest`
Expected: FAIL — `Route [commande.create] not defined.`

- [ ] **Step 3 : Écrire la configuration**

`config/snack.php` :

```php
<?php

/**
 * Les numeros de paiement viennent de l'environnement : ils changent, et le
 * depot est public. Un mode dont le numero n'est pas renseigne est absent de
 * ce tableau, donc ni propose au client ni accepte a la validation.
 */
$modes = [
    'mvola' => ['libelle' => 'MVola', 'numero' => env('MVOLA_NUMBER')],
    'orange_money' => ['libelle' => 'Orange Money', 'numero' => env('ORANGE_MONEY_NUMBER')],
    'airtel_money' => ['libelle' => 'Airtel Money', 'numero' => env('AIRTEL_MONEY_NUMBER')],
];

return [
    'paiements' => array_merge(
        array_filter($modes, fn (array $mode) => filled($mode['numero'])),
        ['especes' => ['libelle' => 'Espèces', 'numero' => null]],
    ),
];
```

Dans `.env.example`, ajouter après le bloc `USER_PASSWORD` :

```
# Numeros de reception des paiements Mobile Money.
# Un mode laisse vide n'est pas propose au client.
MVOLA_NUMBER=
ORANGE_MONEY_NUMBER=
AIRTEL_MONEY_NUMBER=
```

- [ ] **Step 4 : Écrire le controller**

`app/Http/Controllers/CheckoutController.php` :

```php
<?php

namespace App\Http\Controllers;

use App\Services\Cart;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(private readonly Cart $cart) {}

    public function create(): View|RedirectResponse
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('menu')
                ->with('error', 'Votre panier est vide.');
        }

        return view('checkout.create', [
            'items' => $this->cart->items(),
            'total' => $this->cart->total(),
            'paiements' => config('snack.paiements'),
        ]);
    }
}
```

- [ ] **Step 5 : Déclarer la route**

Dans `routes/web.php`, ajouter l'import :

```php
use App\Http\Controllers\CheckoutController;
```

puis, après le groupe `panier` :

```php
Route::get('commande', [CheckoutController::class, 'create'])->name('commande.create');
```

- [ ] **Step 6 : Écrire la vue**

`resources/views/checkout/create.blade.php` :

```blade
@extends('layouts.menu')

@section('content')

<h2 class="mb-6 text-2xl font-extrabold text-gray-800">Finaliser ma commande</h2>

@if($errors->any())
    <div class="mb-6 rounded-lg bg-red-100 px-4 py-3 text-red-800">
        <ul class="list-inside list-disc">
            @foreach($errors->all() as $erreur)
                <li>{{ $erreur }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="grid gap-8 md:grid-cols-3">

    <form method="POST" action="{{ route('commande.store') }}" class="space-y-5 md:col-span-2">
        @csrf

        <div>
            <label for="customer_name" class="mb-1 block font-semibold text-gray-700">Nom</label>
            <input type="text" id="customer_name" name="customer_name" required maxlength="255"
                   value="{{ old('customer_name') }}"
                   class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <div>
            <label for="customer_phone" class="mb-1 block font-semibold text-gray-700">Téléphone</label>
            <input type="tel" id="customer_phone" name="customer_phone" required maxlength="20"
                   value="{{ old('customer_phone') }}"
                   class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <fieldset>
            <legend class="mb-2 font-semibold text-gray-700">Comment récupérer la commande ?</legend>
            <label class="mr-6 inline-flex items-center gap-2">
                <input type="radio" name="mode" value="emporter" data-mode
                       @checked(old('mode', 'emporter') === 'emporter')>
                <span>Retrait sur place</span>
            </label>
            <label class="inline-flex items-center gap-2">
                <input type="radio" name="mode" value="livraison" data-mode
                       @checked(old('mode') === 'livraison')>
                <span>Livraison</span>
            </label>
        </fieldset>

        <div id="bloc-adresse" class="{{ old('mode') === 'livraison' ? '' : 'hidden' }}">
            <label for="address" class="mb-1 block font-semibold text-gray-700">Adresse de livraison</label>
            <textarea id="address" name="address" rows="3" maxlength="500"
                      class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">{{ old('address') }}</textarea>
        </div>

        <fieldset>
            <legend class="mb-2 font-semibold text-gray-700">Mode de paiement</legend>
            @foreach($paiements as $cle => $paiement)
                <label class="mb-2 flex items-center gap-2">
                    <input type="radio" name="payment_method" value="{{ $cle }}"
                           data-paiement data-numero="{{ $paiement['numero'] }}"
                           @checked(old('payment_method') === $cle)>
                    <span>{{ $paiement['libelle'] }}</span>
                    @if($paiement['numero'])
                        <span class="text-sm text-gray-500">— {{ $paiement['numero'] }}</span>
                    @endif
                </label>
            @endforeach
        </fieldset>

        <div id="bloc-reference" class="hidden rounded-lg bg-orange-50 px-4 py-3">
            <p class="mb-2 text-sm text-gray-700">
                Envoyez <strong>{{ number_format($total, 0, ',', ' ') }} Ar</strong> au
                <strong id="numero-paiement"></strong>, puis saisissez la référence reçue par SMS.
            </p>
            <label for="payment_reference" class="mb-1 block font-semibold text-gray-700">Référence de la transaction</label>
            <input type="text" id="payment_reference" name="payment_reference" maxlength="50"
                   value="{{ old('payment_reference') }}"
                   class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-orange-500">
        </div>

        <button type="submit"
                class="w-full rounded-lg bg-orange-600 py-3 font-semibold text-white transition hover:bg-orange-700">
            Valider ma commande
        </button>
    </form>

    <aside class="h-fit rounded-xl bg-white p-5 shadow">
        <h3 class="mb-4 font-bold text-gray-800">Récapitulatif</h3>

        @foreach($items as $item)
            <div class="mb-3 flex justify-between text-sm">
                <span class="text-gray-700">{{ $item->quantity }} × {{ $item->name }}</span>
                <span class="whitespace-nowrap font-semibold">{{ number_format($item->subtotal, 0, ',', ' ') }} Ar</span>
            </div>
        @endforeach

        <div class="mt-4 flex justify-between border-t pt-4">
            <span class="font-semibold text-gray-700">Total</span>
            <span class="text-xl font-extrabold text-orange-600">{{ number_format($total, 0, ',', ' ') }} Ar</span>
        </div>
    </aside>
</div>

<script>
(function () {
    const blocAdresse = document.getElementById('bloc-adresse');
    const blocReference = document.getElementById('bloc-reference');
    const numero = document.getElementById('numero-paiement');

    document.addEventListener('change', function (event) {
        if (event.target.matches('[data-mode]')) {
            blocAdresse.classList.toggle('hidden', event.target.value !== 'livraison');
            return;
        }

        if (event.target.matches('[data-paiement]')) {
            const valeur = event.target.dataset.numero;
            blocReference.classList.toggle('hidden', !valeur);
            numero.textContent = valeur || '';
        }
    });
})();
</script>

@endsection
```

- [ ] **Step 7 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=CheckoutFormTest`
Expected: PASS — 3 tests.

- [ ] **Step 8 : Formater et commiter**

```bash
./vendor/bin/pint app/Http/Controllers/CheckoutController.php config/snack.php routes/web.php tests/Feature/CheckoutFormTest.php
git add config/snack.php app/Http/Controllers/CheckoutController.php resources/views/checkout/ routes/web.php .env.example tests/Feature/CheckoutFormTest.php
git commit -m "feat: formulaire de commande

Les numeros de paiement viennent de l'environnement : ils changent et le
depot est public. Un mode dont le numero est vide est absent de
config('snack.paiements'), donc ni propose ni accepte.

Le bloc adresse et le bloc reference s'affichent en JavaScript natif,
sans Alpine, comme le reste des vues publiques."
```

---

### Task 4 : Création de la commande et page de suivi

**Files:**
- Modify: `app/Http/Controllers/CheckoutController.php`
- Create: `resources/views/checkout/show.blade.php`
- Modify: `routes/web.php`
- Modify: `resources/views/cart/_drawer.blade.php`
- Test: `tests/Feature/CheckoutStoreTest.php`

**Interfaces:**
- Consumes: `Order`, `OrderItem`, `Order::getRouteKeyName()` (Task 2) ; `config('snack.paiements')` (Task 3) ; `Cart::items()`, `total()`, `isEmpty()`, `clear()`.
- Produces: routes nommées `commande.store` (`POST /commande`) et `commande.show` (`GET /commande/{order}`, lié par `public_token`).

- [ ] **Step 1 : Écrire les tests de création**

`tests/Feature/CheckoutStoreTest.php` :

```php
<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Services\Cart;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_l_adresse_est_enregistree_en_livraison(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees([
            'mode' => 'livraison',
            'address' => 'Lot II M 12 Antananarivo',
        ]));

        $this->assertSame('Lot II M 12 Antananarivo', Order::firstOrFail()->address);
    }

    public function test_la_reference_est_requise_en_mobile_money(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees(['payment_method' => 'mvola']))
            ->assertSessionHasErrors('payment_reference');
    }

    public function test_la_reference_est_facultative_en_especes(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees())
            ->assertSessionHasNoErrors();
    }

    public function test_une_reference_saisie_en_especes_est_ignoree(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees([
            'payment_reference' => '3947261',
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Order::firstOrFail()->payment_reference);
    }

    public function test_un_mode_de_paiement_non_configure_est_refuse(): void
    {
        $this->remplirPanier();

        $this->post(route('commande.store'), $this->donnees([
            'payment_method' => 'orange_money',
            'payment_reference' => '123456',
        ]))->assertSessionHasErrors('payment_method');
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
}
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=CheckoutStoreTest`
Expected: FAIL — `Route [commande.store] not defined.`

- [ ] **Step 3 : Compléter le controller**

Dans `app/Http/Controllers/CheckoutController.php`, ajouter les imports :

```php
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
```

puis ces deux méthodes après `create()` :

```php
    public function store(Request $request): RedirectResponse
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('menu')
                ->with('error', 'Votre panier est vide.');
        }

        $valide = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:20',
            'mode' => 'required|in:livraison,emporter',
            'address' => 'required_if:mode,livraison|nullable|string|max:500',
            // Restreint aux modes reellement configures : masquer un bouton ne
            // suffit pas, un POST direct citerait sinon un numero vide.
            'payment_method' => ['required', Rule::in(array_keys(config('snack.paiements')))],
            'payment_reference' => 'required_unless:payment_method,especes|nullable|string|max:50',
        ]);

        $items = $this->cart->items();
        $total = $this->cart->total();

        $order = DB::transaction(function () use ($valide, $items, $total) {
            $order = Order::create([
                ...$valide,
                'address' => $valide['mode'] === 'livraison' ? $valide['address'] : null,
                'payment_reference' => $valide['payment_method'] === 'especes' ? null : $valide['payment_reference'],
                'public_token' => Str::random(32),
                'status' => 'recue',
                'total' => $total,
            ]);

            foreach ($items as $item) {
                $order->items()->create([
                    'product_id' => $item->id,
                    'product_name' => $item->name,
                    'unit_price' => $item->price,
                    'quantity' => $item->quantity,
                    'subtotal' => $item->subtotal,
                ]);
            }

            // Derivee de l'id, donc calculable seulement apres l'insertion.
            // Deux commandes simultanees ne peuvent pas collisionner.
            $order->update([
                'reference' => 'SG-'.now()->year.'-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT),
            ]);

            return $order;
        });

        $this->cart->clear();

        return redirect()->route('commande.show', $order);
    }

    public function show(Order $order): View
    {
        return view('checkout.show', [
            'order' => $order->load('items'),
        ]);
    }
```

- [ ] **Step 4 : Déclarer les routes**

Dans `routes/web.php`, sous la route `commande.create` :

```php
Route::post('commande', [CheckoutController::class, 'store'])->name('commande.store');
Route::get('commande/{order}', [CheckoutController::class, 'show'])->name('commande.show');
```

La liaison implicite `{order}` utilise `public_token`, car `Order::getRouteKeyName()` le renvoie.

- [ ] **Step 5 : Écrire la vue de suivi**

`resources/views/checkout/show.blade.php` :

```blade
@extends('layouts.menu')

@section('content')

<div class="mx-auto max-w-2xl">

    <div class="mb-6 rounded-xl bg-green-100 px-5 py-4 text-green-800">
        <p class="font-bold">Commande enregistrée</p>
        <p class="text-sm">Conservez ce lien pour suivre votre commande.</p>
    </div>

    <div class="rounded-xl bg-white p-6 shadow">

        <div class="mb-5 flex items-start justify-between">
            <div>
                <p class="text-sm text-gray-500">Référence</p>
                <p class="text-xl font-extrabold text-gray-800">{{ $order->reference }}</p>
            </div>
            <div class="text-right">
                <span class="inline-block rounded-full bg-orange-100 px-3 py-1 text-sm font-semibold text-orange-800">
                    @switch($order->status)
                        @case('recue') Reçue @break
                        @case('en_preparation') En préparation @break
                        @case('prete') Prête @break
                        @case('terminee') Terminée @break
                        @case('annulee') Annulée @break
                    @endswitch
                </span>
                @unless($order->isPaid())
                    <p class="mt-1 text-sm font-semibold text-red-600">Non payée</p>
                @endunless
            </div>
        </div>

        <div class="mb-5 border-t pt-4 text-sm text-gray-700">
            <p><span class="text-gray-500">Nom :</span> {{ $order->customer_name }}</p>
            <p><span class="text-gray-500">Téléphone :</span> {{ $order->customer_phone }}</p>
            <p>
                <span class="text-gray-500">Mode :</span>
                {{ $order->mode === 'livraison' ? 'Livraison' : 'Retrait sur place' }}
            </p>
            @if($order->address)
                <p><span class="text-gray-500">Adresse :</span> {{ $order->address }}</p>
            @endif
            <p>
                <span class="text-gray-500">Paiement :</span>
                {{ config('snack.paiements.'.$order->payment_method.'.libelle', $order->payment_method) }}
                @if($order->payment_reference)
                    — référence {{ $order->payment_reference }}
                @endif
            </p>
        </div>

        <div class="border-t pt-4">
            @foreach($order->items as $ligne)
                <div class="mb-2 flex justify-between text-sm">
                    <span class="text-gray-700">{{ $ligne->quantity }} × {{ $ligne->product_name }}</span>
                    <span class="whitespace-nowrap font-semibold">{{ number_format($ligne->subtotal, 0, ',', ' ') }} Ar</span>
                </div>
            @endforeach

            <div class="mt-4 flex justify-between border-t pt-4">
                <span class="font-semibold text-gray-700">Total</span>
                <span class="text-xl font-extrabold text-orange-600">{{ number_format($order->total, 0, ',', ' ') }} Ar</span>
            </div>
        </div>
    </div>

    <a href="{{ route('menu') }}" class="mt-6 inline-block text-orange-600 hover:underline">
        Retour au menu
    </a>
</div>

@endsection
```

- [ ] **Step 6 : Corriger le bouton du panneau**

Dans `resources/views/cart/_drawer.blade.php`, remplacer le bloc des deux boutons :

```blade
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
```

par :

```blade
            <a href="{{ route('commande.create') }}"
               class="mb-3 block rounded-lg bg-orange-600 py-3 text-center font-semibold text-white transition hover:bg-orange-700">
                Commander
            </a>

            <div class="flex gap-3">
                <button type="button" data-cart-clear
                        class="flex-1 rounded-lg border border-gray-300 py-2 text-sm text-gray-700 transition hover:bg-gray-100">
                    Vider
                </button>
                <button type="button" data-cart-close
                        class="flex-1 rounded-lg border border-gray-300 py-2 text-sm text-gray-700 transition hover:bg-gray-100">
                    Continuer mes achats
                </button>
            </div>
```

« Continuer » seul, en orange et à côté de « Vider », se lisait comme « valider ma commande » alors qu'il fermait le panneau. L'action de validation prend la place et l'étiquette dit maintenant ce que fait le bouton.

- [ ] **Step 7 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=CheckoutStoreTest`
Expected: PASS — 13 tests.

- [ ] **Step 8 : Vérifier que rien n'a régressé**

Run: `php artisan test`
Expected: PASS — toute la suite, y compris les tests du panier qui touchent la partial modifiée.

- [ ] **Step 9 : Formater et commiter**

```bash
./vendor/bin/pint app/Http/Controllers/CheckoutController.php routes/web.php tests/Feature/CheckoutStoreTest.php
git add app/Http/Controllers/CheckoutController.php resources/views/checkout/ resources/views/cart/_drawer.blade.php routes/web.php tests/Feature/CheckoutStoreTest.php
git commit -m "feat: creation de commande et page de suivi

La reference derive de l'id, donc elle est ecrite apres l'insertion dans
la meme transaction que les lignes : deux commandes simultanees ne
peuvent pas collisionner, la ou un compteur lu puis incremente exigerait
un verrou.

Le suivi est accessible par un jeton aleatoire et non par la reference :
une URL numerotee serait enumerable et exposerait les coordonnees de
tous les clients.

Le bouton « Continuer » devient « Commander », et « Continuer mes
achats » reprend le role de fermeture. L'ancienne etiquette se lisait
comme une validation alors qu'elle fermait le panneau."
```

---

### Task 5 : Back-office des commandes

**Files:**
- Create: `app/Http/Controllers/Admin/OrderController.php`
- Create: `resources/views/admin/orders/index.blade.php`
- Create: `resources/views/admin/orders/show.blade.php`
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/DashboardController.php`
- Test: `tests/Feature/Admin/OrderManagementTest.php`

**Interfaces:**
- Consumes: `Order` — `items()`, `isPaid()`, `peutPasserA()`, `Order::STATUTS`, `Order::STATUTS_TERMINAUX` (Task 2) ; le groupe `/admin` protégé par `['auth','admin']` (Task 1) ; `layouts.admin`.
- Produces: routes `admin.orders.index`, `admin.orders.show`, `admin.orders.paiement`, `admin.orders.statut`.

- [ ] **Step 1 : Écrire les tests du back-office**

`tests/Feature/Admin/OrderManagementTest.php` :

```php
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
}
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=OrderManagementTest`
Expected: FAIL — `Route [admin.orders.index] not defined.`

- [ ] **Step 3 : Écrire le controller**

`app/Http/Controllers/Admin/OrderController.php` :

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(): View
    {
        return view('admin.orders.index', [
            'orders' => Order::withCount('items')->latest()->get(),
        ]);
    }

    public function show(Order $order): View
    {
        return view('admin.orders.show', [
            'order' => $order->load('items'),
        ]);
    }

    public function paiement(Order $order): RedirectResponse
    {
        // Confirmer un paiement deja confirme est sans effet plutot qu'une
        // erreur : l'admin peut cliquer deux fois sans consequence.
        if (! $order->isPaid()) {
            $order->update(['paid_at' => now()]);
        }

        return redirect()->route('admin.orders.show', $order->id)
            ->with('success', 'Paiement confirmé');
    }

    public function statut(Request $request, Order $order): RedirectResponse
    {
        $valide = $request->validate([
            'status' => ['required', Rule::in([...Order::STATUTS, 'annulee'])],
        ]);

        if (! $order->peutPasserA($valide['status'])) {
            return redirect()->route('admin.orders.show', $order->id)
                ->with('error', 'Transition de statut impossible');
        }

        $order->update(['status' => $valide['status']]);

        return redirect()->route('admin.orders.show', $order->id)
            ->with('success', 'Statut mis à jour');
    }
}
```

- [ ] **Step 4 : Déclarer les routes**

Dans `routes/web.php`, ajouter l'import :

```php
use App\Http\Controllers\Admin\OrderController;
```

puis, **à l'intérieur** du groupe `admin` déjà protégé par `['auth','admin']`, après la ligne des produits :

```php
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order:id}', [OrderController::class, 'show'])->name('orders.show');
    Route::patch('orders/{order:id}/paiement', [OrderController::class, 'paiement'])->name('orders.paiement');
    Route::patch('orders/{order:id}/statut', [OrderController::class, 'statut'])->name('orders.statut');
```

`{order:id}` est **obligatoire** : `Order::getRouteKeyName()` renvoie `public_token`, donc sans cette clé explicite ces routes chercheraient un jeton de 32 caractères et renverraient 404 sur un identifiant numérique.

- [ ] **Step 5 : Écrire la vue de liste**

`resources/views/admin/orders/index.blade.php` :

```blade
@extends('layouts.admin')

@section('content')

<div class="mb-6 flex items-center justify-between">
    <h2 class="text-2xl font-bold">Commandes</h2>
</div>

<table class="w-full rounded bg-white shadow">
    <thead class="bg-gray-200">
        <tr>
            <th class="px-4 py-2 text-left">Référence</th>
            <th class="px-4 py-2 text-left">Client</th>
            <th class="px-4 py-2 text-center">Articles</th>
            <th class="px-4 py-2 text-right">Total</th>
            <th class="px-4 py-2 text-center">Statut</th>
            <th class="px-4 py-2 text-center">Paiement</th>
            <th class="px-4 py-2 text-center">Actions</th>
        </tr>
    </thead>
    <tbody>
        @forelse($orders as $order)
            <tr class="border-t">
                <td class="px-4 py-2 font-semibold">{{ $order->reference }}</td>
                <td class="px-4 py-2">{{ $order->customer_name }}</td>
                <td class="px-4 py-2 text-center">{{ $order->items_count }}</td>
                <td class="px-4 py-2 text-right">{{ number_format($order->total, 0, ',', ' ') }} Ar</td>
                <td class="px-4 py-2 text-center">
                    @switch($order->status)
                        @case('recue') Reçue @break
                        @case('en_preparation') En préparation @break
                        @case('prete') Prête @break
                        @case('terminee') Terminée @break
                        @case('annulee') Annulée @break
                    @endswitch
                </td>
                <td class="px-4 py-2 text-center">
                    @if($order->isPaid())
                        <span class="text-green-700">Payée</span>
                    @else
                        <span class="font-semibold text-red-600">Non payée</span>
                    @endif
                </td>
                <td class="px-4 py-2 text-center">
                    <a href="{{ route('admin.orders.show', $order->id) }}"
                       class="text-blue-600 hover:underline">Voir</a>
                </td>
            </tr>
        @empty
            <tr class="border-t">
                <td colspan="7" class="px-4 py-6 text-center text-gray-500">Aucune commande.</td>
            </tr>
        @endforelse
    </tbody>
</table>

@endsection
```

- [ ] **Step 6 : Écrire la vue de détail**

`resources/views/admin/orders/show.blade.php` :

```blade
@extends('layouts.admin')

@section('content')

<div class="mb-6 flex items-center justify-between">
    <h2 class="text-2xl font-bold">Commande {{ $order->reference }}</h2>
    <a href="{{ route('admin.orders.index') }}" class="text-blue-600 hover:underline">Retour à la liste</a>
</div>

<div class="grid gap-6 md:grid-cols-2">

    <div class="rounded bg-white p-5 shadow">
        <h3 class="mb-3 font-bold">Client</h3>
        <p>{{ $order->customer_name }}</p>
        <p>{{ $order->customer_phone }}</p>
        <p class="mt-2 text-sm text-gray-600">
            {{ $order->mode === 'livraison' ? 'Livraison' : 'Retrait sur place' }}
        </p>
        @if($order->address)
            <p class="text-sm text-gray-600">{{ $order->address }}</p>
        @endif
    </div>

    <div class="rounded bg-white p-5 shadow">
        <h3 class="mb-3 font-bold">Paiement</h3>
        <p>{{ config('snack.paiements.'.$order->payment_method.'.libelle', $order->payment_method) }}</p>

        @if($order->payment_reference)
            <p class="mt-1 text-sm">Référence à vérifier : <strong>{{ $order->payment_reference }}</strong></p>
        @endif

        @if($order->isPaid())
            <p class="mt-3 text-green-700">Payée le {{ $order->paid_at->format('d/m/Y à H:i') }}</p>
        @else
            <form method="POST" action="{{ route('admin.orders.paiement', $order->id) }}" class="mt-3">
                @csrf
                @method('PATCH')
                <button class="rounded bg-green-600 px-4 py-2 text-white hover:bg-green-700">
                    Confirmer le paiement
                </button>
            </form>
        @endif
    </div>
</div>

<div class="mt-6 rounded bg-white p-5 shadow">
    <h3 class="mb-3 font-bold">Lignes</h3>
    @foreach($order->items as $ligne)
        <div class="flex justify-between border-b py-2">
            <span>{{ $ligne->quantity }} × {{ $ligne->product_name }}</span>
            <span class="font-semibold">{{ number_format($ligne->subtotal, 0, ',', ' ') }} Ar</span>
        </div>
    @endforeach
    <div class="mt-3 flex justify-between text-lg font-bold">
        <span>Total</span>
        <span>{{ number_format($order->total, 0, ',', ' ') }} Ar</span>
    </div>
</div>

<div class="mt-6 rounded bg-white p-5 shadow">
    <h3 class="mb-3 font-bold">Statut</h3>

    @if(in_array($order->status, App\Models\Order::STATUTS_TERMINAUX, true))
        <p class="text-gray-600">Cette commande est close, son statut n'évolue plus.</p>
    @else
        <div class="flex flex-wrap gap-2">
            @foreach([...App\Models\Order::STATUTS, 'annulee'] as $statut)
                @if($order->peutPasserA($statut))
                    <form method="POST" action="{{ route('admin.orders.statut', $order->id) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $statut }}">
                        <button class="rounded bg-blue-600 px-4 py-2 text-white hover:bg-blue-700">
                            @switch($statut)
                                @case('en_preparation') Passer en préparation @break
                                @case('prete') Marquer prête @break
                                @case('terminee') Marquer terminée @break
                                @case('annulee') Annuler @break
                            @endswitch
                        </button>
                    </form>
                @endif
            @endforeach
        </div>
    @endif
</div>

@endsection
```

- [ ] **Step 7 : Rendre `todayOrders` réel**

Dans `app/Http/Controllers/DashboardController.php`, remplacer :

```php
            'todayOrders'     => 0,
```

par :

```php
            'todayOrders'     => Order::whereDate('created_at', today())->count(),
```

L'import `use App\Models\Order;` existe déjà en ligne 7 — il pointait jusqu'ici vers un modèle inexistant et devient enfin valide.

- [ ] **Step 8 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=OrderManagementTest`
Expected: PASS — 11 tests.

- [ ] **Step 9 : Vérifier que rien n'a régressé**

Run: `php artisan test`
Expected: PASS — toute la suite.

- [ ] **Step 10 : Formater et commiter**

```bash
./vendor/bin/pint app/Http/Controllers/Admin/OrderController.php app/Http/Controllers/DashboardController.php routes/web.php tests/Feature/Admin/OrderManagementTest.php
git add app/Http/Controllers/Admin/OrderController.php app/Http/Controllers/DashboardController.php resources/views/admin/orders/ routes/web.php tests/Feature/Admin/OrderManagementTest.php
git commit -m "feat: back-office des commandes

Les routes admin declarent {order:id} explicitement : getRouteKeyName()
renvoie public_token pour les URL publiques, donc sans cette cle la
liaison chercherait un jeton et renverrait 404 sur un identifiant.

Les transitions sont validees cote serveur, pas seulement masquees dans
la vue. todayOrders, cable en dur a 0 depuis la premiere version, compte
enfin les vraies commandes."
```

---

## Vérification finale

- [ ] `php artisan test` — toute la suite passe
- [ ] `./vendor/bin/pint --test` sur les fichiers de la branche uniquement — aucun écart
- [ ] `git log --oneline` montre cinq commits, un par tâche
- [ ] Vérification manuelle : ajouter au panier, cliquer « Commander », remplir le formulaire en livraison puis en retrait, choisir MVola puis espèces, valider, garder le lien de suivi, se connecter en admin, confirmer le paiement, faire avancer le statut jusqu'à « Terminée »

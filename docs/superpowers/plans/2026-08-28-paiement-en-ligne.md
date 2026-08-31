# Paiement en ligne MVola et Orange Money — Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Le site déclenche le paiement au lieu de demander au client d'envoyer l'argent lui-même : écran d'attente, confirmation automatique de la commande, et un pilote de démonstration à trois issues tant que les contrats marchands ne sont pas signés.

**Architecture:** Une interface `PasserellePaiement` derrière laquelle vivent les pilotes. Elle renvoie une `Instruction` à deux formes — attendre sur place ou rediriger — parce que MVola notifie le serveur en arrière-plan tandis qu'Orange Money redirige le client vers une page hébergée. Chaque tentative est une ligne de `payments` ; `orders.paid_at` reste l'unique source de vérité du paiement.

**Tech Stack:** Laravel 12, PHP 8.5, PostgreSQL, Blade, Tailwind CSS v3, JavaScript natif, PHPUnit 11.

**Spec:** `docs/superpowers/specs/2026-08-28-paiement-en-ligne-design.md`

## Global Constraints

- **Langue :** code, commentaires, libellés d'UI, messages flash et messages de validation **en français**.
- **Format monétaire :** `number_format($valeur, 0, ',', ' ') . ' Ar'`, uniquement en Blade.
- **Aucune réponse JSON.** Le projet n'en produit nulle part : les échanges avec le JavaScript sont des fragments HTML rendus par Blade, portant leur état dans un attribut `data-*`.
- **Pas d'Alpine.js** sur les vues publiques. JavaScript natif inline.
- **Tailwind v3** uniquement, palette `orange-600` sur `gray-100`.
- **Ne jamais imiter** l'interface d'Orange ou de Telma. Les écrans portent la charte du snack.
- **Bandeau « DÉMONSTRATION — aucun argent n'est débité »** visible tant que le pilote est `demo`.
- **`orders.paid_at` reste la source de vérité** du paiement. Aucun nouveau champ ne la double.
- Controllers : validation inline, pas de FormRequest. Redirections `redirect()->route(...)->with(...)`.
- Vues admin : `@extends('layouts.admin')`, qui rend déjà les flash — ne pas les réafficher.
- **Aucun pilote réel** (`MVolaDriver`, `OrangeMoneyDriver`) n'est écrit dans ce lot. Voir §4 de la spec.
- Tests : PostgreSQL `snackn_gasy_test`, via `php artisan test`.
- `./vendor/bin/pint` sur les fichiers touchés. Quatre fichiers pré-existants violent Pint — les ignorer.

---

### Task 1 : Table, modèle et configuration des tentatives

**Files:**
- Create: `database/migrations/2026_08_28_200000_create_payments_table.php`
- Create: `app/Models/Payment.php`
- Create: `database/factories/PaymentFactory.php`
- Modify: `config/snack.php`
- Modify: `.env.example`
- Test: `tests/Unit/PaymentTest.php`

**Interfaces:**
- Consumes: `App\Models\Order` (existant, `$fillable` couvre `paid_at`).
- Produces:
  - `Payment` avec les constantes `Payment::STATUTS = ['en_attente','reussi','echoue','expire']`,
    les méthodes `estEnAttente(): bool`, `estExpire(): bool`, `estTerminal(): bool`,
    la relation `order(): BelongsTo`, et `getRouteKeyName(): string` renvoyant `'token'`.
  - `config('snack.paiement_driver')` (chaîne, défaut `'demo'`).
  - `config('snack.modes_en_ligne')` (`['mvola', 'orange_money']`).

- [ ] **Step 1 : Écrire la migration**

`database/migrations/2026_08_28_200000_create_payments_table.php` :

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // Cle de route : une URL numerotee serait enumerable.
            $table->string('token', 32)->unique();
            // Le mode choisi par le client (mvola), distinct du pilote qui
            // traite la tentative (demo) : l'ecran doit afficher « MVola ».
            $table->string('payment_method');
            $table->string('driver');
            $table->string('external_id')->nullable();
            $table->string('status')->default('en_attente');
            $table->decimal('amount', 10, 2);
            $table->timestamp('expires_at');
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
```

- [ ] **Step 2 : Écrire les tests du modèle**

`tests/Unit/PaymentTest.php` :

```php
<?php

namespace Tests\Unit;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_tentative_neuve_est_en_attente(): void
    {
        $paiement = Payment::factory()->create();

        $this->assertSame('en_attente', $paiement->status);
        $this->assertTrue($paiement->estEnAttente());
        $this->assertFalse($paiement->estTerminal());
    }

    public function test_une_tentative_dont_la_date_est_passee_est_expiree(): void
    {
        $paiement = Payment::factory()->create(['expires_at' => now()->subMinute()]);

        $this->assertTrue($paiement->estExpire());
    }

    public function test_une_tentative_encore_valide_n_est_pas_expiree(): void
    {
        $paiement = Payment::factory()->create(['expires_at' => now()->addMinutes(5)]);

        $this->assertFalse($paiement->estExpire());
    }

    public function test_les_statuts_terminaux_sont_reconnus(): void
    {
        foreach (['reussi', 'echoue', 'expire'] as $statut) {
            $paiement = Payment::factory()->create(['status' => $statut]);

            $this->assertTrue($paiement->estTerminal(), "{$statut} devrait être terminal");
            $this->assertFalse($paiement->estEnAttente());
        }
    }

    public function test_la_cle_de_route_est_le_jeton(): void
    {
        $this->assertSame('token', (new Payment)->getRouteKeyName());
    }

    public function test_la_tentative_appartient_a_une_commande(): void
    {
        $paiement = Payment::factory()->create();

        $this->assertNotNull($paiement->order);
        $this->assertSame($paiement->order_id, $paiement->order->id);
    }

    public function test_les_modes_en_ligne_sont_une_propriete_du_code(): void
    {
        // modes_en_ligne ne vient pas de l'environnement : il est donc sur a
        // asserter. Le pilote, lui, depend du .env du poste et n'est pas
        // asserte ici ; phpunit.xml le fixe a « demo » pour toute la suite.
        $this->assertSame(['mvola', 'orange_money'], config('snack.modes_en_ligne'));
    }
}
```

- [ ] **Step 3 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=Tests\\\\Unit\\\\PaymentTest`
Expected: FAIL — `Class "App\Models\Payment" not found`.

- [ ] **Step 4 : Écrire le modèle**

`app/Models/Payment.php` :

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory;

    public const STATUTS = ['en_attente', 'reussi', 'echoue', 'expire'];

    public const STATUTS_TERMINAUX = ['reussi', 'echoue', 'expire'];

    protected $fillable = [
        'order_id',
        'token',
        'payment_method',
        'driver',
        'external_id',
        'status',
        'amount',
        'expires_at',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'payload' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function estEnAttente(): bool
    {
        return $this->status === 'en_attente';
    }

    public function estTerminal(): bool
    {
        return in_array($this->status, self::STATUTS_TERMINAUX, true);
    }

    /**
     * Expiree par le temps ecoule, independamment du statut enregistre :
     * l'operateur peut ne jamais avoir rappele.
     */
    public function estExpire(): bool
    {
        return $this->expires_at->isPast();
    }
}
```

- [ ] **Step 5 : Écrire la factory**

`database/factories/PaymentFactory.php` :

```php
<?php

namespace Database\Factories;

use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'token' => Str::random(32),
            'payment_method' => 'mvola',
            'driver' => 'demo',
            'external_id' => null,
            'status' => 'en_attente',
            'amount' => fake()->numberBetween(5000, 100000),
            'expires_at' => now()->addMinutes(10),
            'payload' => null,
        ];
    }
}
```

- [ ] **Step 6 : Compléter la configuration**

Dans `config/snack.php`, remplacer le tableau `return` par :

```php
return [
    'paiements' => array_merge(
        array_filter($modes, fn (array $mode) => filled($mode['numero'])),
        ['especes' => ['libelle' => 'Espèces', 'numero' => null]],
    ),

    // Pilote de passerelle. « demo » simule le parcours sans contrat marchand.
    'paiement_driver' => env('PAIEMENT_DRIVER', 'demo'),

    // Modes qui passent par le paiement en ligne. Ce n'est pas une variable
    // d'environnement : c'est une propriete du code, pas du deploiement.
    'modes_en_ligne' => ['mvola', 'orange_money'],
];
```

Dans `.env.example`, sous le bloc des numéros de paiement :

```
# Pilote de paiement. « demo » simule le parcours sans contrat marchand.
# L'application refuse de demarrer si « demo » est actif en production.
PAIEMENT_DRIVER=demo
```

Dans `phpunit.xml`, ajouter cette ligne parmi les autres `<env>` :

```xml
        <env name="PAIEMENT_DRIVER" value="demo"/>
```

Sans elle, la suite dépendrait du `.env` du poste : un développeur qui bascule sur un pilote réel
verrait des tests échouer sans rapport avec son changement. Le projet a déjà été mordu par cette
dépendance sur les numéros de paiement.

- [ ] **Step 7 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=Tests\\\\Unit\\\\PaymentTest`
Expected: PASS — 7 tests.

- [ ] **Step 8 : Formater et commiter**

```bash
./vendor/bin/pint app/Models/Payment.php database/factories/PaymentFactory.php config/snack.php database/migrations/2026_08_28_200000_create_payments_table.php tests/Unit/PaymentTest.php
git add app/Models/Payment.php database/factories/PaymentFactory.php config/snack.php .env.example database/migrations/ tests/Unit/PaymentTest.php
git commit -m "feat: table et modele des tentatives de paiement

Une tentative par essai, et non des colonnes sur orders : un client peut
echouer puis reessayer, et l'historique des tentatives doit survivre.

payment_method et driver sont distincts : en demonstration le client
choisit MVola alors que c'est le pilote demo qui traite, et l'ecran doit
afficher MVola."
```

---

### Task 2 : Passerelle, pilote de démonstration et garde-fous

Le cœur du lot : l'abstraction, son unique pilote, et le service qui confirme un paiement. Rien n'est encore branché sur une route.

**Files:**
- Create: `app/Services/Paiement/Instruction.php`
- Create: `app/Services/Paiement/PasserellePaiement.php`
- Create: `app/Services/Paiement/DemoDriver.php`
- Create: `app/Services/Paiement/PaiementManager.php`
- Create: `app/Services/Paiement/ConfirmationPaiement.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Unit/PaiementServiceTest.php`

**Interfaces:**
- Consumes: `Payment` et ses constantes (Task 1) ; `Order` avec `paid_at` dans `$fillable`.
- Produces:
  - `Instruction::attente(): self` et `Instruction::redirection(string $url): self`, propriétés
    publiques `type` (`'attente'` ou `'redirection'`) et `url` (`?string`).
  - `PasserellePaiement` avec `nom(): string`, `initier(Payment $paiement): Instruction`,
    `verifier(Payment $paiement): string`.
  - `PaiementManager::pilote(): PasserellePaiement`, `PaiementManager::estDemo(): bool`,
    `PaiementManager::verifierGardeFou(): void`.
  - `ConfirmationPaiement::appliquer(Payment $paiement, string $statut): void`.

- [ ] **Step 1 : Écrire les tests des services**

`tests/Unit/PaiementServiceTest.php` :

```php
<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Paiement\ConfirmationPaiement;
use App\Services\Paiement\DemoDriver;
use App\Services\Paiement\Instruction;
use App\Services\Paiement\PaiementManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PaiementServiceTest extends TestCase
{
    use RefreshDatabase;

    private function confirmation(): ConfirmationPaiement
    {
        return app(ConfirmationPaiement::class);
    }

    public function test_le_pilote_demo_demande_au_client_d_attendre(): void
    {
        $paiement = Payment::factory()->create();

        $instruction = (new DemoDriver)->initier($paiement);

        $this->assertSame('attente', $instruction->type);
        $this->assertNull($instruction->url);
    }

    public function test_une_instruction_de_redirection_porte_son_url(): void
    {
        $instruction = Instruction::redirection('https://exemple.test/payer');

        $this->assertSame('redirection', $instruction->type);
        $this->assertSame('https://exemple.test/payer', $instruction->url);
    }

    public function test_le_gestionnaire_resout_le_pilote_configure(): void
    {
        config()->set('snack.paiement_driver', 'demo');

        $this->assertInstanceOf(DemoDriver::class, app(PaiementManager::class)->pilote());
        $this->assertTrue(app(PaiementManager::class)->estDemo());
    }

    public function test_un_pilote_inconnu_echoue_clairement(): void
    {
        config()->set('snack.paiement_driver', 'inexistant');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('inexistant');

        app(PaiementManager::class)->pilote();
    }

    public function test_le_garde_fou_refuse_la_demo_en_production(): void
    {
        config()->set('snack.paiement_driver', 'demo');
        app()->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);

        app(PaiementManager::class)->verifierGardeFou();
    }

    public function test_le_garde_fou_laisse_passer_la_demo_hors_production(): void
    {
        config()->set('snack.paiement_driver', 'demo');

        app(PaiementManager::class)->verifierGardeFou();

        $this->assertTrue(true);
    }

    public function test_un_paiement_reussi_marque_la_commande_payee(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create(['order_id' => $order->id]);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertSame('reussi', $paiement->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_un_paiement_echoue_laisse_la_commande_impayee(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create(['order_id' => $order->id]);

        $this->confirmation()->appliquer($paiement, 'echoue');

        $this->assertSame('echoue', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_une_seconde_confirmation_n_ecrase_pas_la_premiere(): void
    {
        $paye = now()->subHour();
        $order = Order::factory()->create(['paid_at' => $paye]);
        $paiement = Payment::factory()->create(['order_id' => $order->id]);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertEquals($paye->timestamp, $order->fresh()->paid_at->timestamp);
    }

    public function test_une_tentative_deja_terminale_n_est_pas_retraitee(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create(['order_id' => $order->id, 'status' => 'echoue']);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertSame('echoue', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_une_tentative_expiree_refuse_la_confirmation(): void
    {
        $order = Order::factory()->create(['paid_at' => null]);
        $paiement = Payment::factory()->create([
            'order_id' => $order->id,
            'expires_at' => now()->subMinute(),
        ]);

        $this->confirmation()->appliquer($paiement, 'reussi');

        $this->assertSame('expire', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_un_statut_inconnu_est_refuse(): void
    {
        $paiement = Payment::factory()->create();

        $this->expectException(RuntimeException::class);

        $this->confirmation()->appliquer($paiement, 'peut_etre');
    }
}
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=PaiementServiceTest`
Expected: FAIL — `Class "App\Services\Paiement\DemoDriver" not found`.

- [ ] **Step 3 : Écrire l'objet-valeur `Instruction`**

`app/Services/Paiement/Instruction.php` :

```php
<?php

namespace App\Services\Paiement;

/**
 * Ce que le pilote demande de faire du client apres l'initiation.
 *
 * Deux formes, parce que les operateurs different : MVola notifie le serveur
 * en arriere-plan et le client reste sur place ; Orange Money redirige le
 * client vers une page hebergee. Une interface unique doit exprimer les deux.
 */
final class Instruction
{
    private function __construct(
        public readonly string $type,
        public readonly ?string $url,
    ) {}

    public static function attente(): self
    {
        return new self('attente', null);
    }

    public static function redirection(string $url): self
    {
        return new self('redirection', $url);
    }
}
```

- [ ] **Step 4 : Écrire l'interface et le pilote de démonstration**

`app/Services/Paiement/PasserellePaiement.php` :

```php
<?php

namespace App\Services\Paiement;

use App\Models\Payment;

interface PasserellePaiement
{
    public function nom(): string;

    /** Demarre le paiement chez l'operateur et dit quoi faire du client. */
    public function initier(Payment $paiement): Instruction;

    /** Renvoie l'un des Payment::STATUTS. */
    public function verifier(Payment $paiement): string;
}
```

`app/Services/Paiement/DemoDriver.php` :

```php
<?php

namespace App\Services\Paiement;

use App\Models\Payment;

/**
 * Simule le parcours sans contrat marchand. L'issue est choisie a la main
 * depuis le panneau de demonstration, qui appelle le meme service de
 * confirmation que la notification d'un operateur reel.
 */
class DemoDriver implements PasserellePaiement
{
    public function nom(): string
    {
        return 'demo';
    }

    public function initier(Payment $paiement): Instruction
    {
        return Instruction::attente();
    }

    public function verifier(Payment $paiement): string
    {
        return $paiement->status;
    }
}
```

- [ ] **Step 5 : Écrire le gestionnaire**

`app/Services/Paiement/PaiementManager.php` :

```php
<?php

namespace App\Services\Paiement;

use RuntimeException;

class PaiementManager
{
    /** @var array<string, class-string<PasserellePaiement>> */
    private const PILOTES = [
        'demo' => DemoDriver::class,
    ];

    public function pilote(): PasserellePaiement
    {
        $nom = config('snack.paiement_driver');

        if (! isset(self::PILOTES[$nom])) {
            throw new RuntimeException("Pilote de paiement inconnu : {$nom}");
        }

        return app(self::PILOTES[$nom]);
    }

    public function estDemo(): bool
    {
        return config('snack.paiement_driver') === 'demo';
    }

    /**
     * Une demonstration marque des commandes payees sans qu'aucun argent ne
     * circule. La laisser tourner en production par oubli d'une variable
     * d'environnement serait grave : on refuse de demarrer.
     */
    public function verifierGardeFou(): void
    {
        if ($this->estDemo() && app()->environment('production')) {
            throw new RuntimeException(
                'Le pilote de paiement « demo » ne peut pas tourner en production. '.
                'Renseignez PAIEMENT_DRIVER avec un pilote reel.'
            );
        }
    }
}
```

- [ ] **Step 6 : Écrire le service de confirmation**

`app/Services/Paiement/ConfirmationPaiement.php` :

```php
<?php

namespace App\Services\Paiement;

use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Point de passage unique pour clore une tentative. Le panneau de
 * demonstration et, plus tard, la notification d'un operateur reel appellent
 * tous deux ce service : le code qui marque une commande payee est donc
 * reellement exerce par la demonstration, jamais contourne.
 */
class ConfirmationPaiement
{
    public function appliquer(Payment $paiement, string $statut): void
    {
        if (! in_array($statut, Payment::STATUTS_TERMINAUX, true)) {
            throw new RuntimeException("Statut de paiement invalide : {$statut}");
        }

        // Une tentative deja close ne se rejoue pas : une notification peut
        // arriver deux fois.
        if ($paiement->estTerminal()) {
            return;
        }

        if ($paiement->estExpire()) {
            Log::warning('Confirmation recue pour une tentative de paiement expiree', [
                'payment_id' => $paiement->id,
                'statut_demande' => $statut,
            ]);

            $paiement->update(['status' => 'expire']);

            return;
        }

        DB::transaction(function () use ($paiement, $statut) {
            $paiement->update(['status' => $statut]);

            // paid_at reste la source de verite et ne s'ecrase jamais : une
            // commande deja payee le reste.
            if ($statut === 'reussi' && ! $paiement->order->isPaid()) {
                $paiement->order->update(['paid_at' => now()]);
            }
        });
    }
}
```

- [ ] **Step 7 : Brancher le garde-fou au démarrage**

Dans `app/Providers/AppServiceProvider.php`, ajouter l'import :

```php
use App\Services\Paiement\PaiementManager;
```

puis, en **première ligne** de `boot()`, avant le view composer :

```php
        $this->app->make(PaiementManager::class)->verifierGardeFou();
```

- [ ] **Step 8 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=PaiementServiceTest`
Expected: PASS — 12 tests.

- [ ] **Step 9 : Vérifier que rien n'a régressé**

Run: `php artisan test`
Expected: PASS — toute la suite. Le garde-fou tourne désormais à chaque démarrage, y compris en test.

- [ ] **Step 10 : Formater et commiter**

```bash
./vendor/bin/pint app/Services/Paiement/ app/Providers/AppServiceProvider.php tests/Unit/PaiementServiceTest.php
git add app/Services/Paiement/ app/Providers/AppServiceProvider.php tests/Unit/PaiementServiceTest.php
git commit -m "feat: passerelle de paiement et pilote de demonstration

Instruction a deux formes parce que les operateurs different : MVola
notifie le serveur et le client reste sur place, Orange Money redirige
vers une page hebergee. Une interface unique doit exprimer les deux.

ConfirmationPaiement est le point de passage unique pour clore une
tentative : le panneau de demonstration et la future notification d'un
operateur reel l'appellent tous deux, donc le code qui marque une
commande payee est reellement exerce par la demonstration.

L'application refuse de demarrer si le pilote demo est actif en
production."
```

---

### Task 3 : Routes, controller et écran d'attente

**Files:**
- Create: `app/Http/Controllers/PaymentController.php`
- Create: `resources/views/paiement/attente.blade.php`
- Create: `resources/views/paiement/_statut.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/PaiementTest.php`

**Interfaces:**
- Consumes: `Payment` (Task 1) ; `PaiementManager`, `ConfirmationPaiement`, `Instruction` (Task 2) ;
  `Order::getRouteKeyName()` renvoyant `public_token`.
- Produces: routes nommées `paiement.initier`, `paiement.attente`, `paiement.statut`, `paiement.demo`.

- [ ] **Step 1 : Écrire les tests**

`tests/Feature/PaiementTest.php` :

```php
<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaiementTest extends TestCase
{
    use RefreshDatabase;

    private function commande(array $remplace = []): Order
    {
        return Order::factory()->create(array_merge([
            'payment_method' => 'mvola',
            'paid_at' => null,
            'total' => 25000,
        ], $remplace));
    }

    public function test_initier_cree_une_tentative_et_mene_a_l_attente(): void
    {
        $order = $this->commande();

        $response = $this->post(route('paiement.initier', $order));

        $paiement = Payment::firstOrFail();
        $this->assertSame($order->id, $paiement->order_id);
        $this->assertSame('mvola', $paiement->payment_method);
        $this->assertSame('demo', $paiement->driver);
        $this->assertSame('en_attente', $paiement->status);
        $this->assertEquals(25000, $paiement->amount);

        $response->assertRedirect(route('paiement.attente', $paiement));
    }

    public function test_un_double_clic_ne_cree_pas_deux_tentatives(): void
    {
        $order = $this->commande();

        $this->post(route('paiement.initier', $order));
        $this->post(route('paiement.initier', $order));

        $this->assertSame(1, Payment::count());
    }

    public function test_reessayer_apres_un_echec_cree_une_seconde_tentative(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        Payment::firstOrFail()->update(['status' => 'echoue']);

        $this->post(route('paiement.initier', $order));

        $this->assertSame(2, Payment::count());
    }

    public function test_une_commande_deja_payee_ne_relance_pas_de_paiement(): void
    {
        $order = $this->commande(['paid_at' => now()]);

        $this->post(route('paiement.initier', $order))
            ->assertRedirect(route('commande.show', $order));

        $this->assertSame(0, Payment::count());
    }

    public function test_une_commande_en_especes_ne_passe_pas_par_le_paiement(): void
    {
        $order = $this->commande(['payment_method' => 'especes']);

        $this->post(route('paiement.initier', $order))
            ->assertRedirect(route('commande.show', $order));

        $this->assertSame(0, Payment::count());
    }

    public function test_l_ecran_d_attente_affiche_le_mode_et_le_bandeau_de_demonstration(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));

        $this->get(route('paiement.attente', Payment::firstOrFail()))
            ->assertOk()
            ->assertSee('MVola')
            ->assertSee('25 000 Ar')
            ->assertSee('DÉMONSTRATION')
            ->assertSee('aucun argent');
    }

    public function test_le_statut_est_renvoye_en_fragment_html(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));

        $this->get(route('paiement.statut', Payment::firstOrFail()))
            ->assertOk()
            ->assertSee('data-statut="en_attente"', false);
    }

    public function test_le_panneau_de_demonstration_valide_le_paiement(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        $paiement = Payment::firstOrFail();

        $this->post(route('paiement.demo', $paiement), ['issue' => 'reussi']);

        $this->assertSame('reussi', $paiement->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_le_panneau_de_demonstration_refuse_le_paiement(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        $paiement = Payment::firstOrFail();

        $this->post(route('paiement.demo', $paiement), ['issue' => 'echoue']);

        $this->assertSame('echoue', $paiement->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_une_issue_inconnue_est_refusee(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));

        $this->post(route('paiement.demo', Payment::firstOrFail()), ['issue' => 'peut_etre'])
            ->assertSessionHasErrors('issue');
    }

    public function test_un_jeton_de_paiement_inconnu_renvoie_404(): void
    {
        $this->get('/paiement/'.str_repeat('x', 32).'/attente')->assertNotFound();
    }

    public function test_le_panneau_de_demonstration_est_refuse_sans_le_pilote_demo(): void
    {
        $order = $this->commande();
        $this->post(route('paiement.initier', $order));
        $paiement = Payment::firstOrFail();

        // Les routes sont enregistrees au demarrage : changer la config ensuite
        // ne desenregistre rien. C'est le garde-fou du controller qui protege
        // reellement, la condition dans routes/web.php n'etant qu'une premiere
        // barriere au demarrage.
        config()->set('snack.paiement_driver', 'inexistant');

        $this->post(route('paiement.demo', $paiement), ['issue' => 'reussi'])
            ->assertNotFound();

        $this->assertSame('en_attente', $paiement->fresh()->status);
    }
}
```

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=Tests\\\\Feature\\\\PaiementTest`
Expected: FAIL — `Route [paiement.initier] not defined.`

- [ ] **Step 3 : Écrire le controller**

`app/Http/Controllers/PaymentController.php` :

```php
<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Paiement\ConfirmationPaiement;
use App\Services\Paiement\PaiementManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaiementManager $manager,
        private readonly ConfirmationPaiement $confirmation,
    ) {}

    public function initier(Order $order): RedirectResponse
    {
        if ($order->isPaid() || ! in_array($order->payment_method, config('snack.modes_en_ligne'), true)) {
            return redirect()->route('commande.show', $order);
        }

        // Une tentative en cours est reprise plutot que dupliquee : un double
        // clic ne doit pas ouvrir deux paiements.
        $paiement = $order->payments()
            ->where('status', 'en_attente')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();

        $paiement ??= $order->payments()->create([
            'token' => Str::random(32),
            'payment_method' => $order->payment_method,
            'driver' => $this->manager->pilote()->nom(),
            'status' => 'en_attente',
            'amount' => $order->total,
            'expires_at' => now()->addMinutes(10),
        ]);

        $instruction = $this->manager->pilote()->initier($paiement);

        if ($instruction->type === 'redirection') {
            return redirect()->away($instruction->url);
        }

        return redirect()->route('paiement.attente', $paiement);
    }

    public function attente(Payment $paiement): View|RedirectResponse
    {
        if ($paiement->estTerminal()) {
            return redirect()->route('commande.show', $paiement->order);
        }

        return view('paiement.attente', [
            'paiement' => $paiement,
            'order' => $paiement->order,
            'estDemo' => $this->manager->estDemo(),
        ]);
    }

    public function statut(Payment $paiement): View
    {
        return view('paiement._statut', [
            'paiement' => $paiement,
            'order' => $paiement->order,
        ]);
    }

    public function demo(Request $request, Payment $paiement): RedirectResponse
    {
        // Deuxieme barriere : la condition dans routes/web.php n'est evaluee
        // qu'au demarrage, elle ne protege pas si la configuration change
        // ensuite. Cette route marque des commandes payees sans qu'aucun
        // argent ne circule : elle merite deux verrous.
        abort_unless($this->manager->estDemo(), 404);

        $valide = $request->validate([
            'issue' => ['required', Rule::in(Payment::STATUTS_TERMINAUX)],
        ], [
            'issue.required' => 'Choisissez une issue.',
            'issue.in' => 'Issue de démonstration inconnue.',
        ]);

        $this->confirmation->appliquer($paiement, $valide['issue']);

        return redirect()->route('paiement.attente', $paiement);
    }
}
```

- [ ] **Step 4 : Ajouter la relation sur `Order`**

Dans `app/Models/Order.php`, ajouter l'import :

```php
use Illuminate\Database\Eloquent\Relations\HasMany;
```

(il est probablement déjà présent pour `items()`), puis cette méthode après `items()` :

```php
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
```

- [ ] **Step 5 : Déclarer les routes**

Dans `routes/web.php`, ajouter l'import :

```php
use App\Http\Controllers\PaymentController;
```

puis, après le groupe `commande` :

```php
Route::post('paiement/{order}/initier', [PaymentController::class, 'initier'])->name('paiement.initier');
Route::get('paiement/{paiement}/attente', [PaymentController::class, 'attente'])->name('paiement.attente');
Route::get('paiement/{paiement}/statut', [PaymentController::class, 'statut'])->name('paiement.statut');

// Le panneau de demonstration n'existe pas hors du pilote demo : c'est une
// route qui marque des commandes payees sans qu'aucun argent ne circule.
if (config('snack.paiement_driver') === 'demo') {
    Route::post('paiement/{paiement}/demo', [PaymentController::class, 'demo'])->name('paiement.demo');
}
```

`{order}` se lie par `public_token` et `{paiement}` par `token` : les deux modèles déclarent leur
`getRouteKeyName()`. Le paramètre doit s'appeler `paiement` pour correspondre au nom de l'argument
des méthodes du controller.

- [ ] **Step 6 : Écrire le fragment de statut**

`resources/views/paiement/_statut.blade.php` — c'est ce que le sondage remplace, il ne contient
donc que l'état et rien d'autre :

```blade
<div id="paiement-statut"
     data-statut="{{ $paiement->status }}"
     data-suivi="{{ route('commande.show', $order) }}">
    @switch($paiement->status)
        @case('en_attente') En attente de votre validation… @break
        @case('reussi') Paiement confirmé. @break
        @case('echoue') Paiement refusé. @break
        @case('expire') Délai dépassé. @break
    @endswitch
</div>
```

- [ ] **Step 7 : Écrire l'écran d'attente**

`resources/views/paiement/attente.blade.php` :

```blade
@extends('layouts.menu')

@section('content')

<div class="mx-auto max-w-lg">

    @if($estDemo)
        <div class="mb-6 rounded-xl border-2 border-dashed border-amber-500 bg-amber-50 px-5 py-4 text-amber-900">
            <p class="font-extrabold">DÉMONSTRATION</p>
            <p class="text-sm">
                Aucun argent n’est débité. Cet écran simule le paiement en attendant
                l’ouverture des comptes marchands.
            </p>
        </div>
    @endif

    <div class="rounded-xl bg-white p-6 text-center shadow">
        <p class="text-sm text-gray-500">Paiement</p>
        <p class="text-xl font-extrabold text-gray-800">
            {{ config('snack.paiements.'.$paiement->payment_method.'.libelle', $paiement->payment_method) }}
        </p>

        <p class="my-6 text-3xl font-extrabold text-orange-600">
            {{ number_format($paiement->amount, 0, ',', ' ') }} Ar
        </p>

        <div class="mb-2 flex justify-center">
            <span class="h-8 w-8 animate-spin rounded-full border-4 border-orange-200 border-t-orange-600"></span>
        </div>

        <div class="text-gray-700">
            @include('paiement._statut')
        </div>

        <p class="mt-4 text-sm text-gray-500">
            Commande {{ $order->reference }}
        </p>
    </div>

    @if($estDemo)
        <div class="mt-6 rounded-xl border border-gray-300 bg-white p-5">
            <p class="mb-3 text-sm font-semibold text-gray-700">
                Panneau de démonstration — choisissez l’issue
            </p>
            <div class="flex flex-wrap gap-3">
                @foreach(['reussi' => 'Valider le paiement', 'echoue' => 'Refuser', 'expire' => 'Faire expirer'] as $issue => $libelle)
                    <form method="POST" action="{{ route('paiement.demo', $paiement) }}">
                        @csrf
                        <input type="hidden" name="issue" value="{{ $issue }}">
                        <button class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 transition hover:bg-gray-100">
                            {{ $libelle }}
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    @endif
</div>

<script>
(function () {
    const url = @json(route('paiement.statut', $paiement));

    // Le serveur renvoie un fragment deja rendu : on remplace, on ne
    // reconstruit pas. Meme motif que le panneau du panier.
    setInterval(async function () {
        const reponse = await fetch(url, { headers: { 'Accept': 'text/html' } });

        if (!reponse.ok) {
            return;
        }

        const zone = document.getElementById('paiement-statut');
        zone.outerHTML = await reponse.text();

        const frais = document.getElementById('paiement-statut');
        if (frais.dataset.statut !== 'en_attente') {
            window.location.href = frais.dataset.suivi;
        }
    }, 2000);
})();
</script>

@endsection
```

- [ ] **Step 8 : Lancer les tests pour les voir passer**

Run: `php artisan test --filter=Tests\\\\Feature\\\\PaiementTest`
Expected: PASS — 12 tests.

- [ ] **Step 9 : Formater et commiter**

```bash
./vendor/bin/pint app/Http/Controllers/PaymentController.php app/Models/Order.php routes/web.php tests/Feature/PaiementTest.php
git add app/Http/Controllers/PaymentController.php app/Models/Order.php resources/views/paiement/ routes/web.php tests/Feature/PaiementTest.php
git commit -m "feat: ecran d'attente et panneau de demonstration

Le panneau n'ecrit pas en base : ses boutons passent par le meme service
de confirmation que la future notification d'operateur, donc le chemin
reel est exerce.

La route du panneau n'est enregistree que sous le pilote demo — elle
marque des commandes payees sans qu'aucun argent ne circule.

Une tentative en cours est reprise plutot que dupliquee : un double clic
ne doit pas ouvrir deux paiements."
```

---

### Task 4 : Brancher le parcours et retirer le paiement déclaré

Dernière tâche : la commande part vers le paiement, le champ référence disparaît, et l'admin ne confirme plus à la main que les espèces.

**Files:**
- Modify: `app/Http/Controllers/CheckoutController.php`
- Modify: `resources/views/checkout/create.blade.php`
- Modify: `resources/views/checkout/show.blade.php`
- Modify: `resources/views/admin/orders/show.blade.php`
- Test: `tests/Feature/CheckoutStoreTest.php`

**Interfaces:**
- Consumes: `config('snack.modes_en_ligne')` (Task 1) ; route `paiement.initier` (Task 3) ;
  `Order::isPaid()`, `Order::payments()`.
- Produces: rien que les tâches suivantes consomment — c'est la dernière.

- [ ] **Step 1 : Écrire les tests d'aiguillage**

Ajouter à `tests/Feature/CheckoutStoreTest.php` :

```php
    public function test_une_commande_en_ligne_part_vers_le_paiement(): void
    {
        $this->remplirPanier();

        $response = $this->post(route('commande.store'), $this->donnees([
            'payment_method' => 'mvola',
        ]));

        $order = Order::firstOrFail();
        $response->assertRedirect(route('paiement.initier', $order));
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
```

Retirer de ce même fichier les deux tests devenus faux : `test_la_reference_est_requise_en_mobile_money`
et `test_une_reference_saisie_en_especes_est_ignoree`. Le premier affirme l'inverse du comportement
voulu ; le second est remplacé par `test_une_reference_envoyee_est_ignoree`, qui couvre tous les modes.

- [ ] **Step 2 : Lancer les tests pour les voir échouer**

Run: `php artisan test --filter=CheckoutStoreTest`
Expected: FAIL — la commande MVola redirige encore vers `commande.show`.

- [ ] **Step 3 : Aiguiller la commande vers le paiement**

Dans `app/Http/Controllers/CheckoutController.php`, retirer la règle et les messages liés à
`payment_reference` :

- supprimer la ligne `'payment_reference' => 'required_unless:payment_method,especes|nullable|string|max:50',`
- supprimer le message `'payment_reference.required_unless' => ...`
- supprimer l'attribut `'payment_reference' => 'référence',`

Dans le `Order::create([...])`, remplacer la ligne du champ :

```php
                'payment_reference' => $valide['payment_method'] === 'especes' ? null : $valide['payment_reference'],
```

par :

```php
                // Le paiement en ligne remplace la saisie de reference. La
                // colonne subsiste pour les commandes deja passees.
                'payment_reference' => null,
```

Enfin, remplacer le `return` final de `store()` :

```php
        return redirect()->route('commande.show', $order);
```

par :

```php
        if (in_array($order->payment_method, config('snack.modes_en_ligne'), true)) {
            return redirect()->route('paiement.initier', $order);
        }

        return redirect()->route('commande.show', $order);
```

- [ ] **Step 4 : Retirer le bloc référence du formulaire**

Dans `resources/views/checkout/create.blade.php`, supprimer entièrement le `<div id="bloc-reference">`
et tout son contenu, puis le remplacer par :

```blade
        <div id="bloc-en-ligne" class="{{ old('payment_method') && old('payment_method') !== 'especes' ? '' : 'hidden' }} rounded-lg bg-orange-50 px-4 py-3">
            <p class="text-sm text-gray-700">
                Vous validerez le paiement de
                <strong>{{ number_format($total, 0, ',', ' ') }} Ar</strong>
                sur votre téléphone à l’étape suivante.
            </p>
        </div>
```

Dans le bloc `<script>` de cette vue, remplacer la branche du mode de paiement :

```js
        if (event.target.matches('[data-paiement]')) {
            const valeur = event.target.dataset.numero;
            blocReference.classList.toggle('hidden', !valeur);
            numero.textContent = valeur || '';
        }
```

par :

```js
        if (event.target.matches('[data-paiement]')) {
            blocEnLigne.classList.toggle('hidden', event.target.value === 'especes');
        }
```

et, en tête du script, remplacer les deux constantes `blocReference` et `numero` par :

```js
    const blocEnLigne = document.getElementById('bloc-en-ligne');
```

- [ ] **Step 5 : Proposer de réessayer depuis le suivi**

Dans `resources/views/checkout/show.blade.php`, juste avant le lien « Retour au menu » :

```blade
    @if(! $order->isPaid() && in_array($order->payment_method, config('snack.modes_en_ligne'), true))
        <form method="POST" action="{{ route('paiement.initier', $order) }}" class="mt-6">
            @csrf
            <button class="w-full rounded-lg bg-orange-600 py-3 font-semibold text-white transition hover:bg-orange-700">
                Payer maintenant
            </button>
        </form>
    @endif
```

- [ ] **Step 6 : Réserver la confirmation manuelle aux espèces**

Dans `resources/views/admin/orders/show.blade.php`, remplacer la condition du bouton :

```blade
        @if($order->isPaid())
            <p class="mt-3 text-green-700">Payée le {{ $order->paid_at->format('d/m/Y à H:i') }}</p>
        @else
```

par :

```blade
        @if($order->isPaid())
            <p class="mt-3 text-green-700">Payée le {{ $order->paid_at->format('d/m/Y à H:i') }}</p>
        @elseif(in_array($order->payment_method, config('snack.modes_en_ligne'), true))
            <p class="mt-3 text-gray-600">
                Paiement en ligne non abouti. Le client peut réessayer depuis son lien de suivi.
            </p>
        @else
```

Le reste du bloc — le formulaire de confirmation et son `@endif` — ne change pas.

- [ ] **Step 7 : Lancer toute la suite**

Run: `php artisan test`
Expected: PASS — l'intégralité, y compris les tests des lots précédents.

- [ ] **Step 8 : Compiler et commiter**

```bash
npm run build
./vendor/bin/pint app/Http/Controllers/CheckoutController.php tests/Feature/CheckoutStoreTest.php
git add app/Http/Controllers/CheckoutController.php resources/views/checkout/ resources/views/admin/orders/show.blade.php tests/Feature/CheckoutStoreTest.php
git commit -m "feat: aiguille les commandes en ligne vers le paiement

MVola et Orange Money passent par le paiement declenche par le site. Le
champ reference et sa validation disparaissent : ces deux modes etaient
les seuls a l'exiger. La colonne subsiste pour les commandes deja
passees.

L'admin ne confirme plus a la main que les especes ; pour un paiement en
ligne non abouti, il voit que le client peut reessayer."
```

---

## Vérification finale

- [ ] `php artisan test` — toute la suite passe
- [ ] `./vendor/bin/pint --test` sur les fichiers de la branche uniquement — aucun écart
- [ ] `php artisan migrate` sur la base de développement — les tests ne le font pas
- [ ] `git log --oneline` montre quatre commits, un par tâche
- [ ] Vérification manuelle : commander en MVola, voir le bandeau de démonstration, valider depuis le panneau, être redirigé vers le suivi avec la commande payée ; recommencer en refusant, puis utiliser « Payer maintenant » ; commander en espèces et vérifier qu'on va directement au suivi

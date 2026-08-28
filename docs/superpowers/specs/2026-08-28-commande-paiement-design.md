# Passage de commande et paiement — SNACK'N GASY

**Date :** 2026-08-28
**Statut :** design validé, prêt pour le plan d'implémentation
**Prérequis :** le panier en session, livré par `2026-08-28-panier-session-design.md`

## 1. Contexte

Le panier est fonctionnel mais ne mène nulle part. Le bouton « Continuer » du panneau
latéral porte `data-cart-close` : il referme le panneau. Placé en bas du panier, en orange,
à côté de « Vider », il se lit pourtant comme « valider ma commande ». L'étiquette est
trompeuse et sera corrigée par ce lot.

Trois éléments du projet attendent ce chantier depuis le début :

- `DashboardController` importe `App\Models\Order`, un modèle qui n'existe pas, et câble
  `todayOrders` en dur à `0` ;
- le rôle `client` et le compte `usertest@gmail.mg` n'ont aucun usage ;
- le README annonce « Gestion des commandes » dans les évolutions prévues.

## 2. Objectif

Permettre à un visiteur de transformer son panier en commande, de déclarer son mode de
paiement, et de suivre l'avancement de sa commande. Permettre à l'administrateur de
vérifier les paiements et de faire avancer les commandes.

## 3. Périmètre

**Inclus**
- Sécurisation du groupe de routes `/admin`
- Formulaire de commande sur une page dédiée, sans création de compte
- Livraison à domicile ou retrait sur place, au choix du client
- Modes de paiement déclarés : MVola, Orange Money, Airtel Money, espèces
- Page de suivi accessible par lien, sans authentification
- Écran d'administration : liste, détail, confirmation de paiement, statuts
- `todayOrders` alimenté par de vraies données

**Exclu**
- Intégration d'une API Mobile Money — exige un contrat marchand avec l'opérateur
- Compte client, historique personnel, adresses enregistrées
- Impression de ticket, filtres, statistiques de vente
- Notifications par SMS ou par courriel
- Frais de livraison, zones de livraison, créneaux horaires

## 4. Décision préalable : sécuriser `/admin`

`routes/web.php:23` déclare `Route::prefix('admin')->name('admin.')` **sans aucun
middleware**. `AdminMiddleware` existe et est aliasé `'admin'` dans `bootstrap/app.php`,
mais n'a jamais été branché. Aujourd'hui le risque se limite à la modification du menu.

Dès que les commandes existent, `/admin/orders` expose **les noms, numéros de téléphone
et références de paiement des clients** à quiconque connaît l'URL — et le dépôt est
public, donc les routes sont lisibles par tous. Ce n'est plus de la dette technique,
c'est une fuite de données personnelles.

**Cette correction est la première tâche du lot, avant toute migration :**

```php
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.')->group(...)
```

Conséquence à tester : un visiteur non connecté est redirigé vers `/login`, un `client`
connecté reçoit un 403, un `admin` accède normalement.

## 5. Décisions arrêtées

| Décision | Retenu | Écarté, et pourquoi |
|---|---|---|
| Paiement | Mode déclaré + confirmation manuelle | API Mobile Money : exige un contrat marchand, hors de portée |
| Compte client | Commande en invité | Connexion obligatoire : friction à l'inscription pour un fast-food |
| Emplacement du formulaire | Page dédiée `/commande` | Étape dans le panneau : 384 px trop étroits pour 8 champs, et un rafraîchissement perdrait la saisie |
| URL de suivi | Jeton aléatoire de 32 caractères | Référence lisible : énumérable, exposerait les données de tous les clients |
| Prix des lignes | Figés à la validation | Relecture en base : réécrirait le montant des commandes passées |
| Cycle de vie | `status` et `paid_at` séparés | Chaîne unique : ne peut pas exprimer à la fois le paiement d'avance et le paiement à la remise |
| Numéros de paiement | Variables d'environnement | En dur dans le code : ils changent, et le dépôt est public |

### 5.1 Pourquoi figer les prix, à l'inverse du panier

Le panier ne stocke que `id => quantité` et relit les prix en base, afin qu'un changement
de tarif se propage aux paniers en cours. **Une commande fait l'inverse.** Si les prix
étaient relus, augmenter le prix d'une pizza demain réécrirait le montant des commandes
d'hier : un client ayant payé 50 000 Ar verrait sa commande en afficher 60 000.

Même sous-domaine, règle opposée, pour deux besoins opposés : le panier est une intention
révisable, la commande est un engagement daté.

### 5.2 Pourquoi deux axes plutôt qu'une chaîne de statuts

Une chaîne unique `en_attente_paiement → payee → en_preparation → prete → livree` ne tient
pas : en Mobile Money le client paie **avant** la préparation, en espèces il paie **à la
remise**. Une commande en espèces devrait alors traverser `payee` avant d'être payée, ou
sauter des états — dans les deux cas, des cas particuliers se répandent dans tout le code.

Les deux axes sont donc séparés :

- **`status`** — l'avancement en cuisine : `recue` → `en_preparation` → `prete` →
  `terminee`, plus `annulee` accessible depuis n'importe quel état non terminal.
- **`paid_at`** — horodatage nullable, rempli quand l'administrateur confirme la référence
  Mobile Money, ou à la remise pour les espèces.

Une commande non payée affiche un badge « Non payée » quel que soit son statut.

## 6. Modèle de données

### 6.1 Table `orders`

| Colonne | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `reference` | string, **nullable**, unique | `SG-2026-0042`, lisible, communiquée à l'oral. Nullable par nécessité : elle dérive de l'`id`, donc elle ne peut être écrite qu'après l'insertion (voir §6.4) |
| `public_token` | string(32), unique, index | Jeton de l'URL de suivi |
| `customer_name` | string | |
| `customer_phone` | string(20) | |
| `mode` | string | `livraison` ou `emporter` |
| `address` | text, nullable | Requis si `mode = livraison` |
| `payment_method` | string | `mvola`, `orange_money`, `airtel_money`, `especes` |
| `payment_reference` | string, nullable | Requis pour les trois modes Mobile Money |
| `status` | string, défaut `recue` | Voir §5.2 |
| `paid_at` | timestamp, nullable | |
| `total` | decimal(10,2) | Figé, somme des sous-totaux |
| `timestamps` | | |

### 6.2 Table `order_items`

| Colonne | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `order_id` | foreignId, `cascadeOnDelete` | |
| `product_id` | foreignId, nullable, `nullOnDelete` | Conserve l'historique si le produit est supprimé |
| `product_name` | string | Figé à la validation |
| `unit_price` | decimal(10,2) | Figé à la validation |
| `quantity` | unsignedSmallInteger | |
| `subtotal` | decimal(10,2) | `unit_price * quantity`, figé |

`product_id` est en `nullOnDelete` et non `restrict` : supprimer un produit du menu ne doit
ni échouer ni effacer la trace des ventes passées. Les colonnes figées suffisent à
afficher la commande sans le produit.

### 6.3 Modèles

- `Order hasMany OrderItem`, `OrderItem belongsTo Order`, `OrderItem belongsTo Product` (nullable).
- `Order::isPaid(): bool` — `paid_at !== null`.
- `Order::getRouteKeyName()` renvoie `public_token`, ce qui régit **toutes** les
  liaisons implicites. Les routes d'administration doivent donc déclarer explicitement
  `{order:id}` pour retrouver la liaison par identifiant. Sans cela, `/admin/orders/{order}`
  chercherait un jeton de 32 caractères et renverrait 404 sur un identifiant numérique.

### 6.4 Génération de la référence et du jeton

Le jeton est un `Str::random(32)` tiré à la création, avant l'insertion.

La référence dérive de l'`id`, elle ne peut donc être calculée qu'**après** l'insertion :
`'SG-'.now()->year.'-'.str_pad($order->id, 4, '0', STR_PAD_LEFT)`. La commande est créée
sans référence, puis mise à jour dans la même transaction que ses lignes — d'où la colonne
nullable du §6.1. Aucune commande validée ne sort de la transaction sans référence.

Dériver de l'`id` évite toute course entre deux commandes simultanées, contrairement à un
compteur lu puis incrémenté, qui exigerait un verrou.

## 7. Parcours client

### 7.1 Écrans

| Route | Méthode | Rôle |
|---|---|---|
| `/commande` | GET | Formulaire, refuse un panier vide |
| `/commande` | POST | Valide, crée la commande, vide le panier |
| `/commande/{public_token}` | GET | Suivi, accessible sans authentification |

Le bouton « Continuer » du panneau devient **« Commander »** et pointe sur `/commande`.
Un second bouton « Continuer mes achats » conserve le comportement de fermeture — c'est
la correction de l'étiquette trompeuse signalée au §1.

### 7.2 Validation du formulaire

```php
'customer_name'     => 'required|string|max:255',
'customer_phone'    => 'required|string|max:20',
'mode'              => 'required|in:livraison,emporter',
'address'           => 'required_if:mode,livraison|nullable|string|max:500',
'payment_method'    => 'required|in:mvola,orange_money,airtel_money,especes',
'payment_reference' => 'required_unless:payment_method,especes|nullable|string|max:50',
```

Le champ adresse n'est affiché qu'en mode livraison, et le bloc d'instructions de paiement
n'apparaît que pour les trois modes Mobile Money. L'affichage est piloté en JavaScript
natif, sans Alpine, cohérent avec le reste du menu public.

### 7.3 Instructions de paiement

Les numéros viennent de l'environnement, jamais du code :

```
MVOLA_NUMBER=034 12 345 67
ORANGE_MONEY_NUMBER=032 12 345 67
AIRTEL_MONEY_NUMBER=033 12 345 67
```

Exposés par `config/snack.php`. `.env.example` les liste avec des valeurs vides. Si un
numéro manque, le mode correspondant n'est pas proposé au client — mieux vaut masquer un
moyen de paiement que d'afficher un numéro vide.

Le masquage seul ne suffit pas : la règle `in:mvola,orange_money,airtel_money,especes` du
§7.2 accepterait un mode non configuré soumis directement en POST, et la commande citerait
alors un numéro vide. La validation doit donc restreindre `payment_method` aux modes
**effectivement configurés**, `especes` étant toujours disponible.

### 7.4 Création de la commande

Dans une transaction : lire `Cart::items()`, écrire `orders` puis `order_items` avec les
valeurs figées, calculer la référence depuis l'`id`, vider le panier, rediriger vers le
suivi. Si le panier est vide au POST, retour au menu avec un flash `error` — cas atteignable
si la session expire entre l'affichage du formulaire et sa soumission.

## 8. Back-office

| Route | Rôle |
|---|---|
| `/admin/orders` | Liste, plus récentes d'abord, avec statut et badge de paiement |
| `/admin/orders/{order}` | Détail : lignes, coordonnées, référence à vérifier |
| `/admin/orders/{order}/paiement` (PATCH) | Renseigne `paid_at` |
| `/admin/orders/{order}/statut` (PATCH) | Fait avancer `status` |

Toutes sous `['auth','admin']` par le groupe du §4.

Les transitions de statut sont validées côté serveur : `terminee` et `annulee` sont
terminales, aucune transition n'en sort. Confirmer le paiement d'une commande déjà payée
est sans effet plutôt qu'une erreur.

`DashboardController::index()` remplace `'todayOrders' => 0` par
`Order::whereDate('created_at', today())->count()`. L'import `App\Models\Order`, jusqu'ici
fantôme, devient valide.

## 9. Cas limites

| Situation | Comportement attendu |
|---|---|
| POST `/commande` avec un panier vide | Redirection vers le menu, flash `error` |
| Produit supprimé entre l'ajout au panier et la validation | Absent du panier à la relecture, donc absent de la commande |
| Prix modifié après la validation | La commande conserve le prix figé |
| Produit supprimé après la validation | La ligne subsiste avec son nom et son prix figés, `product_id` à `null` |
| Mode livraison sans adresse | 422, message en français |
| Mobile Money sans référence | 422 |
| Espèces avec une référence saisie | Acceptée, la référence est ignorée |
| Jeton de suivi inconnu | 404 |
| Deux commandes simultanées | Références distinctes, car dérivées de l'`id` |
| Visiteur non connecté sur `/admin/orders` | Redirection vers `/login` |
| `client` connecté sur `/admin/orders` | 403 |

## 10. Tests

Base PostgreSQL `snackn_gasy_test`, via `php artisan test`.

**Sécurisation de `/admin`** — un test par rôle sur `/admin/dashboard`, `/admin/categories`,
`/admin/products` : invité redirigé, `client` en 403, `admin` en 200. Ces routes existaient
avant ce lot et ne sont couvertes par aucun test.

**Commande** — panier vide refusé ; commande créée avec les bonnes lignes figées ; panier
vidé après validation ; adresse requise en livraison ; référence requise en Mobile Money,
facultative en espèces ; total égal à la somme des sous-totaux ; référence unique sur deux
commandes ; suppression du produit après commande laissant la ligne intacte.

**Suivi** — jeton valide affiche la commande ; jeton inconnu renvoie 404 ; la référence
lisible ne donne pas accès à la page.

**Back-office** — liste visible par un admin ; confirmation du paiement renseignant
`paid_at` ; transition de statut valide acceptée ; transition depuis un état terminal
refusée ; `todayOrders` comptant les commandes du jour.

## 11. Fichiers touchés

**Nouveaux** — migrations `orders` et `order_items` ; modèles `Order`, `OrderItem` ;
`OrderFactory`, `OrderItemFactory` ; `CheckoutController` ; `Admin\OrderController` ;
`config/snack.php` ; vues `checkout/create`, `checkout/show`, `admin/orders/index`,
`admin/orders/show` ; tests correspondants.

**Modifiés** — `routes/web.php` (middleware admin, routes commande et back-office) ;
`resources/views/cart/_drawer.blade.php` (bouton « Commander » et étiquette corrigée) ;
`app/Http/Controllers/DashboardController.php` (`todayOrders` réel) ;
`.env.example` (trois numéros de paiement) ; `CLAUDE.md` (la dette `/admin` est soldée).

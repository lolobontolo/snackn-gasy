# Panier en session — SNACK'N GASY

**Date :** 2026-08-28
**Statut :** design validé, prêt pour le plan d'implémentation

## 1. Contexte

Le bouton « Ajouter au panier » de `resources/views/menu/index.blade.php:64-67` est un
`<button>` nu : ni `type`, ni `form`, ni gestionnaire JS. Il est purement décoratif.

Aucun embryon de panier n'existe ailleurs dans le projet : pas de modèle `Order`, pas de
route, pas d'état en session. Le seul indice d'une intention passée est `todayOrders`
codé en dur à `0` dans `DashboardController`.

Deux contraintes découvertes en explorant, qui pèsent sur le design :

1. `resources/views/layouts/menu.blade.php:8` ne charge que `@vite('resources/css/app.css')`.
   **Alpine.js n'est donc pas disponible sur le menu public.** Le script de recherche
   existant (`menu/index.blade.php:77-87`) est du JS inline classique.
2. Ce layout n'a **pas de `<meta name="csrf-token">`**, indispensable pour qu'une requête
   `fetch` en POST passe la protection CSRF de Laravel.

## 2. Objectif

Rendre le bouton fonctionnel : au clic, le produit entre dans un panier et un panneau
latéral s'ouvre à droite en affichant les produits choisis, leurs prix et le total —
**sans masquer les produits du menu**, qui restent visibles et cliquables.

## 3. Périmètre

**Inclus**
- Ajouter un produit au panier, sans rechargement de page
- Modifier la quantité d'une ligne, retirer une ligne, vider le panier
- Panneau latéral droit affichant lignes, sous-totaux et total
- Badge compteur dans la navbar, qui rouvre le panneau
- État conservé en session, pour un visiteur non authentifié

**Exclu** (hors de ce lot, à traiter séparément le cas échéant)
- Passer commande, formulaire client, tables `orders` / `order_items`
- Écran admin de suivi des commandes, statuts
- Paiement, facture
- Persistance du panier entre appareils ou après expiration de session
- Rendre `todayOrders` réel dans le dashboard

## 4. Décisions arrêtées

| Décision | Retenu | Écarté, et pourquoi |
|---|---|---|
| Stockage | Session Laravel | Tables en base : hors périmètre choisi |
| Interaction | `fetch`, sans rechargement | Formulaire POST : perdrait la recherche tapée, le filtre actif et la position de scroll |
| Affichage | Panneau latéral droit, sans voile sombre | Modale centrée : masque les produits, ce qu'on veut éviter |
| Librairie JS | JS natif (~30 lignes) | Alpine : absent du layout public, le charger pour ça seul n'est pas justifié |
| Réponse serveur | Fragment HTML rendu par Blade | JSON + rendu en JS : dupliquerait le formatage des prix, qui divergerait |
| Contenu de la session | `id => quantité` seulement | Instantané nom/prix : laisserait des paniers périmés après un changement de prix ou une suppression |
| Page `/panier` dédiée | Supprimée | Ferait double emploi avec le panneau |

### 4.1 Pourquoi ne stocker que `id => quantité`

Les noms, prix et images sont rechargés depuis la base à chaque rendu, en **une seule**
requête `whereIn`. Deux conséquences voulues :

- modifier le prix d'un produit en admin répercute le changement sur les paniers en cours ;
- supprimer un produit le fait disparaître proprement des paniers, au lieu de provoquer une
  erreur ou d'afficher une ligne fantôme.

L'hydratation **purge** de la session les identifiants absents de la base. Le panier
se répare donc de lui-même.

## 5. Architecture

### 5.1 `app/Services/Cart.php`

Encapsule toute la manipulation de la session. Enregistré en **singleton** dans
`AppServiceProvider` : l'hydratation est mémoïsée pour la durée de la requête, donc
une seule requête SQL même si `items()`, `count()` et `total()` sont appelés plusieurs
fois dans un même rendu.

```php
namespace App\Services;

final class Cart
{
    private const SESSION_KEY = 'cart';

    public function add(int $productId, int $quantity = 1): void;   // cumule si déjà présent
    public function update(int $productId, int $quantity): void;    // quantité <= 0 => retrait
    public function remove(int $productId): void;
    public function clear(): void;

    public function items(): Collection;  // produits hydratés, chacun porte quantity et subtotal
    public function count(): int;         // somme des quantités des lignes valides
    public function total(): float;       // somme des sous-totaux
    public function isEmpty(): bool;
}
```

**Règles**
- Quantité minimale 1, maximale 99 par ligne. `add` au-delà de 99 plafonne à 99.
- `items()` renvoie les produits dans l'ordre d'insertion dans le panier.
- `count()` et `total()` s'appuient sur les lignes **hydratées**, donc ignorent les produits
  supprimés de la base.

### 5.2 `app/Http/Controllers/CartController.php`

Reçoit `Cart` par injection. Chaque méthode mute le panier puis renvoie le panneau rendu.

| Méthode | Route | Effet |
|---|---|---|
| `store(Product $product)` | `POST /panier/ajouter/{product}` | ajoute 1 exemplaire |
| `update(Request, Product $product)` | `PATCH /panier/{product}` | fixe la quantité |
| `destroy(Product $product)` | `DELETE /panier/{product}` | retire la ligne |
| `clear()` | `DELETE /panier` | vide le panier |

Routes publiques, sans middleware, cohérentes avec le reste du menu. Nommées
`panier.*`. Le route-model binding implicite renvoie 404 sur un produit inexistant.

`update` valide : `quantity` requis, entier, `min:0`, `max:99`.

**Toutes** les méthodes renvoient le même fragment : `view('cart._drawer')`.

### 5.3 `resources/views/cart/_drawer.blade.php`

Le contenu du panneau — et rien d'autre. Son élément racine porte le compteur, ce qui
évite un aller-retour JSON pour mettre à jour le badge :

```blade
<div id="cart-drawer-content" data-cart-count="{{ $cartCount }}">
```

Contenu : une ligne par produit (image miniature, nom, boutons − / quantité / +,
sous-total, bouton retirer), puis le total, puis les boutons « Vider » et « Continuer
mes achats ». Si le panier est vide : « Votre panier est vide ».

Format monétaire identique à l'existant (`menu/index.blade.php:61`) :
`number_format($valeur, 0, ',', ' ') . ' Ar'`.

### 5.4 `AppServiceProvider`

- Enregistre `Cart` en singleton.
- Un **view composer** sur `layouts.menu` et `cart._drawer` fournit `$cartItems`,
  `$cartCount` et `$cartTotal`. Sans lui, il faudrait passer ces variables depuis
  `MenuController` **et** `CartController`, avec le risque d'en oublier un.

### 5.5 `layouts/menu.blade.php`

Modifications :
- ajout de `<meta name="csrf-token" content="{{ csrf_token() }}">` ;
- badge `#cart-badge` dans la navbar, à côté du lien « Menu », masqué si le panier est vide ;
- balisage du panneau `#cart-drawer` en fin de `<body>`, contenant `@include('cart._drawer')` ;
- bloc `<script>` du panier (~30 lignes).

Le panneau vit dans le **layout**, pas dans `menu/index`, afin d'être présent aussi bien
sur `/menu` que sur `/menu/category/{id}`.

### 5.6 Comportement de l'interface

- **Ouverture** : à chaque ajout, et au clic sur le badge. Le badge ne déclenche aucune
  requête : le panneau est déjà rendu côté serveur au chargement de la page, et les
  mutations le tiennent à jour en place. Il n'y a donc pas de route de lecture.
- **Fermeture** : bouton ✕, touche Échap, ou clic hors du panneau.
- **Animation** : `translate-x-full` → `translate-x-0`, `transition-transform duration-300`.
- **Dimensions** : `w-96` à partir de `sm:`, pleine largeur en dessous.
- **Pas de voile sombre.** Les produits restent lisibles et cliquables pendant que le
  panneau est ouvert — c'est l'exigence centrale.
- **Retour visuel** : le bouton passe à « ✓ Ajouté » pendant 1 s, puis reprend son libellé.
- **Accessibilité** : `role="dialog"`, `aria-label="Panier"`, `aria-hidden` synchronisé
  avec l'état ouvert/fermé.

### 5.7 Échanges JS ↔ serveur

Chaque action envoie un `fetch` avec l'en-tête `X-CSRF-TOKEN` lu depuis la balise meta,
puis remplace `#cart-drawer-content` par le HTML reçu et recopie son `data-cart-count`
dans `#cart-badge`. Aucun JSON, aucune reconstruction de HTML côté client.

## 6. Cas limites

| Situation | Comportement attendu |
|---|---|
| Produit supprimé en admin alors qu'il est dans un panier | Ligne retirée silencieusement à l'hydratation ; total recalculé |
| Prix modifié en admin | Le panier reflète le nouveau prix au rendu suivant |
| Quantité mise à 0 via `update` | Ligne retirée |
| Quantité demandée > 99 | Plafonnée à 99 |
| Ajout d'un produit déjà au panier | Quantité cumulée, pas de ligne en double |
| `POST` sur un `{product}` inexistant | 404 par route-model binding |
| Session expirée (`SESSION_LIFETIME=120`) | Panier vide, aucune erreur |
| JavaScript désactivé | Le bouton reste inerte — limite assumée du choix « sans rechargement » |

## 7. Tests

**Environnement de test.** Les tests tournent sur PostgreSQL, base `snackn_gasy_test`,
séparée de `snackn_gasy` — décision du 2026-08-28, pour tester sur le même moteur qu'en
production. `phpunit.xml` ne surcharge que `DB_CONNECTION` et `DB_DATABASE` ; hôte,
utilisateur et mot de passe sont hérités de `.env`, ce qui évite de versionner le mot de
passe. La base doit exister au préalable :

```bash
sudo -u postgres psql -c "CREATE DATABASE snackn_gasy_test OWNER snackn;"
```

`RefreshDatabase` y recrée les tables à chaque exécution ; les données de `snackn_gasy`
ne sont jamais touchées.

**`tests/Unit/CartTest.php`**
- ajout d'un produit, puis d'un second
- ajout du même produit deux fois : quantité cumulée, une seule ligne
- `update` à 0 retire la ligne ; `update` à 150 plafonne à 99
- `remove`, `clear`
- `count()` et `total()` sur un panier à plusieurs lignes
- produit supprimé de la base : exclu de `items()`, de `count()` et de `total()`

**`tests/Feature/CartTest.php`**
- `POST /panier/ajouter/{product}` renvoie 200 et un HTML contenant le nom du produit
- `data-cart-count` reflète la quantité totale
- `PATCH`, `DELETE` ligne, `DELETE` panier
- 404 sur un produit inexistant
- `quantity` non entier ou négatif : 422
- le panier d'une session ne fuit pas dans une autre

## 8. Fichiers touchés

**Nouveaux**
- `app/Services/Cart.php`
- `app/Http/Controllers/CartController.php`
- `resources/views/cart/_drawer.blade.php`
- `tests/Unit/CartTest.php`, `tests/Feature/CartTest.php`

**Modifiés**
- `resources/views/layouts/menu.blade.php` — meta CSRF, badge, panneau, script
- `resources/views/menu/index.blade.php` — le bouton devient actif
- `routes/web.php` — groupe `panier.*`
- `app/Providers/AppServiceProvider.php` — singleton `Cart` + view composer

**Aucune migration.** Aucun changement de schéma.

# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Projet

SNACK'N GASY — application Laravel 12 de gestion de menu pour un fast-food malagasy. Deux faces :
un back-office admin (CRUD catégories/produits) et un menu public consultable sans authentification.
Le code, les libellés d'UI et les messages flash sont **en français** — garder cette langue.

## Commandes

```bash
composer setup                  # install + .env + key + migrate + npm install + build (première mise en place)
composer dev                    # serve + queue:listen + pail (logs) + vite, en parallèle
php artisan serve               # backend seul (http://127.0.0.1:8000)
npm run dev                     # Vite en watch (obligatoire sinon @vite échoue tant que public/build n'existe pas)
npm run build

composer test                   # config:clear puis artisan test
php artisan test --filter=RegistrationTest          # un fichier de test
php artisan test --filter='test_users_can_authenticate'   # un seul test
php artisan test tests/Feature/ProfileTest.php

./vendor/bin/pint               # formatage PHP (Pint est en require-dev, aucun script composer ne l'appelle)
php artisan migrate:fresh --seed
php artisan storage:link        # requis : les images produits sont servies via asset('storage/...')
```

**Base PostgreSQL** (`pgsql`, base `snackn_gasy`, rôle `snackn`). Le serveur doit tourner (`pg_isready`).
Recréer le rôle et la base depuis zéro (demande sudo) :

```bash
sudo -u postgres psql -c "CREATE ROLE snackn LOGIN PASSWORD 'snackn';" \
                     -c "CREATE DATABASE snackn_gasy OWNER snackn;"
```

⚠️ `phpunit.xml` fait tourner les tests sur SQLite `:memory:` — l'extension `pdo_sqlite` doit donc être
installée en plus de `pdo_pgsql` (`sudo apt install php8.5-sqlite3`), sinon tout test touchant la base
échoue sur `could not find driver`.

## Architecture

**Routage** (`routes/web.php`) — trois zones :
- Public : `/` et `/menu` → `MenuController@index`, `/menu/category/{id}` → `@filter`. Aucun middleware.
- Admin : groupe `prefix('admin')->name('admin.')` avec `Route::resource` pour categories et products.
- Auth : Breeze, tout `routes/auth.php` inclus tel quel + `/profile`.

**Rôles.** `users.role` (string, défaut `client`, migration `2026_02_03_085011`), `User::isAdmin()`, et
`AdminMiddleware` aliasé `'admin'` dans `bootstrap/app.php`.
⚠️ **Le groupe de routes `/admin` n'applique actuellement ni `auth` ni `admin`** — les CRUD sont ouverts à tous.
L'alias existe mais n'est jamais utilisé. À corriger avant toute mise en ligne :
`Route::prefix('admin')->middleware(['auth','admin'])->name('admin.')`.

**Modèles.** `Category hasMany Product`, `Product belongsTo Category`. La FK `products.category_id` est en
`onDelete('restrict')`, doublée d'un garde applicatif dans `CategoryController@destroy` (refus + flash `error`
si la catégorie contient des produits).

**Controllers admin.** Validation inline via `$request->validate()` (pas de FormRequest hors Breeze),
route-model binding implicite, retour systématique en `redirect()->route(...)->with('success'|'error', ...)`.
Les images produits sont stockées sur le disque `public` sous `products/`, et l'ancienne image est supprimée
via `Storage::disk('public')->delete()` lors d'un update/destroy.

**Vues Blade — deux systèmes cohabitent, ne pas les mélanger :**
- Le code métier utilise l'héritage classique `@extends` / `@section('content')` avec `layouts/admin.blade.php`
  (navbar orange + rendu des flash `success`/`error`) et `layouts/menu.blade.php` (navbar + bannière publique).
- Les vues Breeze (`auth/`, `profile/`) utilisent les composants `<x-app-layout>` / `<x-guest-layout>`
  (`app/View/Components/`) et les composants UI de `resources/views/components/`.

**Front.** Tailwind v3 compilé par PostCSS (`postcss.config.js`), pas par `@tailwindcss/vite` — ce paquet v4 est
présent dans `package.json` mais inutilisé ; ne pas l'activer sans migrer la config. Entrées Vite :
`resources/css/app.css` et `resources/js/app.js` (Alpine). Palette orange (`orange-600`) sur fond `gray-100`.
La recherche produit du menu est en JS côté client (filtrage des `.product-card` via `data-name`).

## Points connus

- `DashboardController` importe `App\Models\Order`, modèle inexistant : les commandes ne sont pas implémentées,
  `todayOrders` est câblé en dur à `0`. L'import ne casse rien tant qu'`Order` n'est pas instancié.
- `/dashboard` (route Breeze post-login/register) redirige vers `/` ; l'admin doit passer par `/admin/dashboard`.
- Deux fichiers parasites à la racine (`role` et `er->role;`) sont des sorties de tinker commitées par accident.
- Aucun test ne couvre le domaine métier : `tests/Feature/` ne contient que le scaffolding Breeze.
- `UserSeeder` (appelé par `DatabaseSeeder`) crée les deux comptes de travail en `updateOrCreate` sur
  l'email, donc rejouable sans doublon : `lolobontolo@gmail.com` (role `admin`) et `usertest@gmail.mg`
  (role `client`).

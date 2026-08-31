# 🍔 SNACK'N GASY

**SNACK'N GASY** est une application web de gestion et de présentation de menu pour un fast-food malagasy.
Un **administrateur** gère les catégories, les produits et les commandes ; les **clients** consultent le
menu, remplissent un panier et passent commande sans avoir à créer de compte.

---

## ✨ Fonctionnalités

### 👥 Côté client

- Page d'accueil et menu, consultables sans authentification
- Filtrage des produits par catégorie
- Recherche instantanée dans le menu
- **Panier** en panneau latéral : ajout sans rechargement de page, quantités, total, compteur dans la
  barre de navigation. Les produits restent visibles pendant la consultation du panier
- **Passage de commande** : nom, téléphone, livraison à domicile ou retrait sur place
- **Paiement déclaré** : MVola, Orange Money, Airtel Money ou espèces
- **Suivi de commande** par un lien privé, conservable en favori
- Interface responsive

### 👨‍💼 Côté admin

- Tableau de bord avec le nombre de catégories, de produits et de commandes du jour
- Gestion des catégories (CRUD)
- Gestion des produits (CRUD, avec image)
- **Gestion des commandes** : liste, détail, vérification de la référence de paiement, avancement du
  statut (`reçue` → `en préparation` → `prête` → `terminée`, ou `annulée`)
- Accès protégé : authentification requise, et rôle `admin` obligatoire

---

## 🛠️ Technologies

- **Laravel 12** · **PHP 8.5**
- **PostgreSQL**
- **Tailwind CSS v3** compilé par PostCSS
- **Vite** · **Blade** · JavaScript natif
- **PHPUnit** — 105 tests

---

## 🚀 Installation

### 1. Récupérer le projet

```bash
git clone https://github.com/lolobontolo/snackn-gasy.git
cd snackn-gasy
composer install
npm install
cp .env.example .env
php artisan key:generate
```

### 2. Créer la base PostgreSQL

Le serveur doit tourner (`pg_isready`). La commande demande les droits administrateur :

```bash
sudo -u postgres psql \
  -c "CREATE ROLE snackn LOGIN PASSWORD 'snackn';" \
  -c "CREATE DATABASE snackn_gasy OWNER snackn;" \
  -c "CREATE DATABASE snackn_gasy_test OWNER snackn;"
```

`snackn_gasy_test` est la base des tests. Elle est séparée pour que les tests ne touchent jamais aux
données de développement.

### 3. Renseigner le `.env`

```dotenv
DB_CONNECTION=pgsql
DB_DATABASE=snackn_gasy
DB_USERNAME=snackn
DB_PASSWORD=snackn

# Comptes créés par le seeder
ADMIN_PASSWORD=votre_mot_de_passe_admin
USER_PASSWORD=votre_mot_de_passe_client

# Numéros de réception des paiements. Un mode laissé vide
# n'est ni proposé au client ni accepté à la validation.
# Un numéro contenant des espaces doit être entre guillemets,
# sinon dotenv refuse de lire tout le fichier.
MVOLA_NUMBER="+261 34 12 345 67"
ORANGE_MONEY_NUMBER=
AIRTEL_MONEY_NUMBER=
```

Le seeder **refuse de s'exécuter** si `ADMIN_PASSWORD` ou `USER_PASSWORD` est vide : le dépôt est
public, aucun mot de passe par défaut n'est donc câblé dans le code.

### 4. Migrer, peupler, lancer

```bash
php artisan migrate --seed
php artisan storage:link   # requis : les images produits passent par asset('storage/...')
npm run build
composer dev               # serveur + queue + logs + Vite en parallèle
```

- Client : http://127.0.0.1:8000
- Admin : http://127.0.0.1:8000/admin/dashboard

⚠️ Après chaque `git pull` apportant de nouvelles migrations, relancer `php artisan migrate`. Les tests
ne le signalent pas : ils tournent sur leur propre base.

---

## 🧪 Tests

```bash
php artisan test                                   # toute la suite
php artisan test --filter=CheckoutStoreTest        # un fichier
./vendor/bin/pint                                  # formatage PHP
```

---

## 📂 Structure

```
app/
├── Http/Controllers/        MenuController, CartController, CheckoutController
│   └── Admin/               CategoryController, ProductController, OrderController
├── Models/                  Category, Product, Order, OrderItem, User
├── Services/Cart.php        panier en session
└── Http/Middleware/         AdminMiddleware
resources/views/
├── menu/                    menu public
├── cart/_drawer.blade.php   panneau du panier
├── checkout/                formulaire de commande et suivi
├── admin/                   back-office
└── layouts/                 menu (public) et admin
config/snack.php             modes de paiement, alimentés par le .env
routes/web.php
database/migrations/
docs/superpowers/            spécifications et plans d'implémentation
```

---

## 🔭 Évolutions possibles

- Intégration réelle d'une API Mobile Money (nécessite un contrat marchand avec l'opérateur)
- Impression d'un ticket de cuisine
- Filtres et statistiques de vente
- Notification du client par SMS

---

## 👨‍💻 Auteur

**MANOHISOA Jean Angelos**
Développeur Web — Laravel / Tailwind / Node.js
Contact : +261 32 28 415 58

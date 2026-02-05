# 🍔 SNACK'N GASY

**SNACK'N GASY** est une application web de gestion et de présentation de menu pour un fast-food malagasy.  
Elle permet à un **administrateur** de gérer les catégories et les produits, et aux **clients** de consulter le menu facilement.

---

## ✨ Fonctionnalités

### 👨‍💼 Côté Admin
- Tableau de bord (Dashboard)
- Gestion des catégories (CRUD)
- Gestion des produits (CRUD)
- Interface moderne **100% Tailwind CSS**
- Authentification sécurisée
- Statistiques :
  - Total catégories
  - Total produits
  - Commandes du jour (prévu)

### 👥 Côté Client
- Page d’accueil attractive
- Affichage du menu
- Filtrage des produits par catégorie
- Interface simple, rapide et responsive

---

## 🛠️ Technologies utilisées

- **Laravel 12**
- **PHP 8.3**
- **Tailwind CSS**
- **Vite**
- **SQLite** (par défaut, modifiable)
- **Blade Templates**

---

## 📂 Structure du projet

app/
├── Http/Controllers
├── Models
resources/
├── views
│ ├── admin
│ ├── client
│ └── layouts
└── css
routes/
├── web.php
database/
├── migrations


---

## 🚀 Installation

### Cloner le projet
```bash
git clone https://github.com/votre-compte/snackn-gasy.git
cd snackn-gasy
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
npm run dev
Client : http://127.0.0.1:8000
Admin : http://127.0.0.1:8000/admin

### Évolutions prévues
Gestion des commandes
Paiement
Impression de facture
Statistiques avancées

👨‍💻 Auteur

MANOHISOA Jean Angelos 
Contact : +261 32 28 415 58
Développeur Web – Laravel / Tailwind / Node.js

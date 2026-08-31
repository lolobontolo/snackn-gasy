# Paiement en ligne MVola et Orange Money — SNACK'N GASY

**Date :** 2026-08-28
**Statut :** design validé, prêt pour le plan d'implémentation
**Prérequis :** le lot commande et paiement, livré par `2026-08-28-commande-paiement-design.md`

## 1. Contexte

Le lot précédent a livré un paiement **déclaré** : le client envoie l'argent depuis son téléphone
vers le numéro du snack, saisit la référence reçue par SMS, et l'administrateur la vérifie à la main.
Ça fonctionne, mais le site ne déclenche rien.

L'objectif est que le site **initie** le paiement : le client valide sur son téléphone et la commande
se marque payée sans intervention humaine.

### 1.1 Ce qui bloque, et qui n'est pas du code

Les deux opérateurs exigent un **contrat marchand signé** — ce n'est pas une clé qu'on obtient en
s'inscrivant en ligne.

- **Orange Money Web Payment** couvre Madagascar. Il faut un compte marchand Orange Money et une
  conformité KYA (*Know Your Agent*), obtenus auprès de l'opérateur local.
- **MVola** expose un portail développeur et des API de paiement marchand, avec un bac à sable.

Le projet n'a aujourd'hui **aucun** de ces accès. La décision retenue : construire l'intégration
complète en mode démonstration, et faire les démarches le jour où un vrai client encaisse.

## 2. Objectif

Un site de démonstration qui montre un vrai parcours de paiement en ligne pour MVola et Orange Money,
bâti sur une architecture que l'arrivée des identifiants réels n'obligera pas à refondre.

## 3. Périmètre

**Inclus**
- Une abstraction de passerelle de paiement, avec un pilote de démonstration
- Une table `payments` retraçant chaque tentative
- L'écran d'attente, le panneau de démonstration, les écrans de résultat
- La possibilité de réessayer un paiement échoué
- Le contrat documenté qu'un pilote réel devra implémenter

**Exclu**
- **Les pilotes `MVolaDriver` et `OrangeMoneyDriver`** — voir §4, c'est une exclusion délibérée
- Le remboursement, le paiement partiel, les paiements récurrents
- La réconciliation comptable, l'export vers un logiciel de caisse

## 4. Décision : ne pas écrire les pilotes réels maintenant

Sans accès au portail, ni les URL, ni la forme des charges utiles, ni le mode d'authentification ne
peuvent être vérifiés. Écrire ces classes produirait du code **plausible, non testable et d'apparence
finie** — pire que pas de code, parce qu'il inspire une confiance qu'il ne mérite pas, et qu'il faudra
de toute façon le relire ligne à ligne le jour des vrais accès.

Ce lot livre donc l'interface, le pilote de démonstration, et un contrat écrit. Ajouter un pilote réel
sera **une classe à écrire**, sans toucher au reste.

## 5. Décisions arrêtées

| Décision | Retenu | Écarté, et pourquoi |
|---|---|---|
| Confirmation en démo | Panneau à trois issues : payé, refusé, expiré | Confirmation automatique : ne démontrerait jamais un échec, et le code cesserait de les traiter |
| Sort du paiement déclaré | Remplacé pour MVola et Orange | Coexistence : double les chemins ; bascule automatique : logique fragile |
| Espèces | Inchangé, payé à la remise | — |
| État des tentatives | Table `payments` dédiée | Colonnes sur `orders` : écraserait l'historique des tentatives |
| Source de vérité du paiement | `orders.paid_at`, inchangé | Un nouveau champ : dupliquerait une information déjà fiable |
| Pages opérateur simulées | Écran aux couleurs du snack, marqué « démonstration » | Imiter l'interface d'Orange ou de Telma : hors de question, même en démo |

### 5.1 Les deux opérateurs n'ont pas la même forme

C'est la contrainte qui structure l'abstraction.

- **MVola** est **asynchrone sans redirection** : le serveur appelle l'API, le téléphone du client
  sonne, il saisit son PIN, et l'opérateur rappelle le serveur sur une URL de notification. Le client
  reste sur la page du snack pendant toute la séquence.
- **Orange Money Web Payment** procède par **redirection** : le serveur crée le paiement, le client
  part sur une page hébergée par Orange, s'authentifie avec un mot de passe temporaire obtenu par
  USSD, puis revient sur une URL de retour.

Une interface unique doit donc pouvoir répondre deux choses : « reste ici, je te préviendrai » ou
« envoie le client à cette adresse ». C'est l'objet de l'objet `Instruction`.

### 5.2 Pourquoi `orders.paid_at` reste la source de vérité

Le lot précédent a séparé deux axes : `status` pour l'avancement en cuisine, `paid_at` pour le
paiement. Ce lot n'ajoute pas de troisième axe : un paiement réussi remplit `paid_at`, exactement
comme le faisait la confirmation manuelle. Le back-office, la page de suivi et le badge « Non payée »
continuent de fonctionner sans modification.

## 6. Architecture

### 6.1 L'abstraction

```php
namespace App\Services\Paiement;

interface PasserellePaiement
{
    public function nom(): string;

    /** Démarre le paiement chez l'opérateur et dit quoi faire du client. */
    public function initier(Payment $paiement): Instruction;

    /** Renvoie l'un des Payment::STATUTS. */
    public function verifier(Payment $paiement): string;
}
```

`Instruction` est un objet-valeur à deux formes, construit par fabrique :

```php
Instruction::attente();                  // le client reste sur la page d'attente
Instruction::redirection(string $url);   // le client part chez l'opérateur
```

`PaiementManager` résout le pilote depuis `config('snack.paiement_driver')`. Un seul pilote est
livré : `DemoDriver`.

Deux clés de configuration sont ajoutées à `config/snack.php` :

```php
'paiement_driver' => env('PAIEMENT_DRIVER', 'demo'),
'modes_en_ligne' => ['mvola', 'orange_money'],
```

`.env.example` documente `PAIEMENT_DRIVER=demo`. `modes_en_ligne` n'est pas configurable par
l'environnement : c'est une propriété du code, pas du déploiement.

### 6.2 Table `payments`

| Colonne | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `order_id` | foreignId, `cascadeOnDelete` | |
| `token` | string(32), unique, index | Clé de route, non énumérable |
| `payment_method` | string | `mvola` ou `orange_money` — le mode choisi par le client |
| `driver` | string | Le pilote qui a traité la tentative (`demo`, plus tard `mvola`) |
| `external_id` | string, nullable | La référence de l'opérateur |
| `status` | string | `en_attente`, `reussi`, `echoue`, `expire` |
| `amount` | decimal(10,2) | Figé à l'initiation |
| `expires_at` | timestamp | Initiation + 10 minutes |
| `payload` | json, nullable | Réponse brute de l'opérateur, pour le débogage |
| `timestamps` | | |

`payment_method` et `driver` sont distincts à dessein : en démonstration, le client choisit MVola
(`payment_method = mvola`) alors que c'est le pilote de démonstration qui traite (`driver = demo`).
L'écran doit afficher « MVola », pas « demo ».

`Payment::getRouteKeyName()` renvoie `token`, pour les mêmes raisons que la page de suivi des
commandes : une URL numérotée serait énumérable.

### 6.3 Parcours

1. Le client valide le formulaire de commande avec `mvola` ou `orange_money`.
2. `CheckoutController::store()` crée la commande comme aujourd'hui, vide le panier, puis — le mode
   étant en ligne — redirige vers `paiement.initier` au lieu de la page de suivi.
3. `PaymentController::initier()` crée une ligne `payments` en `en_attente`, demande une `Instruction`
   au pilote, et applique : page d'attente, ou redirection.
4. La page d'attente interroge `paiement.statut` toutes les deux secondes. Cette route renvoie un
   **fragment HTML** portant `data-statut`, que le JavaScript remplace — exactement le motif du
   panneau du panier. Aucune réponse JSON n'est introduite, le projet n'en produit nulle part.
5. La notification — le panneau de démonstration ici, l'opérateur plus tard — passe la tentative en
   `reussi`, `echoue` ou `expire`. En cas de succès, `orders.paid_at` est renseigné.
6. Dès que le statut quitte `en_attente`, la page d'attente envoie le client vers le suivi de commande.

### 6.4 Le panneau de démonstration emprunte le vrai chemin

Le panneau **n'écrit pas en base directement**. Ses trois boutons appellent le même service de
confirmation que la notification d'opérateur appellera plus tard. Le code qui marque une commande
payée est donc réellement exercé par la démonstration, jamais contourné.

Deux garde-fous :

- La route du panneau n'est enregistrée que si `config('snack.paiement_driver') === 'demo'`.
- `PaiementManager::verifierGardeFou()` lève une exception si le pilote `demo` est actif avec
  `APP_ENV=production`, et `AppServiceProvider::boot()` l'appelle au démarrage. La vérification vit
  dans une méthode appelable pour être testable : monter une application en environnement `production`
  dans un test est possible mais lourd, et testerait le harnais plutôt que la règle. Une démonstration qui marque des commandes payées ne doit pas pouvoir tourner
  en production par oubli d'une variable.

### 6.5 Honnêteté de l'écran

L'écran d'attente porte un bandeau permanent : **« DÉMONSTRATION — aucun argent n'est débité »**,
présent tant que le pilote est `demo`. L'écran reprend la charte du snack (`orange-600`) et
**n'imite ni les couleurs ni la mise en page** des interfaces d'Orange ou de Telma.

### 6.6 Réessayer

Depuis la page de suivi, une commande non payée dont le mode est en ligne propose « Réessayer le
paiement ». Cela crée une **nouvelle** ligne `payments` ; les tentatives précédentes restent en base.
C'est la raison d'être de la table.

Une tentative encore `en_attente` et non expirée est réutilisée plutôt que dupliquée, pour qu'un
double-clic ne crée pas deux tentatives.

### 6.7 Ce que le paiement en ligne retire

Pour `mvola` et `orange_money` :

- le champ « référence de la transaction » disparaît du formulaire, ainsi que sa règle de validation.
  Ces deux modes étaient les seuls à l'exiger : le champ disparaît donc **entièrement**, il ne reste
  pour aucun mode ;
- le bloc d'instructions « Envoyez X Ar au … » est remplacé par « Vous validerez le paiement sur
  votre téléphone » ;
- le bouton « Confirmer le paiement » de l'écran admin ne s'affiche plus que pour les espèces.

La colonne `orders.payment_reference` est **conservée** : les commandes déjà passées la portent.

## 7. Contrat d'un pilote réel

À écrire le jour des accès. Un pilote réel doit :

1. **S'authentifier** — obtenir et mettre en cache un jeton d'accès, en respectant sa durée de vie.
2. **Initier** — appeler l'API de l'opérateur avec le montant, le numéro du client et une référence
   unique ; stocker l'identifiant renvoyé dans `external_id` ; renvoyer `Instruction::attente()`
   pour MVola, `Instruction::redirection($url)` pour Orange.
3. **Recevoir la notification** — exposer une route de rappel, **vérifier la signature ou le secret**
   de l'opérateur avant toute écriture, retrouver la tentative par `external_id`, puis appeler le
   même service de confirmation que le panneau de démonstration.
4. **Vérifier** — interroger l'API sur demande, pour les cas où la notification s'est perdue.

Le pilote ne touche jamais `orders` : il renvoie un statut, le service de confirmation s'occupe du
reste. Cette frontière est ce qui permet d'ajouter un opérateur sans relire le domaine.

## 8. Cas limites

| Situation | Comportement attendu |
|---|---|
| Le client ferme l'onglet pendant l'attente | La tentative reste `en_attente` puis expire ; la commande reste impayée et l'admin la voit ainsi |
| Notification reçue deux fois | La seconde est sans effet : une tentative déjà `reussi` n'est pas retraitée |
| Notification pour une tentative expirée | Refusée, et journalisée |
| Double-clic sur « Payer » | Réutilise la tentative en cours si elle n'a pas expiré |
| Paiement refusé | La page de suivi propose de réessayer |
| `paid_at` déjà rempli | Une nouvelle tentative réussie ne l'écrase pas |
| Pilote `demo` avec `APP_ENV=production` | L'application refuse de démarrer |
| Mode espèces | Ne passe jamais par ce parcours |

## 9. Tests

Base PostgreSQL `snackn_gasy_test`.

**`DemoDriver` et `PaiementManager`** — le pilote renvoie une attente ; le gestionnaire résout le
pilote configuré et échoue clairement sur un pilote inconnu.

**Service de confirmation** — passage en `reussi` renseignant `paid_at` ; en `echoue` le laissant
nul ; une seconde notification `reussi` n'écrase pas le `paid_at` initial ; une tentative expirée
refuse la confirmation.

**Parcours** — une commande MVola redirige vers l'attente au lieu du suivi ; une commande en espèces
va directement au suivi ; le panneau de démonstration mène la commande à l'état payé ; le refus
laisse la commande impayée ; réessayer crée une seconde ligne `payments` ; un double-clic n'en crée
pas deux.

**Garde-fous** — la route du panneau est absente quand le pilote n'est pas `demo` ; le démarrage
échoue si `demo` est actif en production.

**Formulaire** — le champ référence a disparu pour MVola et Orange ; l'écran admin n'offre plus le
bouton de confirmation pour ces modes.

## 10. Fichiers touchés

**Nouveaux** — migration `payments` ; modèle `Payment` et sa factory ; `App\Services\Paiement\`
(`PasserellePaiement`, `Instruction`, `DemoDriver`, `PaiementManager`, `ConfirmationPaiement`) ;
`PaymentController` ; vues `paiement/attente`, `paiement/resultat` ; tests.

**Modifiés** — `CheckoutController` (aiguillage vers le paiement) ; `checkout/create.blade.php`
(retrait du bloc référence) ; `checkout/show.blade.php` (bouton réessayer) ;
`admin/orders/show.blade.php` (confirmation manuelle réservée aux espèces) ; `config/snack.php`
(pilote et liste des modes en ligne) ; `AppServiceProvider` (garde-fou de démarrage) ;
`routes/web.php` ; `.env.example`.

**Aucune modification** de `Order`, `OrderItem`, du panier, ni du menu.

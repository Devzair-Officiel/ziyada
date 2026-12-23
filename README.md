# 🌿 Ziyada — e-commerce bien-être (ziyada.fr)

Boutique en ligne **B2C** de produits bien-être naturels (huile de nigelle, gélules, gummies, savons, shilajit, déodorants), développée avec **Symfony** : performance, sécurité, SEO et visibilité dans les IA (GEO).

📚 **Documentation**
- [`CLAUDE.md`](CLAUDE.md) — instructions et règles de travail du projet
- [`docs/PLAN.md`](docs/PLAN.md) — **plan et avancement**
- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — architecture technique
- [`docs/PRODUIT-ET-THEME.md`](docs/PRODUIT-ET-THEME.md) — marque, catalogue, thème, conformité des textes
- Autres guides techniques (SEO, mise en production, cron, Colissimo, sauvegardes…) dans [`docs/`](docs/)

---

## 🧱 Stack technique

- **Backend** : Symfony 7.4 LTS
- **ORM** : Doctrine
- **Base de données** : PostgreSQL
- **Templates** : Twig
- **Admin** : EasyAdmin
- **Infrastructure** : Docker (environnement de développement)

---

## 🗂️ Organisation générale

- `src/Controller` : Controllers HTTP (navigation + rendu).
- `src/Entity` : Entités Doctrine (Product, Category, Page, Setting…).
- `src/Repository` : Accès aux données et requêtes spécialisées.
- `src/Storefront` : Logique storefront (layout globals, cache, perf).
- `src/Twig` : Extensions Twig (variables globales, helpers).
- `templates/` : Templates Twig (layout, pages, partials).

---

Lancer des commande :
  composer test      # lance les tests PHPUnit
  composer analyse   # PHPStan niveau 5


Taille idéale à uploader : 1200 * 1200 px minimum, format carré ou proche du carré
---

## 🧭 Données globales du layout (header / footer)

Les données communes au site public (header, footer, menus, paramètres généraux) sont fournies via des **variables globales Twig**, sans dépendre des controllers.

### Principe
- Centralisation dans `StorefrontGlobalsProvider`
- Exposition automatique à Twig via `StorefrontGlobalsExtension`
- Cache taggable (invalidation auto via Doctrine listeners)
- **Aucune donnée publique en session**
- **Aucune entité Doctrine en cache** (tableaux scalaires uniquement)

### Variables Twig disponibles (partout)
- `globalSetting` : réglages de la boutique (nom, contact, réseaux sociaux, copyright…)
- `globalCategories` : toutes les catégories (titre, slug), par ordre de création (en-tête, pied de page)
- `globalFooterPageSlugs` : parmi les 4 pages fixes du pied de page (`StorefrontGlobalsProvider::FOOTER_PAGE_SLUGS`), celles qui existent

Exemple :
```twig
{% if globalSetting %}
  {{ globalSetting.website_name }}
{% endif %}
```

En local, Stripe ne peut pas appeler directement notre serveur (localhost, Docker, réseau privé).
Donc stripe listen doit tourner en permanence pendant les tests de paiement.
```bash
stripe listen --forward-to https://localhost/webhooks/stripe --skip-verify
```

---

## 🐳 Commandes utiles (Docker)

### Démarrer en local

**Prérequis** : Docker avec Compose v2. **Aucun PHP n'est nécessaire sur la machine** : tout passe par le conteneur `php`. Ports utilisés sur l'hôte : 80 et 443 (TCP et UDP), 5434 (PostgreSQL), 1025 et 8025 (Mailpit).

**1. Préfixe des images** : rien à faire. L'image s'appelle `ziyada-app-php` : le préfixe `ziyada-` est la valeur par défaut de `IMAGES_PREFIX` dans `compose.yaml` et `compose.override.yaml` (`${IMAGES_PREFIX:-ziyada-}`), appliquée aussi par `docker buildx bake`. Pour un autre nom, exporter un autre préfixe dans le shell, qui l'emporte :

```bash
export IMAGES_PREFIX=autre-    # image autre-app-php
```

Un préfixe exporté vide redonne `ziyada-`, pas le nom générique `app-php`. Compose lit cette variable dans le shell ou dans le `.env` du projet, **pas** dans `.env.dev.local`.

**2. Variables locales `.env.dev.local`** (ignoré par git, ne jamais le commiter). Il est lu en dev par les services `php`, `messenger-worker` et `database`, et ses valeurs passent avant celles de `.env`. Il est nécessaire pour démarrer la base, inutile pour les tests et l'analyse. Exemple, **valeurs factices à remplacer** :

```dotenv
POSTGRES_DB=app
POSTGRES_USER=app
POSTGRES_PASSWORD=change-me-dev-only
DATABASE_URL=postgresql://app:change-me-dev-only@database:5432/app?serverVersion=16&charset=utf8
APP_SECRET=change-me-dev-only
MAILER_DSN=smtp://mailer:1025
```

Dans `DATABASE_URL`, l'hôte est `database` et le port 5432 (réseau Docker). Depuis la machine, PostgreSQL répond sur le port 5434.

`MAILER_DSN` pointe vers le service `mailer` de `compose.override.yaml` (Mailpit, SMTP sur le port 1025, sans authentification). Les e-mails envoyés en dev s'y arrêtent et se lisent sur http://localhost:8025. Sans cette ligne, `MAILER_DSN` reste vide (`.env`) et `/contact` répond en erreur 500.

**3. Premier lancement : tests et analyse (sans base)**

```bash
docker compose build
docker compose run --rm init-perms    # droits du volume var/ : une fois, puis après chaque « down -v »
docker compose run --rm --no-deps --entrypoint= php composer install
docker compose run --rm --no-deps --entrypoint= php composer test
docker compose run --rm --no-deps --entrypoint= php composer analyse
```

`--no-deps --entrypoint=` lance un conteneur ponctuel, sans base, sans `init-perms` (d'où son lancement à la main) et sans l'entrypoint. C'est l'alternative quand la stack n'est pas démarrée ; une fois démarrée, la voie normale est `docker compose exec php …` (étape 4). Sans `init-perms`, `composer install` échoue sur « Unable to create the "cache" directory ». Le message « Cannot create cache directory /.cache/composer… Proceeding without cache » est sans conséquence.

**4. Stack complète sur base neuve : schéma, données de base, premier compte**

```bash
docker compose up -d --wait
docker compose exec php php bin/console app:setting:init
docker compose exec php php bin/console app:create-user
```

`up -d --wait` enchaîne seul les étapes, dans cet ordre :

1. `init-perms` (droits des volumes), qui se termine ;
2. `php` : `composer install` si `vendor/` est vide, attente de la base, **migrations**, puis démarrage du serveur ;
3. `messenger-worker`, une fois `php` « sain » : il attend la base, sans installer ni migrer.

La commande rend la main quand `php` est sain (premier démarrage mesuré : 7 à 17 s ; tolérance de 3 min). En cas d'échec : `docker compose logs php`. L'entrypoint (`frankenphp/docker-entrypoint.sh`) est copié dans l'image : après une modification de `frankenphp/`, relancer `docker compose build`.

> **Toute base locale créée avant la migration initiale (phase 0.4) est à recréer** : sa table `doctrine_migration_versions` référence les 86 migrations héritées, supprimées du dépôt et remplacées par une migration unique. `docker compose down -v` supprime les volumes du projet : la base, mais aussi `var/` et les données de Caddy. `up` relance ensuite `init-perms` ; pour la voie sans base (étape 3), le relancer à la main.

- `app:setting:init` crée le `Setting` unique (réglages du site), sans lequel le panier, le checkout et le formulaire de contact échouent. Valeurs neutres : nom « Ziyada », devise « EUR », taux de TVA vide (lu comme 0 %), adresse, téléphone, e-mails et mentions légales vides. Relancée, elle ne modifie rien.
- `app:create-user` est interactive (e-mail, mot de passe, rôle) : choisir le rôle « Super administrateur » pour accéder aux réglages.

Puis, dans l'admin (`/admin`) :

- **Réglages** (`ROLE_SUPER_ADMIN`) : compléter le `Setting`. **L'envoi du formulaire de contact échoue tant que `email` et `emailNoReply` ne sont pas renseignés.**
- **Transporteurs** (`ROLE_ADMIN`) : créer au moins un transporteur (nom, type Manuel ou Colissimo, prix TTC, délai).
- **Modes de paiement** (`ROLE_ADMIN`) : créer un mode nommé exactement `stripe`, avec les clés Stripe **de test** (jamais de clés live en base).

#### Catalogue de démonstration (dev uniquement)

```bash
docker compose exec php php bin/console app:demo:catalog           # crée 2 catégories et 22 produits fictifs
docker compose exec php php bin/console app:demo:catalog --purge   # les supprime, avec leurs images (confirmation demandée)
```

- Pages à regarder : `/categorie/demo-huiles` (17 produits listés, donc `?page=2`) et `/categorie/demo-savons` (4 produits). La 1re catégorie réunit les cas d'affichage : nouveautés, ruptures, pause qualité, promo, sans accroche, sans contenance, titres longs, sans image, vidéo YouTube en premier média ; elle contient aussi un produit non disponible (« Huile démo Iris »), absent de la page et visible dans l'admin.
- Commande enregistrée en `dev` et `test` seulement, et refusée ailleurs. Elle ne modifie aucune donnée existante : slugs `demo-…`, produits et catégories en noindex, images `demo-…` (WebP et variantes) dans `public/assets/images/products/`.
- Un seul lancement : si le catalogue existe déjà, elle s'arrête et renvoie vers `--purge`. `--purge` ne supprime que les catégories et produits créés par la commande (liste fixe de slugs) et leurs fichiers ; un produit `demo-…` créé à la main reste.
- Aucune donnée de démonstration dans les migrations.

> ⚠️ Les commandes qui suivent sont génériques, héritées de my-commerce, et ne sont pas toutes vérifiées pour Ziyada. Pour les tests et l'analyse, suivre « Démarrer en local » ci-dessus.

### Autres commandes

> Les commandes ci-dessous supposent une stack `docker compose` et un service PHP nommé `php`.
> Si ton service s’appelle autrement (ex: `app`, `web`, `fpm`), remplace `php` par le bon nom :
> ```bash
> docker compose ps
> ```

### Démarrer / arrêter

```bash
docker compose up -d
docker compose down
```

### Rebuild (après changement Dockerfile / extensions / config)

```bash
docker compose build --no-cache
docker compose up -d
```

### Entrer dans le conteneur PHP

```bash
docker compose exec php sh
# ou bash si dispo
docker compose exec php bash
```

### Lancer des commandes Symfony (dans le conteneur)

```bash
docker compose exec php php bin/console about
docker compose exec php php bin/console cache:clear
docker compose exec php php bin/console debug:container
docker compose exec php php bin/console debug:twig
```

### Composer

```bash
docker compose exec php composer install
docker compose exec php composer update
docker compose exec php composer dump-autoload
```

### Doctrine / Base de données

```bash
docker compose exec php php bin/console doctrine:migrations:migrate
docker compose exec php php bin/console doctrine:migrations:diff
docker compose exec php php bin/console doctrine:schema:validate
```

> ⚠️ Commandes destructrices (dev uniquement) :
```bash
docker compose exec php php bin/console doctrine:database:drop --force
docker compose exec php php bin/console doctrine:database:create
docker compose exec php php bin/console doctrine:schema:update --force
```

### Fixtures (si utilisées)

```bash
docker compose exec php php bin/console doctrine:fixtures:load
```

### Tests (si PHPUnit)

```bash
docker compose exec php php bin/phpunit
# ou
docker compose exec php ./vendor/bin/phpunit
```

### Logs

```bash
docker compose logs -f
docker compose logs -f php
```

---

## ⚡ Performance & cache

- Cache applicatif Symfony avec **tags**
- Invalidation automatique lors des modifications admin
- Clés de cache **versionnées** (ex: `storefront.globals.v3.scalars`)
- Pas de requêtes globales répétées sur chaque page

---

## 🔐 Principes d’architecture

- Séparation claire des responsabilités
- Logique métier hors des templates
- Controllers légers
- Twig dédié à l’affichage

---

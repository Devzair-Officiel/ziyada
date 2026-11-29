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
- `globalSetting`
- `globalHeaderPages`
- `globalFooterPages`
- `globalMegaCategories`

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

**1. Préfixe des images**, à exporter dans chaque terminal (ou dans le profil du shell) :

```bash
export IMAGES_PREFIX=ziyada-
```

Sans ce préfixe, l'image s'appelle `app-php` et peut entrer en collision avec celle d'un autre projet. Compose lit cette variable dans le shell ou dans le `.env` du projet, **pas** dans `.env.dev.local`.

**2. Variables locales `.env.dev.local`** (ignoré par git, ne jamais le commiter). Il est lu en dev par les services `php`, `messenger-worker` et `database`, et ses valeurs passent avant celles de `.env`. Il est nécessaire pour démarrer la base, inutile pour les tests et l'analyse. Exemple, **valeurs factices à remplacer** :

```dotenv
POSTGRES_DB=app
POSTGRES_USER=app
POSTGRES_PASSWORD=change-me-dev-only
DATABASE_URL=postgresql://app:change-me-dev-only@database:5432/app?serverVersion=16&charset=utf8
APP_SECRET=change-me-dev-only
```

Dans `DATABASE_URL`, l'hôte est `database` et le port 5432 (réseau Docker). Depuis la machine, PostgreSQL répond sur le port 5434.

**3. Premier lancement : tests et analyse**

```bash
docker compose build
docker compose run --rm init-perms    # droits du volume var/ : une fois, puis après chaque « down -v »
docker compose run --rm --no-deps --entrypoint= php composer install
docker compose run --rm --no-deps --entrypoint= php composer test
docker compose run --rm --no-deps --entrypoint= php composer analyse
```

`--no-deps --entrypoint=` lance un conteneur ponctuel, sans base et sans l'entrypoint (qui attendrait la base puis lancerait les migrations). Sans `init-perms`, `composer install` échoue sur « Unable to create the "cache" directory ». Le message « Cannot create cache directory /.cache/composer… Proceeding without cache » est sans conséquence.

> ⚠️ **Limite actuelle, jusqu'à la fin de la phase 0.4** : le démarrage de la stack complète (`docker compose up -d`) sur une base neuve n'est pas encore fiable. Les services `php` et `messenger-worker` passent tous deux par l'entrypoint, qui lance `composer install` (si `vendor/` est vide) puis les migrations : les deux conteneurs le font en même temps. Les commandes `docker compose exec php …` ci-dessous ne sont donc pas encore fiables. La correction est prévue en 0.4 (voir [`docs/PLAN.md`](docs/PLAN.md)) ; `exec` redeviendra alors la voie normale.
>
> **Toute base locale créée avant la migration initiale (phase 0.4) est à recréer** : sa table `doctrine_migration_versions` référence les 86 migrations héritées, supprimées du dépôt et remplacées par une migration unique. `docker compose down -v` supprime les volumes du projet : la base, mais aussi `var/` et les données de Caddy. Relancer ensuite `init-perms` (étape 3).

**4. Base neuve : schéma, données de base, premier compte**

Tant que la limite ci-dessus vaut, la même voie que l'étape 3 (conteneur ponctuel, sans entrypoint), base démarrée seule :

```bash
docker compose up -d database
docker compose run --rm --no-deps --entrypoint= php php bin/console doctrine:migrations:migrate --no-interaction
docker compose run --rm --no-deps --entrypoint= php php bin/console app:setting:init
docker compose run --rm --no-deps --entrypoint= php php bin/console app:create-user
```

- `app:setting:init` crée le `Setting` unique (réglages du site), sans lequel le panier, le checkout et le formulaire de contact échouent. Valeurs neutres : nom « Ziyada », devise « EUR », taux de TVA vide (lu comme 0 %), adresse, téléphone, e-mails et mentions légales vides. Relancée, elle ne modifie rien.
- `app:create-user` est interactive (e-mail, mot de passe, rôle) : choisir le rôle « Super administrateur » pour accéder aux réglages.

Puis, dans l'admin (`/admin`) :

- **Réglages** (`ROLE_SUPER_ADMIN`) : compléter le `Setting`. **L'envoi du formulaire de contact échoue tant que `email` et `emailNoReply` ne sont pas renseignés.**
- **Transporteurs** (`ROLE_ADMIN`) : créer au moins un transporteur (nom, type Manuel ou Colissimo, prix TTC, délai).
- **Modes de paiement** (`ROLE_ADMIN`) : créer un mode nommé exactement `stripe`, avec les clés Stripe **de test** (jamais de clés live en base).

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

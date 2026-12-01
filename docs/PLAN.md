# Plan du projet Ziyada — avancement

> **Dernière mise à jour : 2026-11-30.** Ce document est la référence de l'avancement. Il se met à jour **à chaque tâche terminée** (case cochée + ligne dans le [journal](#journal-davancement)).
> Légende : ✅ fait · 🟡 en cours · ⬜ à faire · ❓ à décider

## 1. Vision et objectifs

Mettre en ligne **ziyada.fr**, boutique B2C de produits bien-être naturels, avec :

1. **Un e-commerce complet** : catalogue, panier, commande, paiement **Stripe**, livraison **Colissimo**, factures, e-mails, compte client, admin.
2. **Un excellent référencement** : **SEO** (Google, Bing) et **GEO** (être cité et recommandé par les IA génératives : ChatGPT, Gemini, Perplexity, Claude…).
3. **Un code robuste, sécurisé, performant et de qualité**, qui suit les bonnes pratiques (tests, analyse statique, CI, revue).

Principe directeur : **pas de date butoir, la qualité d'abord** — chaque phase doit être irréprochable avant de passer à la suivante. Le travail se fait par petits chantiers, chacun sur une branche et une PR.

## 2. Décisions prises

| Date | Décision |
|---|---|
| 2026-11-19 | Marque **Ziyada**, domaine **ziyada.fr**. Boutique B2C de produits bien-être. |
| 2026-11-19 | Code issu de `my-commerce` (Nidemiel), copié **sans historique** dans le dépôt `ziyada`. |
| 2026-11-19 | **Pas de grossiste** : module à supprimer. |
| 2026-11-19 | Modules conservés : **blog, avis clients, comparateur de produits, liste de souhaits + alertes retour en stock**, FAQ, comptes clients, connexion Google. |
| 2026-11-19 | Modules « miel » à supprimer : guide sensoriel, carnet de dégustation, fiche de dégustation (`HoneyTasting`). |
| 2026-11-19 | Livraison **France métropolitaine uniquement** au lancement. |
| 2026-11-19 | Site en **français uniquement** (architecture à garder compatible avec d'autres langues plus tard). |
| 2026-11-19 | **Pas de date de lancement** : qualité d'abord. |
| 2026-11-19 | Design **cohérent avec les étiquettes** des produits (crème/kraft, bleu nuit, or, noir). Logo à fournir plus tard. |
| 2026-11-19 | **Workflow** : branche depuis VS Code avec Claude Code, qui pousse la branche et fournit titre et description de PR ; Aurélien ouvre la PR sur GitHub et la fusionne. Planification dans le Projet Claude, une discussion par phase ou sous-phase. |
| 2026-11-26 | **CI** : les étapes migrations et `doctrine:schema:validate` sont retirées pour l'instant et seront réactivées en 0.4 sur la migration initiale propre. |
| 2026-11-26 | **Mercure** : étape CI retirée (inutilisé), sous réserve de vérification. |
| 2026-11-26 | **super-linter** supprimé ; PHP-CS-Fixer et `composer audit` seront ajoutés en phase 6. |
| 2026-11-26 | **Job CI Docker réduit à la construction de l'image** jusqu'à la migration initiale propre (0.4) : les 86 migrations héritées échouent sur base neuve (`Version20260425170426` ajoute `is_wholesale`, déjà ajoutée par `Version20260425120000`). |
| 2026-11-28 | **Symfony** : cible 7.4 LTS (support sécurité jusqu'en novembre 2029) ; migration vers la 8.4 LTS prévue à sa sortie (novembre 2027). Symfony 8.0 n'est plus maintenu. |
| 2026-11-28 | **`composer audit` en CI** avancé de la phase 6 à la fin de 0.4, après EasyAdmin et Dompdf, avec des exceptions documentées (dont `symfony/process` CVE-2026-24739, spécifique à Windows). |
| 2026-11-28 | **`composer audit` en CI** : l'exception `symfony/process` CVE-2026-24739 est retirée, `symfony/process` 7.4.24 (E3) n'étant pas concerné. |
| 2026-12-01 | **`composer audit` en CI** (remplace les deux lignes du 2026-11-28 ci-dessus) : workflow séparé `.github/workflows/audit.yaml`, job « Audit des dépendances », `composer audit --locked` avec Composer 2.11 ; valeurs par défaut de Composer, soit un échec sur tout avis de sécurité, paquet abandonné ou malveillant ; **aucune exception** (0 avis au 2026-12-01) ; pas de `--ignore-unreachable`, donc Packagist injoignable fait échouer le job. Règle d'exception : [Veille sécurité](#veille-sécurité). |
| 2026-11-29 | **Retrait du grossiste sans migration intermédiaire** : exception motivée à `CLAUDE.md` § 4 — aucune base de production, migrations héritées non rejouables sur base neuve, migration initiale propre générée depuis les entités en 0.4. Piège : sur une base déjà migrée, `faq.is_wholesale` est `NOT NULL` sans défaut ; `Faq` ne l'écrivant plus, la création d'une FAQ y échouerait. Sans objet après 0.4 ; toute base locale existante est à recréer. |
| 2026-11-29 | **Pas de redirection des anciennes URL `/grossiste-miel*`** : elles répondent 404. |
| 2026-11-29 | **Retrait de `HoneyTasting` sans migration intermédiaire** : la table `honey_tasting` et son index unique fonctionnel `uniq_honey_tasting_taster_name_ci` restent orphelins sur toute base locale existante, sans gêne ; aucune table conservée n'en dépend ; ils disparaissent avec la migration initiale propre de la 0.4. |
| 2026-11-29 | **Pas de redirection pour `/guide-sensoriel-miel` ni `/carnet-degustation-miel`** : elles répondent 404. |
| 2026-11-29 | **Retrait de `ProductLot` sans migration intermédiaire** : registre isolé, réservé à l'admin, sans appelant (`findCurrentForProduct` et `findHistoryForProduct` jamais appelées) ni lien avec le stock, le panier, la commande ou la facture ; l'action « lot courant » du CRUD mutait par GET sans CSRF. La traçabilité par lot sera conçue en phase 1 si elle est voulue. La table `product_lot` reste orpheline sur les bases locales déjà migrées jusqu'à la migration initiale, comme `honey_tasting`. |
| 2026-11-29 | **« Quality hold » conservé** (`qualityHoldLabel`, `qualityHoldReason` de `Product`) : indépendant de `ProductLot`, il met un produit en pause de vente (ajout au panier refusé). |
| 2026-11-29 | **Données de base** : une commande console idempotente créera, hors migrations, le `Setting` unique avec des valeurs neutres (0.4) ; `Carrier` et `PaymentMethod` se créent dans l'admin ; les 3 pages légales à blancs semées par les migrations héritées sont abandonnées (à rédiger en phase 3). |
| 2026-11-29 | **Migrations au démarrage** : uniquement dans le service `php` ; `messenger-worker` attend que `php` soit sain (`depends_on` avec `condition: service_healthy`) ; `init-perms` passe par `service_completed_successfully` (0.4). |
| 2026-11-29 | **Traces Mercure** : retirer les 4 emplacements listés en 0.4 ; le bloc de journalisation du `Caddyfile` (lignes 22-26) reste en place. |
| 2026-11-29 | **Chaîne de migrations** : tant qu'aucune base de production n'existe, elle peut être de nouveau aplatie (à décider en phase 7) ; après le premier déploiement en production, jamais. |
| 2026-11-30 | **URL de la fiche produit et de la FAQ** : `/produits/{slug}` à plat (exigence `[a-z0-9-]+` conservée) et `/faq` ; noms de route inchangés (`app_product_by_slug`, `app_faq`). **Pas de redirection** : `/miels/{slug}` et `/faq-miel` répondent 404. `/category/{categoryName}`, `/product/search` et `/product/get/{id}` inchangées. Pas de page `/produits` (404). |
| 2026-11-30 | **`scripts/backup.sh`, base par défaut** : `POSTGRES_USER` par défaut `postgres`, puis `POSTGRES_DB` par défaut `POSTGRES_USER`, comme l'image `postgres` (`file_env`) ; aucun nom de base de production dans le dépôt. |
| 2026-11-30 | **`scripts/backup.sh`, volumes** : chemins construits depuis `COMPOSE_PROJECT_NAME` (défaut `ziyada`, importé par `load_env`) ; **pas de `name:` dans `compose.yaml`** (il renommerait les volumes des stacks existantes). |
| 2026-11-30 | **`scripts/backup.sh`, échec bruyant** : un volume introuvable est journalisé, le script continue (copie distante du dump, rotation) puis échoue à la fin (e-mail `[BACKUP FAILED] ziyada`, sortie 1), sans message de succès. Sans rclone configuré, comportement inchangé (médias non sauvegardés, sortie 0). |

## 3. Vue d'ensemble des phases

| Phase | Sujet | Statut |
|---|---|---|
| 0 | Fondations, nettoyage et documentation | 🟡 |
| 1 | Catalogue et modèle produit bien-être | ⬜ |
| 2 | Design et thème Ziyada | ⬜ |
| 3 | Commande, paiement, livraison, juridique | ⬜ |
| 4 | SEO technique et contenu | ⬜ |
| 5 | GEO (visibilité dans les IA) | ⬜ |
| 6 | Qualité, sécurité, performance | ⬜ |
| 7 | Mise en production | ⬜ |
| 8 | Post-lancement | ⬜ |

> Les phases 4, 5 et 6 se préparent dès le début (règles dans `CLAUDE.md`) mais leurs chantiers dédiés viennent après le catalogue et le design, qui produisent le contenu à référencer.

---

## Phase 0 — Fondations, nettoyage et documentation

- ✅ Copier `my-commerce` dans le dépôt `ziyada` sans historique (2026-11-19)
- ✅ Renommer la marque et les domaines Nidemiel → Ziyada / ziyada.fr (`.env`, Caddyfile, compose prod, SEO, scripts, tests, docs). Migrations non touchées (2026-11-19)
- 🟡 Documentation et instructions : `CLAUDE.md`, `docs/PLAN.md`, `docs/ARCHITECTURE.md`, `docs/PRODUIT-ET-THEME.md` — **version 1 rédigée, à valider**
- ✅ `.clinerules` remplacé par un renvoi vers `CLAUDE.md`, `STRUCTURE.md` (fichier vide) supprimé (2026-11-19)
- ✅ Méthode de travail documentée dans `CLAUDE.md` (rôles, branche + PR, jamais de commit direct sur `main`) (2026-11-19)

### 0.1 Socle de vérification — ✅ terminée (2026-11-28)

- ✅ Lancer la suite de tests et PHPStan sous PHP 8.4 (Docker ou CI) et corriger ce qui casse après le renommage (2026-11-26)
- ✅ Nettoyer la CI : le job Docker `tests` contient des étapes désactivées (`if: false`) héritées du squelette Symfony ; les activer (base de test, migrations, PHPUnit) ou les retirer (2026-11-26)
  - Démarrage de la stack Docker en CI reporté en 0.4 (migration initiale propre).
- ✅ Documenter le démarrage local (README, section « Démarrer en local ») et supprimer `phpunit.xml.dist`, non utilisé (2026-11-28)
- ✅ Audit de la documentation héritée de my-commerce / Nidemiel : bandeaux d'avertissement en tête des documents hérités et des rapports datés, corrections factuelles ciblées, colonne « Statut » dans `CLAUDE.md` § 9 (2026-11-28)

**Sécurité des dépendances**
- ✅ E1 — Mises à jour de sécurité sans changement majeur ni Symfony : Twig, Guzzle (+ promises), polyfill-intl-idn (2026-11-28)
- ✅ E2 — Épingler les images Docker (FrankenPHP, Postgres 16.16) et remonter la contrainte PHP à `>=8.4.28` (2026-11-28)
- ✅ E3 — Symfony 8.0 → 7.4 LTS, à faire avant la phase 0.2 (2026-11-28)

### 0.2 Retrait du grossiste — ✅ terminée (2026-11-29)

- ✅ **Supprimer le grossiste** : `GrossisteController`, routes `/grossiste-miel*`, entité `WholesaleTier`, champs `isWholesaleAvailable` / `wholesale*` de `Product`, templates `templates/grossiste/`, éventuels écrans admin, entrées de sitemap/SEO (2026-11-29)

### 0.3 Retrait des modules « miel » — ✅ terminée (2026-11-29)

- ✅ **Supprimer les modules « miel »** : guide sensoriel (contrôleur, `GuideSensorielDataProvider`, templates `guide/`, CSS/JS dédiés), carnet de dégustation (`TastingNotebookController`, templates, PDF), `HoneyTasting` (entité, CRUD admin, `HoneyTastingExtension`, `HoneyTastingSchema`, `HoneyTastingPdfRenderer`) (2026-11-29)

### 0.4a Base propre et stack en CI — ✅ terminée (2026-11-30)

- ✅ **Migration initiale propre** : remplacer les 86 migrations héritées (dont le seed de 10 miels Nidemiel) par une migration unique générée depuis les entités sur une base vide (2026-11-29)
- ✅ **Commande de données de base (Setting)** : `app:setting:init` crée le `Setting` unique avec des valeurs neutres, sans rien modifier s'il existe (2026-11-29)
- ✅ Réactiver en CI le démarrage de la stack et `doctrine:schema:validate` sur la migration initiale propre (2026-11-29). Prérequis constatés :
  - ✅ valeurs Postgres et `APP_SECRET` de CI via `.env.dev.local` (les variables `env:` du workflow n'atteignent pas les conteneurs) : fichier généré à chaque exécution, valeurs aléatoires masquées (2026-11-29) ;
  - ✅ UID/GID du runner à passer à compose : transmis par `GITHUB_ENV` ; relevé sur `ubuntu-latest` : UID 1001, utilisateur « runner » (2026-11-29) ;
  - ✅ `init-perms` compté en échec par `up --wait` : dépendance de `php` avec `service_completed_successfully`, healthcheck désactivé (2026-11-29) ;
  - ✅ course `php` / `messenger-worker` au démarrage (`composer install` et migrations simultanés) : seul `php` installe et migre, le worker attend que `php` soit sain (2026-11-29) ;
  - ✅ Check HTTP réintroduit en suivant les redirections (`/` et `/robots.txt`, 200 attendu) (2026-11-29) ;
  - ✅ démarrage de la stack en CI (`up -d --wait --no-build`) et `doctrine:schema:validate` sans `--skip-sync` (2026-11-29) ;
  - ✅ « Limite actuelle » retirée du README (section « Démarrer en local ») et renvoi de `CLAUDE.md` § 3 retiré ; retour à `exec` (2026-11-29).
- ✅ Retirer les traces Mercure : `compose.override.yaml:60`, `compose.yaml:47-48`, `Caddyfile:21` et `:77` (2026-11-29)
- ✅ Retirer `ProductLot` (entité, dépôt, CRUD admin « Numéros de lot », entrée du menu) ; « quality hold » conservé (2026-11-29)
- ✅ **Parcours manuel de référence** : parcours manuel de validation (storefront, admin, e-mails) une fois la stack démarrable, pour valider les mises à jour E1 à E3, faites sans parcours navigateur (2026-11-29) ; re-passe ciblée en 0.4c
  - Retrait du grossiste (0.2), fait sans parcours navigateur ni rendu de l'admin. Storefront : en-tête (bureau et tiroir mobile), `/faq-miel`, `/contact`, accueil. Admin : création et édition d'un Produit, d'une FAQ et d'un article de Blog avec sa galerie.
  - Retrait des modules « miel » (0.3), fait sans parcours navigateur ni rendu de l'admin. Storefront : en-tête (bureau et tiroir mobile), pied de page, accueil, fiche produit, `/faq-miel`, `/page/qualite-et-analyses` (créer la page dans l'admin, puis vérifier). Admin : menu du tableau de bord sans « Fiches de dégustation », pour les rôles OPERATOR et ADMIN.
  - Retrait de `ProductLot` (0.4), fait sans parcours navigateur ni rendu de l'admin. Admin : menu du tableau de bord sans « Numéros de lot » (rôle ADMIN), création et édition d'un Produit.
  - Commande `app:setting:init` (0.4) : renseigner `email` et `emailNoReply` du Setting dans l'admin avant le test du formulaire de contact.
  - 2026-11-29 : Parcours de référence fait par Aurélien à la fin de la 0.4a sur la stack démarrée (base neuve, app:setting:init, trois rôles SUPER_ADMIN, ADMIN, OPERATOR). Rapport en bloc : tous les points de la liste de contrôle OK (storefront bureau et mobile, anciennes URL en 404, sitemap avec SITE_INDEXABLE=true, produit en pause qualité, panier, admin pour les trois rôles, Réglages, formulaire de contact et Mailpit, journaux), le détail par point n'a pas été consigné. Seul écart : /page/qualite-et-analyses, /page/notre-boutique, /page/notre-selection et /page/provenance répondent 404, ce qui est attendu (pages jamais créées en base neuve, déjà au plan en phase 2).

### 0.4b URL et doc héritée — ✅ terminée (2026-11-30)

- ✅ **Renommer les URLs « miel »** (2026-11-30) : `/miels/{slug}` → `/produits/{slug}`, `/faq-miel` → `/faq` ; sitemap, canonicals, JSON-LD et liens internes suivent les noms de route
- ✅ Adapter la documentation héritée (`docs/*`) (2026-11-30) : `my-commerce` remplacé par `ziyada` dans les noms et chemins techniques (chemin serveur, dépôt, base, volumes, cron) de `mise-en-production.md`, `cron-tasks.md` et `backup-strategy.md`, valeurs d'exemple tant que l'hébergement n'est pas décidé, bandeaux d'héritage conservés ; exemples « miel » de `seo-guide.md` et renvois au guide sensoriel laissés à la phase 4 ; `docs/audit-*` inchangés (constats datés)
- ✅ Renommer `my-commerce` dans `scripts/backup.sh` (2026-11-30) : base par défaut, objet de l'e-mail, volumes construits depuis `COMPOSE_PROJECT_NAME` ; un volume introuvable fait désormais échouer la sauvegarde (e-mail, sortie 1)

### 0.4c Dépendances et recette

Après 0.3, avant la phase 1 qui refond le modèle produit et ses écrans d'admin.

- ⬜ EasyAdmin 4.27 → 4.29 avec recette des rôles OPERATOR et ADMIN
  - EasyAdmin 4.29.18 est la dernière 4.x
  - ✅ Régression worker de la 4.29.17 contournée par `#[AdminRoute]` sur les 9 actions personnalisées (2026-11-30)
  - Un second `cache:clear` est nécessaire après chaque montée de dépendances (gabarits et traductions compilés restés périmés)
  - l'entrée de menu Réglages s'affiche pour ROLE_ADMIN alors que SettingCrudController exige ROLE_SUPER_ADMIN
  - ⬜ L'entrée « Guide d'utilisation » s'affiche pour les opérateurs alors que `GuideController` exige ROLE_ADMIN (PR D)
  - ⬜ Un OPERATOR peut modifier `paymentStatus` et `fulfillmentStatus` par l'édition native d'une commande (PR D)
- ⬜ Actions personnalisées de l'admin (relevés de la 0.4c)
  - ✅ `sendRefundEmail` réservé à ROLE_ADMIN : un OPERATOR le déclenchait avec le jeton CSRF de son propre lien « expédier ». Contrôle de rôle en tête de méthode, avant le jeton, comme `processRefund` ; test `OrderRefundEmailAccessTest` (2026-12-01)
  - ✅ `approveReview`, `rejectReview`, `createLabel` et `syncTracking` en POST seul (GET → 405), avec un jeton CSRF de session propre à l'action et à l'entité (`admin_<entité>_<action>_<id>`) envoyé dans un champ de formulaire, jamais dans l'URL ; jeton absent, vide, en tableau, dans l'URL ou d'une autre action ou entité → 403 sans écriture ni redirection. Mécanisme commun réutilisable pour les actions de commande : `AdminActionCsrf`, `AdminActionCsrfTrait`, gabarit `admin/action/post_with_csrf.html.twig`. Confirmation avant `createLabel`. Tests `AdminPostActionCsrfTest` et `AdminActionCsrfTest` (2026-12-01)
  - ✅ Actions de commande (`shipOrder`, `processRefund`, `sendRefundEmail`) en POST seul (GET → 405) sur le mécanisme de l'E1 : jeton propre à l'action et à la commande (`admin_order_ship_<id>`, `admin_order_process_refund_<id>`, `admin_order_send_refund_email_<id>`) dans un champ de formulaire ; jeton partagé `admin_order_action` et jeton dans l'URL supprimés. Modale de confirmation EasyAdmin avant le remboursement et l'e-mail de remboursement ; « Email remboursement envoyé ✓ » réduit à un indicateur (ni lien ni formulaire). Test `OrderPostActionCsrfTest` (2026-12-01)
  - ✅ La redirection après une action de commande ne porte plus de jeton : URL de la fiche comparée en entier (2026-12-01)
  - ✅ `OrderRefundEmailAccessTest` compare l'URL complète de la redirection et vérifie l'absence de `token` (2026-12-01)
  - ⬜ `shipOrder` envoie toujours 500 g au transporteur (paramètre `?weight=` supprimé en E2 : aucune page ne l'envoyait) alors que la commande mémorise `totalWeightGrams` au checkout : calculer le poids côté serveur (phase 3)
  - ⬜ `shipOrder` : aucun contrôle serveur du statut de la commande (E3)
  - ⬜ `shipOrder` après un échec Colissimo passe la commande à « expédiée » sans étiquette (E3)
  - ⬜ `createLabel` non idempotent : chaque appel crée une nouvelle expédition et une nouvelle étiquette Colissimo, la confirmation ne fait que le signaler ; le message de succès affiche le numéro de suivi de l'expédition consultée, pas celui de l'étiquette créée (phase 3)
  - ⬜ `syncTracking` affiche un succès quand Colissimo est injoignable (« Suivi synchronisé — statut : … ») et interroge Colissimo pour les envois manuels (numéro « À renseigner ») (phase 3)
  - ⬜ `processRefund` : commande lue avant le verrou, pas de clé d'idempotence Stripe, texte brut de l'exception affiché (phase 3)
  - ⬜ `downloadLabel` redirige vers le `labelUrl` stocké en base, éventuellement externe (phase 3)
  - ⬜ Fuite des jetons par l'en-tête Referer ou les journaux d'accès : non vérifiée
  - ⬜ `admin-tour.js` inopérant sur les URL pretty : il lit `crudAction` dans la requête (`public/assets/js/admin-tour.js:38`)
- ⬜ Dompdf 2 → 3 avec recette des factures
  - ✅ Dompdf 3.1.6 : `composer audit` à 0 avis ; recette automatique sur les 3 chemins (e-mail de confirmation, compte client, admin), rendu identique au pixel (2026-12-01)
  - ⬜ Comparaison visuelle des PDF avant et après par Aurélien
- ⬜ `composer audit` en CI : job « Audit des dépendances » (`.github/workflows/audit.yaml`), sans exception ; à cocher après une première exécution verte en CI
- ⬜ Re-passe ciblée du parcours manuel (EasyAdmin, Dompdf, URL renommées, actions de l'admin en POST et modale de confirmation de « Créer étiquette »)

## Phase 1 — Catalogue et modèle produit bien-être

- ⬜ Valider l'arborescence des catégories (proposition dans `docs/PRODUIT-ET-THEME.md` : Huiles, Gélules et capsules, Gummies, Savons, Résines, Déodorants)
- ⬜ Refondre l'entité `Product` : retirer `tasting*`, `textureLabel`, `colorLabel`, `aromaticNotes`, `tastingSuggestion` ; décider du sort de `hasLabAnalysis` / `labAnalysis` (analyses de laboratoire, utiles en confiance et en GEO)
- ⬜ Ajouter les champs utiles au bien-être (à valider) : composition / ingrédients, mode d'emploi, précautions et contre-indications, contenance ou nombre d'unités, origine, labels et certifications, numéro de lot et date de durabilité
- ❓ Variantes de produit (ex. 60 / 120 gélules) : nécessaires au lancement ?
- ⬜ Saisir le catalogue initial dans l'admin (12 produits identifiés sur les visuels + déodorants, voir `docs/PRODUIT-ET-THEME.md`)
- ⬜ Normaliser les photos produit (carré, 1200 × 1200 px minimum), textes alternatifs, ordre de la galerie
- ⬜ Rédiger les fiches produit (réponse d'abord, factuelles, **sans allégation non validée**)
- ⬜ Catégorie FAQ « Usage, dégustation et habitudes » (`FaqCrudController:52`) : à renommer ou retirer avec les textes (reste de la 0.3)
- ❓ Traçabilité par lot : enregistrer le lot sur la ligne de commande pour retrouver les commandes d'un lot en cas de rappel ? (`ProductLot`, registre isolé, retiré en 0.4)
- ⬜ « Quality hold » : textes « Miel » en dur (`quality_hold_modal.html.twig:12`, `show_product_by_slug.html.twig:293`, `ProductCrudController:286` et `:291`) ; bouton « Ajouter au panier » des produits liés encore affiché pendant la pause (`show_product_by_slug.html.twig:607-609`)
- ⬜ Slug produit : `Product::slug` n'a ni `UniqueEntity` ni `Assert\Regex` (seulement l'index unique `uniq_product_slug`). Un doublon saisi dans l'admin lève une exception SQL ; un slug hors `[a-z0-9-]+` rend la fiche inaccessible et fait échouer `generate()` (sitemap). Depuis la 0.4b, les gabarits génèrent les liens produit par `path()` : **slug invalide → 500 en dev, lien vide journalisé en prod** (constaté sur projet jetable). Ajouter les deux contraintes (et un contrôle des slugs existants)
- ⬜ URL des catégories : `/category/{categoryName}` (en anglais, `Category::slug` sans contrainte d'unicité) et éventuelle page `/produits` (404 aujourd'hui), à trancher avec l'arborescence
- ⬜ Textes « miel » restants hors fiches : section FAQ « Choisir un miel » (`FaqCrudController:48`), sujets du formulaire de contact (`ContactType:50-51`), exemple d'aide des liens FAQ (`FaqLinkCrudController:38`)

## Phase 2 — Design et thème Ziyada

- ⬜ Recevoir le logo (SVG ou PNG fond transparent) et fixer la charte (couleurs, typos) — voir `docs/PRODUIT-ET-THEME.md`
- ⬜ Logo : la facture n'embarque que du raster (PNG, JPEG, WebP) ou convertit le SVG, à trancher avec le logo
- ⬜ Définir les **variables de design** (couleurs, typographie, espacements, rayons) et les centraliser en CSS
- ⬜ Audit du CSS/JS hérité (`style.css` ≈ 146 Ko, `style.refactor.css` ≈ 384 Ko, jQuery UI ≈ 520 Ko) : supprimer l'inutile, viser un budget de poids
- ⬜ Refaire par ordre de priorité : base + en-tête/pied de page → accueil → catégorie → **fiche produit** → panier → checkout → compte client → pages de contenu (FAQ, blog, contact, légales) → pages d'erreur
- ⬜ Pied de page : sur base neuve, « Liens utiles » se réduit à « FAQ » (pages migrées à `is_foot = false`) ; à recomposer avec le design (reste de la 0.3)
- ⬜ Panier : `/cart/add` et `/cart/remove` (routes `app_add_cart`, `app_remove_cart`, mutation par GET) à passer en POST avec CSRF lors de la refonte du panier
- ⬜ Pages liées en dur mais jamais créées sur base neuve : `qualite-et-analyses`, `notre-boutique`, `notre-selection`, `provenance`, `a-propos` ; le lien « CGV » du pied de page vise `conditions-generales-de-vente` alors que la page semée se nommait `cgv`
- ⬜ Corriger les 17 dépréciations Twig (précédence de `??`, caractère `u` échappé, macro hors racine d'EasyAdmin) dans les templates refaits
- ⬜ Refaire les **e-mails transactionnels** (`templates/emails/`) et la **facture PDF** (`templates/invoice/pdf.html.twig`) aux couleurs de Ziyada
- ⬜ Accessibilité (cible WCAG 2.1 AA : contrastes, focus, labels, navigation clavier) et **mobile d'abord**
- ⬜ Favicons et manifeste (`public/favicon/`) avec le nouveau logo
- ⬜ Remplacer les médias hérités (image, vidéo et sons du site Nidemiel) par ceux de Ziyada ; décider du maintien des sons de l'interface (`public/assets/audios/`)
- ⬜ Textes « miel » des pages (blog, accueil, comparateur, en-tête, titres et descriptions de `SeoResolver`, dont « FAQ miel » dans `forFaq`) : inventaire par `git grep -n -i miel -- . ':!migrations' ':!docs/audit-*'`
- ⬜ URL de fiche produit fournie par le serveur dans les réponses JSON (`api_search` n'en renvoie pas : les modules JS panier, recherche et favoris reconstruisent `/produits/…` en dur)

## Phase 3 — Commande, paiement, livraison, juridique

**Stripe**
- ⬜ Créer le compte Stripe de Ziyada ; clés **live uniquement par variables d'environnement** ; webhook de production configuré (`/webhooks/stripe`)
- ⬜ Revoir le flux de paiement de bout en bout (PaymentIntent, 3-D Secure, échec, abandon, page d'attente) avec des tests en mode test Stripe
- ❓ Moyens de paiement à activer au lancement (carte, Apple Pay / Google Pay, autres)
- ⬜ Réviser remboursements (partiels et totaux), litiges et alertes de fraude (déjà gérés dans le webhook) ; tests de non-régression

**Colissimo**
- ⬜ Ouvrir ou confirmer le contrat Colissimo de Ziyada et obtenir les identifiants (voir `docs/colissimo-tracking.md`)
- ⬜ Définir les **modes et tarifs de livraison France métropolitaine** (domicile, point relais ; barème au poids ; seuil de livraison offerte `freeShippingThresholdCents`)
- ⬜ Repli « transporteur à 0 € » de `CartService:425-434` (aucun `Carrier` en base → livraison à 0 €) : échouer au lieu de livrer gratuitement
- ⬜ Tester de bout en bout : choix du point relais, génération d'étiquette, suivi automatique (cron toutes les 15 min), e-mails d'expédition et de livraison

**Commande et facturation**
- ⬜ Vérifier TVA, numérotation des factures, facture PDF et envoi par e-mail
- ⬜ Recette navigateur des actions admin et des factures à rejouer quand Stripe et Colissimo sont configurés
- ⬜ TVA : `taxe_rate` est un entier global (ne peut pas porter 5,5) ; décider si le taux se porte par produit ou par catégorie, avec validation comptable
- ⬜ Vérifier le cycle de stock (réservation de 30 min, libération par cron, décrément, restauration)
- ⬜ Tests automatisés des règles de prix, panier, stock et statuts (voir phase 6)

**Juridique et conformité** *(à faire valider par un professionnel ; voir `docs/PRODUIT-ET-THEME.md`)*
- ⬜ Mentions légales (champs `ownerName`, `siret`, `legalMentions` de `Setting`), CGV, politique de confidentialité, politique de retours et droit de rétractation, médiation de la consommation
- ⬜ Bannière de consentement aux cookies et déclaration des services tiers (Stripe, Google, reCAPTCHA, Sentry, statistiques)
- ⬜ Conformité des produits : statut réglementaire de chaque produit (compléments alimentaires, cosmétiques), étiquetage, allégations

## Phase 4 — SEO technique et contenu

Socle déjà présent hérité : `SeoResolver` (JSON-LD Product, Organization, WebSite, FAQPage, BlogPosting, fil d'Ariane), `IndexabilityPolicy`, sitemap et robots dynamiques. Voir `docs/seo-guide.md` et les audits.
- ⬜ Définir les **gabarits de title et de meta description** par type de page, adaptés à Ziyada
- ⬜ Données structurées : fiche produit complète (offre, disponibilité, avis, marque, GTIN s'il existe), politique de retour et détails de livraison (éligibilité aux résultats marchands Google)
- ⬜ URLs propres, canonicals, `robots.txt` et sitemap vérifiés après le renommage ; pages à `noindex` (panier, compte, recherche, checkout…)
- ⬜ Maillage interne (catégories ↔ produits ↔ blog ↔ FAQ) et fil d'Ariane
- ⬜ Stratégie de mots-clés et **calendrier éditorial du blog**
- ⬜ Google Search Console, Bing Webmaster Tools, Google Merchant Center (fiches gratuites)
- ⬜ Core Web Vitals mesurés et tenus (LCP < 2,5 s, INP < 200 ms, CLS < 0,1)
- ⬜ Réécrire `docs/seo-guide.md` (exemples « miel », allégations de santé, réseaux sociaux fictifs, `robots.txt`), annoncé par `CLAUDE.md` § 9
- ⬜ Deux `<h1>` par page, contraire à la règle « un seul `<h1>` » de `CLAUDE.md` § 4 : celui de `page_head/index.html.twig:4` (inclus en `show_product_by_slug.html.twig:147` et `faq/index.html.twig:7`), plus le second `<h1>` de la page (`show_product_by_slug.html.twig:248` sur la fiche produit, `faq/index.html.twig:18` sur la FAQ). Relevé dans les gabarits, à confirmer sur le rendu
- ⬜ JSON-LD `FAQPage` émis deux fois sur la FAQ : `faq/index.html.twig:132` et `SeoResolver::forFaq` (`SeoResolver.php:653`). Constaté au rendu (deux blocs `FAQPage` dans le HTML de `/faq`, projet jetable de la 0.4b)

## Phase 5 — GEO (visibilité dans les IA génératives)

- ⬜ Politique des **robots d'IA** dans `robots.txt` (OAI-SearchBot, GPTBot, PerplexityBot, ClaudeBot, Google-Extended…) : décision documentée dans `docs/audit-seo-phase3-1-report.md`, à vérifier sur le site Ziyada
- ⬜ Publier un fichier **`/llms.txt`** (absent du dépôt à ce jour) décrivant le site, les produits phares et les pages clés
- ⬜ Contenu **« réponse d'abord »** : pages produit, FAQ, guides, comparatifs qui répondent directement aux questions que posent les utilisateurs
- ⬜ Pages d'**autorité et de confiance** : à propos, sourcing et fabrication, analyses de laboratoire, politique qualité, auteur identifié des articles (E-E-A-T)
- ⬜ Données structurées enrichies et **cohérence de l'entité Ziyada** (Organization, `sameAs` réseaux sociaux, mêmes nom, adresse et description partout)
- ⬜ Présence et mentions externes (annuaires, fiches Google, avis vérifiés, presse/blogs) pour être citable
- ⬜ **Suivi de la visibilité IA** : jeu de requêtes de test relancé régulièrement (ChatGPT, Gemini, Perplexity, Claude…) et consigné

## Phase 6 — Qualité, sécurité, performance

**Sécurité**
- ⬜ Mettre en place une **Content-Security-Policy** (aujourd'hui commentée dans le Caddyfile) après inventaire des domaines tiers (Stripe, Colissimo, Google…)
- ⬜ Retirer l'en-tête obsolète `X-XSS-Protection` (recommandation de l'audit de code)
- ⬜ Étendre le **rate limiting** : existant sur webhook Stripe, contact, login, recherche ; à ajouter notamment sur alertes retour en stock, inscription, réinitialisation de mot de passe, création de PaymentIntent
- ⬜ Mises à jour de dépendances automatisées (Dependabot ou équivalent), y compris images Docker ; `composer audit` en CI avancé en fin de 0.4
- ⬜ Relecture sécurité complète avant ouverture (droits d'accès, CSRF, uploads, sanitisation HTML, en-têtes, cookies)

**Robustesse des données**
- ⬜ `Setting` est un singleton de fait : `SettingCrudController` permet d'en créer un second (action NEW active) alors que les recherches divergent (tri croissant, décroissant, sans tri) : désactiver NEW ou ajouter une contrainte

**Qualité du code et tests**
- ⬜ Monter PHPStan **progressivement du niveau 5 vers 8** et réduire les `ignoreErrors`
- ⬜ Ajouter un formateur (PHP-CS-Fixer ou équivalent, absent aujourd'hui) vérifié en CI
- ⬜ Étendre les tests : existants sur panier, stock, webhook Stripe, SEO (indexabilité), e-mails, médias ; à ajouter sur calcul des totaux et TVA, checkout, remboursements, facturation, client Colissimo (appels simulés), SEO (`SeoResolver`)
- ⬜ Tests de bout en bout du parcours d'achat (panier → paiement test → confirmation)

**Performance**
- ⬜ Budget de performance (poids de page, requêtes SQL par page) et mesure Lighthouse automatisée
- ⬜ Revue des requêtes Doctrine (N+1, index, pagination) sur accueil, catégorie, fiche produit et panier
- ⬜ Cache HTTP et en-têtes de cache des assets vérifiés — les modules JS sont importés sans version (`main.js`) et servis en `max-age=31536000, immutable` (`frankenphp/Caddyfile:60`) : prévoir un contournement du cache (version ou empreinte dans l'URL), sinon un navigateur garde l'ancien JS après un déploiement

## Phase 7 — Mise en production

Guide détaillé : `docs/mise-en-production.md`.
- ⬜ Réconcilier la doc de déploiement avec le code. Écarts constatés à l'audit de la doc héritée (2026-11-28) :
  - URL de supervision : la route `/boutique` n'existe pas (`mise-en-production.md`, `monitoring.md`) ;
  - fréquence du cron Colissimo : 15 min (`cron-tasks.md`) contre 1 h (`colissimo-tracking.md`) ;
  - encodage de `MAILER_DSN` : `@` brut (`email-spf-dkim-dmarc.md`) contre `%40` (`mise-en-production.md`) ;
  - cron `app:stock:release-expired-reservations` absent de `cron-tasks.md` ;
  - liste des événements Stripe du webhook (3 dans `mise-en-production.md`, davantage dans `ARCHITECTURE.md`) ;
  - hébergeur supposé OVH ;
  - à vérifier dans le code : e-mail « livré » (`ARCHITECTURE.md`, § 5, étape 9) et clé de cache `storefront.globals.v3.scalars` (README, « Performance & cache »).
- ⬜ Serveur et Docker en production (hébergement à confirmer)
- ⬜ Nom d'image de production et précédence de `IMAGES_PREFIX` : l'image de prod s'appelle `ziyada-app-php` (défaut de `compose.yaml`) ; le guide exporte `.env.prod.local` dans le shell (`export $(grep -v '^#' .env.prod.local | xargs)`), donc une valeur de `IMAGES_PREFIX` dans ce fichier l'emporterait sur le défaut
- ⬜ Fixer `POSTGRES_DB`, `POSTGRES_USER` et `COMPOSE_PROJECT_NAME` de production dans `.env.prod.local` (les docs utilisent `ziyada` comme exemple) et garder `DATABASE_URL` cohérente avec eux. `COMPOSE_PROJECT_NAME` est à définir si le dossier du projet ne s'appelle pas `ziyada` : sinon `scripts/backup.sh` ne trouve pas les volumes et échoue
- ⬜ `scripts/backup.sh`, défauts relevés en 0.4b :
  - **à traiter avant la mise en production, avec le test de restauration** : un échec de `rclone sync` (médias) ou `rclone copy` (dumps) n'est qu'un avertissement journalisé, sans e-mail ni code de sortie non nul ;
  - chemin rclone en dur `/home/devzair/.config/rclone` (l. 110-111) ;
  - `load_env` : les valeurs de `.env` et `.env.prod.local` écrasent celles de l'environnement, alors que l'en-tête annonce « depuis .env ou l'environnement système » ;
  - `UPLOADS_FILE` jamais produit (code mort, l. 63 et 166)
- ⬜ Premier déploiement : ajouter `app:setting:init` aux étapes (après les migrations, avant `app:create-user`) ; en production, la lancer par `exec` dans le conteneur `php` (`var/` n'y est pas un volume : lancée par `run`, son invalidation du cache du storefront n'atteint pas le serveur web)
- ❓ Migrations automatiques au démarrage en production : oui ou non ?
- ⬜ DNS `ziyada.fr`, HTTPS, redirection `www` → domaine canonique (`CANONICAL_HOST`, `TRUSTED_HOSTS`, `APP_BASE_URL`)
- ⬜ E-mail : boîte `contact@ziyada.fr`, SPF / DKIM / DMARC (`docs/email-spf-dkim-dmarc.md`), `MAILER_DSN`
- ⬜ Stripe live + webhook ; Colissimo production ; Sentry ; sauvegardes vers le stockage distant (**test de restauration** inclus) ; supervision (UptimeRobot, Netdata)
- ⬜ Pages légales publiées, tests avant ouverture (commande réelle de bout en bout), puis `SITE_INDEXABLE=true`
- ⬜ Soumission du sitemap (Search Console, Bing)
- ⬜ Revérifier versions et vulnérabilités le jour de la mise en production (voir [Veille sécurité](#veille-sécurité))

## Phase 8 — Post-lancement

- ⬜ Suivi du référencement (positions, pages indexées, requêtes) et de la visibilité IA
- ⬜ Suivi des erreurs (Sentry), des performances et des conversions
- ⬜ Publication régulière (blog, FAQ) et collecte d'avis clients
- ⬜ Revue de sécurité et de dépendances périodique
- ⬜ Migrer vers Symfony 8.4 LTS (novembre 2027)
- ⬜ Migration vers EasyAdmin 5.x (4.29.18 est la dernière 4.x) : traiter d'abord les dépréciations relevées en 0.4c (`linkToCrud` dans le menu, `addPanel` dans les CRUD)

## Veille sécurité

- **Cadence** : avant toute mise en production, après chaque version de sécurité de PHP ou de Symfony, et au moins une fois par mois.
- **Sources** :
  - versions de PHP : [php.net/releases](https://www.php.net/releases/) ;
  - avis de sécurité Symfony : [symfony.com/blog/category/security-advisories](https://symfony.com/blog/category/security-advisories) ;
  - avis GitHub de [php/frankenphp](https://github.com/php/frankenphp/security/advisories) et [caddyserver/caddy](https://github.com/caddyserver/caddy/security/advisories) ;
  - `composer audit` (dépendances PHP), joué aussi en CI par le job « Audit des dépendances » à chaque PR, à chaque push sur `main` et chaque lundi (un `schedule` ne tourne que sur la branche par défaut) ;
  - reconstruction de l'image avec `--pull` (`docker compose build --pull`) pour récupérer les correctifs de l'image de base.
- **Versions en place** dans l'image : `docker compose run --rm --no-deps --entrypoint= php sh -c 'php -v; frankenphp version'` (affiche PHP, FrankenPHP et Caddy).

### Exceptions à `composer audit`

Le job « Audit des dépendances » échoue sur tout avis de sécurité, paquet abandonné ou malveillant : ce sont les valeurs par défaut de Composer, et `composer.json` n'en change aucune.

- **Règle** : aucune exception tant qu'un correctif existe ; on met à jour la dépendance. Une exception n'est admise que si l'avis ne s'applique pas à notre usage, ou si aucun correctif n'existe.
- **Forme** : chaque exception est déclarée dans `composer.json` avec son identifiant et sa raison, puis reprise dans le tableau ci-dessous avec une date de réexamen.
- **Syntaxe** : `config.policy` ([documentation Composer, « config »](https://getcomposer.org/doc/06-config.md), section `policy`). Pour un avis, `advisories.ignore-id` prend un identifiant CVE, GHSA ou PKSA. Pour un paquet abandonné, `abandoned.ignore` prend un nom de paquet. Exemple (valeurs fictives) :

  ```json
  "config": {
      "policy": {
          "advisories": {
              "ignore-id": {
                  "GHSA-xxxx-xxxx-xxxx": "Raison, date de réexamen"
              }
          },
          "abandoned": {
              "ignore": {
                  "vendeur/paquet": "Raison, date de réexamen"
              }
          }
      }
  }
  ```

- **Forme dépréciée** : ne pas utiliser `config.audit` (`ignore`, `abandoned`…). La documentation de Composer l'indique : « Deprecated. Use `config.policy` instead. All `config.audit` keys are still supported for backwards compatibility but will be removed in a future major version. » Ses clés ne sont plus lues dès que la section `config.policy` correspondante existe.
- **Version de Composer** : elle n'est pas épinglée dans l'image. `install-php-extensions @composer` installe la dernière version stable au moment de la construction (2.11.3 au 2026-12-01). Le job fixe la version mineure (`tools: composer:2.11` dans `audit.yaml`, dernier correctif 2.11.x) : l'aligner si l'image passe à une nouvelle version mineure.

| Avis | Paquet | Raison | Date de réexamen |
|---|---|---|---|
| — | — | Aucune exception | — |

### Images épinglées

| Image | Tag | Où |
|---|---|---|
| `dunglas/frankenphp` | `1.14.0-php8.4.28-trixie` | `Dockerfile` (`FROM … AS frankenphp_upstream`) |
| `postgres` | `16.16-alpine` | `.env` (`POSTGRES_VERSION`) et valeur par défaut de `compose.yaml` |
| `netdata/netdata` (prod) | `v2.13.0` | `compose.prod.yaml` |

Restent flottants, volontairement : `axllent/mailpit` (dev uniquement) et le frontend `#syntax=docker/dockerfile:1` (valeur recommandée par Docker). La contrainte `php` de `composer.json` (`>=8.4.28`) suit la version de PHP de l'image FrankenPHP.

Un tag exact n'est pas immuable : l'éditeur peut le republier (correctifs de la distribution de base), et `--pull` récupère alors la nouvelle image. Seul un digest (`@sha256:…`) fige l'image.

**Mettre à jour un tag épinglé** (sur une branche dédiée) :
1. Vérifier que le nouveau tag existe et relever son digest : `docker buildx imagetools inspect dunglas/frankenphp:<tag>` (ou la page Docker Hub de l'image).
2. Mettre à jour le tag aux endroits ci-dessus.
3. Reconstruire et récupérer les images : `docker compose build --pull`, puis `docker compose pull database`.
4. Afficher les versions obtenues (commande « Versions en place » ci-dessus ; Postgres : `docker compose run --rm --no-deps --entrypoint= database postgres --version`).
5. Lancer `composer test` et `composer analyse` en conteneur ponctuel (voir le README).
6. Si la version de PHP change : remonter la contrainte `php` de `composer.json`, puis `composer update --lock` (seuls `content-hash` et `platform` doivent changer) et les mentions de `CLAUDE.md`.
7. Mettre à jour ce tableau, puis commit et PR.

---

## 4. Questions ouvertes

1. **Hébergement de production** : même type de serveur que `my-commerce` (VPS Docker, voir `docs/mise-en-production.md`) ou autre ?
2. **Statistiques / analytics** : outil respectueux de la vie privée sans bannière (ex. Matomo, Plausible) ou Google Analytics avec consentement ?
3. (tranchée le 2026-11-29 : ProductLot retiré)
4. **Variantes** de produit (contenances, nombre de gélules) au lancement ?
5. **Déodorants** : références exactes, formats, visuels (aucun visuel fourni pour l'instant).
6. **Moyens de paiement** à activer en plus de la carte.
7. **Niveau PHPStan cible** et adoption d'un formateur de code.
8. **Statut réglementaire** de chaque produit (compléments alimentaires / cosmétiques) : qui le valide ?

## Journal d'avancement

| Date | Fait |
|---|---|
| 2026-11-19 | Dépôt `ziyada` créé. Import de `my-commerce` sans historique. Rebranding Nidemiel → Ziyada / ziyada.fr (38 fichiers). Cadrage du périmètre. Première version de la documentation et des instructions. |
| 2026-11-19 | Méthode de travail documentée (`CLAUDE.md` § 5) : Aurélien décide et fusionne, le Projet Claude planifie, Claude Code code en local sur branche + PR. Phase 0 découpée en sous-phases 0.1 à 0.4. Question ouverte « workflow Git » tranchée et retirée. |
| 2026-11-26 | 0.1 : état des lieux de la CI (jobs PHPUnit & PHPStan, Tests Docker et Lint en échec sur `main`). PHPUnit vert sous PHP 8.4.28 (115 tests) ; PHPStan corrigé (2 tests `!== null` redondants dans `CompareService`, sans lien avec le renommage). Décisions CI prises (migrations/schema:validate reportés en 0.4, Mercure et super-linter retirés). Jobs Tests Docker et Lint encore rouges : traités par « Nettoyer la CI ». |
| 2026-11-26 | 0.1 : job CI Docker « Tests » réduit à la construction des images (démarrage de la stack, Check HTTP et étapes mortes retirés). Constat : les 86 migrations héritées ne sont pas rejouables sur base neuve (colonne `faq.is_wholesale` ajoutée deux fois). Plan corrigé : la case 0.4 couvre désormais le démarrage de la stack et `schema:validate`, avec les prérequis constatés ; ajout du retrait des traces Mercure. |
| 2026-11-26 | 0.1 : job CI « Lint » (super-linter) retiré, ainsi que `.github/linters/` (`actionlint.yaml`, `zizmor.yaml`), utilisé uniquement par super-linter. La CI ne compte plus que « PHPUnit & PHPStan » et « Tests » (construction des images). À reprendre si zizmor est ajouté en phase 6 : l'ancien réglage acceptait les actions épinglées par tag (`unpinned-uses: ref-pin`). |
| 2026-11-28 | 0.1 : démarrage local documenté dans le README (`IMAGES_PREFIX`, `.env.dev.local` avec exemple factice, `init-perms`, tests et analyse en conteneur ponctuel `run --rm --no-deps --entrypoint=`), séquence vérifiée de bout en bout sur un clone neuf (115 tests, PHPStan sans erreur). Limite constatée à nouveau : sur base neuve, `php` redémarre en boucle sur la migration `is_wholesale` (0.4). `phpunit.xml.dist` supprimé (PHPUnit charge `phpunit.dist.xml`). README : ligne « 24 tests » corrigée. |
| 2026-11-28 | 0.1, E1 : mises à jour de sécurité sans changement majeur ni Symfony — twig/twig 3.22.2 → 3.31.1, twig/html-extra 3.22.1 → 3.31.1, twig/intl-extra 3.22.1 → 3.31.0, guzzlehttp/guzzle 7.10.0 → 7.17.0, guzzlehttp/promises 2.3.0 → 2.6.2, guzzlehttp/psr7 2.9.0 → 2.13.6, symfony/polyfill-intl-idn 1.33.0 → 1.43.0 ; contraintes `composer.json` remontées (`bump-after-update`). `composer audit` : 134 → 95 avis, restent Symfony 8.0, EasyAdmin et Dompdf. Tests (115), PHPStan, `lint:twig` et `lint:container` verts. Décision : Symfony 7.4 LTS (E3, avant 0.2), puis 8.4 LTS en phase 8. Plan : volet « Sécurité des dépendances » (E1–E3) en 0.1, EasyAdmin, Dompdf et `composer audit` en CI en fin de 0.4, section « Veille sécurité ». |
| 2026-11-28 | 0.1, E2 : images épinglées — `dunglas/frankenphp:1-php8.4` → `1.14.0-php8.4.28-trixie` (même digest que le tag flottant), `postgres:16-alpine` → `16.16-alpine`, `netdata/netdata:stable` → `v2.13.0` ; Mailpit et `docker/dockerfile:1` restent flottants. Contrainte `php` `>=8.4.16` → `>=8.4.28` (`composer.lock` : `content-hash` et `platform` seulement), `CLAUDE.md` mis à jour. Vérifié : `docker compose build --pull` (PHP 8.4.28, FrankenPHP 1.14.0, Caddy 2.11.9 ; PostgreSQL 16.16), `composer validate`, 115 tests, PHPStan sans erreur. Veille sécurité : procédure de mise à jour d'un tag épinglé. |
| 2026-11-28 | 0.1, E3 : Symfony 8.0 → 7.4 LTS — les 54 paquets `symfony/*` en 8.0 descendus sans `-W` vers la dernière 7.4.x de chacun (7.4.17 à 7.4.25, `about` : v7.4.25, fin de maintenance 11/2028, fin de vie 11/2029), aucun autre paquet modifié ; `composer.json` : 27 contraintes `8.0.*` → `7.4.*` (dont `extra.symfony.require`) ; `config/reference.php` régénéré par `cache:clear` (commit séparé) ; `symfony.lock` inchangé. `composer audit` : 95 → 25 avis, restent EasyAdmin (19) et Dompdf (6), plus aucun avis `symfony/*`. Vérifié : `composer validate`, 115 tests, PHPStan sans erreur, `lint:container`, `lint:twig`, `lint:yaml`, `cache:warmup` prod et `debug:router` sans base ; 17 dépréciations au conteneur, toutes Twig, aucune Symfony. Non vérifié : dépréciations à l'exécution, parcours navigateur, démarrage avec base. Exception `symfony/process` retirée du plan. `CLAUDE.md` et README : « Symfony 7.4 LTS ». |
| 2026-11-28 | 0.1 : audit de la documentation héritée (README, `CLAUDE.md` § 9 et les 16 fichiers de `docs/`). Constat principal : le remplacement automatique de marque a fait des audits SEO et de code de l'ancien site Nidemiel (juillet 2026) des documents apparemment « Ziyada ». Bandeaux ajoutés en tête des 9 documents hérités (« ne pas s'y fier pour… », phase de réécriture) et des 5 rapports datés (« constat daté, conservé pour mémoire ») ; note au-dessus des commandes génériques du README ; aucun contenu réécrit. Corrections factuelles : `ARCHITECTURE.md` (Symfony 7.4 LTS, job CI Docker), `mise-en-production.md` (`app:create-user`, `ROLE_OPERATOR` et hiérarchie des rôles), `product-lifecycle-seo.md` (renvoi à `SeoResolver::productJsonLd()`). `CLAUDE.md` : colonne « Statut » au § 9, `seo-guide.md` limité aux principes au § 4. Plan : dépréciations Twig en phase 2, renommage `my-commerce` et parcours manuel de validation en fin de 0.4, réconciliation de la doc de déploiement en phase 7. **Sous-phase 0.1 terminée.** |
| 2026-11-29 | 0.2 : inventaire du grossiste (lecture seule) : aucune intervention dans les prix, le panier, les commandes, le stock, les factures ni les e-mails. Partie publique retirée : `GrossisteController` (routes `app_grossiste_index` et `app_grossiste_product`), `templates/grossiste/`, `ProductRepository::findWholesaleProducts()`, `FaqRepository::findActiveWholesale()`, et dans le même commit les liens de l'en-tête (menu bureau et tiroir mobile, lien en dur `/grossiste-miel`), de la FAQ (bannière « Vous êtes professionnel ? ») et du contact. Anciennes URL en 404, sans redirection (`router:match` : aucune route). Vérifié : 115 tests, PHPStan sans erreur, `lint:twig`, `lint:container`, `cache:warmup` prod ; non vérifié : parcours navigateur (stack non démarrable avant 0.4). Restent : CSS et images, puis admin, entités et schéma (`faq.is_wholesale` non nul et sans défaut). Constat : le bloc `body_attrs` de `base.html.twig` ne sert plus à aucun template. |
| 2026-11-29 | 0.2 : CSS et images du grossiste retirés — `style.refactor.css` (blocs « GROSSISTE — nide-gros-* », « FICHE PRODUIT GROSSISTE — dark card » et « GROSSISTE — nouveau design » nide-gw__*, soit 1 422 lignes ; anti-FOUC `.nide-nav-drawer` conservé), `responsive.css` (« Grossiste responsive », 28 lignes), `header-grossiste.webp` et `header-grossiste-large.webp`, bloc `body_attrs` de `base.html.twig`. Aucun usage restant des préfixes ni des variables `--gros-*` (aucun `@keyframes` concerné). Sabberworm (mode tolérant, le mode strict échouant déjà sur les originaux à cause de `rgb(… / …)`) : 339 règles retirées de `style.refactor.css` et 19 de `responsive.css`, égales aux segments parsés à part. Vérifié : 115 tests, PHPStan sans erreur, `lint:twig`, `lint:container`, `cache:warmup` prod ; non vérifié : rendu visuel (stack non démarrable avant 0.4). Reste : admin, entités et schéma. |
| 2026-11-29 | 0.2 : admin et modèle du grossiste retirés — onglet « Vente en gros » de `ProductCrudController`, interrupteur « Page grossiste » de `FaqCrudController`, case « Image grossiste » de `MediaType` (Produit et Blog), `WholesaleTierType` ; entité `WholesaleTier` et son dépôt, champs `isWholesaleAvailable`, `wholesaleDescription`, `wholesaleMinQtyKg`, `wholesaleFormats`, `wholesaleTiers` de `Product`, clé `isWholesale` de `getMediaData()` (aucun lecteur), `Media::isWholesale`, `Faq::isWholesale` et le filtre de `FaqRepository::findActive()` (toutes les FAQ actives s'affichent sur `/faq-miel`). Aucune migration (décision du 2026-11-29). Vérifié : 115 tests, PHPStan sans erreur, `lint:twig`, `lint:container`, `lint:yaml`, `cache:warmup` prod, `debug:router`, `doctrine:schema:validate --skip-sync` (fonctionne sans base) ; script jetable hors dépôt : chaque propriété des champs EasyAdmin Produit, FAQ et Blog (index, détail, création, édition ; rôles super-admin et opérateur) et de `MediaType` lisible et écrivable sur une entité vierge, témoin en échec avec les anciens fichiers d'admin. Non vérifié : rendu de l'admin et parcours navigateur (fin de 0.4). Synthèse de la 0.2, en 3 PR : partie publique et liens (#10), CSS, images et `body_attrs` (#11), admin et modèle (celle-ci). Restent volontairement : migrations héritées, `docs/audit-*`, message `is_wholesale` du README (jusqu'en 0.4). **Sous-phase 0.2 terminée.** |
| 2026-11-29 | 0.3 : inventaire des modules « miel » (lecture seule) : aucune relation ni colonne d'une autre table alimentée par `HoneyTasting`, aucun test concerné, aucune règle dans `style.refactor.css` ni `responsive.css` ; découpage en 3 PR (guide, carnet, `HoneyTasting`). Guide sensoriel retiré (1/3) : `GuideSensorielController` (route `app_guide_sensoriel`), `GuideSensorielDataProvider`, `templates/guide/`, `pages/guide-sensoriel.css` et `pages/guide-sensoriel.js`, et dans le même commit les 7 liens (en-tête bureau et tiroir mobile, pied de page, accueil, fiche produit, FAQ, page `qualite-et-analyses`) et l'entrée du sitemap. Ancienne URL en 404, sans redirection (`router:match` : aucune route). Vérifié : 115 tests, PHPStan sans erreur, `lint:twig`, `lint:container`, `lint:yaml`, `cache:warmup` prod, `debug:router` ; script jetable hors dépôt : noms de routes cités dans les templates et `src` (`path`, `url`, `generateUrl`, `redirectToRoute`, `generate`, `linkToRoute`, `'route' =>`) comparés à `debug:router`, aucun nom introuvable avant comme après. Aucun lien vers le guide ni le carnet dans les migrations (pas de fixtures ni de seeds) ; non vérifié : contenus saisis dans les bases locales, sitemap avec `SITE_INDEXABLE=true` et parcours navigateur (stack non démarrable avant 0.4). Constat : sur base neuve, « Liens utiles » du pied de page ne contient plus que « FAQ » (pages migrées à `is_foot = false`). Restent : carnet de dégustation (2/3), `HoneyTasting` (3/3). |
| 2026-11-29 | 0.3 : carnet de dégustation public retiré (2/3) : `TastingNotebookController` (routes `app_tasting_notebook` et `app_tasting_notebook_autosave`, réservées à `ROLE_ADMIN`, CSRF `tasting_notebook`), `templates/tasting_notebook/index.html.twig`, et dans le même commit les 2 liens en dur `/carnet-degustation-miel` de l'en-tête (menu bureau et tiroir mobile, blocs `is_granted('ROLE_ADMIN')` retirés en entier) ; le menu « À propos » compte 4 entrées pour tous. Anciennes URL en 404, sans redirection (`router:match` : aucune route). État intermédiaire voulu : le CRUD « Fiches de dégustation » reste consultable (liste, détail, PDF ; création et édition déjà désactivées), mais plus aucune fiche ne peut être créée ; `HoneyTastingRepository::findOneByNameCaseInsensitive()` n'a plus d'appelant. Vérifié : 115 tests, PHPStan sans erreur, `lint:twig`, `lint:container`, `lint:yaml`, `cache:warmup` prod, `debug:router` (241 routes), `doctrine:schema:validate --skip-sync` ; script jetable des noms de routes : aucun nom introuvable avant comme après. Non vérifié : parcours navigateur (stack non démarrable avant 0.4). Reste : `HoneyTasting` (3/3 : entité, dépôt, CRUD et menu admin, `HoneyTastingSchema`, `HoneyTastingPdfRenderer`, `HoneyTastingExtension`, template PDF). |
| 2026-11-29 | 0.3 : `HoneyTasting` retiré (3/3) — entité et dépôt, CRUD admin « Fiches de dégustation » (réservé à `ROLE_ADMIN`) et `templates/admin/honey_tasting/`, `HoneyTastingSchema`, `HoneyTastingPdfRenderer`, `HoneyTastingExtension` (fonction Twig `honey_tasting_group`), `templates/tasting_notebook/` (ne contenait plus que `pdf.html.twig`), et dans le même commit l'entrée de menu et le `use` de `DashboardController` (la section « Utilisateurs » garde « Messages » pour tous les rôles). Aucune migration (décision du 2026-11-29) : table `honey_tasting` et index `uniq_honey_tasting_taster_name_ci` orphelins sur les bases locales déjà migrées. Factures non concernées : `InvoicePdfRenderer` ne dépend que d'`Invoice`, de Dompdf, de Twig et d'`invoice/pdf.html.twig` (`debug:container`). Vérifié : 115 tests, PHPStan sans erreur, `lint:twig`, `lint:container`, `lint:yaml`, `cache:warmup` prod (après `cache:clear --env=prod` : l'ancien conteneur prod référençait encore la classe supprimée), `debug:router` (233 routes, plus aucune `admin_honey_tasting_*`), `doctrine:schema:validate --skip-sync` ; scripts jetables hors dépôt : noms de routes cités comparés à `debug:router` (aucun nom introuvable avant comme après), et `DashboardController::configureMenuItems()` joué pour OPERATOR et ADMIN (noyau de test, SQLite en mémoire) : chaque entrée pointe vers un CRUD enregistré et sa route `*_index`, ou vers une route existante, aucune section vide. Non vérifié : rendu de l'admin et parcours navigateur (stack non démarrable avant 0.4, ajoutés au parcours manuel de fin de 0.4). Synthèse de la 0.3, en 3 PR : guide sensoriel (#13), carnet de dégustation public (#14), `HoneyTasting` (celle-ci). Restes inscrits au plan : « Liens utiles » du pied de page (phase 2), catégorie FAQ « Usage, dégustation et habitudes » (phase 1). Restent volontairement : migrations héritées (jusqu'en 0.4), champs `tasting*` de `Product` (phase 1), `docs/audit-*` (constats datés). **Sous-phase 0.3 terminée.** |
| 2026-11-29 | 0.4 : inventaire de la 0.4a (lecture seule) puis retrait de `ProductLot` — entité et dépôt, CRUD admin « Numéros de lot » (réservé à `ROLE_ADMIN`, action « lot courant » par GET sans CSRF), champ `lots` et méthodes `getLots()` / `getCurrentLot()` de `Product`, entrée du menu du tableau de bord ; « quality hold » conservé ; aucune migration (table `product_lot` orpheline sur les bases déjà migrées). Routes : 233 → 225 (les 8 `admin_product_lot_*`). Décisions de la 0.4a consignées (données de base, migrations au démarrage, traces Mercure, chaîne de migrations) ; question ouverte n° 3 tranchée ; restes repérés ajoutés aux phases 1, 2, 3 et 7. Vérifié : PHPUnit (115 tests), PHPStan, `lint:twig`, `lint:container`, `lint:yaml`, cache prod, `doctrine:schema:validate --skip-sync`, menu et champs admin rejoués par script pour OPERATOR et ADMIN ; sans parcours navigateur. |
| 2026-11-29 | 0.4 : traces Mercure retirées — aucun paquet (`composer.json`, `composer.lock`), hub, publisher ni `EventSource` dans le dépôt ; retirés : `MERCURE_EXTRA_DIRECTIVES` de `compose.override.yaml` (lue nulle part), balises de recette vides `symfony/mercure-bundle` de `compose.yaml`, condition `not path /.well-known/mercure*` du matcher `@phpRoute` du `Caddyfile` (reste `not file {path}`) ; commentaire du bloc `format filter`, conservé, réécrit pour décrire le masquage du paramètre `authorization`. Seul changement de comportement : une requête `/.well-known/mercure…` part vers Symfony (sa 404) au lieu de la 404 de Caddy. Vérifié : `frankenphp validate` en dev et en variante prod (contre-épreuve en échec), JSON adapté et `docker compose config` comparés avant/après, PHPUnit (115 tests), PHPStan ; démarrage réel de Caddy et routage non vérifiés, sans parcours navigateur. |
| 2026-11-29 | 0.4 : migration initiale unique — les 86 migrations héritées supprimées (`migrations/.gitignore` conservé), `Version20261129140016` générée par `doctrine:migrations:diff` sur une base PostgreSQL 16.16 vide (projet compose jetable `ziyada-migr`, supprimé ensuite), sans retouche : 30 tables (25 entités, 4 tables de jointure, `messenger_messages`), 26 index, 14 index uniques, 28 clés étrangères ; aucune trace de `honey_tasting`, `wholesale`, `product_variant` ni `product_lot` ; `idx_order_payment_reference` et `uniq_product_slug` (audit de code) présents ; aucune donnée (données de base par commande console, à venir). Vérifié sur la base jetable : `migrate`, `schema:validate` sans `--skip-sync`, `diff` sans changement, `migrate first` (ne reste que `doctrine_migration_versions`) puis `migrate`, contre-épreuve (colonne ajoutée à la main détectée) ; PHPUnit (115 tests), PHPStan. README : cause `is_wholesale` retirée de la « Limite actuelle », qui reste pour la course `php` / `messenger-worker` ; toute base locale existante est à recréer. Démarrage de la stack complète non vérifié, sans parcours navigateur. |
| 2026-11-29 | 0.4 : commande de données de base `app:setting:init` (`InitSettingCommand`) — crée par l'ORM le `Setting` unique s'il n'en existe aucun (`website_name` « Ziyada », `currency` « EUR », `taxe_rate` NULL, champs obligatoires vides, aucune donnée légale ni e-mail), avec le `Media` vide du logo comme `SettingCrudController::createEntity()` (un seul `persist`, par cascade), puis invalide le cache du storefront ; si un `Setting` existe, ne modifie rien et sort en succès. Pool `cache.storefront` : adaptateur filesystem sous `var/share/<env>` ; invalidation effective entre console et web en dev (volume `app_var` partagé), seulement par `exec` en production (phase 7). Test unitaire `InitSettingCommandTest` (2 cas, `CommandTester`). Vérifié : PHPUnit (117 tests), PHPStan, `lint:container`, `lint:yaml`, `lint:twig` ; sur une base jetable (projet `ziyada-migr`, supprimé ensuite) : commande lancée deux fois, une seule ligne `setting` et une ligne `media` ; script jetable : avant la commande, `RuntimeException « Setting manquant en base. »` dans `CartService` et repli « Mon site » ; ligne insérée en SQL restée invisible dans le pool réel (contre-épreuve) ; après, taux 0 lu et « Ziyada » servi par le pool réel ; champs d'édition de `SettingCrudController` (`ROLE_SUPER_ADMIN`) lisibles et inscriptibles, `logoMedia.filename` compris, témoin sans `Media` en échec. Ajouts au plan : TVA (phase 3), singleton `Setting` (phase 6), premier déploiement (phase 7), parcours manuel de la 0.4. Sans parcours navigateur. |
| 2026-11-29 | 0.4 : démarrage fiable de la stack en local — `docker-entrypoint.sh` : `composer install` et migrations seulement si la commande est `frankenphp` (service `php`) ; `messenger-worker` et les `run` ponctuels (`bin/console …`, `php …`) n'attendent plus que la base. `compose.yaml` : `messenger-worker` dépend de `php` sain, `start_period` du healthcheck de `php` porté à 180 s (test, intervalle, timeout et essais de l'image inchangés, vérifié par `docker inspect`). `compose.override.yaml` : `php` dépend d'`init-perms` (`service_completed_successfully`), healthcheck d'`init-perms` désactivé. Constaté sur main (projet jetable `ziyada-migr`, Compose v5.6.0) : `up -d --wait` en échec à chaque démarrage (`init-perms exited (0)`) ; `vendor/` vide, 2 démarrages sur 2 : worker en échec « Symfony Runtime is missing » (4 puis 3 redémarrages) puis migration exécutée par le worker ; `vendor/` rempli, 1 sur 1 : `php` redémarré 2 fois sur « Unable to create the "cache" directory » (course avec `init-perms`). Après : 3 démarrages depuis zéro (`vendor/` vide ou rempli) en succès en 7 à 17 s, sans redémarrage, `composer install` et migrations une seule fois et dans `php` ; `restart` de `php` sans migration (sain en 6 s) ; par `exec` : `doctrine:schema:validate`, PHPUnit (117 tests), `app:setting:init`, `/` en 200, `/contact` en 500 (`MAILER_DSN` vide, non corrigé). README « Démarrer en local » (`up -d --wait` puis `exec`, voie sans base conservée) et `CLAUDE.md` § 3 : « Limite actuelle » retirée. Non vérifié : runners GitHub (CI au prompt suivant), production, parcours navigateur. |
| 2026-11-29 | 0.4 : ✅ terminé — démarrage de la stack en CI : le job « Tests » (nom inchangé) construit les images par bake puis démarre la stack de dev sur base neuve (`up -d --wait --no-build`), avec `IMAGES_PREFIX=ziyada-` pour bake et compose, UID/GID du runner transmis à compose par `GITHUB_ENV`, `.env.dev.local` généré à chaque exécution (mot de passe Postgres et `APP_SECRET` aléatoires, masqués, rien de commité) ; puis `doctrine:schema:validate` sans `--skip-sync`, `app:setting:init` deux fois (« Setting créé » puis « déjà présent »), contrôle HTTP en suivant les redirections (200 attendu), versions Docker affichées en tête, `ps -a` et logs en cas d'échec, `timeout-minutes: 20`. Job « PHPUnit & PHPStan » inchangé. `MAILER_DSN=smtp://mailer:1025` (service `mailer`, Mailpit) ajouté au `.env.dev.local` de la CI et à l'exemple du README : vide, `/contact` répond en 500 (« The mailer DSN must contain a scheme. »). Répétition locale avant push (clone neuf sans `.env.dev.local` ni `vendor/`, projets compose jetables supprimés ensuite, Compose v5.6.0, chaque bloc `run:` joué en `bash -e`) : job en succès sous l'UID 1000, puis sous 1001:1001 sans entrée passwd avec un espace de travail appartenant à 1001 (démarrage en 17,5 s, aucun redémarrage) ; contre-épreuve sans UID transmis : `up --wait` en échec (`/app/vendor` non créable) ; étape `app:setting:init` en échec si la commande échoue ou si le message attendu manque ; `mailer:test` reçu dans Mailpit (API) ; `/contact` laissé hors du contrôle HTTP (réservé à `ROLE_USER`, 302 vers `/login`) ; actionlint sans erreur. CI verte (exécution 46282104946, `ubuntu-latest`) : Docker 29.4.2, Compose v5.1.3 (plus ancien que le v5.6.0 local : `up -d --wait` y a réussi), buildx v0.39.1 ; runner en UID 1001 (utilisateur « runner », avec entrée passwd sur le runner ; dans les conteneurs `php` et `messenger-worker`, 1001 sans entrée passwd, comme dans la répétition) ; démarrage des services en 19 s, job « Tests » en 67 s, job « PHPUnit & PHPStan » en 25 s. Envoi réel du formulaire de contact : couvert par le parcours de référence du 2026-11-29 (formulaire de contact et Mailpit OK, rapport en bloc). Non vérifié : réutilisation du cache gha sur une exécution ultérieure. |
| 2026-11-29 | 0.4 : parcours manuel de référence fait par Aurélien à la fin de la 0.4a, sur la stack démarrée (base neuve, `app:setting:init`, rôles SUPER_ADMIN, ADMIN et OPERATOR) : tous les points de la liste de contrôle OK, rapport en bloc sans détail par point. Seul écart, attendu : `/page/qualite-et-analyses`, `/page/notre-boutique`, `/page/notre-selection` et `/page/provenance` en 404 (pages jamais créées en base neuve, phase 2). Case globale du parcours non cochée : re-passe ciblée en 0.4c, après EasyAdmin et Dompdf. |
| 2026-11-29 | 0.4 : préfixe d'image `ziyada-` par défaut — `${IMAGES_PREFIX:-}` → `${IMAGES_PREFIX:-ziyada-}` aux 3 emplacements (`compose.yaml` `php` et `messenger-worker`, `compose.override.yaml` `init-perms` ; aucun dans `compose.prod.yaml`, qui hérite de `compose.yaml`). Constat : sans `export`, le build nommait l'image `app-php` et réécrivait ce tag local. `.env` et workflow CI inchangés (la valeur n'est pas mise dans `.env`, sinon elle passerait dans l'environnement des conteneurs et de Symfony). Mesuré sans export (Compose v5.6.0, buildx v0.38.1) : `config --images` en dev et en prod, et tags de `buildx bake --print` sur `compose.yaml` + `compose.override.yaml` : `ziyada-app-php` ; `IMAGES_PREFIX=foo-` : `foo-app-php` partout ; `IMAGES_PREFIX=` vide : `ziyada-app-php` (plus de retour possible au nom générique). Diff de `docker compose config` avant/après : uniquement les lignes `image` (3 en dev, 2 en prod, 2 tags bake), aucune variable ajoutée. Contre-épreuve (défaut vide remis temporairement) : `app-php`, puis restauré. 117 tests (`exec php composer test`). README (étape 1, l'export n'est plus nécessaire) et `CLAUDE.md` § 3 mis à jour. À reprendre en phase 7 : le guide de mise en production exporte `.env.prod.local` dans le shell, qui l'emporterait sur ce défaut s'il définissait `IMAGES_PREFIX`. |
| 2026-11-30 | 0.4 : **sous-phase 0.4a terminée** (plan scindé en 0.4a, 0.4b et 0.4c). Migration initiale unique générée depuis les entités et commande `app:setting:init` pour le `Setting` de base. `ProductLot` et traces Mercure retirés. Démarrage fiable de la stack en local (seul `php` installe et migre) et retour à `exec`. CI qui démarre la stack sur base neuve et lance `doctrine:schema:validate`, verte sur `ubuntu-latest`. Parcours manuel de référence fait par Aurélien (2026-11-29), re-passe ciblée prévue en 0.4c. |
| 2026-11-30 | 0.4b : URL renommées — fiche produit `/miels/{slug}` → `/produits/{slug}` (exigence `[a-z0-9-]+` conservée), FAQ `/faq-miel` → `/faq`, noms de route inchangés, anciennes URL en 404 sans redirection. Liens en dur remplacés par `path()` dans 5 gabarits (panier, comparateur, carte produit, en-tête, pied de page) et par `/produits/` dans 3 modules JS (panier, recherche, favoris) ; commentaire CSS et chemin par défaut de `scripts/seo-smoke-test.sh` mis à jour. Test de routage `StorefrontRoutesTest` (5 cas) : 122 tests verts, PHPStan sans erreur. Vérifié sur projet jetable (base neuve, `SITE_INDEXABLE=true`, hôte `ziyada.fr`) : 200 sur `/produits/<slug>`, `/faq`, sitemap ; 404 sur `/produits`, `/miels/<slug>`, `/faq-miel` ; canonical, `og:url`, JSON-LD et sitemap en `https://ziyada.fr/produits/…` et `/faq`. Slug invalide : 500 en dev, lien vide journalisé en prod. Suites ajoutées en phases 1, 2 et 6. `CLAUDE.md` § 8 et § 9 et `docs/product-lifecycle-seo.md` mis à jour. |
| 2026-11-30 | 0.4b : `my-commerce` retiré de `scripts/backup.sh` et des docs techniques. Script : `POSTGRES_USER` par défaut `postgres` puis `POSTGRES_DB` par défaut `POSTGRES_USER` (mêmes défauts que l'image), volumes depuis `COMPOSE_PROJECT_NAME` (défaut `ziyada`), volume introuvable → erreur journalisée, e-mail `[BACKUP FAILED] ziyada` et sortie 1 après la copie distante du dump (auparavant : médias sautés sans message, sortie 0). Docs : `ziyada` comme valeur d'exemple dans `mise-en-production.md`, `cron-tasks.md` et `backup-strategy.md`, bandeaux conservés ; `CLAUDE.md` § 9 (statut de `cron-tasks.md`). Vérifié : `bash -n` et shellcheck 0.10.0 sans avertissement (avant et après) ; banc jetable (faux `pg_dump`, `docker`, `rclone`, `mail`, volumes simulés) sur 8 cas, plus 2 cas de contre-épreuve sur la version de `main` (volumes absents avec rclone configuré : aucun e-mail, aucun message, sortie 0 ; rclone non configuré : même comportement qu'après) ; `lint:yaml` et 122 tests. Plan : items de phase 4 « deux `<h1>` » et « `FAQPage` en double » **rétablis** (commit absent de la fusion de la PR #24), le second constaté au rendu ; réécriture de `seo-guide.md` ajoutée en phase 4 ; variables de production et défauts de `backup.sh` en phase 7. **Sous-phase 0.4b terminée.** |
| 2026-11-30 | 0.4c : EasyAdmin 4.27.5 → 4.29.18 (`composer.json` : seule la contrainte d'EasyAdmin change, `^4.29.18`), 17 paquets dans `composer.lock` (EasyAdmin, 5 `doctrine/*`, 5 `symfony/*-contracts`, 5 polyfills, `symfony/ux-twig-component` 2.31.0 → 2.36.0), `symfony.lock` inchangé ; `config/reference.php` régénéré en commit séparé (+4/−1 dans le commentaire `@psalm-type`, cause : ux-twig-component 2.36.0). `composer audit` : 25 → 6 avis, les 19 d'EasyAdmin corrigés, restent les 6 de Dompdf. Vérifié dans des clones neufs, avant et après : `composer validate`, 122 tests, PHPStan, `lint:twig`, `lint:container`, `lint:yaml`, `cache:warmup` prod ; `debug:router` : 225 routes, seule différence le défaut `_locale: fr` retiré des 152 routes CRUD (sans effet, locale unique `fr`) ; menu, actions et champs des 19 CRUD identiques pour OPERATOR, ADMIN et SUPER_ADMIN (seules des propriétés nouvelles, à leur valeur par défaut) ; matrice des statuts HTTP identique sur projet jetable (4 profils × 21 pages) ; HTML des index et fiches Avis, Expéditions et Réglages comparé. Différences visibles : lignes des listes cliquables (ouvrent l'édition), modale de suppression générique (« Êtes-vous sûr de vouloir %action_name% ? » complété en JS, bouton « Confirmer », plus de « Cette action est irréversible »), commentaire d'avis affiché sans double échappement, titre « Tableau de bord » sur `/admin`, attribut mal formé sur les badges du menu (gabarit d'EasyAdmin, sans effet visible). Dépréciations à l'exécution : `linkToCrud` (18 entrées du menu) en plus des 192 `addPanel` déjà présents ; au conteneur : 17, inchangé. Non vérifié : recette navigateur OPERATOR et ADMIN (case laissée ouverte), scripts Composer non joués dans le dépôt de travail (`--no-scripts`). Suite ajoutée en phase 8 : migration vers EasyAdmin 5.x. |
| 2026-11-30 | 0.4c : actions personnalisées de l'admin passées en `#[AdminRoute]` (régression worker d'EasyAdmin 4.29.17 : `AdminRouterSubscriber` garde d'une requête à l'autre l'indicateur « déjà traitée », une URL legacy `?crudAction=` servie par un worker déjà passé par une page d'admin perd son contexte → 500). 9 routes ajoutées en GET seul (`debug:router` : 225 → 234, aucune retirée ni modifiée), `entityId` lu dans les attributs de la requête ; méthode, contrôles de rôle et jeton CSRF inchangés. Test de non-régression `CustomActionsWorkerTest` (noyau gardé entre les requêtes, base SQLite ; `pdo_sqlite` ajoutée aux extensions du job CI « PHPUnit & PHPStan ») : 11 échecs sur le code d'avant, 11 OK après ; POST → 405 sur les 9 routes. Suite : 133 tests OK, PHPStan OK. Projet jetable, 9 actions × ADMIN et OPERATOR, avant/après : 1 worker, avant 11 réponses 500 sur 18, après 18 résultats conformes au tableau de la 4.27.5 ; workers par défaut, avant 4 réponses 500 sur 18 (intermittent), après 3 passes × 18 conformes. Dépréciation « méthode sans #[AdminRoute] » : 22 occurrences sur 10 pages d'admin avant, 0 après. Seuls changements visibles : URL des actions (`/admin/<crud>/{entityId}/<action>`), 403 au lieu de 500. Relevés non corrigés, ajoutés en 0.4c (« Actions personnalisées de l'admin »), dont `sendRefundEmail` accessible à un OPERATOR. |
| 2026-12-01 | 0.4c : `sendRefundEmail` refusé hors ROLE_ADMIN (403 « E-mail de remboursement réservé aux administrateurs. »), contrôle en tête de méthode avant le jeton CSRF, comme `processRefund` ; aucun changement pour ADMIN. Inventaire des 9 actions personnalisées (rôle exigé / lien affiché / rôle voulu) : seul écart de ce type. Base des tests de l'admin extraite dans `AdminWebTestCase` (commit séparé, `CustomActionsWorkerTest` : 11 tests, 26 assertions avant comme après). Test `OrderRefundEmailAccessTest` : OPERATOR avec le jeton de son lien « Expédier » → 403, e-mail non marqué, file vide ; ADMIN → 302 vers la fiche, e-mail marqué, 1 message en file. Contre-épreuve sur le code de main : test OPERATOR en échec (302), test ADMIN OK. Suite : 135 tests, 329 assertions OK, PHPStan OK. Projet jetable, base neuve par scénario : avant, OPERATOR 302 et e-mail dans Mailpit ; après, OPERATOR 403, `refund_email_sent_at` vide, 0 e-mail ; ADMIN 302 et 1 e-mail, avant comme après. |
| 2026-12-01 | 0.4c : Dompdf 2.0.8 → 3.1.6 (`composer.json` : seule la contrainte de Dompdf change, `^3.1.6`), 7 paquets dans `composer.lock` (`dompdf/dompdf` ; `phenx/php-font-lib` et `phenx/php-svg-lib` remplacés par `dompdf/php-font-lib` et `dompdf/php-svg-lib` 1.0.2 ; `masterminds/html5` 2.10.0 → 2.12.0 ; `sabberworm/php-css-parser` 8.9.0 → 9.5.0), `symfony.lock` et `config/reference.php` inchangés. `composer audit` : 6 → 0 avis, 0 paquet abandonné. Vérifié dans des clones neufs, avant et après : `composer validate`, 135 tests, PHPStan, `lint:twig`, `lint:container`, `lint:yaml`, `cache:warmup` prod. Hors Dompdf, seul `masterminds/html5` sert ailleurs (`symfony/html-sanitizer`, et `symfony/dom-crawler` en dev) : corpus de 17 exemples passé dans les deux nettoyeurs (éditeur, descriptions de catégorie), sortie identique. Factures sur projet jetable (base neuve, logo PNG, commande payée à deux lignes accentuées), par les 3 chemins (pièce jointe de l'e-mail de confirmation via `messenger:consume async` lue dans Mailpit, compte client, admin) : 200 `application/pdf`, `%PDF-1.7`, 1 page A4, texte (`pdftotext`) identique entre chemins et avant/après, rendu à 150 dpi identique au pixel (0 pixel différent), mêmes polices (sous-ensembles DejaVu Sans) et même image ; 43 265 → 43 427 octets. Test `InvoicePdfRendererTest` sans base (en-tête, page, police intégrée, logo intégré ou absent, nom du fichier), vert sur 2.0.8 et 3.1.6, contre-épreuve en échec sur un chemin de logo faussé ; assertion sur `00E9` abandonnée (table ToUnicode en plage identité dans les deux versions). Suite : 139 tests, 349 assertions. Non vérifié : comparaison visuelle par Aurélien (case laissée ouverte), logo SVG, scripts Composer non joués dans le dépôt de travail (`--no-scripts`). Ajouts : logo raster ou SVG converti (phase 2), recette navigateur avec Stripe et Colissimo (phase 3). |
| 2026-12-01 | 0.4c : `composer audit` en CI. Workflow séparé `.github/workflows/audit.yaml`, job « Audit des dépendances » : `composer audit --locked` sans vendor, setup-php 8.4 avec `tools: composer:2.11`, `permissions: contents: read`, délai de 5 min. Déclencheurs : push sur `main`, `pull_request`, `workflow_dispatch` et chaque lundi à 6 h 17 UTC. Groupe de concurrence distinct de celui de `ci.yaml` (nom du workflow). Valeurs par défaut de Composer 2.11 (échec sur avis, paquet abandonné ou malveillant), aucune exception, `composer.json` inchangé, `ci.yaml` inchangé. Veille sécurité : règle d'exception (`config.policy`, `config.audit` déprécié) et tableau des exceptions (vide). `CLAUDE.md` § 6 : la CI verte inclut l'audit des dépendances. Vérifié : actionlint 1.7.12 sans erreur sur `audit.yaml` et `ci.yaml`. `composer audit --locked` avec Composer 2.11.3, sans vendor : `composer.lock` actuel → code 0 (« No security vulnerability advisories found ») ; contre-épreuve sur le `composer.lock` de `86fb8f5` (Dompdf 2.0.8) → code 1, 6 avis `dompdf/dompdf`. Non vérifié : exécution sur GitHub Actions (case laissée ouverte jusqu'au premier run vert), contre-épreuve en CI après fusion. |
| 2026-12-01 | 0.4c (E1) : `approveReview`, `rejectReview`, `createLabel` et `syncTracking` en POST seul avec un jeton CSRF de session par action et par entité (`admin_review_approve_42`, `admin_shipment_create_label_7`…), lu dans le corps de la requête (`_token`, type vérifié avant `isCsrfTokenValid`). Ordre des contrôles : rôle, entité (404 d'EasyAdmin), jeton (403), action. Boutons de la liste et de la fiche rendus en `<form method="post">` par le gabarit `admin/action/post_with_csrf.html.twig` (mêmes classes CSS qu'avant) ; `renderAsForm()` en garde si les actions passent en menu déroulant. Confirmation EasyAdmin avant `createLabel`, `%entity_id%` remplacé côté serveur (EasyAdmin le vidait sur la liste). Redirections après POST valide : 302 vers la liste des avis (avis), vers la fiche de l'expédition (expéditions). Identifiants des 7 jetons figés par `AdminActionCsrfTest` (dont les 3 des actions de commande, E2). Colissimo simulé en test (`MockHttpClient`) : 0 appel sur un refus, 1 sur une action valide. Aucun sélecteur de `admin-tour.js` ni du CSS/JS de l'admin ne vise ces 4 actions. Vérifié : `composer test` 167 tests, 697 assertions (28 nouveaux) ; PHPStan sans erreur ; `lint:twig templates` (61 fichiers), `lint:container` ; `debug:router` : les 4 routes en POST, `downloadLabel` et `downloadPdf` en GET. Contre-épreuve sur `src/` et `templates/` de `main` : 34 des 39 tests touchés échouent, les 5 qui passent sont les actions restées en GET. Non vérifié : aucun parcours navigateur ; la modale de confirmation n'est prouvée que par ses attributs. Relevés de l'inventaire ajoutés en 0.4c (E2, E3, PR D, phase 3). |
| 2026-12-01 | 0.4c (E2) : `shipOrder`, `processRefund` et `sendRefundEmail` sur le mécanisme de l'E1 (`AdminActionCsrfTrait`, gabarit `admin/action/post_with_csrf.html.twig`) : routes en POST seul, boutons `linkToCrudAction()` rendus en `<form method="post">` avec le jeton dans `_token` ; `ACTION_CSRF_ID` (`admin_order_action`), `actionUrl()` et l'ancien contrôle du jeton dans l'URL supprimés. Ordre des contrôles inchangé : rôle (ROLE_ADMIN en tête de méthode pour le remboursement et l'e-mail, OPERATOR via `access_control` pour l'expédition), entité (404), jeton (403), action. `confirm()` JS remplacé par la modale d'EasyAdmin (`askConfirmation`), textes repris tels quels, boutons « Rembourser » et « Envoyer » ; pas de confirmation pour « Expédier ». « Email remboursement envoyé ✓ » : action `refundEmailSent` rendue en `<span>` désactivé par `admin/action/refund_email_sent.html.twig` (elle pointait sur `sendRefundEmail` sans jeton). `?weight=` supprimé (aucune page ne l'envoyait), poids fixe de 500 g en constante. Tests : Colissimo simulé (`MockHttpClient`), Stripe simulé par le client HTTP global de la librairie (`ApiRequestor::setHttpClient()`), état statique de Stripe remis à zéro avant et après chaque test ; 10 formes de jeton invalide par action (dont l'ancien jeton partagé et l'ancien paramètre `token`) → 403 sans écriture, sans message en file ni appel externe ; opérateur refusé sur les 2 actions ADMIN avec un jeton valide de sa session. Vérifié : `composer test` 183 tests, 1 219 assertions (16 nouveaux), vert aussi en ordre aléatoire (graines 20261201 et 4242) ; PHPStan sans erreur ; `lint:twig templates` (62 fichiers), `lint:container` ; `debug:router` : les 3 routes en POST. Contre-épreuve sur `src/` et `templates/` de `main` : 22 des 29 tests touchés échouent (les 7 qui passent visent les actions de l'E1) : 11 faute de formulaire à lire, 7 sur le contrôle de sécurité (`token=` dans la page, GET accepté), 4 sur la méthode de la route (POST refusé par une route GET). Non vérifié : aucun parcours navigateur ; la modale n'est prouvée que par ses attributs ; vrai Stripe et vrai Colissimo. |

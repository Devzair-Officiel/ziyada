# Produits, marque et thème — Ziyada

> Document de référence pour le catalogue, l'identité visuelle, le ton éditorial et la conformité des textes. **Version 2 (2026-12-21)** : palette, boutons et typographie validés sur la maquette (section 3). Version 1 (2026-11-19) établie à partir des visuels produits fournis.

## 1. La marque

- **Nom** : Ziyada — **domaine** : `ziyada.fr`.
- **Univers** : produits bien-être naturels, avec une identité à la fois botanique et artisanale. Les étiquettes mettent en avant l'origine et le mode de fabrication (« saponification à froid », « pressée à froid », « d'Éthiopie », « montagnes de l'Altaï »).
- **Signature graphique** (relevée sur toutes les étiquettes) : le mot **ZIYADA** en capitales fines et espacées, surmonté d'un petit motif losange entre deux flèches, souligné d'un filet horizontal.
- **Cible** : particuliers (B2C), France métropolitaine, francophone.

## 2. Catalogue identifié

Relevé sur les 12 visuels fournis. Les intitulés sont ceux des étiquettes ; les prix, stocks, ingrédients et descriptions restent à renseigner (phase 1).

| Gamme | Produit (étiquette) | Format | Mention d'étiquette |
|---|---|---|---|
| Savons | Savon Nila & Ghassoul | pain de savon | « Éclaircissant visage et corps » · saponification à froid |
| Savons | Savon Nigelle & Charbon actif | pain de savon | « Purifiant visage et corps » · saponification à froid |
| Savons | Savon Café & Collagène | pain de savon | « Anti Âge visage et corps » · saponification à froid |
| Huiles | Huile de nigelle d'Éthiopie | flacon 100 ml | « 100 % naturelle — pressée à froid » |
| Résines | Shilajit pur des montagnes de l'Altaï | pot 50 g | — |
| Gélules | Gélules Costus indien | 60 gélules | — |
| Gélules | Gélules Spiruline | 60 gélules | — |
| Gélules | Gélules Shilajit | 60 gélules | — |
| Gélules | Gélules Moringa | 60 gélules | — |
| Capsules | Capsules à l'huile de nigelle | 60 capsules (flacon ambré) | — |
| Gummies | Gummies Collagène+ | 60 gummies | — |
| Gummies | Gummies Huile de nigelle | 60 gummies | — |
| Déodorants | 3 produits, un par senteur (références à fournir) | — | — |

> ⚠️ Les mentions « éclaircissant » et « anti âge » sont des **allégations** : voir la section 7 avant de les reprendre sur le site.

### Arborescence de catégories proposée (validée le 2026-12-16)

1. **Huiles** — huile de nigelle
2. **Gélules et capsules** — costus indien, spiruline, shilajit, moringa, capsules d'huile de nigelle
3. **Gummies** — collagène+, huile de nigelle
4. **Savons** — nila & ghassoul, nigelle & charbon actif, café & collagène
5. **Résines** — shilajit pur
6. **Déodorants**

Chaque catégorie aura une page avec une introduction courte et utile (SEO/GEO) et ses produits. Une catégorie ne doit pas être vide au lancement.

## 3. Identité visuelle (charte validée le 2026-12-21)

### Univers observé sur les packagings

- **Gamme « kraft » (savons, huile)** : étiquette crème/kraft, bleu nuit et or, fleurs de coton et petits motifs (flèches, attrape-rêves, mortier).
- **Gamme « noir et or » (gélules, capsules)** : étiquette noire, titres en or, filet blanc, motifs ethniques colorés.
- **Gummies** : étiquettes plus claires, sur fonds colorés (rose, beige).

Le site doit rester **sobre, chaleureux et naturel** : beaucoup d'espace, des fonds crème, peu de couleurs à la fois, les packshots au premier plan.

### Palette (validée le 2026-12-21)

| Rôle | Couleur | Valeur |
|---|---|---|
| Fond de page | Crème | `#F6EFE3` |
| Fond de sections | Kraft | `#E9DCC6` |
| Fond de carte | — | `#FBF8F1` |
| Texte et contrastes forts | Noir chaud | `#1C1A17` |
| Texte courant | Gris chaud | `#6B6256` |
| Filets | — | `#D8CBB2` et `#E3D6BD` |
| Décoration seulement | Or | `#B58E3C` |
| Décoration seulement | Or clair | `#D9B96B` |
| Bouton principal | Noir chaud, texte crème | fond `#1C1A17`, texte `#F6EFE3` |
| Succès / alerte / erreur | À définir selon le contraste | — |

Le **bleu nuit** des étiquettes n'est **pas repris** sur le site.

Règles de contraste (WCAG AA : 4,5:1 pour le texte courant ; rapports calculés avec la formule WCAG 2.1) :
- **Gris chaud** pour le texte courant sur crème (5,24:1) et sur fond de carte (5,65:1) ; **pas de texte courant gris chaud sur kraft** (4,43:1, sous le seuil).
- Noir chaud sur crème : 15,19:1 ; texte crème sur bouton noir chaud : 15,19:1.
- **Or et or clair : décoration seulement** (filets, motifs, icônes décoratives), **jamais pour du texte porteur d'information** (or sur crème : 2,66:1).

### Typographie (validée le 2026-12-21)

- **Josefin Sans** 300, 400 et 600 : titres, navigation, prix, capitales espacées.
- **Jost** 400, 500 et 600 : texte.
- Contraintes techniques : **2 familles maximum**, fichiers `woff2` **hébergés sur le site** (performance et vie privée), `font-display: swap`, uniquement les graisses ci-dessus.
- En place depuis la 2.1 (2026-12-22) : 6 fichiers `woff2` du jeu latin dans `public/assets/fonts/` (67 264 octets, @fontsource 5.2.5, licence `OFL.txt`), déclarés avec les variables `--zy-*` dans `public/assets/css/theme.css` ; Jost 400 et Josefin Sans 400 préchargés (`templates/components/_font_preload.html.twig`).

### Logo

Source : un PNG noir sur fond transparent de 1774 × 887 px (ornement, mot ZIYADA, filet), **pas de SVG** à ce jour (à demander). Fichiers du site dans `public/assets/images/brand/`, simples recadrages et réductions de la source, sans retouche ni redessin :

| Fichier | Contenu | Dimensions | Usage |
|---|---|---|---|
| `ziyada-logo-compact-noir.webp` | Mot ZIYADA seul | 381 × 96 | En-tête (32 px de haut sur ordinateur, 24 px sur mobile) |
| `ziyada-logo-compact-creme.webp` | Mot ZIYADA seul, crème `#F6EFE3` | 381 × 96 | En-tête transparent sur le haut de l'accueil |
| `ziyada-logo-complet-creme.webp` | Ornement, mot et filet, crème | 415 × 224 | Pied de page (112 px de haut) |
| `ziyada-logo-complet-noir.webp` | Ornement, mot et filet | 415 × 224 | Bloc « À propos de Ziyada » de l'accueil (112 px de haut) ; WebP sans perte tiré du PNG |
| `ziyada-logo-complet-noir.png` | Ornement, mot et filet | 1172 × 632 | Référence ; future facture PDF (raster, aucun SVG fourni) |

La version crème garde la transparence de la source et remplace seulement la couleur.

### Composants et gabarits (phase 2)

Variables CSS pour couleurs, typographies, espacements et rayons ; boutons, cartes produit, badges (nouveau, meilleure vente, rupture), formulaires, fil d'Ariane, avis (étoiles). Pas de bandeau « livraison » (décision du 2026-12-21, `docs/PLAN.md`). Mobile d'abord. Les mêmes variables servent aux **e-mails** et à la **facture PDF**.

### Photographie

- Packshots existants : fond blanc (gélules), fond texturé gris-bleu avec éléments naturels (savons), fonds colorés (gummies). Garder une **cohérence** entre les fiches d'une même gamme.
- Format **carré**, **1200 × 1200 px minimum** ; exporter en haute qualité, le site génère les variantes WebP.
- Chaque image a un **texte alternatif descriptif** (produit, format, contexte), jamais du bourrage de mots-clés.
- Prévoir pour chaque produit : 1 packshot de face, 1 vue d'ambiance, 1 vue du contenu (gélules, savon, huile).

### Image d'accueil

Image plein écran du haut de l'accueil, en page 1 seulement, sous l'en-tête transparent (phase 2.2, PR 2b). Tant qu'elle n'est pas déposée, l'accueil garde un haut de page kraft et un en-tête opaque, sans aucune requête vers un fichier absent.

- **Original** : `docs/image/accueil.jpg`, **jamais commité**. **2560 px de large au minimum** (idéalement 3000 × 2000, paysage 3:2). Le **sujet dans le tiers central** : le recadrage portrait 9:16 n'en garde qu'environ 37 % de la largeur. Le haut de l'image passe sous l'en-tête, assombri par un voile.
- **Variantes** : 6 fichiers WebP, **qualité ~75**, métadonnées retirées, déposés dans `public/assets/images/home/` :
  - paysage, largeur imposée et proportions gardées : `accueil-960.webp`, `accueil-1280.webp`, `accueil-1920.webp`, `accueil-2560.webp` ;
  - portrait, recadré au centre : `accueil-portrait-720.webp` (720 × 1280), `accueil-portrait-1080.webp` (1080 × 1920).
- **Génération** : avec Intervention Image (déjà dans le projet), dans un **projet Docker Compose jetable**, jamais dans la stack de travail. Les 6 fichiers sont exigés : s'il en manque un, ou si l'un n'est pas un WebP lisible, l'accueil fait comme s'il n'y avait pas d'image.

    ```php
    use Intervention\Image\Drivers\Gd\Driver;
    use Intervention\Image\Encoders\WebpEncoder;
    use Intervention\Image\ImageManager;

    $manager = new ImageManager(new Driver());
    $source = '/app/docs/image/accueil.jpg';
    $target = '/app/public/assets/images/home';
    foreach ([960, 1280, 1920, 2560] as $width) {
        $manager->decode($source)->scale(width: $width)
            ->encode(new WebpEncoder(quality: 75, strip: true))->save("$target/accueil-$width.webp");
    }
    foreach ([[720, 1280], [1080, 1920]] as [$width, $height]) {
        $manager->decode($source)->cover($width, $height)
            ->encode(new WebpEncoder(quality: 75, strip: true))->save("$target/accueil-portrait-$width.webp");
    }
    ```

- **Mise en ligne** : les variantes sont commitées avec le code et arrivent par un déploiement, qui redémarre les workers. Le site lit le dossier **une fois par worker** (`HomeHeroImageLocator`) : en local, redémarrer le worker après un dépôt ou un retrait (le mode watch ne suit pas les images).
- **Point focal** : centré par défaut ; à régler par la variable CSS `--zy-hero-focus` (ex. `50% 30%`) si le sujet sort du cadre en portrait.
- **Vidéo** : le conteneur `.zy-hero__media` est prévu pour accueillir une vidéo plus tard ; c'est un chantier à part (`docs/PLAN.md`).
- **Mesure du LCP** : l'image couvre tout l'écran, et Chrome ne la retient pas comme élément LCP (constaté en mesure le 2026-12-23 : il retient alors le logo de l'en-tête). Elle reste préchargée et prioritaire ; ne pas réduire sa hauteur pour cette seule raison (décision du 2026-12-23).

## 4. Ton éditorial

- **Clair, sobre, rassurant, honnête.** Phrases courtes, vocabulaire simple, vouvoiement.
- On décrit des **faits** : origine, méthode de fabrication, ingrédients, format, mode d'emploi, précautions. On évite les promesses.
- Pas de superlatifs non prouvés (« le meilleur », « miracle », « révolutionnaire »).

## 5. Gabarit d'une fiche produit (SEO + GEO)

Objectif : qu'un moteur ou une IA puisse extraire une **réponse directe** puis les détails.

1. **Titre** (`h1`) : nom du produit + format. Exemple : « Huile de nigelle d'Éthiopie — 100 ml ».
2. **Phrase de réponse** (première phrase de la description) : ce que c'est, de quoi c'est fait, comment, quel format. Exemple fondé sur l'étiquette : « L'huile de nigelle d'Éthiopie Ziyada est une huile 100 % naturelle, pressée à froid, en flacon de 100 ml. »
3. **Description factuelle** : origine, fabrication, particularités.
4. **Composition / ingrédients** (liste complète et exacte).
5. **Mode d'emploi** et **conservation**.
6. **Précautions d'emploi** (grossesse, enfants, allergies, avis médical selon le produit — formulation à valider).
7. **Informations pratiques** : contenance ou nombre d'unités, origine, labels réels, numéro de lot et date de durabilité (si géré).
8. **Questions fréquentes** du produit (balisage `FAQPage`).
9. **Avis clients** vérifiés (balisage `Review`), **produits associés**.

Title : « Nom du produit, format | Ziyada » (≈ 60 caractères). Meta description : 140–160 caractères, factuelle, sans allégation non validée.

## 6. Pages de contenu à prévoir

Accueil, catégories, **À propos** (histoire, valeurs, savoir-faire), **Sourcing et fabrication** (origine des matières, méthodes, contrôles), **FAQ générale** (commande, livraison, retours, conservation), **Livraison et retours**, **Contact**, **Blog** (guides et conseils d'usage factuels), pages légales (voir phase 3 du plan).

## 7. Allégations santé et conformité

> **Ce paragraphe n'est pas un avis juridique.** Il liste les points à vérifier et à faire valider (DGCCRF, avocat ou consultant en réglementation) **avant** la mise en vente et avant de publier les textes.

### Pourquoi c'est central

Les produits de bien-être sont encadrés : ce que l'on dit d'un produit (efficacité, bienfaits, résultats) est **réglementé**, et la même règle s'applique à l'étiquette, au site, aux réseaux sociaux et aux contenus de blog. Ces textes alimentent aussi le SEO et le GEO : un contenu exact, mesuré et sourcé est à la fois plus sûr et mieux repris par les IA.

### Points à vérifier

1. **Statut de chaque produit** : complément alimentaire (gélules, capsules, gummies, probablement shilajit et huile de nigelle selon l'usage annoncé), cosmétique (savons, déodorants, huile utilisée en soin de la peau ou des cheveux)… Le statut dépend du produit **et de l'usage annoncé**, et détermine toutes les règles qui suivent.
2. **Compléments alimentaires** : déclaration préalable auprès de la DGCCRF (téléservice dédié), ingrédients autorisés (plantes, substances, « nouveaux aliments »), mentions obligatoires, numéro de lot et date de durabilité minimale. Les allégations de santé sont limitées à celles autorisées au niveau européen (règlement (CE) n° 1924/2006) ; aucune allégation thérapeutique ou de guérison. **Vérifier le statut de chaque ingrédient** (notamment costus indien et shilajit).
3. **Cosmétiques** (règlement (CE) n° 1223/2009) : personne responsable désignée, évaluation de la sécurité, notification du produit, étiquetage (liste INCI, précautions, lot), allégations conformes aux critères communs européens (règlement (UE) n° 655/2013). Les allégations d'**éclaircissement** et d'**anti-âge** sont **sensibles** : à faire valider avant publication.
4. **Vente à distance** : mentions légales complètes, CGV, prix TTC, délais et frais de livraison, **droit de rétractation de 14 jours** (avec ses exceptions, par exemple certains produits d'hygiène descellés), garanties légales, médiation de la consommation.
5. **Données personnelles (RGPD)** : politique de confidentialité, consentement aux cookies et traceurs, registre des traitements, services tiers (Stripe, Google, reCAPTCHA, Sentry, statistiques).

### Règle d'écriture pour le site

| À éviter | À préférer |
|---|---|
| « Éclaircit la peau », « efface les rides » | Description des ingrédients, du procédé (« saponification à froid »), des conseils d'usage |
| « Soigne », « guérit », « traite » | Origine, composition, mode d'emploi |
| « Booste l'immunité », « fait maigrir » | Contenu d'un format, dosage par gélule, précautions |
| Témoignages affirmant un effet santé | Avis sur l'expérience d'achat, la texture, l'usage — modérés avant publication |
| Chiffres ou études non cités | Faits vérifiables et **sourcés** (analyse de laboratoire, certificat), avec la date |

En cas de doute : **ne pas publier l'allégation** et la soumettre pour validation (question ouverte n° 8 du plan).

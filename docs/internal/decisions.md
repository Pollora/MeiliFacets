# MeiliFacets — décisions

Voir aussi : [installation.md](installation.md) · [architecture.md](architecture.md) · [configuration.md](configuration.md) · [lots.md](lots.md) · [pieges.md](pieges.md) · [prix.md](prix.md) · [revue.md](revue.md)

## Validées

| Sujet | Décision |
| --- | --- |
| Nom | **MeiliFacets**, module Pollora générique, réutilisable hors du projet sur lequel il est testé |
| Rôle de MeiliScout | indexation seule ; les facettes sont construites dans MeiliFacets |
| Rendu de la page | WordPress, coût habituel assumé |
| Listing et facettes | Meilisearch |
| Transport | le navigateur interroge Meilisearch en direct — **aucun proxy PHP, aucun repli** |
| Front | classes ES sans dépendance, livrées par le module, markup entièrement surchargeable par le thème |
| Langage | **TypeScript** pour le client navigateur, limité à la syntaxe effaçable. *Renversé le 2026-09-16 : c'était « JavaScript, pas de TypeScript », avec des types en JSDoc que rien ne vérifiait — 56 erreurs dans le code livré.* |
| Intégration | composants Blade ; bloc Gutenberg envisagé plus tard |
| Chargement | état de chargement dans le composant listing, seuils calibrés sur la mesure. *Non livré au 2026-09-22 : lot 3c-3 ouvert.* |
| URLs | chemins natifs WooCommerce conservés, filtres en query vars |
| Panne du moteur | vue Blade de repli annonçant un problème technique. *Étendu le 2026-11-05 au navigateur* : voir « Échec d'une recherche du navigateur ». |
| Diagnostics | en anglais, avec cause et action ; libellés d'interface traduisibles |
| Code | pas de chaînes littérales : énumérations ou constantes. *Pas tenu partout au 2026-09-22 (`R-152`).* |
| Multilingue | non implémenté, mais l'architecture doit le permettre sans refonte |
| Projection des facettes | un champ par taxonomie, posé par le filtre `meiliscout/post/document` ; l'indexable substitué par `meiliscout/indexables` en déclare les réglages. *Précisé le 2026-09-22 : la ligne attribuait le champ à l'indexable.* |
| Taxonomies filtrables | toutes celles indexées par MeiliScout — ce qui est indexé est filtrable |
| Unité de résultat | le produit — il n'apparaît **jamais deux fois** dans un listing |
| Produits variables | quand un filtre ne correspond qu'à certaines variations, on affiche le produit avec les informations de la variation correspondante. *Codé le 2026-10-01, commité le 2026-10-02 (`R-206`, `a4b5319`)* : un document par produit, la carte porte ses variantes (`card.variants`, `Listing\CardVariant` : termes par taxonomie, prix affiché, champs surchargés), projetées par le projet ; serveur (`ResolvedListing::cards()`) et navigateur (`CardView.fieldsOf()`) appliquent la même règle par `VariantChoice`. *Révisé le 2026-10-01, validé par l'utilisateur (« au plus près du natif »)* : les variantes ne s'appliquent **que si un filtre actif les concerne** — une fourchette de prix, ou une facette dont une variante porte la taxonomie ; sinon la carte est rendue telle que projetée (fourchette de prix et liste des valeurs de WooCommerce), et les cartes qu'un projet rend hors listing n'appellent pas `VariantChoice`. Avec un tel filtre : les variantes qui correspondent (chaque facette active qu'elles portent a un terme coché, prix dans la fourchette), la moins chère ; `several_variants` quand plusieurs correspondent ; aucune : carte projetée. Plus de stock dans la variante ni de préférence « en stock d'abord » : le projet projette `get_available_variations()`, qui applique déjà les règles de visibilité et de stock de WooCommerce. Règle verrouillée par `tests/card-variant-cases.json`. *Précisé le 2026-10-02 (`R-209`)* : `variants` est une liste JSON — un objet n'est lu que s'il est indexé de 0 à n-1, dans l'ordre de ses indices (seule règle que PHP, qui ne distingue plus `[a, b]` de `{"0": a, "1": b}` une fois décodé, et JavaScript, qui range lui-même les clés entières, tiennent à l'identique) ; à l'indexation, `PostDocument` réécrit la liste avec `array_values()`, pour qu'un tableau à trous laissé par `array_filter()` ne soit pas stocké en objet et ignoré ; les `fields` d'une variante ne peuvent poser ni `id`, ni `variants`, ni `several_variants`, retirés des deux côtés. *Limites assumées* : deux filtres satisfaits par deux variations différentes ne désignent aucune variante — la carte reste projetée ; une fourchette de prix comprise entre les prix de deux variantes liste le produit (le moteur compare des fourchettes qui se chevauchent) sans désigner de variante. *Coût* : la carte d'un produit variable grossit de ce que portent les `fields` de chaque variante — quelques liens, un prix et une valeur affichée font quelques centaines d'octets —, et le panneau de recherche la reçoit deux fois (`card` et `_formatted.card`) sans pouvoir l'exclure : Meilisearch n'exclut pas un sous-champ (`R-209`) ; `Contract::VERSION` inchangé, le champ étant facultatif dans les deux sens. *Amendé le 2026-10-05, validé par l'utilisateur (`R-210` n°1), non codé* : un tri par prix suit le prix des variantes qui correspondent aux filtres, et non plus `price.min`/`price.max` du produit — Meilisearch ne trie pas sur l'élément correspondant d'un tableau imbriqué, et WooCommerce trie toujours sur le prix du produit (`class-wc-query.php:830`, `:842`). L'index porte, **en plus** du document produit, **un document par variante** (prix et termes de la variante, champs du produit) ; quand un filtre actif concerne les variantes, la requête des résultats interroge ces documents avec `distinct` sur le produit, qui reste affiché une seule fois (« Unité de résultat »). **Les compteurs restent calculés sur les documents produit** : avec `distinct`, Meilisearch compte une seule variante par produit. Affichage inchangé : plusieurs variantes correspondent → `several_variants` (« À partir de »), prix de la moins chère ; en tri décroissant, le produit est donc rangé par sa variante la plus chère et affiche la moins chère — une fourchette réglerait les deux sens, écartée pour l'instant. Mesuré le 2026-10-05 sur un index temporaire local (66 produits, 70 variantes, 3 produits fictifs), supprimé ensuite : ordre juste dans les deux sens, aucun doublon, `totalHits` et `totalPages` identiques, compteurs faux sur les documents variante (« 400 ml » 2 au lieu de 4) et justes sur les documents produit. *Lève* les deux limites assumées ci-dessus : un filtre se vérifie sur une seule variante. *Nouvelle limite* : une facette de variante et une fourchette de prix combinées listent les bons produits, mais le compteur, calculé sur les produits, peut en annoncer plus (point à ouvrir à part). *Coût* : un document par variante dans l'index, deux attributs filtrables de plus (genre de document, produit), chaque requête du module filtrée sur le genre de document, réglages poussés et réindexation complète, `Contract::VERSION` inchangé (un client antérieur reçoit des filtres qui écartent les documents variante et garde le tri actuel). *Amendé le 2026-10-05, validé par l'utilisateur (`R-210` n°1), codé et commité le 2026-10-05 sur `feat/variant-documents` (`ae8c474`, `e0b7ce7`), tri stock puis prix compris* : **les variantes sont construites par le module**, et non plus projetées par le projet, quand WooCommerce est actif — termes, prix arrondi comme celui du produit, prix affiché, lien, image propre, **état de stock** ; le projet n'y ajoute que ses champs (« volume » pour le projet de test). L'ajout au panier suivra le même chemin (`R-212`). **Le stock revient dans la variante**, et avec lui une préférence « en stock d'abord » (inverse la phrase du 2026-10-01) : parmi les variantes qui correspondent, celles en stock ; une seule → elle, sans « À partir de » ; plusieurs → « À partir de », la moins chère ; aucune en stock → la moins chère des variantes en rupture, marquée en rupture (« À partir de » si plusieurs). Un produit en rupture reste listé ; son rendu appartient au thème. Pour que l'ordre suive la carte, la requête des documents variante trie **d'abord sur le stock, puis sur le prix** : un produit dont toutes les variantes cochées sont en rupture passe en fin de liste, même moins cher. Limité au tri par prix quand un filtre concerne les variantes ; les autres listings gardent leur ordre. Remplace la précision du 2026-10-02 sur l'écriture : la liste est construite par `ProductVariants`, toujours une liste, et une liste renvoyée par un `CardProjector` est abandonnée, WooCommerce absent compris (validé le 2026-10-05 : produit variable implique WooCommerce actif) ; `out_of_stock` rejoint les champs réservés, et `several_variants` comme `out_of_stock` sont remis à zéro quand une variante est montrée. L'image propre d'une variante est écrite en entier, champs vides compris, pour remplacer celle du produit. *Amendé le 2026-10-05, validé par l'utilisateur* : **tout produit en rupture porte `out_of_stock`**, quel que soit son type (`Indexing\ProductStock`, `is_in_stock()` de WooCommerce ; un produit variable quand aucune variation n'est en stock) ; sous filtre, le drapeau suit la variante montrée. La taille d'image par défaut d'un produit et de ses variantes est celle de WooCommerce (`woocommerce_thumbnail`), `medium` pour le reste ; `card.image_size` en fixe une seule pour toutes les cartes — le projet de test y met `ProductCard::IMAGE_SIZE` (`portrait`, taille du thème). *Coût* : une réindexation, et le format d'image des produits change pour un projet qui ne fixait pas `card.image_size`. *Coût* : `Contract::VERSION` inchangé, mais un client antérieur ignore `in_stock` — publier `dist/` avec la réindexation. *Précisé le 2026-10-05 (revue des noms, validée par l'utilisateur)* : vocabulaire « variant » (document et lecture des résultats), « parent » (document produit qui a des variantes, champ `parent_id`), « measures » (recherche qui compte sur les produits) ; « dependent documents » ne reste qu'à la frontière de MeiliScout (*renommé le 2026-10-06* : « dependents » seul se lisait « personnes à charge »). Une taxonomie concerne les variantes si c'est un attribut WooCommerce (`wc_get_attribute_taxonomy_names()`), qu'il serve ou non aux variations : savoir lequel sert demande de parcourir le catalogue ou une recherche de plus, et la règle reste juste (une variante hérite des termes de son produit), au prix d'une recherche de plus. Un document variante recopie tout le document produit, carte et liste des variantes comprises : la carte affichée vient de lui et `VariantChoice` lit `card.variants` ; le stockage croît comme le carré du nombre de variations d'un produit, à mesurer sur un catalogue à nombreuses variations. Les réindexations d'un produit quand une variation change seule passent par `meiliscout/reindex_post` (`Indexing\VariationChanges`), une fois par requête, après la synchronisation des parents par WooCommerce ; MeiliScout réindexe en plus le parent à chaque méta que cette synchronisation écrit (`R-215`). *Amendé le 2026-10-06, validé par l'utilisateur (`R-220` n°3, « comme WooCommerce »)* : **une fourchette de prix seule ne fait plus lire les documents variante**. La grille compare la fourchette du produit, comme WooCommerce (`class-wc-query.php:813-817`) et comme les compteurs : à 30–35 €, un produit vendu 26 € et 39 € est listé, avec sa carte projetée (limite décrite dans `customising/card.md`). Les documents variante ne servent plus qu'aux facettes de variante, avec ou sans fourchette ; le tri « stock puis prix » ne s'applique donc plus sous une fourchette seule. La carte choisit toujours sa variante sous une fourchette (`VariantChoice`, inchangé). *Coût* : la limite « fourchette comprise entre deux variantes » revient pour la fourchette seule ; aucune réindexation ; client à republier (`dist/`). `R-214` (taille et fourchette combinées) reste ouvert. *Amendé le 2026-10-06, validé par l'utilisateur (`R-214`, « méthode native », source A avec C en secours)* : **les compteurs suivent la grille** et ne restent plus sur les documents produit. Une facette de variante cochée : les compteurs lisent les documents variante avec `distinct` en mode page (seul mode où Meilisearch dédoublonne les compteurs, issue meilisearch#4001 ; mesuré : « Visage » 9 avec `limit`, 8 en mode page), sans résultat renvoyé. Les termes d'un attribut de variation se comptent toujours sur les documents variante, **sans** `distinct`, coché ou non : `distinct` ne garde qu'une variante par produit et laisse les termes des autres sans compte (mesuré : « 400 ml » 0 sur 1 500). Les bornes de prix se lisent sur les variantes sans `distinct` dès que la grille les lit. Une taxonomie concerne les variantes si la table de correspondance des attributs de WooCommerce (`wc_product_attributes_lookup`, `is_variation_attribute`) la marque comme attribut de variation — une requête par requête HTTP qui affiche un listing (`Listing\VariationTaxonomies`) ; tous les attributs WooCommerce quand la table est désactivée ou en reconstruction (remplace « qu'il serve ou non aux variations »). Mesuré le 2026-10-06 sur un index temporaire local de 1 500 produits et 3 000 variantes, supprimé ensuite : compteurs non plafonnés par `maxTotalHits` (1 000) sur Meilisearch 1.53.1. *Limite assumée* : un produit dont plusieurs variantes portent un même terme compte une fois par variante sous ce terme — deux variantes 400 ml rose et 400 ml iris, une taille que ce produit ne décline pas alors qu'un autre la décline (le document variante hérite des termes du produit), une variation « toutes tailles » — même limite qu'Algolia avec `facetingAfterDistinct`. Le secours « tous les attributs » l'étend à chaque attribut : il ne joue que tant que WooCommerce lui-même ne filtre pas par la table ou la reconstruit (même critère que `Filterer::filtering_via_lookup_table_is_active()`). Si l'API interne de WooCommerce change, le module se rabat sur ce secours au lieu d'échouer. *Précisé le 2026-10-06 (revue)* : dès que la grille lit les variantes, les bornes de prix ont leur propre recherche sur les variantes, sans `distinct` — mesuré : 26–39 € sans, 39–39 € avec, sur le produit 125. *Coût* : une recherche de plus par attribut de variation affiché en facette, dans la même requête multi-recherche ; lecture d'une table interne de WooCommerce ; aucune réindexation ; client à republier (`dist/`). Lève `R-214` et le second cas de `R-220` n°3 (taille sans variation disponible). *Amendé le 2026-10-06, validé par l'utilisateur (`R-220` n°4, option « structurelle »)* : **un document variante porte le type de publication d'une variation WooCommerce, `post_type = "product_variation"`**, et plus `document_kind = "variant"` (valeur retirée ; `document_kind` ne marque plus que le parent). Toute requête `post_type = "product"` — celles du module, d'un projet, de l'intégration `WP_Query` de MeiliScout ou d'un outil tiers — ne lit plus qu'un document par produit, sans clause à ajouter. La portée des variantes (`VisibleProducts::onVariants()`) élargit la clause de type à `product` ou `product_variation` et écarte les parents. *Limite* : la clause n'est reconnue qu'écrite comme `PublishedPosts::of()` l'écrit ; écrite autrement par un projet, les variantes ne répondent pas et un listing filtré par taille ne montre que les produits simples. *Coût* : réindexation complète (déjà due pour cette branche), aucun changement de `Contract::VERSION`. *Amendé le 2026-10-06, validé par l'utilisateur (`R-220` n°5)* : **la carte choisit sa variante selon la règle même de la grille** (`VariantChoice::readsVariants()`, jumeau de `QueryPlan::readsVariants()`) : dès qu'une facette cochée est un attribut de variation, et seulement alors. Remplace « une fourchette de prix, ou une facette dont une variante porte la taxonomie » (2026-10-01). Une fourchette de prix seule laisse la carte projetée, comme WooCommerce et comme la grille, qui range le produit par sa fourchette (mesuré avant : le 125 affiché « 39 € » rangé avant un produit à 32 €, sa fourchette commençant à 26 €). Une taille que les variantes d'un produit ne portent pas (produit décliné par parfum, variation « toutes tailles ») n'écarte aucune d'elles : la carte suit la variante en stock, celle par laquelle la grille le range en tri par prix croissant (en tri décroissant, la grille le range par sa variante la plus chère et la carte montre la moins chère, limite écrite le 2026-10-05). Aucune réindexation. *Coût* : client à republier (`dist/`) |
| Carte produit | markup rendu par le serveur, mis à jour par liaison d'attributs. *Codée le 2026-09-30 (`R-203`)* : **une seule façon de remplir une carte** — `data-meili-text`, `data-meili-attr` (avec repli `a\|b`), `data-meili-class`, `data-meili-class-list` (*ajouté le 2026-10-01, `R-206`* : les classes que tient un champ, ajoutées à celles de l'élément — pour une classe que la plateforme calcule, comme celles du bouton de boucle WooCommerce, sans en recopier la règle), `data-meili-if` (`!champ` pour l'inverse) pour tous les champs, `url`, image et titre compris ; le prix seul garde son crochet, seul champ en HTML. Préparés par la classe du composant (`CardBinding`, `CardHooks`, `CardFieldElement`) — *précisé le 2026-10-02 (`R-207`)* : les instructions de liaison ne sont écrites que dans le `<template>`, le client ne reliant jamais une carte rendue —, imprimés en Blade standard par la vue (un `@if` par élément, pas de composant par champ — *amendé le 2026-09-30*, voir « La carte ne se remplit que par liaison »), réécrits par le client ; mêmes règles verrouillées par des cas partagés. **Un champ absent vaut vide**, et **un élément qui n'a rien à montrer n'est pas dans le DOM** (omis au rendu, retiré par le client ; le `<template>` les porte tous). Une seule règle de formatage (`String()` de JavaScript pour un nombre). Attributs sur **liste blanche** (`href`, `src`, `srcset`, `sizes`, `alt`, `title`, `width`, `height`, `value`, `datetime`, `aria-*`, `data-*` hors `data-meili*`), chaque URL en `http(s)` ou relatif, dimensions entières positives ; `data-*` libre, risque porté par le thème (`configuration.md`). Aucun texte dans l'index *du module* — *amendé le 2026-10-01 (`R-206`)* : un projet peut y stocker le texte que la plateforme calcule (par exemple le libellé et l'aria-label du bouton de boucle de WooCommerce, filtrables par ses hooks) ; ce texte est dans la langue de l'indexation, comme le titre. *Coût* : `Contract::VERSION` inchangé (`data-meili-class-list` est additif ; un client antérieur l'ignorerait) |
| Repli | `503`, `Retry-After`, `Cache-Control: no-store`. *Corrigé le 2026-10-05 (`R-40`, `R-217`)* : la panne est marquée pendant le rendu et un middleware global du module applique le statut et les en-têtes à la réponse Laravel, après ceux de Pollora. |
| Clé de recherche | clé fixe fournie par l'infrastructure (submodule Docker de l'équipe) — le module ne la crée pas |
| Variables d'environnement | conventions existantes des projets de l'équipe : `MEILI_HOST`, `MEILI_KEY`, `MEILI_INDEX_NAME`, `MEILI_MATCHING_STRATEGY`, `MEILI_PUBLIC_URL`, `MEILI_SEARCH_KEY`. *Au 2026-09-22, ni MeiliScout ni le module ne lisent `MEILI_INDEX_NAME` ni `MEILI_MATCHING_STRATEGY` : l'index s'appelle `posts` en dur.* *Amendé le 2026-10-19 (`R-242`)* : depuis MeiliScout 2.0, l'index est préfixé (`MEILI_INDEX_PREFIX`, à défaut le domaine du site : `<préfixe>posts`, par exemple `shop_example_com_posts`) ; le module cherche dans l'index actif, `IndexNames::active('posts')`. La clé de recherche doit couvrir les index préfixés, différents d'un environnement à l'autre. |
| Ordre de classement | la pertinence avant le tri choisi : un tri départage des résultats également pertinents, il ne les range pas avant (`R-228`, question 3). *Écrit le 2026-10-19 (`R-242`)* : MeiliScout 2 pose `sort` en tête de `rankingRules` ; le module écrit l'ordre par défaut de Meilisearch, `words`, `typo`, `proximity`, `attributeRank`, `sort`, `wordPosition`, `exactness` : le classement reste celui d'avant la montée. Il n'y a pas de production ; la préproduction est en 1.53 (Louis, 2026-10-19). *Coût* : la requête `WP_Query` de MeiliScout, si un projet l'active, ne suit plus strictement un `orderby` sous une recherche texte. |
| Version du moteur | local sur `latest`, non épinglé ; préproduction en 1.53. Il n'y a pas de production. |
| Découpage | sept lots, décrits dans [lots.md](lots.md) ; les décisions ouvertes se prennent au début du lot concerné |
| Dépendance MeiliScout | épinglée sur `dev-feat/meilifacets` (commit `a83fa4b` au lock depuis `R-112`, `1c59a05` à l'origine) — **dette : repasser à `dev-main` après merge de la PR** *Amendé le 2026-10-19 (`R-242`)* : tag stable `^2.5.1` (la 2.5.0 perdait la réindexation d'une variation, corrigée par AmphiBee/MeiliScout#75). *Coût* : trois dépendances de plus, `symfony/http-client` ^7.3 et `nyholm/psr7` (par MeiliScout), `illuminate/reflection` ^13.35 (déclarée par le module pour `lazy()`, accord de Louis du 2026-10-19), une indexation complète et une nouvelle clé de recherche par environnement. *Amendé le 2026-11-05 par Louis (`R-244`)* : `^2.6.1`, après le correctif amont AmphiBee/MeiliScout#84 (une taxonomie absente de la requête vidait l'index des taxonomies à l'indexation complète). **C'est le module qui porte la montée de MeiliScout**, dans son `composer.json` et une version publiée ; un projet ne monte pas de son côté une dépendance du module. `illuminate/translation` (repli de `CountLabel` sans `intl`) et `meilisearch/meilisearch-php` (requêtes construites avec son API), déjà utilisés, sont déclarés le même jour. *Coût* : un projet sur MeiliScout 2.5 doit passer à la 0.4.0 du module pour recevoir le correctif. |
| Noms des paramètres d'URL | figés en configuration (`meilifacets.url_parameters`), jamais dérivés d'un libellé de taxonomie |
| Indexation des URLs de listing | `noindex, follow` sur toute URL portant **un paramètre de listing rempli** — facette, tri, recherche, borne de prix ou page — et **uniquement sur une page qui rend un listing** ; canonique vers le chemin nu (ligne suivante). *Élargi le 2026-09-06 : un tri et une page étaient indexables, ce qui laissait entrer des doublons ; la garde de contexte a rendu l'élargissement sûr.* *Précisé le 2026-10-06 (`R-210` n°8), validé par Louis : la garde était « archive ou recherche », qui posait `noindex` et une canonique `?pg=N` sur une archive du blog sans listing, et ratait un listing posé sur une page ordinaire. `<x-meilifacets::listing>` marque désormais la page (`ListingPage::markAsCurrent()`), ce qu'une vue qui étend son gabarit fait avant le `<head>` ; le filtre `meilifacets/is_listing_page` surcharge la réponse.* *Coût* : un gabarit qui imprime le `<head>` avant de rendre le listing (`get_header()` puis le contenu) n'a plus ni `noindex`, ni canonique, ni preconnect sur ses vues filtrées, tant qu'il ne renvoie pas `true` au filtre. |
| Canonique d'une URL de listing | **vers le chemin nu, numéro de page conservé**, sur toute vue où le module pose `noindex` : sans facette, tri, recherche ni borne de prix, mais avec `pg` ou `/page/N` — une page 2 ne liste pas les produits de la page 1. Le module complète la canonique de Yoast, qui la construit depuis le permalien et sa propre pagination, sans les paramètres du listing ; filtre `wpseo_canonical` à la priorité 20, pour passer après l'intégration WooCommerce de Yoast. Inerte sans Yoast. *Inversé le 2026-10-02 (`R-208`), décision SEO d'un projet consommateur, validée par l'utilisateur : la canonique était supprimée depuis `R-59`.* *Coût, accepté en connaissance de cause* : `noindex` et une canonique pointant ailleurs sont deux signaux que Google décrit comme contradictoires, avec le risque documenté de voir le `noindex` reporté sur la cible — ici le chemin nu. `noindex` gardé : il est seul à garantir qu'aucune combinaison n'entre dans l'index. *Modifié le 2026-11-06 (`R-245`, option (a) de Louis)* : le filtre `wpseo_canonical` du module est retiré, il n'ajoutait plus que `?pg=N`. La canonique est celle de Yoast, sans les paramètres du listing, page conservée (`/boutique/page/3?marque=…` → `/boutique/page/3`) ; une page tournée par le client la suit (`R-250`) |
| Pagination native de WordPress | `/page/N` **sert la vraie page N** — le listing lit `paged` en repli de `pg` — et reste en `noindex`, avec une canonique auto-référente (sans les filtres, *depuis le 2026-10-02, `R-208`*) et sans `rel="next"`/`"prev"`. Les deux paginations coexistaient sans se connaître : `/page/2` à `/page/5` servaient quatre fois la première page, en `index`, avec une canonique auto-référente et une chaîne `rel="next"` qui les liait toutes. *Tranché le 2026-09-06 après analyse dédiée (R-60).* *Étendu le 2026-11-06 (`R-245`)* : `/page/N/` est la seule forme d'une page ; `?pg=N` n'est plus lu. |
| Forme canonique d'une URL | valeurs triées octet par octet et dédupliquées des deux côtés — sans quoi `?marque=a,b` et `?marque=b,a` sont deux entrées Varnish pour un même état. *Octet par octet depuis le 2026-09-17 : le client n'a plus à reconnaître un nombre.* |
| Entrées non validées | un tri absent de `sorts()` est ignoré, une facette est plafonnée à son `cap`, la recherche à 200 caractères — un paramètre libre est un vecteur de saturation du cache |
| Ordre par défaut d'un listing | sans tri choisi **et sans terme cherché**, un listing qui implémente `DefaultSortedListing` (contrat optionnel, séparé de `Listing`) est trié par `defaultSort()` ; même règle au premier rendu et à chaque requête du navigateur (`QueryPlan::sortIn()`, `ListingQuery.#sortIn()`, cas partagés `tests/variant-plan-cases.json`). Sous un terme cherché, l'ordre du moteur (pertinence) reste, comme WooCommerce (`class-wc-query.php:703`). `ProductListing` suit le « Tri par défaut des produits » de WooCommerce, lu comme `WC_Query::get_catalog_ordering_args()` le lit (option et filtre `woocommerce_default_catalog_orderby`, valeur `champ-sens`) : ordre personnalisé puis titre, titre, date, prix ; popularité, note et aléatoire gardent l'ordre du moteur. *Décidé par l'utilisateur le 2026-10-14 (`R-229`)*, sans champ triable supplémentaire tant qu'aucun site n'en a besoin. *Coût* : `menu_order` déclaré triable (réglages à pousser, une réindexation) ; « Pertinence » désigne l'ordre par défaut tant qu'aucun terme n'est cherché ; un client antérieur (page en cache) garde l'ordre du moteur — champ lu avec repli, `Contract::VERSION` inchangé ; client à republier (`dist/`). *Amendé le 2026-10-15 par l'utilisateur, après la revue de la PR #15* : sous une facette de variation, l'ordre par défaut s'applique tel quel — un document variante est une copie du document produit (`VariantDocuments::document()`), son `menu_order` est celui du produit ; l'amendement « titre seul » de la veille reposait sur le contraire et est annulé. Un tri qui ne fait que filtrer (« En promotion ») suit l'ordre par défaut, côté serveur comme navigateur. « Popularité » et « Note moyenne » sont retirées du choix du Customizer (`Listing\CatalogOrderChoices`, filtre `woocommerce_default_catalog_orderby_options`) plutôt que signalées à chaque requête ; une valeur non reproductible venue d'un filtre garde l'ordre du moteur, sans rapport. Non reproduits, documentés : le départage par ID des dates égales, `modified` et `id` (champs non triables). *Coût* : ces deux ordres ne sont plus proposés aux marchands ; client à republier. |
| Réordonnancement par glisser-déposer | le glisser-déposer de Produits › Tri écrit `menu_order` directement dans la table, sans sauvegarde ni écriture de méta : MeiliScout ne voit rien. `Indexing\ProductOrderingChanges` retient les produits dont WooCommerce vide le cache pendant la requête `wp_ajax_woocommerce_product_ordering` — il ne le vide que pour ceux dont la position a changé, alors que `woocommerce_after_single_product_ordering` est déclenché pour tous — et les fait réindexer par `meiliscout/reindex_post` sur `woocommerce_after_product_ordering`. *Décidé par l'utilisateur le 2026-10-15 (`R-232`)*, pour que l'ordre par défaut (`R-229`) suive l'admin sans réindexation complète. *Coût* : le premier réordonnancement numérote tout le catalogue et réindexe chaque produit une fois, dans la requête AJAX en mode synchrone — sur un très gros catalogue, elle peut dépasser son délai (en attente de MeiliScout, `R-232`) ; dépend du nom de l'action AJAX et de l'appel à `clean_post_cache()` de WooCommerce (`class-wc-ajax.php:2371`, `:2392`) |
| Carte d'un listing | un listing qui implémente `CardComponentListing` (contrat optionnel) nomme le composant Blade qui dessine ses cartes, au serveur et dans le `<template>` que le navigateur clone ; le composant reçoit `binding` et `priority`, comme `<x-meilifacets::listing.card>` (et sa surcharge), qui reste le défaut des autres listings ; la carte du module prend donc `binding` et plus `card` (relecture du 2026-10-15). *Décidé par l'utilisateur le 2026-10-14 (`R-230`)*, préféré à la transmission du nom du listing à une vue unique qui aiguillerait. *Coût* : un contrat de plus ; une copie de `listing/results.blade.php` faite avant ce changement passe encore `card` et fait échouer la page : le thème la recopie, sans code de compatibilité (rupture assumée en pré-version) ; une classe de listing nomme un composant du thème |
| Listing d'une brique sans `name` | elle appartient au listing de la racine `<x-meilifacets::listing>` qui l'entoure, à n'importe quelle profondeur, lu par le mécanisme d'`@aware` de Laravel (`getConsumableComponentData('meilifacetsListing')`, une clé propre au module : un composant du thème portant `listing` ne la masque pas) ; dans la vue même d'un composant de listing, Laravel répond d'abord avec les données de ce composant : une racine placée dans une copie de cette vue nomme ses briques ; hors racine, la règle reste « le seul listing déclaré ». *Décidé par l'utilisateur le 2026-10-14 (`R-231`)* : avec plusieurs listings, seules les racines se nomment. *Coût* : une brique placée hors racine se nomme toujours ; les tests du module nomment le listing produits, pour ne plus dépendre du nombre de listings que déclare l'hôte |
| Défense de `hidden` | contre-règle CSS dans la feuille publiée, sur ses classes **et** sur `[data-meili]` — ce qu'une vue surchargée conserve |
| Feuille de style du module | livre l'apparence par défaut du **tri**, de la **colonne de facettes** et de ses **boutons** — neutre : ni police, ni taille absolue, ni couleur de marque ; seule la grille de résultats reste nue. *Amendé depuis : la feuille met aussi la grille en colonnes et habille le contrôle de prix, la pagination et le badge de filtres — voir « Ce que le module rend, il l'habille ».* Le thème surcharge les mêmes sélecteurs `data-meili` ou désinscrit la feuille |
| Markup du prix | **reconstruit sur liste blanche, au serveur (`View\PriceMarkup`) comme au navigateur (`results/price-markup.ts`)** : `span`, `bdi`, `del`, `ins`, `small` ; `class`, `translate`, `aria-hidden` ; tout autre élément est remplacé par son contenu, `script`, `style`, `template`, `iframe`, `object`, `noscript`, `textarea`, `svg` et `math` disparaissent avec lui. Les deux listes sont tenues par `tests/price-markup-cases.json`, joué des deux côtés. *Renversé le 2026-12-02, validé par l'utilisateur (issue #41, #48 pour le navigateur, puis le serveur ; `R-26`, `Q-11`) : c'était « rendu tel que WooCommerce le produit, sans liste blanche : filtrer casse les promos et les fourchettes, et ne protège d'aucun scénario réaliste », à réexaminer si le prix incorporait une donnée d'un utilisateur non privilégié.* La condition posée dans `pieges.md` est tenue : `aria-hidden` gardé ; prix simple, gratuit, en promotion et en fourchette comparés au balisage de WooCommerce 10.9.4. *Coût* : un lien, une image, un `style` ou un `data-*` ajoutés au prix (suffixe, extension, `CardProjector`) disparaissent ; la liste est à revoir si WooCommerce change son balisage ; `ext-dom` passe de `require-dev` à `require` (déjà exigé par `nwidart/laravel-modules` et `laravel/framework` chez tout hôte) ; une analyse HTML par carte rendue ; client déjà republié avec #48, aucune réindexation |
| Mise à jour du DOM | découpage par élément selon le focus : cartes clonées depuis un `<template>`, valeurs de facettes en nœuds stables, pagination en fenêtre fixe |
| Documentation | **dans le module, `docs/`** — rapatriée depuis `docs/meilifacets/` du projet le 2026-09-07, avant le lot 7 : elle ne faisait que grossir, et chaque jour ajoutait des liens à réécrire |
| Données de carte | projetées dans le document (champ `card`), pas recomposées côté client |
| Point d'extension de la carte | contrat `CardProjector` avec une implémentation par défaut — jamais obligatoire |
| Déclaration des facettes et des tris | contrats `ProductFacets` et `ProductSorts`, liés en `scopedIf` — le module donne un défaut WooCommerce, le projet le remplace sans patcher le module |
| Libellés des facettes et des tris | **figés au premier appel** — les implémentations mémoïsent, `__()` compris. Le gain (`T-28`) vaut la contrainte : rien ne change de langue en cours de requête, et le processus meurt avec elle. Un worker de file qui survivrait à un changement de locale garderait les libellés du premier job |
| Ancêtres de catégorie | la chaîne complète est indexée, pas seulement le terme assigné |
| Compteurs de facettes | `multi-search` disjonctif, isolé derrière un point d'extension (`FacetCounter`). *Au 2026-09-22, le point d'extension ne couvre que le premier rendu : le client écrit la règle en dur (`R-144`).* |
| Envoi des recherches | derrière le contrat `SearchEngine` ; le client Meilisearch est injecté, jamais résolu statiquement |
| Repli `503` | objet `Unavailable` lié en `scoped`, pas d'état statique |
| `displayedAttributes` | restreint à `ID` et `card` par défaut, ouvert par `meilifacets.displayed_attributes` ; `'*'` rouvre tout |
| Mode de sélection | déclaré par facette ; le disjonctif n'est produit que pour le multi-sélection |
| Pagination | pages numérotées en liens `/page/N/`, **rendues entières par le serveur, tournées sur place au clic** ; pas de « charger plus » ; permaliens exigés. *Inversé le 2026-11-06 par Louis (`R-245`)* : c'était « en query var, sans rechargement » ; le chargement par le navigateur, livré le même jour, a été remplacé par le clic intercepté, plus rapide. Voir « La pagination est faite de liens (2026-11-06) ». |
| Valeurs par facette | 10 visibles, le reste rendu et replié, plafond par défaut à 30 |
| Ce qui décide le plafond et le repli | le plafond sur le **compte** (c'est le moteur qui trie), le repli sur l'**ordre déclaré** — donc réordonner puis replier. *Renversé le 2026-09-08 : le repli se décidait sur le compte avant réordonnancement, ce que le client ne pouvait pas reproduire (`R-85`).* |
| Tri des valeurs de facette | le moteur compte (`sortFacetValuesBy`), la facette déclare l'ordre d'affichage — `DisplayOrder`, ou un `ValueOrder` que le projet fournit |
| Comparaison par nom (`NameOrder`) | `Collator` avec `NUMERIC_COLLATION`, construit sur `get_locale()` — donc l'ordre suit la langue de WordPress, celle qui a produit les libellés, et non celle de Laravel. Sans `ext-intl`, repli sur `strnatcasecmp` : documenté, jamais silencieux. *Au 2026-09-22, documenté (`suggest`, `architecture.md`) mais sans signal à l'exécution.* Conséquence assumée : `Name` devient sensible à la casse au niveau tertiaire, là où `strnatcasecmp` mettait `abc` et `ABC` à égalité |
| Facette qui mélange les grandeurs | **on lit l'ordre que WooCommerce porte déjà** (`DisplayOrder::Declared`), on ne le devine pas depuis le libellé. *Renversé le 2026-09-08 — `MeasureOrder` analysait `15ml` au rendu ; supprimé.* |
| Hauteur des contrôles | `--meili-control` en `rem` — **`3rem` (48 px) depuis le 2026-09-25**, dimension reprise de la maquette (pills h 48, nœuds Figma `17:643`, `17:514`, `17:523`, `17:98`), couleurs et polices restant neutres ; au pointeur grossier, un plancher `--meili-control-min: 2.75rem` (44 px, WCAG 2.5.5) que chaque hauteur lit par `max()`, pour qu'un thème qui baisse `--meili-control` ne descende jamais sous la cible tactile et que le pointeur grossier ne réduise jamais la hauteur. Padding latéral `--meili-control-inline: 1.5rem` sur `toggle`, `drawer-open`, `sort-trigger`, `active-value`, gap interne `0.5rem`. *Était `2.25rem`, `2.75rem` au pointeur grossier (2026-09-09), padding `0 0.85em`.* *Était `2.4em`, soit 33,6 px : un multiplicateur sur la propre `font-size` du bouton tombe sur une valeur bâtarde. Coût du `rem` : un thème qui grossit `--meili-ui` n'agrandit plus les contrôles — la hauteur d'un contrôle est une contrainte d'ergonomie, pas une conséquence de la taille du texte. Tranché le 2026-09-09.* |
| Bouton de dépliage | rendu même quand il n'y a rien à déplier : le client le révèle, il n'en crée aucun |
| Livraison du client ES | **un seul module empaqueté** par esbuild, minifié, **commité** dans `resources/assets/dist/` et versionné par `?ver=` comme aujourd'hui. *Renversé le 2026-09-16 : c'était un répertoire portant l'empreinte (`R-70`, 2026-09-08), écarté pour ne faire entrer aucune chaîne d'outils ; la performance du client est devenue une priorité.* |
| Taille de page | dérivée du contexte au rendu, jamais recopiée en configuration |
| Rendu serveur | applique les filtres de l'URL ; Varnish cache chaque combinaison 180 s |
| Repli des paramètres d'URL | une taxonomie non mappée prend un préfixe, jamais son nom nu |
| Défauts des paramètres réservés | `sort`, `q`, `pg` — en anglais, le projet les habille. *Depuis le 2026-11-06 (`R-245`), `pg` n'est plus ni écrit ni lu ; le nom reste réservé.* *Étendu le 2026-09-15 : `min_price`, `max_price`, noms de WooCommerce (`D-h`, `prix.md`).* |
| Facettes de l'archive produit | marque, contenance et catégorie, toutes en multi-sélection. *Le module n'en livre que deux, catégorie et marque ; contenance et prix sont déclarés par le projet de test (sa liaison de `ProductFacets`).* |
| Markup des facettes | cases à cocher rendues cochées par le serveur, jamais des liens par valeur |
| Déclenchement de la recherche | `meilifacets.apply_mode` : `submit` par défaut, `immediate` selon le volume ; le choix voyage dans la description JSON, `data-apply` n'est rendu que pour le thème, sur la racine du listing (déplacé du groupe de facettes le 2026-10-16, `R-233`, Louis : le mode vaut pour tout le listing et le groupe disparaît avec `unwrapped`) |
| Forme des valeurs multiples | une seule, `?marque=a,b` — un formulaire GET n'aurait produit que `marque[]=a&marque[]=b`, soit deux URLs et deux entrées Varnish pour un même état |
| Paramètres d'URL côté client | le JavaScript n'en connaît aucun : il lit les noms que la description publie |
| Déclaration d'un listing | classe implémentant `Listing`, découverte automatiquement. Elle porte ce que la page impose : son filtre de base, et son **terme de base** — la recherche que WordPress a routée (`s`), lue jamais nommée, puisqu'un paramètre du module ne peut pas s'appeler comme une query var publique. Ce que le visiteur tape reste dans l'état, sous `q`, et l'emporte. *Étendu le 2026-09-23 (`R-158`).* |
| Construction d'un listing | **au premier usage, une fois par requête** : la découverte ne fait que déclarer la classe (`ListingRegistry::addDeclaration()`), le registre la construit à la première consultation (`named()`, `onlyOne()`, `names()`, par le crochet `NamedRegistry::beforeLookup()`), c'est-à-dire au rendu d'un listing. `ListingUnavailable` l'écarte pour la requête, sans nouvelle tentative. *Validé par Louis le 2026-10-08 (`R-222`)* : une nouvelle tentative a été proposée puis refusée (« le bon moment est l'usage »), la construction sur `plugins_loaded` écartée (elle coûterait à chaque requête, admin, REST, AJAX et cron compris, et lierait le module à l'ordre de chargement). *Coût* : aucun mesuré — 0,5 ms une fois par page de listing, aucune requête SQL ; rien sur les autres pages. |
| Version de Pollora | **13.35.3 au minimum** (`conflict` `<13.35.3 \|\| >=14.0`, `illuminate/*` `^13.35`), et la découverte des listings **liée en singleton**, ajoutée au moteur par le `DiscoveryRegistrar` de Pollora, comme le décrit sa documentation. *Validé par Louis le 2026-10-08 (`R-223`, « relever le plancher »)* ; porté à 13.35.3 le 2026-10-09 (`R-226`, Louis), version à partir de laquelle Pollora signale dans l'admin qu'une version plus récente du module existe. *Coût* : un projet en 13.4–13.34 monte Pollora avant le module (`docs/upgrading.md`). |
| Listing produit | livré par le module quand WooCommerce est actif |
| Facette catégorie sur une archive de catégorie | **conservée et restreinte au niveau courant** (`ChildTermsFacet`) : elle propose les enfants directs du rayon, rien sur une feuille. *Renversé le 2026-09-06 — elle était retirée, la maquette cliente demande l'inverse.* |
| Surcharge du markup | le module ajoute le thème en tête de sa cascade de vues |
| Requête principale des archives | conservée : elle porte le routage et le SEO ; `posts_pre_query` reste banni |
| Taille de page | `apply_filters('loop_shop_per_page', …)`, jamais `wc_get_loop_prop('per_page')` |
| Carte de l'archive produit | bascule sur le composant de carte produit du thème, changement d'apparence assumé. *Tenue depuis le 2026-09-30 (`R-203`, ferme `R-45`/`Q-10`) : le thème surcharge `components/listing/card.blade.php`, qui rend la vue de sa carte produit — la même que sur ses autres pages — par un composant de carte du thème de test ; la carte projetée est remplacée par celle du thème pour un produit. Non tenue du 2026-09-22 à cette date.* |
| Disposition des filtres | **composée par le thème** ; le module fournit des briques indépendantes (facette, tri, compteur, pastilles, `apply`, `reset`, tiroir), aucune disposition ni enum `Layout`. *Tranché le 2026-09-24 : la v1 (dispositions `Sidebar`/`Bar` dans le module) est abandonnée — [chantier-filtres-architecture.md](chantier-filtres-architecture.md). Précisé le 2026-10-09 (`R-224`, Louis) : au-delà de `row-limit` filtres affichés au chargement de la page (5 par défaut, clé `meilifacets.drawer.row_limit`), le tiroir passe en panneau latéral en desktop et le reste pendant le filtrage ; la limite est un attribut du tiroir, le thème la règle par gabarit. Coût : un défaut de disposition vient désormais du module. Précisé le 2026-10-15 (`R-233`, Louis) : second repli au choix du thème, `drawer.row.overflow` / attribut `row-overflow` (enum `RowOverflow` : `side-sheet` défaut, `show-more`), la limite devenant `drawer.row.limit` sans alias ; avec `show-more`, les `row-limit` premiers filtres affichés (ordre du slot) restent en rangée et « Voir plus » ouvre le tiroir lui-même en panneau latéral avec les seuls filtres au-delà ; ce qui reste en rangée est sorti du tiroir le temps de l'ouverture (`div.meilifacetsDrawerRow` posée avant lui, mêmes nœuds, inerte), puis remis à sa place. Un seul composant tiroir pour les trois déclencheurs (Louis, 2026-10-15). Sans JS, tous les filtres restent en rangée pour les deux replis. Coût : clé renommée (config publiée des projets). Précisé le 2026-10-16 (`R-233`, Louis) : `listing.facets unwrapped` rend les filtres sans le `<div>` du groupe pour qu'ils passent à la ligne un à un dans la rangée (règles CSS du groupe étendues au corps du tiroir par `:is()`) ; la rangée sortie reçoit en ligne la largeur mesurée du corps, pour que ses pilules passent à la ligne au même endroit qu'au repos ; les valeurs de `RowOverflow` sont en kebab-case, les mêmes en config, en attribut et dans `data-overflow` (Louis, 2026-10-16).* |
| Présentation des valeurs | déclarée **par facette** dans `ProductFacets` ; ensemble **ouvert** : contrat `ValuePresentation` (`slug()`, `allowsSingleSelection()`), que l'enum `Presentation` du module (`Control`/`Pill`, **sans `Radio`**) implémente et qu'un thème implémente pour ses propres présentations, habillées par `[data-presentation]`. Le type d'input reste dérivé de `SelectionMode` (`R-10`) ; une présentation qui ne l'autorise pas est refusée sur une facette `Single`. L'attribut `presentation` du composant la surcharge ponctuellement (chaîne = cas du module, `:presentation` = objet) : **une même facette doit pouvoir se présenter différemment selon le gabarit** (confirmé par Louis le 2026-09-24). Pas de markup par présentation. *Tranché le 2026-09-24 (C-5, `R-164`) : renverse la lettre de `D-07`, qui voulait que le module ignore les pastilles. Ouvert le même jour par Louis ; coût : un contrat de plus à maintenir. La méthode s'appelle `slug()` et non `name()`, pour ne pas cohabiter avec la propriété native `->name` des enums (`Pill`).* |
| Activation d'une facette | la déclarer dans `ProductFacets` ; aucune clé de configuration. *Tranché le 2026-09-24 (C-6).* |
| Widget du tri | choisi par attribut, enum `SortWidget` : `listbox` (défaut, vue actuelle) ou `radios`. *Tranché le 2026-09-24 (C-4).* |
| `apply_mode` dans les briques | toutes le suivent : en `submit`, « Appliquer (X) » lance la recherche, **X = nombre de valeurs cochées**, connu sans recherche ; dans le tiroir, « Appliquer » reste affiché même en `immediate`, ne cherche rien de plus et ferme le tiroir. *Tranché le 2026-09-24 (C-1, C-3).* |
| « Annuler » | le `reset` existant, libellé et style surchargés par le thème (vue + catalogue) — aucun second état, `D-10` tient. *Tranché le 2026-09-24 (C-2).* |
| Filtres actifs | **pastilles retirables** une à une, prix compris, libellés publiés dans la description. *Tranché le 2026-09-24 (C-7, étape 2b) — `R-47`.* |
| Tiroir mobile | conteneur ordinaire promu en dialogue par le JS sur mobile, et en desktop au-delà de sa limite de rangée (`R-224`, panneau fixé à droite, à droite aussi en écriture de droite à gauche) ou au clic sur « Voir plus » (`R-233`, ce qui reste en rangée sorti du tiroir le temps de l'ouverture, mêmes nœuds) : pas de `<dialog>`, jamais `display: contents`, aucun filtre rendu deux fois (`R-95`) ; `inert` posé sur l'entourage, puis seul ce qui a été posé est restauré. *Tranché le 2026-09-24 (option A, architecture Q-2).* |
| Repliable | une seule brique : panneau déroulant en rangée (un seul ouvert), accordéon dans le tiroir modal (sections indépendantes) ; **fermé côté serveur**. *Tranché le 2026-09-24 (architecture Q-1, Q-4).* |
| Seuil mobile | écrit en dur dans le CSS, repris par défaut par l'attribut `media` du tiroir, accord vérifié par un test de parité. *Tranché le 2026-09-24 (architecture Q-3). Depuis le 2026-10-09 (`R-224`), le seuil de largeur n'est plus le seul : le serveur pose `data-side-sheet` au-delà de la limite de rangée, au chargement de la page ; le client ne le remet jamais en cause (Louis, 2026-10-09, renverse le suivi après chaque recherche livré le même jour : une page filtrée par son adresse se décide sur son propre compte). Le panneau latéral a son bloc CSS pour sa forme au repos ; les états ouvert et en fermeture, communs aux deux sheets, vivent dans un bloc `(scripting: enabled)` sans largeur, qu'un thème au seuil déplacé n'a pas à redéclarer. Depuis le 2026-10-15 (`R-233`), le serveur pose `data-overflow` (`side-sheet` ou `show-more`) et c'est le client qui pose `data-side-sheet` — au démarrage pour `side-sheet`, au clic sur « Voir plus » jusqu'à la fin de la fermeture pour `show-more` : seule façon, sans dupliquer les règles de la rangée, que la rangée s'applique sans JS (le CSS ne peut pas conditionner un sélecteur au `scripting`). Le repos fixe et masqué du panneau lit `data-overflow` sous `(scripting: enabled)` : pas de flash au premier rendu. Coût : une vue `drawer` copiée avant échoue (`$isSideSheet()` retirée).* |
| Dossiers et crochets du chantier | `ts/drawer/` et `ts/collapsible/` autorisés ; crochets `Hook` additifs, `Contract::VERSION` inchangé (`R-116`). Composants Blade **rangés par racine**, vues et classes en miroir : les racines `search` et `listing` restent dans `components/` (classes `Search`, `Listing`, avec les bases partagées `ContractComponent`, `ListingComponent`, `SearchComponent`), leurs briques dans `components/search/` · `Components/Search/` et `components/listing/` · `Components/Listing/`, appelées en notation à point (`<x-meilifacets::search.toggle>`, `<x-meilifacets::listing.facets>`), sans alias ni ancien nom. Les préfixes redondants tombent (`SearchToggle` → `Search\Toggle`, `search-toggle.blade.php` → `search/toggle.blade.php`) ; le message vide devient `search.empty-state` / `Search\EmptyState`, `empty` étant un mot réservé de PHP. Les crochets `data-meili` ne changent pas (contrat navigateur, pas nom de vue). *Autorisé le 2026-09-24 (C-8 révisée, architecture § 4-5), Blade alors à plat dans `components/`. Révisé le 2026-09-29 : un seul rangement par racine, préfixes redondants supprimés, décision de Louis (`R-194`). Coût : les balises des briques sont renommées dans tout thème qui les compose (projet de test : `woocommerce/archive-product.blade.php`), le chemin de surcharge d'une vue change (`modules/meilifacets/components/search/card.blade.php` au lieu de `…/components/search-card.blade.php`), et une surcharge restée à l'ancien chemin est ignorée sans erreur.* |
| `apply_mode` du projet de test | reste `submit` **pour évaluer le rendu** (« Appliquer » en fin de rangée desktop) ; `immediate` envisagé après validation visuelle de Louis. *Tranché le 2026-09-24 (architecture Q-5) ; `R-51` et `Q-24` restent ouverts.* |
| Style par défaut d'une brique | toute nouvelle brique rejoint la règle de base de ses sœurs dans `meilifacets.css` (`font-size: var(--meili-ui)`, marges neutralisées) : le rendu brut du module est homogène avant que le thème ne l'habille. *Tranché le 2026-09-24 (étape 2a, relevé par Louis sur le compteur).* |
| Compteur d'une valeur de facette | **dans** le `<label>`, visible, jamais `aria-hidden` : un clic dessus coche la case nativement et son texte reste dans l'arbre. Le nom vient d'`aria-labelledby`, qui pointe le `<span>` du libellé (id `ElementId::facetValueLabel()`) ; le compteur décrit (`aria-describedby`). Chiffres tabulaires. **En pastille, le module masque le compteur visuellement** (maquette « 15 ML »), présent dans l'arbre ; le thème le réaffiche par `[data-presentation="pill"] [data-meili="count"]`. *Tranché le 2026-09-24 par Louis (étape 3b, `R-151`) : écartés, le compteur hors du `<label>` avec un libellé étiré en CSS (couche fragile) et le compteur en `aria-hidden` (retiré du mode lecture et de VoiceOver iOS sans indications). Coût : une vue surchargée qui ne reprend pas `aria-labelledby` garde le compteur dans le nom.* |
| Pastilles actives | elles montrent l'**état appliqué** (en `submit`, rien tant que la sélection n'est pas validée) ; retirer une pastille est un **ordre** au sens de `D-10` : la recherche part tout de suite et emporte les filtres en attente. Libellés publiés dans la description (+829 o mesurés sur `/boutique`), gardés pour l'instant. *Tranché le 2026-09-24 (étape 2b, `R-47`).* |
| Compteur `active-count` | nombre nu de la **sélection courante, en attente comprise** (même état que le badge `active-filters`, C-3), plage de prix comptée une fois, masqué à zéro ; les mots autour (« Filtre », « Appliquer », parenthèses) appartiennent à la vue qui le porte. Un élément d'état peut être rendu plusieurs fois, un contrôle (facette, tri) jamais. *Tranché le 2026-09-24 (étape 2c, `R-162`).* |
| Types de la recherche du site | **dérivés de WordPress** par `SearchableTypeFactory` : titre = `labels->name`, « voir tous » = `labels->all_items`, archive = `get_post_type_archive_link()` (`null` sans archive) — **le client y ajoute le terme sous `q`** (voir « Lien voir tous »), filtre = publié + type, champs cherchés = titre, `labels.*` des taxonomies **du type**, `excerpt` — jamais `content`. Aucune chaîne du module, aucun motif de compte par type : la section réutilise `:count result|:count results`. Libellés lus une fois par requête (déclarations mémoïsées, liaisons `scoped`). *Tranché par Louis le 2026-09-28 (`R-187`) : le premier jet portait ses propres `__('Posts')`, `__('See all products')` et un motif de compte par type — des traductions à tenir en double de celles que WordPress et WooCommerce livrent déjà.* Coût : un projet qui veut un autre libellé que celui de l'enregistrement du type passe par `withHeading()`/`withSeeAllLabel()` |
| Types retenus par défaut | les types **indexés** par MeiliScout, **publics** et **non `exclude_from_search`** (la notion native de WordPress) : un CPT indexé apparaît sans code. Sous WooCommerce actif (lu à chaque appel, `R-171`), `product` surcharge la fabrique — filtre `VisibleProducts::inSearch()`, champs titre + marque, catégorie, SKU. **Sans WooCommerce, aucun `product`**, même si un autre plugin enregistre et indexe un type de ce nom : sans le filtre de visibilité, la recherche montrerait ce que la boutique cache, et le filtre porte sur `facets.product_visibility`, que seul WooCommerce déclare. Découpage : `SearchablePostTypes` dit quels types sont retenus ; `WordPressSearchableTypes` ignore toujours `product`, que seul `WooCommerceSearchableTypes` déclare — jamais construit pour être jeté. *Tranché par Louis le 2026-09-28 (`R-187`), cas limite « `product` d'un autre plugin écarté » compris.* |
| Ordre des types déclarés | **produits en tête** quand WooCommerce est actif, puis les autres dans l'ordre de `indexed_post_types`. Le cahier des charges nomme les produits d'abord, et sur une boutique ils sont le contenu principal ; pour le reste, l'ordre choisi par l'administrateur dans MeiliScout est la seule préférence exprimée, le module n'en invente pas. Cet ordre ne décide **pas** de l'affichage — les sections posées par le gabarit le font (S-21) — mais celui de la liste « Searchable here » de `SearchTypeRefused` et de la description publiée. *Tranché par Louis le 2026-09-28 (`R-187`).* |
| Champs cherchés par type (`searchOn`) | **lus dans l'ordre de recherche** (`AttributesToSearchOn::among()`, intersection dans l'ordre de `SearchableAttributes::all()`), jamais listés à côté : le moteur refuse une requête entière dès qu'elle nomme un champ qu'il ne cherche pas, et un projet qui retire un champ de l'ordre le retire aussi des sections. Un champ de `searchOn` hors de l'ordre — posé par `withSearchOn()` — lève `FieldsOutsideSearchOrder` à la validation (`AcceptedSearchTypes::all()`), en nommant le type et les champs. Un type à qui l'ordre ne laisse **aucun** champ lève `NoFieldToSearch`, qui le nomme : une section qui ne peut rien trouver est une faute de configuration, pas un état à rendre en silence. *Proposé le 2026-09-28 (premier jet), les deux erreurs tranchées par Louis le même jour (`R-187`).* Coût : un champ souhaité par le module mais absent de l'ordre disparaît en silence de la dérivation ; un champ posé par un projet, lui, lève |
| Surcharge des types | contrat `SearchableTypes`, défaut `WooCommerceSearchableTypes` **décorable**, lié par nom de classe en `scopedIf` comme `DefaultSearchableAttributes`. `SearchableType` (`final readonly`) n'offre de `with…()` immuable que pour ce qu'un projet a une raison de changer : titre, libellé « voir tous », carte, champs cherchés, archive (`withArchive()`, `withoutArchive()`, *ajouté le 2026-09-30 par Louis, `R-201` : le lien porte désormais le terme, un projet dont l'archive ne rend pas de listing doit pouvoir le mener ailleurs ou le retirer, ce que `make()` ne sait pas dire*) — pas le filtre de base : `SearchableTypeFactory::make()` suffit (Louis, 2026-09-28). Ajouter ou retirer un type = décorer `all()`. *Tranché par Louis le 2026-09-28 (`R-187`).* |
| Carte de la recherche | `<x-meilifacets::search.card>` (d'abord `search-card`, renommée au rangement par racine le 2026-09-29, `R-194`), **distincte** de la carte du listing et commune à tous les types : titre, image, `summary` s'il est présent, prix s'il est présent. Nommée par `SearchableType::card` dès l'étape 3a, vue écrite à l'étape 5. Remplace l'`excerpt-card` du plan. *Tranché par Louis le 2026-09-28 (`R-187`).* |
| Réutilisation pour le client du panneau | le panneau réutilise ce qui existe au lieu d'en écrire une copie : `ListingScript` extrait en classe partagée paramétrée par module et source de données, `Stylesheet` paramétrée, `SearchClient` étendu au surlignage (une instance par racine), `Contract` avec des règles par racine, squelette de `listing-page.ts` extrait, `BrowserConnection::origin()`, `ListboxKeys` en partie. *Tranché par Louis le 2026-09-28 : le plan prévoyait `SiteSearchScript` et `SiteSearchStylesheet` neufs.* Coût : les extractions touchent le listing, dont les tests doivent rester verts à l'identique |
| Racines du contrat et propriété des crochets | une racine dit son composant par son attribut (`data-listing`, `data-search`) : `Contract` le lit sur l'élément (`RootComponent.of()`) et applique ses règles, sans paramètre à passer. Un crochet hors de **toute** racine est orphelin, signalé par le client qui le possède : **`search` et `search-*` appartiennent à la recherche** (nommage S-18), tout autre crochet au listing. *Tranché par Louis le 2026-09-28 (`R-189`).* Contrepartie : un crochet du listing posé **dans** une racine de recherche n'est signalé par personne (il ne se lie pas, sans bruit) ; un futur crochet de recherche qui ne commencerait pas par `search` serait attribué au listing ; le paquet du listing embarque le composant `search` (+1 082 o, +360 o compressés) |
| Poignée de la feuille de la recherche | `meilifacets-site-search` (cas `Enums\Stylesheet` à ajouter avec `site-search.css`, étape 5) : un nom public, qu'un thème désinscrit. *Tranché par Louis le 2026-09-28 (`R-189`) ; la feuille n'est pas encore créée.* |
| Annonce de la recherche | la région d'état dit « Produits : 2 résultats et Articles : 1 résultat » : titre du type, compte par la clé existante, sections jointes par `Intl.ListFormat` (conjonction de la locale), une fois la réponse posée. Une seule chaîne neuve, publiée sous `sectionPattern` : `:heading: :count` (fr `:heading : :count`). Écarté : « 4 produits et 2 articles », qui exigerait un motif de compte par type ou de mettre en minuscules un libellé WordPress (faux en allemand). *Tranché par Louis le 2026-09-28 (`R-190`).* Coût : une clé de description et une traduction de plus ; si l'étape 5 laisse une section surcharger `heading`, elle devra le publier |
| Lien « voir tous » | mène à **l'archive du type avec le terme dans `q`**, encodé (`/boutique?q=<terme>`) — le même lien pour tous les types, seule la facette de recherche renseignée, aucun autre filtre. Le serveur rend l'archive nue, le client écrit le terme de la réponse peinte (`SeeAllLink`) ; section masquée, lien nu. Libellé inchangé (`labels->all_items`). *Révisé par Louis le 2026-09-30 (`R-201`) : c'était « lien vers la racine de l'archive, sans aucune query var, rendu par le serveur, jamais réécrit » (`chantier-recherche.md` S-2). Raison : le compte annoncé par le panneau doit se retrouver sur la page d'arrivée, où l'on affine ensuite par les facettes.* Coût : les articles reçoivent aussi `?q=`, que `/journal` ignore tant que le blog n'a pas de listing (hors lot) ; le module ne sait pas quel gabarit rend un listing, un projet corrige par `withArchive()` |
| Facette de recherche du listing | `<x-meilifacets::listing.search>` (brique `Listing\Search`, client `ListingSearch`), crochets `listing-search`, `listing-search-input`, `listing-search-clear` — préfixés `listing-` parce que `search` et `search-*` appartiennent à la racine de recherche (`R-189`) ; classes `meilifacetsListingSearch*`, jetons `--meili-listing-search-min`/`-width`, pastille `data-kind="search"`. *Nommage tranché par Louis le 2026-09-30 (`R-201`), sans alias ni ancien nom gardé : la brique s'est d'abord appelée `Query`, puis `QueryField` ; « query » reste aux requêtes au moteur (`QueryPlan`, `FacetQuery`, `MeilisearchQuery`, `SiteSearchQuery`), à l'état (`query`) et au paramètre d'URL `q`, inchangés.* Coût : aucun hors du dépôt, ces noms n'ont jamais été commités ni publiés, `Contract::VERSION` reste 1. Une facette comme les autres : rendue dès qu'un gabarit la pose, masquable en CSS par le thème ; son terme a sa pastille et « Tout effacer » le retire. `submit` : Entrée ou « Appliquer » ; `immediate` : à la frappe, seuil et délai de la recherche du site (`SearchSettings`). Formulaire GET sans JavaScript. Rien rendu sur une recherche routée. *Validé par Louis le 2026-09-30 (`R-201`), ferme `R-44`/`Q-09`.* Coût : en `immediate`, 1 + N sous-requêtes par terme. Revue du 2026-09-30 (`R-201`) : le total visible suit chaque réponse, seule son annonce (région `total-status`) attend une seconde après la frappe ; un terme sans lettre ni chiffre compte comme aucun ; sur une recherche routée, `q` est ignoré ; barre desktop (*Louis, 2026-09-30*) : le champ réserve `--meili-listing-search-min` (12rem) et grandit jusqu'à `--meili-listing-search-width`, corps et pied du tiroir restent sur une ligne (le corps a la largeur de son contenu et rétrécit), pied aligné en bas — tout tient sur une ligne dès 1280 px, « Appliquer » à la suite des pastilles ; plus étroit, il reste au bord droit, sur la ligne des dernières pastilles. Firefox peut calculer la largeur du corps sur la base du champ (12rem) plutôt que sur `width` : champ plus court, rien ne casse. Coût : entre ~1024 et ~1280 px le champ peut descendre à 12rem et tronquer son indication |
| Ce qu'une recherche lit | dès qu'un terme est cherché — `q` tapé ou `s` routé —, un listing qui implémente **`SearchScopedListing`** (contrat optionnel, séparé de `Listing`) remplace son filtre de base par `searchScope()->filter` et restreint `attributesToSearchOn` à `searchScope()->fields` ; **même règle au premier rendu et à chaque requête du navigateur** (`QueryPlan::scope()`, `ListingQuery.#scope()`, cas partagés `tests/search-scope-cases.json`). `ProductListing` y prend le type `product` des types cherchables : `exclude-from-search` au lieu de `exclude-from-catalog`, champs du panneau. *Décidé par Louis le 2026-09-30 (`R-201`), ferme `R-185` point 2.* Contrat séparé plutôt qu'une méthode de `Listing` : les listings des projets n'ont rien à implémenter. Coût : un produit cité seulement dans son contenu n'est plus trouvé par le listing ; WooCommerce n'échange le drapeau que sur `is_search()` (`class-wc-query.php:929`), l'étendre à `q` est notre choix |
| Annonce différée de la recherche | la région d'état n'est écrite qu'après **1 s sans frappe ni nouvelle réponse** (chaque frappe repousse l'écriture en attente), et **jamais deux fois de suite avec la même phrase** (`DebouncedAnnouncer`, `ANNOUNCE_DELAY_MS`). L'annonce reste posée après la réponse ; la fermeture du panneau annule l'annonce en attente et oublie la dernière phrase dite (le client l'apprend de `data-open`, que le chargeur retire), si bien que la même recherche est annoncée à la réouverture (revue du 2026-09-29, `R-199`). Complète « Annonce de la recherche ». *Validé par Louis le 2026-09-29 (audit de l'étape 6, `R-196`) : « crème » tapé lentement écrivait quatre fois la même phrase.* Coût : un lecteur d'écran entend le compte une seconde après la dernière réponse, pas pendant la frappe ; la panne est annoncée avec le même délai |
| Résultats de recherche hors de l'ordre de tabulation | le client pose `tabindex="-1"` sur le crochet `url` de chaque carte qu'il tamponne : le focus reste dans le champ, Entrée suit l'option désignée ; les liens « voir tous » restent atteignables au Tab. Vignette d'une carte de **recherche** décorative (`CardView.withDecorativeImages()`, `alt=""`) ; la carte du listing garde `image_alt`, sinon le titre. *Validé par Louis le 2026-09-29 (`R-196`).* Coût : une carte surchargée qui ajoute un second lien focalisable le garde dans l'ordre du Tab |
| Template d'une carte de recherche | crochet **`search-card-template`**, calqué sur `card-template` du listing, sans alias ; remplace `search-template` du § 8 avant toute vue. *Tranché par Louis le 2026-09-28 (`R-190`).* |
| Clavier du combobox de recherche | ↑ depuis le champ va au dernier résultat, ↓/↑ s'arrêtent aux extrémités ; `Home`/`End`/←/→ rendent le résultat actif et laissent le curseur au texte (motif APG du combobox éditable) ; Entrée sans résultat actif est **consommée** (`preventDefault`) et ne fait rien (S-9), pour qu'un `<form>` posé par un thème n'envoie rien ; `ComboboxKeys` ne partage rien avec `ListboxKeys`. *Tranché par Louis le 2026-09-28 (`R-190`).* |
| Attributs d'une section de recherche | `data-type` et `data-limit`, lus par le client ; la vue de l'étape 5 les rend, avec un jumeau dans `ContractParityTest`. *Tranché par Louis le 2026-09-28 (`R-190`).* |
| Version du client de recherche | le chargeur importe `site-search-client.js?ver=<12 premiers caractères du sha-256 du paquet>`, écrit par `bundle.ts` ; le `?ver=` que WordPress pose sur le chargeur n'atteint pas un import relatif. Coût : le chargeur change à chaque changement du client. *Tranché par Louis le 2026-09-28 (`R-190`).* |
| Chargement du client de recherche | `fetchpriority` et l'exclusion du Delay JS ne visent que le chargeur, seul paquet inscrit ; le client est un `import()` sans balise, que Delay JS ne voit pas. Client introuvable → le chargeur révèle `search-unavailable` (D-7). *Tranché par Louis le 2026-09-28 (`R-190`).* |
| Abandon d'une recherche | `SearchClient.abandon()` annule la recherche en vol sans la remplacer (terme redescendu sous le seuil) ; `SearchQuery.facets` devient optionnel, le listing garde `FacetedQuery`. *Tranché par Louis le 2026-09-28 (`R-190`).* |
| Titres dans les composants | le « Filtres » du tiroir et le libellé d'une section de recherche sont des `<p>` : ils sortaient du plan de la page, les sections de recherche avant même le `H1`. Le libellé nomme toujours sa liste (`aria-labelledby`), le titre du tiroir nomme le dialogue et reçoit le focus ; attribut `heading` du tiroir retiré. **La carte garde son titre**, au niveau que fixe son attribut `heading` (`h3` par défaut) : un cran sous le titre qui précède le listing, `h2` sous le `H1` d'une page. *Tranché par Louis le 2026-10-19 (`R-239`), carte comprise ; amendé le même jour (`R-240`) : « il faut juste bien respecter l'arborescence ».* Coût : changement d'API publique pour le tiroir, noté dans `upgrading.md` ; le niveau juste d'une carte reste au thème. |
| Échec d'une recherche du navigateur | **le message de panne s'affiche au-dessus des résultats, et les contrôles et l'adresse reviennent au dernier état auquel le moteur a répondu** ; la console l'écrit (`[meilifacets] the search failed`). L'historique est remplacé, sans nouvelle entrée. La page ne prétend ainsi aucun état qu'elle n'a pas atteint : grille, adresse, cases, total et pagination disent la même chose. Rien ne relance la recherche. Une réponse plus courte que les recherches envoyées, un moteur injoignable ou une réponse illisible sont des pannes, comme côté serveur (`MeilisearchEngine`). Le message vient du serveur, rendu caché sur le crochet facultatif `unavailable` de `listing.results`. Texte français : « Le système de recherche a rencontré un problème. Merci de réessayer dans quelques instants. » *Décidé par Louis le 2026-11-05 (`R-244`, issue #5, option « revenir en arrière » plutôt que « n'écrire l'adresse qu'à la réponse »)*. *Coût* : pendant une panne, une valeur cochée se décoche d'elle-même ; un thème qui a copié `listing/results` ajoute `<x-meilifacets::listing.unavailable when-search-fails />` ; `Contract::VERSION` inchangé, le crochet étant facultatif dans les deux sens ; client à republier (`dist/`). |
| Deux listings du même nom | **le premier déclaré est gardé, le second refusé** (`NameRefused::taken()`) et rapporté au journal par la construction du listing, sans casser la page. Il remplaçait le premier en silence. *Décidé par Louis le 2026-11-05 (`R-244`)*. *Coût* : aucun pour un projet qui nomme ses listings ; un projet qui comptait sur le remplacement perd son second listing. |
| Exceptions d'usage dans un gabarit | une classe nommée par domaine, fille de `LogicException`, à constructeurs nommés : `Listing\PlacementRefused` (placement des facettes et du tri), `Support\NameRefused` (registres nommés), à côté de `View\BindingRefused` et `SiteSearch\SearchTypeRefused` déjà en place. Messages inchangés. `RuntimeException` reste aux pannes réelles du moteur (`EngineUnavailable`, `FacetTruncated`). *Décidé par Louis le 2026-11-05 (`R-244`)*. *Coût* : un `catch (RuntimeException)` d'un projet autour d'un composant ne les attrape plus. |
| Changements d'API publique | tant qu'un seul projet utilise le module, **le module peut renommer, déplacer ou retirer** une classe ou une méthode publique, vue surchargeable comprise, à trois conditions : vérifier chaque changement contre ce projet (ses surcharges de vues, ses implémentations de contrats, ses imports), en corriger le projet sur sa branche de mise à jour, et l'écrire dans `upgrading.md`. Le nom du projet n'apparaît jamais dans le module. *Décidé par Louis le 2026-11-05 (`R-244`)*. *Coût* : chaque version qui en profite est une version mineure avec des étapes de mise à jour ; le projet doit attendre la version publiée avant de déployer ses corrections. |
| Rangement des dossiers | conventions Laravel : **`app/Enums` reste à plat** (comme `make:enum`) ; les classes d'indexation propres à WooCommerce vont dans `app/Indexing/WooCommerce/` ; les traits d'aide des tests dans `tests/Feature/Concerns/`. Pas d'autre déplacement sans besoin : le cycle `Listing`↔`Search` (sans effet à l'exécution), un dossier `View/Card/` et `Seo/` restent en l'état. *Inversé pour le cycle le 2026-11-06 par Louis (`R-252`), exécuté le même jour* : plus aucune dépendance ne remonte entre espaces de noms (`NamespaceLayersTest`). Neuf classes déplacées, sans nouveau dossier. `Contracts` et `Listing` forment une couche (validé par Louis) ; `Enums\Presentation` reste dans `Enums` et sa flèche vers `Contracts` est tolérée (Louis). *Coût* : neuf noms complets changent, deux `use` du projet corrigés. *Décidé par Louis le 2026-11-05 (`R-244`)*. *Coût* : namespaces déplacés, imports d'un projet à mettre à jour (0.4.0). |
| Relais de `ResolvedListing` | **retirés** pour l'état, le placement et les noms d'URL : une vue lit l'état sur `$listing->state()`, place ses filtres sur `$listing->placement()` (`PagePlacement`, qui porte aussi la rangée), et reçoit `UrlParameters` par injection. `ResolvedListing` garde ce qu'il calcule : résultats, valeurs, tris, pagination, présence d'un filtre. Le 503 d'une panne est annoncé par `<x-meilifacets::listing>`, la couche View, plus par `Listing`. Un nom du contrat `Listing` repris par `ResolvedListing` garde son type (`baseFilter()` rend la liste ; l'expression jointe est `baseFilterExpression()`). *Inversé le 2026-11-06 par Louis (`R-247`)*, qui a demandé de suivre les recommandations complètes de `desloppify` : c'était « gardés » (`R-244`, loi de Déméter). *Coût* : un point de plus dans les vues (`state()->sort`, `placement()->isBeyondRow()`) et une note de montée pour toute vue copiée qui appelait les relais. |
| Aiguillage des projecteurs de carte | `DeferredCardProjector` **reste une brique publique** : il choisit à chaque carte entre deux projecteurs selon une condition lue à l'appel, et le projet de test s'en sert pour brancher sa carte produit. Le supprimer déplacerait la même bascule dans le projet, sans gain de performance (un appel par carte, à l'indexation). *Décidé par Louis le 2026-11-05 (`R-244`)*. |

### Apports récents du moteur utiles à cette architecture

Quatre apports de Meilisearch servent directement cette architecture :

- **v1.50** — les motifs partiels sont acceptés dans le paramètre `facets`. Une seule requête
  `facets: ["facets.*"]` ramène la distribution de toutes les taxonomies, sans avoir à en
  connaître la liste. Auparavant seul le `*` complet était admis.
- **v1.14** — réglages granulaires des attributs filtrables, par motif : on active l'égalité sans
  payer la recherche dans les valeurs ni les comparaisons. C'est la réponse au coût d'index de la
  règle « ce qui est indexé est filtrable ».
- **v1.12** — `facetSearch` et `prefixSearch` désactivables par index : le moteur cesse de
  construire les structures inutilisées, ce qui allège l'indexation, la base et donc les
  snapshots.
- **v1.40** — `distinct` en recherche fédérée avec distribution de facettes, pour la recherche
  multi-types produits et articles.

S'y ajoutent plusieurs versions consacrées à la performance d'indexation des facettes (1.23,
1.43, 1.45) et un correctif sur les filtres de comparaison appliqués à des valeurs texte (1.43).

Le SDK PHP embarqué par MeiliScout étant en 1.12, sa compatibilité avec les réglages introduits ensuite reste à
confirmer. *Au 2026-09-22, le code n'emploie aucun des quatre apports : facettes demandées par nom, attributs
filtrables en liste simple, ni `facetSearch`, ni `prefixSearch`, ni recherche fédérée.*

### Le module livre ses assets, il ne les injecte pas (2026-09-04)

La règle `[hidden]` était imprimée dans `wp_head` par une classe PHP. Elle vit désormais dans
`resources/assets/css/meilifacets.css`, publiée dans `public/modules/meilifacets/` par
`module:publish` et inscrite avec `wp_enqueue_style` — donc mise en cache par le navigateur,
minifiée par WP Rocket, et **déinscriptible par le thème** (`wp_dequeue_style('meilifacets')`),
ce que l'injection interdisait.

Contrepartie assumée : une étape de déploiement de plus. Elle ne casse rien en silence — sans
publication, les nœuds `hidden` réapparaissent à l'écran.

### Les commandes sont des boutons (2026-09-06)

Tri, pagination et remise à zéro étaient des `<a href>` — le repli sans JavaScript. La règle du
projet est « Meilisearch full AJAX », et un lien qu'aucune navigation ne suit est une promesse
fausse. La pagination et la remise à zéro deviennent des `<button type="button">`. Seule la carte
produit reste un lien.

Le tri est une liste déroulante du module — motif combobox de l'ARIA APG en `ul`/`li` — et non un
`<select>` natif, qui ne se style pas au-delà de sa boîte et sortirait ses options du design
system. Le module en rend la sémantique et les crochets ; l'apparence et le clavier restent
respectivement au thème et au client.

Ce que ça supprime : `ListingUrls` et ses tests, donc une deuxième implémentation de la
construction d'URL à tenir alignée avec `listing-url.ts` ; et la réécriture des `href` après chaque
recherche, qui aurait été obligatoire sinon.

Ce que ça coûte : sans JavaScript le listing est inerte. Cohérent avec les facettes, sans
formulaire depuis le lot 3b.

*Inversé pour la pagination le 2026-11-06 (`R-245`)* : voir « La pagination est faite de liens ».
Le tri et la remise à zéro restent des boutons.

### Deux familles de gestes, pas cinq (2026-09-07)

Un filtre **se rassemble** : en mode `submit` il ne cherche rien, en mode `immediate` il part
aussitôt. Trier, paginer et remettre à zéro **ne se rassemblent pas** : ce sont des ordres, ils
s'appliquent sur place dans les deux modes — **et ils emportent avec eux les filtres en attente**.
*Sauf la pagination depuis le 2026-11-06 (`R-245`)* : la page tournée part de l'état appliqué, celui
que porte le lien.

Cette dernière clause a été ajoutée le 2026-09-07, après qu'une revue a mesuré que le code faisait
déjà cela et que le texte disait le contraire (`R-77`). Trier vaut donc validation. L'alternative —
repartir du dernier état appliqué — imposerait de tenir deux états et laisserait le visiteur devant
une grille qui ignore les cases qu'il vient de cocher : le bouton « Appliquer » resterait la seule
façon de faire coïncider ce qu'il voit et ce qu'il a demandé. `Listing` a donc deux chemins privés au lieu d'un seul :
`#byMode()`, qui suit le mode du listing, et `#atOnce()`, qui ne le consulte pas.

Sans cette distinction, un visiteur en mode `submit` qui clique « page 2 » verrait sa demande mise
en attente d'un bouton « Appliquer » qui parle de filtres. La règle vaut aussi pour « Tout
effacer » : un effacement qui n'efface rien tant qu'on n'a pas validé n'efface pas.

Ce que ça coûte : `Listing` déclenche lui-même la recherche pour les gestes immédiats, donc un appelant
qui enchaîne `.sortBy('price_asc').apply()` en lance deux — l'écriture de l'URL comprise. La forme
correcte est `.sortBy('price_asc')` seul ; `apply()` ne reste public que pour le bouton « Appliquer ».
*Depuis le 2026-11-06 (`R-245`), `goToPage()` part de l'état appliqué, celui que porte le lien de page.*

### Le module rend ce que ses propres choix ont retiré (2026-09-07)

Amende la dernière phrase de la décision précédente. La feuille de style du module ne porte aucune
apparence — elle rembourse ce que deux décisions de conception ont enlevé au navigateur.

Le `ul`/`li` à la place d'un `<select>` fait perdre une liste qui se superpose au lieu de pousser
la page, un fond opaque, et une marque sur l'option que le clavier désigne. Rendus : `position` et
`z-index`, `Canvas`/`CanvasText`, une marque sur `[data-active]` — fond aujourd'hui, `outline` sous `forced-colors`.

`Canvas` et `CanvasText` sont les couleurs système de CSS Color Level 4 — la surface de page du
navigateur et son texte. Choisies parce qu'elles nomment un **rôle** au lieu d'une couleur : le
module doit rendre la liste lisible sans rien savoir de la palette du thème, et un `#fff` en dur
serait une décision d'apparence qu'il s'interdit.

⚠️ **Elles ne suivent pas `prefers-color-scheme` toutes seules.** Mesuré le 2026-09-07 : sous
`prefers-color-scheme: dark` émulé, `Canvas` reste blanc, parce que la page ne déclare pas
`color-scheme`. Elles suivent en revanche `forced-colors` (contraste élevé Windows) : noir sur
blanc devient blanc sur noir, mesuré. Une première rédaction de cette décision affirmait le
contraire ; c'était faux.

Conséquence visible sur le projet de test : la liste est blanche sur une page crème (`rgb(255, 253, 245)`).
C'est le cas prévu — le thème habille, le module rend seulement utilisable.

Le `<button>` à la place du `<a href>` fait perdre le curseur en main — la seule affordance qu'un
lien donnait gratuitement. Rendu : `cursor: pointer` sur les huit crochets qui se cliquent, et sur
eux seuls — le prix (2026-09-16) y ajoute la piste et les poignées (`grab`). Mesuré avant correction : tout le module était en `cursor: default`, seule la carte
produit avait la main, parce qu'elle est restée un lien.

Tout le reste — dimensions, typographie, espacements, couleurs de marque — reste au thème et n'est
pas déclaré. La règle s'accroche à `data-meili`, jamais aux classes : ce sont les crochets qu'un
thème garde en surchargeant une vue, les classes sont ce qu'il peut remplacer.

`data-active` est écrit par le client sur l'option active, faute d'équivalent ARIA sur l'option
elle-même : `aria-activedescendant` est porté par le bouton, et le CSS ne sait pas suivre une
référence. Il n'entre pas dans le contrat — le thème ne le rend pas, il le style s'il veut.

### Ce que le module rend, il l'habille ; le thème remplace (2026-09-07)

Amende la décision précédente, et répond à Q-28 pour ce seul contrôle. La liste déroulante de tri
est le composant que le module a fabriqué de toutes pièces pour remplacer un `<select>` : c'est
aussi le seul qui, livré nu, n'a l'air de rien tant qu'un thème ne l'a pas dessiné — un `ul`/`li`
à puces posé sous un bouton sans bordure. Le module en livre donc l'apparence par défaut : bordure,
panneau solidaire du déclencheur, séparateurs, coche sur l'ordre choisi, teinte au survol,
ouverture animée. Le libellé « Trier par » sort de la vue sans sortir du nom lu — le déclencheur
répète déjà la valeur, l'afficher deux fois était la remarque d'origine.

Ce que cette apparence ne décide pas : aucune famille de police — `font: inherit`, dimensions en
`em` — ni aucune couleur de marque : `currentColor`, `Canvas`/`CanvasText`, et trois teintes dérivées en `color-mix` exposées
en variables (`--meili-edge`, `--meili-rule`, `--meili-tint`), qu'un thème retint d'une ligne —
déclarées aujourd'hui sur `[data-listing]`, et non plus sur `[data-meili="sort"]`.

La ligne de facette **centre ses trois éléments** (`align-items: center`) : sous `flex-start`, le
compteur, dont la boîte est plus courte de deux pixels, était calé en haut et son texte flottait
1,5px au-dessus de la ligne de base du libellé. Seule la case garde `align-self: flex-start`, avec
`margin-top: calc((1lh - 1em) / 2 - 0.14em)` : sur une seule ligne cela revient au centrage, et sur
un libellé qui passe à la ligne elle reste sur la première au lieu de descendre au milieu du bloc.

La case prend `font-size: var(--meili-ui)`
avant sa taille en `em`, parce qu'un `<input>` n'hérite pas de la police : sans ça elle mesurait
13,3px sur un thème sans reset de formulaire, et 14 seulement sur ceux qui en ont un. `accent-color`
suit `currentColor`, comme le reste.

Les six commandes partagent une seule primitive : `inline-flex` centré, une hauteur commune
(`--meili-control`, `2.4em` à l'époque, `2.25rem` depuis le 2026-09-09 — voir « Hauteur des contrôles »), un padding unique et la même échelle. Le centrage par `text-align` et
`line-height` dépendait des métriques de la police ; les numéros de page, eux, prennent `min-width`
et `tabular-nums`, sans quoi « 1 » et « 2 » n'ont pas la même largeur et la rangée est irrégulière.
Corollaire à ne pas oublier : dans ce bloc, `font-size` doit précéder toute longueur en `em`, sinon
`happy-dom` les calcule sur la taille héritée et les tests divergent du navigateur.

Elles partagent aussi **le même signal d'appui — un fond, jamais un recul**. Le recul, essayé
d'abord, faisait rentrer les bords de 1 à 3px : sur le déclencheur de tri, le panneau soudé arrivait
à pleine largeur pendant que lui était rétréci, et le joint sautait d'un pixel ; sur « Tout effacer »
et « Appliquer », alignés sur une arête de colonne, ils s'en détachaient le temps de la pression.
Ici toutes les commandes sont soit soudées, soit alignées sur une arête : la géométrie ne bouge pas,
le fond suffit. Corollaire de cascade : les états d'appui se déclarent **après** la requête
`(hover: hover)`, sinon `:hover` l'emporte à spécificité égale et le fond reste celui du survol.
Au doigt, ni l'un ni l'autre ne se voit — `-webkit-tap-highlight-color` est éteint sur bien des
thèmes et iOS ne déclenche pas `:active` sans écouteur tactile —, donc le module redéclare ce flash
natif à la teinte d'appui sous `(pointer: coarse)`, où les cibles passent aussi à `2.9em` (`2.75rem` depuis le 2026-09-09).

Une taille est décidée, et c'est la seule : les **commandes** (tri, facettes,
pagination, remise à zéro, compteur de filtres) prennent `var(--meili-ui)`, `0.875rem` par défaut.
Hériter du texte de l'hôte donnait sur le projet de test une colonne de facettes en 18px, plus grosse que ce
qu'elle filtre. Les résultats en sont exclus : la carte garde la typographie du thème. Un thème
retaille tout d'une ligne, comme les teintes.

Ce que ça coûte : le module a désormais un avis sur l'écran, donc une surface de conflit avec le
thème qu'il n'avait pas. Le recours reste le même qu'avant — surcharger les mêmes sélecteurs, tous
accrochés à `data-meili`, ou désinscrire la feuille (`wp_dequeue_style('meilifacets')`). Et le
libellé masqué est une décision d'apparence prise pour tout le monde : un thème qui le veut visible
pose une règle sur `[data-meili="sort"] > label`.

La colonne de facettes suit, pour la même raison : livrée nue, elle sort en liste à puces indentée,
compteur collé au libellé, groupes sans respiration — un `<fieldset>`/`<legend>` que personne ne
lit tel quel. Le module pose donc ses espacements, retire puces et indentation de ses propres
listes, aligne case et libellé, et pousse le compteur en fin de ligne à `0.9em` et `opacity: 0.6`.
Deux valeurs de graisse et de taille seulement, toutes deux relatives : `font-weight: 600` sur la
légende, `0.9em` sur le compteur.

Les cinq boutons que le module rend — « Appliquer », « Tout effacer », les pages, précédent et
suivant — partagent une seule règle : contour, rayon et espacement du déclencheur de tri, teinte au
survol, et la page courante distinguée par son `aria-current`. Sans elle, ils sortaient en boutons
natifs gris, chacun avec la police du système au lieu de celle de la page.

« Appliquer » fait exception, parce que c'est le seul geste qui engage : plein `CanvasText` sur
texte `Canvas`, largeur de sa colonne. Le couple de couleurs système suffit à faire un plein sans
choisir de teinte, et s'inverse avec l'hôte ; son `outline` de focus repasse en `CanvasText`, sans
quoi il serait invisible sur le fond clair de la page.

La grille de résultats suit : `repeat(auto-fill, minmax(var(--meili-card), 1fr))`, le seuil exposé
en variable. Sans elle, les cartes s'empilaient en une colonne sur toute la largeur — mesuré sur
`/boutique` avant correction : 6674px de page, 4547px de liste. Après : trois colonnes, 3270px.
L'intérieur de la carte reste au thème ; seule sa mise en colonnes est ici.

Les états, eux, sont ceux qu'un composant doit avoir : un appui marqué (d'abord `:active` en
`scale(0.97)`, abandonné pour un fond, `--meili-press` — voir « un fond, jamais un recul » plus
haut), survol conditionné à `(hover: hover) and (pointer: fine)` — au doigt il restait collé après le tap —
et cibles élargies sous `(pointer: coarse)`. La liste de tri passe du `@keyframes` à une transition
avec `@starting-style` et `transition-behavior: allow-discrete` : un keyframe repart de zéro quand
on ouvre et ferme vite, et surtout la fermeture n'avait aucune animation. Vérifié à l'écran :
`display` reste `block` pendant les 160ms de sortie, puis bascule.

### Remplacer la grille ramène le regard, déplacer le focus non (2026-09-07)

> *Renversé le 2026-09-08 (commit `85b3097`) : le défilement est désactivé par défaut et demandé
> composant par composant, par l'attribut `scroll` (`data-meili-scroll`) — voir
> `architecture.md`. La règle pointeur/clavier ci-dessous reste. Le registre ne dit pas qui l'a
> décidé.*

Pagination, tri, remise à zéro et « Appliquer » **remplacent** ce qu'on lisait : ils ramènent le
haut du listing dans l'écran. Cocher une facette **rétrécit** ce qu'on regarde déjà : rien ne bouge
— en mode `immediate`, défiler à chaque case serait intenable.

Le défilement ne vaut que pour un pointeur. Au clavier, le focus tient déjà la place, et déplacer
la page sortirait de l'écran le bouton qu'on vient de presser. `event.detail` sépare les deux sans
heuristique : `0` sur un clic levé par le clavier, non nul sur un vrai.

`scrollIntoView` est appelé **sans `behavior`** : animer ou non est une décision de thème, prise
dans son CSS, avec la garde `prefers-reduced-motion` au même endroit. Le module ne porte aucune
apparence, ici comme ailleurs.

Ce que ça coûte : `scroll-behavior` s'applique à la boîte de défilement, donc à `html` — un thème
qui l'active anime **tout son site**, il ne peut pas viser ce seul geste. Et la règle
pointeur/clavier reste invisible à la lecture du code appelant : c'est une propriété de l'événement,
pas du geste. Elle est écrite dans `ListingBinding#reveal()` et testée des deux côtés.

Ce que ça ne fait pas : déplacer le focus en haut des résultats. Ce serait l'usage annoncé aux
lecteurs d'écran, mais paginer plusieurs fois de suite imposerait de retraverser la grille. L'annonce
du changement relève de l'état d'attente, au lot 3c-3.

### `happy-dom` en dépendance de développement (2026-09-07)

Validé sous `R-69`, installé au lot 3c-2. La couche DOM était recettée à la main dans un
navigateur : cela prouvait qu'elle marchait ce jour-là et ne protégeait de rien. `tests/ts/dom.ts`
monte un document et reproduit le balisage des composants Blade, crochets et états `hidden`
compris.

Ce que ça coûte : un balisage de test à tenir aligné sur les vues Blade. Le contrat `data-meili`
en couvre la structure, les tests `Feature` en couvrent le rendu réel — la dérive possible porte
sur les états initiaux, pas sur les crochets.

### PHPStan au niveau 10 : un fichier de stubs local, sans dépendance (2026-12-02)

Validé sous `R-254`. Le module est analysé sans son hôte : `phpstan.stubs.php`, à la racine, déclare ce
qu'il en prend, signatures et types PHPDoc recopiés de la source citée au-dessus de chacune. Ni
Larastan ni paquet de stubs ajouté.

Ce que ça coûte : les signatures sont à recopier quand Laravel, Symfony, Yoast SEO ou WooCommerce les
changent — rien ne le détecte. Une classe n'y porte que les membres que le module atteint : en
utiliser un autre est signalé tant qu'il n'est pas recopié.

### Contrat `data-meili` (2026-09-04)

Le client adresse des attributs `data-meili`, jamais des classes, et la racine porte une version
comparée à `Contract::VERSION`. Version différente ou crochet structurel manquant : le JavaScript
ne démarre pas, la console nomme ce qui manque, la page servie reste celle du serveur.

Le refus ne porte que sur ce que le thème contrôle. `facet-value`, `count`, `sort`, `apply` sont
optionnels : leur absence peut venir de la donnée (une catégorie feuille n'a aucune valeur de
facette) ou d'un choix de thème légitime. Exiger leur présence rendrait le module inutilisable sur
un thème qui n'affiche pas de compteurs.

Deux conséquences acceptées sur le rendu serveur : les éléments que le client met à jour sont
rendus dans tous les cas et masqués par `hidden` plutôt qu'omis (message vide, remise à zéro,
badge, nav de pagination, sept slots de page) ; et un `<template>` de carte est rendu à chaque
page, soit une carte vide en plus dans le HTML. C'est le coût de la règle « le markup appartient
au thème » : sans lui, le client porterait sa propre copie du markup.

**Une valeur de facette est rendue dès que le listing non filtré la propose** (2026-09-17, option C
de `R-137` #2, choisie par Louis). Sur une page filtrée, le serveur compte en plus chaque facette sous
le seul filtre de base, dans le même multi-search, et rend ces valeurs en plus des siennes, chaque liste
sous le plafond de la facette ; celles qui n'ont plus
de résultat sont masquées par `hidden` et ne prennent pas de place dans le repli, des deux côtés. La
description publie les comptes rendus, pour que le client sache avant sa première recherche quelles
valeurs sont vides. Une valeur que le visiteur tient reste affichée, même à 0 (`R-137` #4, tranché par
Louis le même jour) : « 0 résultat », au singulier en français. Serveur et client choisissent la forme
d'un compte par la règle CLDR de la langue (tranché par Louis le même jour) : ICU côté PHP
(`View\CountLabel`, sur la locale de WordPress que `__()` traduit, lue au moment où elle sert pour suivre Polylang ; sans `ext-intl`, repli sur la table de Laravel, identique pour le français et l'anglais), `Intl.PluralRules` côté navigateur,
vérifiés sur la même table (`tests/plural-cases.json`). Rien ne change en français ni en anglais ; dans
d'autres langues le serveur n'écrit plus comme `trans_choice()` (portugais à 0, russe, japonais…), mais
toujours comme le client. Deux formes seulement, des deux côtés : le russe écrit 2 à 4 comme 5, là où `trans_choice()`
en offrait trois. *Remplace la « limite assumée » : une valeur absente du premier rendu ne pouvait
pas revenir, et « Tout effacer » depuis `/boutique?marque=globex` laissait 4 catégories sur 5 et 7
contenances sur 24.* Coût mesuré : une recherche de plus seulement quand le visiteur a filtré ou cherché, +1,4 ms
côté moteur ; +356 octets compressés sur `/boutique?marque=globex`. Une page filtrée porte au plus deux fois
le plafond d'une facette, plus les valeurs que le visiteur tient. En ordre `Count`, les valeurs d'une page
filtrée suivent le compte du listing non filtré. Une vue de facette surchargée garde ses valeurs sans
résultat masquées — elles arrivent `folded`, le drapeau qui pose déjà `hidden` —, mais doit masquer son
bloc sur `$hasReadableValues()` plutôt que sur `$values === []`. Non mis en cache : la recherche non
filtrée est refaite à chaque page restreinte, et son coût suit la taille du catalogue, pas celle de la
page.

### Chaînes d'interface (2026-09-03)

Le code écrit ses chaînes en anglais, sans domaine de texte, et le français vit dans
`Modules/MeiliFacets/lang/fr.json`, chargé par `registerTranslations()` du provider nwidart. Un
`__('Brand')` non traduit sort en anglais, ce qui se voit ; il ne casse rien.

### La paire de bornes voyage toujours, dessinée ou non (2026-09-15)

Quelles que soient les parties déclarées — curseur, champs, aucune des deux — le composant prix rend
ses deux `input`, visibles ou en `type="hidden"`. Ils portent le nom de paramètre d'URL courant et la
borne en cours.

Ce que ça achète : `price-control.ts` n'a qu'un endroit où lire les noms et les valeurs, quelle que
soit l'apparence choisie, et les trois vues du prix restent interchangeables sans que le client le
sache.

Ce que ça **n'achète pas**, et qu'il ne faut pas croire : ces `input` ne filtrent rien quand le
script ne tourne pas. Le module ne rend aucun `<form>` depuis le lot 3b — sans JavaScript le listing
est inerte, prix compris. L'affirmation inverse a circulé trois fois dans le code du lot prix ; elle
est fausse.

### Une borne posée au bord de la piste n'est pas un filtre (2026-09-16)

Tranché par Louis, sur la plateforme : le bloc de filtre de prix de WooCommerce retire une borne qui
repose sur l'extrémité mesurée (`price-filter-frontend.js`). Le module fait de même au moment de
valider — poignée, clavier ou saisie : une borne égale au bord n'est ni écrite dans l'URL ni envoyée
au moteur (`R-122`).

Ce que ça achète : « pas de minimum » n'a plus qu'une URL, une piste laissée entière ne pose ni
`noindex` ni entrée de cache pour rien, et le compteur de filtres actifs peut compter une plage sans
compter une plage qui ne filtre rien.

Ce que ça coûte, assumé :

- **le bord bouge avec les autres facettes.** Une poignée poussée au bout sous « Globex » (bord 47 €) ne
  retient rien : retirer la marque rend la piste entière, pas 0–47 €. C'est aussi le comportement de
  WooCommerce ;
- **une borne tenue hors des nouvelles bornes** s'affiche ramenée au bord ; le geste suivant la valide
  donc comme « pas de borne ». Le serveur rend déjà la même valeur ;
- **seules les URL que le module écrit sont canoniques.** Un lien extérieur `?min_price=0` reste servi
  tel quel : le serveur lit l'état avant de connaître les bornes, il ne peut pas savoir que 0 est le
  bord.

### Le contrôle de prix s'habille par ses crochets, sa mise en page par ses classes (2026-09-16)

Tranché par Louis. La règle « le style s'accroche à `data-meili`, jamais aux classes » vaut pour le prix
comme pour la liste de tri : piste, poignées, bulle, lecture, extrémités et champs sont stylés par
leurs crochets, qu'un thème garde en surchargeant la vue. Le remplissage de la piste est dessiné par un
dégradé sur `price-track`, piloté par `--from`/`--to`, ce qui supprime un élément sans crochet.

**Exception écrite** : les rangées qui disposent le contrôle — en-tête, ligne des bornes, rangée des
champs, colonne « libellé + champ », boîte « champ + symbole », tiret — gardent leurs classes, comme
la légende masquée visuellement (`.meilifacetsHidden`) quand le contrôle se nomme lui-même. Ce sont des choix de mise en page,
qu'un thème qui surcharge la vue reprend. Leur donner des crochets aurait ajouté six entrées au contrat
pour de la seule disposition.

Une conséquence voulue : la remise à zéro des champs (ni bordure ni contour de focus) ne s'applique
**qu'à l'intérieur** de la boîte qui dessine le focus. Un thème qui retire cette boîte garde des champs
visibles, avec leur contour natif.

Coût : une vue surchargée garde un curseur qui fonctionne et se voit, mais repart de rangées nues.

### Une borne se valide au relâchement de la touche (2026-09-16)

Tranché par Louis, comme le curseur de prix de WooCommerce, qui ne filtre qu'au `keyup`
(`ProductFilterPriceSlider.php:131,143`). Au clavier, la poignée bouge à chaque `keydown` ; la plage n'est
validée qu'au `keyup`, et seulement pour une touche qui déplace une poignée (`R-129`).

Ce que ça achète : en mode `immediate`, une recherche et une réécriture d'URL par geste, au lieu d'une par
répétition d'une flèche maintenue.

Ce que ça coûte : en mode `immediate`, la grille ne suit une flèche maintenue qu'une fois la touche
relâchée ; en mode `submit`, « Appliquer » pressé avant le relâchement n'écrit rien.

### « Promotions » est une option du tri qui filtre (2026-09-16)

Tranché par Louis. Amende `D-d` (`prix.md`), qui prévoyait une facette « en promotion » en drapeau,
dérivée de `is_on_sale()`.

- **Le sens** : le prix réellement facturé — le drapeau figé de WooCommerce, prix promo renseigné et
  égal au prix courant (`class-wc-product-data-store-cpt.php`), calculé variation par variation pour un
  produit variable. Un produit ne remonte donc que si le panier le facturera en promotion, et le filtre
  dit la même chose que le filtre de prix, qui lit lui aussi le prix courant. `is_on_sale()`, qui lit
  les dates à la volée, suivrait le badge au lieu du panier pendant la fenêtre décrite par `R-112`.
- **La place** : une option **« Promotions »** du menu de tri, pas une case ni une facette.
- **Le comportement** : la choisir n'affiche que les produits en promotion et remplace le tri en cours
  (ordre de pertinence). Exclusive comme toute option de tri : elle ne compte pas parmi les filtres
  actifs, et choisir un autre tri la retire. On ne peut pas trier les promotions par prix.
- **Aucun compte** affiché.
- **Affichée seulement si** le listing déclare un prix, WooCommerce est actif, et au moins un produit
  de la sélection courante est en promotion.
- **Un lot groupé n'est jamais en promotion**, même quand un de ses produits l'est — comme dans les listes
  de WooCommerce ; le produit remisé remonte lui-même. Un produit variable l'est dès qu'une de ses
  variations visibles l'est (20 produits sur le projet de test le 2026-09-16, contre 21 selon `is_on_sale()`).
- **Placée en dernier** dans le menu, après les tris qui ne filtrent pas.
- **Les comptes et les bornes suivent la grille** (tranché par Louis le 2026-09-17) : sous « Promotions »,
  les compteurs des facettes et les bornes du prix ne comptent que les produits en promotion ; une valeur
  sans promotion passe à 0 et se masque. Le filtre entre dans toutes les recherches, principale, comptes à
  part et bornes (`Search\SortQuery`, `sort/sort-query.ts`).
- **Visible tant qu'elle est choisie** (tranché par Louis le même jour), même quand plus aucun produit de
  la sélection n'est en promotion : le menu nomme le tri en cours, la grille dit « Aucun résultat ».
- **Clé d'URL `on_sale`**, comme `price_asc` ou `newest`. Un tri qui filtre restreint le listing : la page
  compte aussi le listing non filtré, pour que revenir à un autre tri ramène toutes les valeurs.

Coûts : une projection à réécrire et une réindexation ; un tri qui porte un filtre, ce que le modèle ne
savait pas faire ; et une option que le visiteur ne peut pas combiner avec un tri par prix.

### Le client est écrit en TypeScript et livré empaqueté (2026-09-16)

Tranché par Louis. Renverse deux décisions : « JavaScript, pas de TypeScript » et le répertoire portant
l'empreinte de `R-70`. Les deux vont ensemble : le navigateur ne lit pas le TypeScript, et un fichier
unique n'a plus d'imports relatifs à versionner.

- **Sources** : `resources/assets/ts/`, tests dans `tests/ts/`. Vérification stricte des types par
  TypeScript 7 dans `composer check`.
- **Syntaxe effaçable seulement** (`erasableSyntaxOnly`) : ni `enum`, ni `namespace`, ni propriété
  déclarée dans le constructeur. Node retire les types sans compiler, donc les tests s'exécutent sur
  les sources, sans étape de construction.
- **Livraison** : esbuild produit `resources/assets/dist/listing.js`, un seul module ES minifié, commité.
  Aucun Node n'est nécessaire pour déployer le module, ni pour un projet qui le réutilise.
  `composer check` reconstruit le paquet à côté et échoue si le fichier commité diffère.
- **Version** : `?ver=` issu de `filemtime()`, comme avant. Le défaut de `R-70` venait des imports
  relatifs, qu'un fichier unique n'a plus. Ni nom haché ni manifeste : rien à lire à chaque requête, et
  une page gardée en cache qui cite l'ancienne URL reçoit le nouveau fichier au lieu d'un 404.

Ce que ça achète : les types font partie du code et sont vérifiés ; un téléchargement au lieu de
vingt et un ; 8,5 Ko compressés au lieu de 25,1 ; `R-70` fermé.

Ce que ça coûte :

- **une étape de construction** : toute modification des sources demande `composer build` avant
  publication. Un oubli fait échouer `composer check`, jamais le site en silence ;
- **un fichier généré dans le dépôt**, dont le diff n'est pas relisible et qui se reconstruit en cas
  de conflit plutôt que de se fusionner ;
- **cinq dépendances de développement** : `esbuild`, `typescript-eslint` (sans lui, ESLint ne lit pas
  le TypeScript), `@types/node` (les tests importent `node:test`), et **deux TypeScript** — la 7 sous
  `@typescript/native`, qui vérifie les types, et la 6 sous `typescript` (paquet officiel
  `@typescript/typescript6`) pour `typescript-eslint`, qui n'accepte pas encore la 7 et lit l'API
  JavaScript que la 7 ne fournit plus. Tranché par Louis le même jour, sur la dernière version stable ;
  noms alignés le 2026-09-16 sur ceux que l'équipe TypeScript publie (`R-133`). La 7 est appelée par
  son chemin : `node_modules/.bin/tsc` pointe vers `@typescript/old`, le vrai compilateur 6 que
  l'enveloppe `@typescript/typescript6` charge et que npm remonte à la racine. `~6.0.2` fixe donc
  l'enveloppe, et seul le lockfile fixe le compilateur. La 6 disparaît
  quand `typescript-eslint` prend la 7 (7.1 attendue en novembre 2026). `esbuild` est épinglé à la
  version exacte, sans quoi une mise à jour changerait le fichier construit ;
- **Node 26 au moins** (`engines`), monté par Louis le 2026-11-05 (le retrait des types est stable
  depuis 24.12) ; 26.13.0 sur la machine et dans ddev. **Dans ddev la version est figée**
  (`nodejs_version: "26.13.0"`) : `"24"`
  restait sur celle de l'image. Chaque correctif de Node demande donc de monter ce numéro à la main,
  sans quoi ddev et la machine divergent de nouveau ;
- **un `node_modules` ne sert qu'un système** : esbuild et TypeScript 7 déposent un binaire par
  système, et npm 11.19 ne garde que celui du système qui installe. **Tranché par Louis le 2026-09-16 :
  pas de second `node_modules`** — l'outillage Node du module s'installe et tourne sur la machine,
  `composer check` compris ; ddev ne sert qu'au PHP (`--testsuite Modules`). `bundle.ts` construit et vérifie le
  paquet avec les mêmes options, sans les répéter dans deux commandes ;
- **les tests Node lisent les sources, pas le fichier livré** : un défaut propre à l'empaquetage ne se
  voit qu'en navigateur, ce que la définition de « fini » exige déjà ;
- `module:publish` copie tout `resources/assets`, sources TypeScript comprises : elles sont servies
  dans `public/` sans être chargées.
- **un lint qui lit les types** (`recommendedTypeChecked`, `projectService`), tranché par Louis le
  2026-09-16 avec `exactOptionalPropertyTypes` et `noImplicitOverride` dans `tsconfig.json` (`R-133`). Il
  a trouvé un défaut de `CardPainter` (renommée `CardView` le même jour) et trois lectures JSON non typées ; en échange, ESLint construit le
  programme TypeScript à chaque passage, et les appels de `node:test` y sont déclarés sûrs
  (`allowForKnownSafeCalls`) plutôt que signalés 236 fois.

### Le client se charge en priorité basse, surchargeable par filtre (2026-09-16)

Tranché par Louis : « la meilleure configuration possible, avec la possibilité de la surcharger par un
filtre ». Le script est inscrit en `fetchpriority="low"`, comme WordPress inscrit ses propres modules
depuis 6.9 : le listing est rendu par le serveur, le script ne fait que l'enrichir. Le filtre
`meilifacets/script_fetchpriority` (`ClientScript::PRIORITY_FILTER`, d'abord `ListingScript`) rend la main au projet ; la valeur
n'est pas validée par le module, WordPress le fait et retombe sur `auto`.

Ce que ça achète : 232 ms de LCP en « 4G lente » sur `/boutique` (`R-134`). Ce que ça coûte : le listing
se lie 75 ms plus tard sur le même réseau, rien en local. Premier filtre que le module déclare : les autres
points d'extension sont des contrats du conteneur.

### Le client échappe au Delay JS de WP Rocket (2026-09-16)

Tranché par Louis (`R-134`). Activé, le Delay JS de WP Rocket réécrit un `type="module"` en
`text/rocketlazyloadscript` et ne l'exécute qu'au premier geste du visiteur (`DelayJS/HTML.php:219-263`) :
le listing resterait inerte jusque-là. `ClientScript::excludeFromDelayedScripts()` (d'abord `ListingScript`) ajoute le chemin de chaque
paquet publié à `rocket_delay_js_exclusions`, brut : WP Rocket y échappe lui-même `+`, `?ver` et `#`, et un chemin
passé par `preg_quote` casserait sa regex.

Ce que ça coûte : le paquet s'exécute au chargement, y compris pour un visiteur qui ne touche à rien — la
priorité basse ci-dessus limite ce qu'il prend au rendu. Le module connaît le nom d'un filtre de WP Rocket,
sans effet quand l'extension est absente.

### Le client se range par fonctionnalité, sous des règles de taille (2026-09-16)

Demandé par Louis (chantier « qualité du JavaScript », `R-136`), valeurs validées par lui dans la
proposition du chantier. Les sources du client sont rangées par fonctionnalité — `shared`, `listing`,
`facets`, `price`, `sort`, `results`, `pagination` — et ESLint y impose 200 lignes par fichier, 20 par
fonction, une complexité de 8, trois paramètres et aucun ternaire imbriqué, lignes vides et commentaires
non comptés. Chaque filtre apporte sa part de la requête sous le même nom des deux côtés (`FilterQuery`,
`FacetQuery`, `PriceQuery`) ; `FacetCounter` reste le point d'extension du comptage.

Ce que ça achète : une fonctionnalité nouvelle ajoute ses fichiers et sa `FilterQuery` au lieu de modifier
les mêmes fichiers centraux, et aucun fichier du client ne grossit au-delà des règles sans que
`composer check` échoue.

Ce que ça coûte :

- **20 lignes par fonction, quand `CLAUDE.md` en demande « ~15 »** : la passe de lisibilité continue de
  relever l'écart ;
- **une API retirée** : `QueryPlan::counting()`, `priceBounds()`, `isCountedApart()` et
  `measuresPriceApart()` n'existent plus. Un projet qui remplace `FacetCounter` écrit
  `QueryPlan::apart($listing, $state, new FacetQuery($facet))`.

### Le client part de l'état que le serveur a lu (2026-09-17)

Tranché par Louis : « je te fais confiance pour retirer url texte comme tu l'as proposé ». Le client
ne tire plus aucun état d'une URL :

- au chargement, il part de l'état que `StateReader` a lu, publié dans la description (`state`) ;
- chaque entrée d'historique qu'un listing écrit porte son état, et l'entrée servie reçoit le sien au
  démarrage. Retour et Suivant le restaurent sans réécrire l'entrée ;
- une entrée qu'aucun listing n'a écrite reçoit l'état affiché si l'adresse est la même, et recharge
  la page sinon ;
- les valeurs sont triées par octet côté serveur (`sort($values, SORT_STRING)`) et par unité UTF-16
  côté client (`sort()`). Même ordre pour tout slug WordPress, que `sanitize_title_with_dashes` réduit à
  `[%a-z0-9_-]` ; les deux ne divergent que sur une valeur tapée à la main mêlant un caractère au-delà de
  U+FFFF et un caractère entre U+E000 et U+FFFF, qui ne désigne aucun terme.

Ce que ça supprime : `url-text.ts`, copie en TypeScript de `trim()`, `is_numeric()`, `(int)` et
`sort()` de PHP, qui aurait divergé en silence au premier changement de ces règles, et toute la lecture
d'URL du client. Les cas partagés portent désormais sur ce que le client écrit et que le serveur relit.

Ce que ça coûte :

- deux valeurs purement numériques changent d'ordre dans l'URL (`10,9` au lieu de `9,10`), et une facette
  à valeur unique forgée avec deux valeurs garde l'autre. Aucun slug numérique sur le projet de test (mesuré) ;
- un Retour vers une entrée écrite par un autre script, à une autre adresse, recharge la page ;

La sécurité ne change pas : la lecture d'URL du client ne protégeait rien, le verrou reste côté moteur
(`R-28`, `Q-03`).

### Le client réécrit l'adresse que WordPress a lue, jamais la sienne (2026-09-17)

Tranché par Louis : ne garder que les paramètres que WordPress lit lui-même pour construire la page.
Le serveur publie, octet pour octet, les paires de la query string brute dont le nom figure dans
`$wp->public_query_vars` — la liste de la plateforme, filtre `query_vars` compris —, hors les noms du
listing et hors `paged`, que le listing lit quand son propre paramètre de page manque. Le client les
réécrit après les siens, dans l'ordre de la requête.

Le chemin suit la même règle : le serveur publie celui de la première page, `get_pagenum_link(1)` — la
fonction de la pagination de WordPress et de WooCommerce —, qui retire le segment de pagination sous son
vrai nom et les barres de tête. Le client n'interprète plus aucun chemin : le numéro de page passe du
chemin à `pg`, `//boutique` devient `/boutique`.

Ce que ça corrige : `add-to-cart` ne survit plus à un geste — chaque rechargement remettait le produit
au panier —, ni `utm_*`, que Varnish n'efface qu'en tête d'URL. Une recherche produit garde `s` et
`post_type`.

Ce que ça coûte :

- lecture littérale : `orderby`, `order`, `filter_*` ou `query_type_*` restent quand la requête les
  porte, puisque WordPress ou WooCommerce les lisent. Aucun n'agit sur la grille, servie par le moteur ;
- deux listings d'une même page : l'un efface de l'URL les facettes de l'autre, comme avant `R-137` #6.
  Les noms réservés (`pg`, `sort`…) étant communs, une URL partagée ne portait déjà qu'un état.
- le chemin dépend de ce que les filtres `get_pagenum_link` et `user_trailingslashit` en font, et hérite
  d'un défaut du cœur : le segment n'est pas ancré, une page `/shop-page` découpée par `<!--nextpage-->`
  deviendrait `/shop-`. Aucun cas sur le projet de test.

### Le filtrage natif reste désarmé sur toutes les archives produit (2026-09-22)

Tranché par Louis (`R-147`). *Renverse la décision du 2026-09-17 — « chaque listing déclare les pages
WordPress qu'il sert » —, jamais codée.* WooCommerce ne filtre que la requête principale des archives produit
(boutique, recherche produit, taxonomies produit) ; un listing posé sur une autre page n'a rien à désarmer. Et
sur les archives produit, `ProductListing` aurait dû toutes les déclarer, puisque le projet de test y rend le listing
partout : une méthode de plus dans le contrat `Listing`, pour une portée identique. `NativeFiltering` est donc
inchangé ; sa documentation dit sa vraie portée, et le retour arrière documenté ne vise qu'une archive.

Ce que ça coûte : une archive produit qui garde la boucle native de WooCommerce reste désarmée tant que le
projet ne la réarme pas lui-même, par le filtre documenté dans `configuration.md` — le module ne peut pas
savoir ce que la vue rendra, Pollora lançant la requête principale (`wp()`) avant de choisir la route.

### La feuille du module ne se charge que sous un listing (2026-09-25)

Validé par Louis (`R-178`, lot D). *Amende « Le module livre ses assets, il ne les injecte pas » :
la feuille reste une feuille inscrite, désinscriptible, mais n'est plus mise en file partout.* Le
composant `<x-meilifacets::listing>` la demande en même temps que son script ; `Stylesheet` (aujourd'hui `ClientStylesheet`, `R-189`) n'inscrit
plus que la poignée à `wp_enqueue_scripts`.

Pourquoi au rendu du listing et pas avant `wp_head` : Pollora lance la requête principale avant de choisir
la route, et seule la vue sait si elle rend un listing — `ListingPage` (`is_archive() || is_search()`) prend
aussi les archives du blog et rate un listing posé sur une page. Mesuré sur `/boutique` et
`/categorie-produit/visage` : le composant est construit avec `did_action('wp_head') = 0` et
`did_action('wp_enqueue_scripts') = 0`, sous 5 à 6 tampons de sortie — une vue `@extends` rend ses sections
avant son gabarit, donc avant le `<head>`. Un listing rendu après `wp_head` reçoit la feuille par
`wp_print_styles()` juste avant lui (rendu bloquant, sans flash), jamais en pied de page.

Ce que ça coûte : `wp_dequeue_style('meilifacets')` ne couvre plus que le cas `<head>` ; un thème qui rend un
listing après `wp_head` et veut s'en passer désinscrit la poignée (`wp_deregister_style`), qui couvre les
deux cas.

### La carte ne se remplit que par liaison (2026-09-30)

Demandé par Louis (`R-203`) : la carte la plus simple et la plus rapide possible. *Amende « Carte produit » : la vue
n'imprime plus chaque champ par un composant.*

- **Remplissage.** Une carte se remplit par ses cinq attributs de liaison (`data-meili-class-list` depuis `R-206`), et
  par rien d'autre ; le prix seul passe par son crochet, parce qu'il est en HTML. Les crochets que `CardHooks` pose
  encore servent d'ancres (contrat, surlignage, tabulation), jamais de source. *Précisé le 2026-10-16 (`R-227`,
  Louis)* : une carte rendue hors listing prend `CardBinding::standalone()` et n'en porte aucun ; `of()` (listing) et
  `template()` les gardent (enum `BindingKind`).
- **Rendu.** La vue écrit la balise et un `@if ($element->isPresent())` ; l'élément préparé (`CardFieldElement`)
  apporte ses attributs (`->attributes`, un `ComponentAttributeBag`) et son contenu. `<x-meilifacets::bound>`
  rendait une vue par champ, soit une dizaine par carte. Mesuré sur une page de cartes du projet de test (`hrtime`,
  meilleur de 30) : le rendu par carte a été divisé par plus de deux, le nombre de vues rendues par plus de trois.
- **Noms.** Un seul nom par concept : `CardField` reste le nom d'un champ de la carte indexée (l'énumération le
  portait déjà, et l'indexation l'emploie partout) ; `CardFieldElement` l'élément qui montre un champ (pas
  `CardFieldView` : une *view* est un fichier Blade chez Laravel), `CardFieldValue` sa valeur lue,
  `CardFieldAttribute` un attribut écrit depuis un champ. La *liaison* reste le mécanisme (`CardBinding`,
  `BindingAttribute`, `BindingRefused`). Le composant de carte du thème de test est renommé en conséquence.
- **Identifiant.** `id` n'est plus projeté : la carte liée reçoit la clé primaire `ID` que MeiliScout indexe déjà
  (`ListingResults::cards()`, `CardView.fieldsOf()`), qui écrase un `id` de la carte. Coût : `ID` s'ajoute aux
  attributs demandés au moteur par le listing.
- **Champs du projet de test**, vocabulaire de WooCommerce : `ajax_add_to_cart` (la fonctionnalité produit
  `supports('ajax_add_to_cart')` et la classe de boucle, `wc-template-functions.php:1470`) remplace
  `adds_to_cart` ; `purchasable` disparaît — `cart_url` n'est stocké que pour un produit achetable et en stock, son
  absence dit « pas achetable ». Un champ faux ou vide n'est pas stocké. Carte moyenne : 898 → 873 octets.
- **Gardé** : `image_sizes`. Il varie d'une image à l'autre (WordPress le dérive de la largeur de chaque
  recadrage, `wp_calculate_image_sizes()`) : 4 valeurs sur les 6 cartes qui le portent. Le poser dans la vue
  obligerait à refaire ce calcul des deux côtés.
- `Contract::VERSION` inchangé : le module n'est pas publié.

### La pagination est faite de liens (2026-11-06)

*Louis, `R-245`, exigence SEO d'un projet consommateur.* Chaque page de résultats est une page
dédiée : la pagination rend des `<a href>` vers `/page/N/`, que le serveur rend entière et que
les robots suivent. Un clic simple est intercepté : le client cherche, montre la page et ajoute une
entrée d'historique à son adresse (Louis, même jour : le chargement complet, livré d'abord, était
trop lent). Google suit le `href` sans cliquer et recommande ce montage avec l'History API
(documentation « Pagination » et « JavaScript SEO basics », relue le 2026-11-06).

- **Forme `/page/N/`.** C'est celle que WordPress construit (`get_pagenum_link()`), que sa
  redirection canonique traite et que Yoast connaît. `?page=N` est écarté : `page` est une query
  var publique de WordPress. `?pg=N` n'est plus lu : il n'y a pas de production, donc aucun lien
  `?pg=` à rattraper (Louis, même jour, après avoir écarté une redirection 301 qui touchait aussi
  les articles). Les permaliens sont exigés, contrôlés par `meilifacets:check-parameters`.
- **Adresse construite par WordPress, total donné par Meilisearch.** Le gabarit de WooCommerce
  n'est pas repris : il compte les pages sur `WP_Query`, faux sous un filtre.
- **Le client réécrit les `href`** après chaque recherche faite dans le navigateur (facette, tri),
  sur la base de pagination transmise par le serveur — la réécriture que « Les commandes sont des
  boutons » avait supprimée.
- **SEO inchangé.** `noindex, follow` au-delà de la première page, canonique auto-référente,
  sans `rel="next"`/`"prev"`.

*Coût* :
- un thème qui a copié `listing/pagination.blade.php` garde ses boutons, inertes. Les crochets
  `data-meili` restent les mêmes ; `Contract::VERSION` **n'est pas incrémenté**, décision de Louis
  du même jour : un client récent ne signale donc pas une copie restée en boutons ;
- en mode `submit`, un clic sur une page abandonne les cases cochées et non appliquées (le bouton
  les appliquait, `D-10`) : la page tournée est celle de l'état appliqué, que le lien porte. Exception
  à « Deux familles de gestes » pour la pagination ;
- un clic avec Ctrl, Cmd, Maj, Alt ou le bouton du milieu est laissé au navigateur ;
- une URL `?pg=N` montre la première page ; une fois les liens explorés, revenir aux boutons
  couperait des chemins connus des moteurs ;
- un site en permaliens « simples » n'a plus de pagination utilisable.

### Le titre et la canonique suivent la page, par l'extension qui les écrit (2026-11-06)

*Louis, `R-249`, `R-250`.* Le client écrit le titre de l'onglet et la canonique à chaque page tournée, tels que le
serveur les imprime.

- **Le titre vient de `wp_get_document_title()`.** C'est la fonction que WordPress imprime dans la tête, et celle sur
  laquelle se branchent les extensions SEO (Yoast par `pre_get_document_title`, `front-end-integration.php:259`). Le
  module ne compose aucun titre : il le fait rendre deux fois, la page remplacée par `:page` et `:pages`, puis en
  décode les entités, puisque WordPress et Yoast l'échappent pour la tête.
- **Un contrat, `PageMetadata` (`titles()`, `canonicals()`), deux implémentations dans le module.** WordPress seul : la partie `page` de
  `document_title_parts`. Yoast SEO : ses variables, par `wpseo_replacements`, le filtre qu'il documente pour cela
  (`class-wpseo-replace-vars.php:124`). Une autre extension qui court-circuite le titre : `null`, l'onglet garde
  le titre du serveur ; le projet lie son adaptateur. Le choix se fait à la résolution, après le chargement des
  extensions, comme `CardProjector`.
- **Avec Yoast, le serveur compte les pages du moteur.** `YoastPageCount` donne à `%%page%%` et `%%pagetotal%%` le
  total de Meilisearch : Yoast lit `$wp_query->max_num_pages`, qui ignore les filtres. Modifier ce global a été
  écarté par Louis.
- **Les mots de Yoast sont repris tels quels** : sa chaîne `Page %1$d of %2$d`, dans **son domaine de texte**
  (`wordpress-seo`), et son séparateur. Exception assumée à la règle « `__()` sans domaine » : c'est la traduction de
  Yoast qu'il faut reproduire, pas une chaîne du module.
- **La canonique de Yoast est reproduite puis vérifiée** (`R-250`). Yoast ne donne la canonique que de la page de la
  requête principale (`get_current_archive_page_number()`), et modifier `paged` pour lui en demander une autre serait
  revenir au global écarté. Le module applique son modèle : `get_paginated_url()` sur le permalien d'une archive, la
  même canonique partout pour une canonique personnalisée ou une page singulière (`is_singular()`, la notion de
  WordPress, et non le type de l'indexable : la boutique est une page pour Yoast et pagine pourtant sa canonique). Il
  ne publie le modèle que s'il redonne la canonique imprimée sur la page servie ; sinon, un filtre `wpseo_canonical`
  l'a changée, et rien n'est publié.
- **Les directives `robots` passent par `wp_robots()`, sans contrat** (`R-251`) : toutes les extensions les écrivent
  sur ce filtre (Yoast à `PHP_INT_MAX - 10`, `wp-robots-integration.php:46`). Le serveur imprime les deux vues par la
  fonction elle-même : la vue nue en répondant `false` au filtre public `meilifacets/is_listing_page`, la vue
  secondaire en appliquant `IndexingPolicy::asSecondaryView()` à sa priorité. Le client choisit avec la même règle
  (`ListingState.isPristine()`).
- **Le premier listing rendu pagine la page** : lui seul compte les pages pour Yoast et publie titres, canoniques et
  directives.

*Coût* :
- le titre est rendu deux fois de plus par page de listing, avec les filtres des extensions ;
- WordPress seul nomme une page au-delà de la dernière (« Page 5 ») ; le client suit la règle de Yoast et ne la
  nomme pas : l'écart ne touche qu'une page vide ;
- sous Rank Math ou SEOPress, l'onglet ne suit pas tant que le projet n'a pas lié son adaptateur ;
- `ListingPage::markAsCurrent()` prend désormais le listing ;
- la canonique Yoast d'une page tournée suppose que le modèle de la page servie vaut pour les autres : un filtre qui
  ne changerait que certaines pages ne serait pas suivi.

### La rangée se décide sur le catalogue entier (2026-11-06)

*Louis, `R-246`.* Le nombre de filtres de la rangée — et donc `data-overflow`, `data-beyond-row` et « Voir plus » —
compte les filtres que le catalogue propose avant tout filtre du visiteur, pas ceux que l'état filtré laisse. Une
rangée décidée sur l'état filtré restait telle quelle quand le navigateur retirait les filtres : rien côté client ne
la recalcule, et la règle n'y est volontairement pas réécrite. Même principe que le repli des valeurs sur l'ordre
déclaré (`R-85`).

*Coût* : sous un filtre qui vide une facette de la rangée, la rangée montre un filtre de moins ; le prix compte
toujours sous un filtre, la requête non filtrée n'en portant pas les bornes.

### Contre-exemple

`AmphiBee/MeiliSearchFacets` sert uniquement à cartographier le périmètre fonctionnel attendu.
Ce n'est pas un modèle de code, de découpage ni de conventions.

## En attente de validation

Rien de ce qui suit n'est acquis.

- **Une liste `role="listbox"` par section de recherche** (`R-191`, 2026-09-28, **question pour Louis**). Le plan
  (§ 2) voulait une listbox unique à groupes nommés ; aucune brique ne peut la rendre : le champ et les sections sont
  posés côte à côte dans le slot du panneau, et un conteneur autour des seules sections serait une brique de plus.
  Livré : chaque section rend sa liste `role="listbox"` nommée par son titre (`aria-labelledby`), options
  `<li role="option">` ; le champ nomme ces listes en `aria-controls`, écrit par le client (il ne les connaît qu'une
  fois les sections posées). C'est la forme d'Algolia Autocomplete (une listbox par source). Alternative : une brique
  `<x-meilifacets::search-sections>` (crochet `search-sections`, composant et vue en plus, hors § 8) qui rend la
  listbox unique, `role="group"` par section et `aria-controls` rendu par le serveur ; coût : une brique de plus à
  poser dans toute composition manuelle. À trancher avant l'audit de l'étape 6.
  **Audit de l'étape 6 (2026-09-29, `R-196`) : Louis retient la listbox unique à groupes, mais la structure demandée
  est bloquée.** Une listbox APG n'admet que des `option` et des `group` : le titre de section et le lien « voir tous »
  ne peuvent pas y être. Or une listbox unique autour des sections les y met forcément, sauf pour la première. Pistes,
  **à trancher par Louis** :
  1. *`aria-owns`* — `search-sections` rend une listbox vide qui « possède » les `ul role="group"` des sections (DOM et
     mise en page inchangés). Essayé en direct dans Chrome : arbre conforme (listbox → groupes nommés → options), mais
     les titres et les liens sont lus **après** tous les résultats, et la prise en charge d'`aria-owns` avec
     `aria-activedescendant` par VoiceOver (macOS et iOS) est à vérifier avant tout code ;
  2. *liens « voir tous » sortis de la listbox* — titre gardé dans le groupe en `role="presentation"` (motif APG
     « listbox grouped »), liens regroupés sous la listbox : **change la mise en page** ;
  3. *titres et groupes séparés par `subgrid`* — l'en-tête sort de `search-section` : crochets à redéfinir,
     `ResultsMotion` à reprendre, ordre de lecture différent de l'ordre visuel ;
  4. *garder une listbox par section* (état actuel) — « 1 sur 1 » par section, `aria-activedescendant` hors de la
     liste contrôlée d'origine ; `aria-controls` nomme toutes les listes.
  Écartés : un lien dans la listbox (interdit), `display: contents` (règle du module).
- **Étape 5 : choix arrêtés** (`R-191`, 2026-09-28 ; une seule réponse sensée, écrits pour mémoire) :
  - *composition par défaut* : une racine au slot vide rend toutes les briques, une section par type accepté ; son
    slot `icon` est passé à la loupe. Avec contenu, rien n'est ajouté ;
  - *validation d'une section* contre **les types de sa racine** (`SearchRoot::type()`), ceux que la description
    publie et où le client cherche la section ; `AcceptedSearchTypes::get()`, qui recalculait la même liste, est
    retiré. Une section par type et par racine (`SearchRegistry::placeSection()`) ; `limit` < 1 lève ;
  - *messages vide et de panne* sans slot : leur libellé passe par le catalogue du thème ou une vue surchargée (le
    plan § 2 prévoyait un slot : une seconde voie pour la même chose) ;
  - *Échap consommé* par `LightDismiss` (`preventDefault`), pour la recherche **et** les panneaux flottants des filtres,
    comme le tiroir le fait déjà : un `<input type="search">` se vide sur une Échap non consommée (Chrome, Safari), le
    terme survit donc à la fermeture. Seul effet côté filtres : un écouteur posé **au-dessus** du listing voit
    `defaultPrevented` ; le tiroir écoute en dessous, inchangé (tests des filtres verts sans retouche) ;
  - *place sous l'en-tête* : `window.innerHeight` − haut du panneau, écrite en `--meili-search-room` à l'ouverture
    et au redimensionnement, retirée à la fermeture ; plein écran restant sous `48em`, plafond au-delà ;
  - *verrou de la page* sous `(scripting: enabled) and (width < 48em)` : amélioration mobile qui n'existe qu'avec
    JavaScript, comme le tiroir ;
  - *champ* à `font-size: max(1rem, var(--meili-ui))` : iOS agrandit la page au focus d'un champ sous 16 px ;
    **révisé le 2026-09-29** (Louis : « trop gros nativement », `R-195`) : plancher de 16 px sous `(pointer: coarse)` seulement,
    `var(--meili-ui)` (14 px) au pointeur fin. Coût : un iPad avec clavier et trackpad déclaré `fine` zoomerait au focus ;
  - *loupe* : cible tactile `--meili-control-min` (44 px au pointeur grossier), icône à `1.25em` ;
  - *panneau* : `Canvas`/`CanvasText`, sections côte à côte à partir de `48em` (flex, base `--meili-search-column`),
    carte en rangée vignette + texte ; aucune transition (étape 7).
  Coût : le paquet du chargeur passe de 5 299 à 7 154 o (2 172 → 2 717 o gzip) — `LightDismiss`, `InputSource`,
  `PanelRoom` ; celui du listing +321 o (+82 o gzip).
- **Étape 7 : mouvement de la recherche** (`R-192`, 2026-09-28, valeurs demandées par Louis) :
  - *panneau* : entrée depuis `@starting-style` (`opacity: 0`, `translateY(-8px)`, origine en haut) en **200 ms**
    `--meili-ease` (`cubic-bezier(0.23, 1, 0.32, 1)`), sortie par `[hidden]` + `display … allow-discrete` en **150 ms**
    vers `translateY(-4px)`, `pointer-events: none` pendant la sortie ; transitions, pas de keyframes (interruptible) ;
  - *voile* : fondu seul, 200 ms en entrée et 150 ms en sortie, sur `--meili-ease` comme le panneau (*amendé le 2026-09-29,
    `R-193`* : sur `ease`, il démarrait visiblement après le panneau) ; toujours présent comme `::after` à partir de
    `48em` mais `display: none` fermé, pour ne pas créer de débordement permanent ; **noir à 20 %** quel que soit
    `color-scheme` (il éclaircissait la page en sombre) ; *révisé le 2026-09-29 (`R-197`)* : montré par `data-open`, que
    `SearchPanel` pose sur la racine avec `aria-expanded`, et non plus par `:has([data-meili="search-toggle"]
    [aria-expanded="true"])` — ce `:has()` coûtait 9,3 ms de sélecteurs sur 11,6 dans le recalcul forcé de l'ouverture.
    Coût : un attribut de plus écrit à chaque ouverture et fermeture ;
  - *clavier* : ouverture ou fermeture levée par le clavier (`InputSource.isKeyboard`, clic `detail === 0`), Échap et Tab
    qui sort : `SearchPanel` pose `data-instant` **sur la racine** (le voile est son pseudo-élément), change l'état, vide
    le style (`getAnimations()`), retire l'attribut — même mécanisme que `DisclosureGroup` ; le clic sur le voile ou
    hors du panneau garde la sortie animée ;
  - *une seule entrée par conteneur* : les sections montrées **avec** le panneau n'ont pas leur propre fondu ; *remplacé
    le 2026-09-29 (`R-193`)* : l'entrée des sections n'est plus un `@starting-style` mais un WAAPI de `ResultsMotion`,
    joué seulement quand une réponse les montre et jamais tant que le panneau a une animation en cours ;
    `SearchPanel::#showWithItsContent()` et la coupure `data-instant` des sections sont retirés ;
  - *premières sections* : fondu 120 ms, sans décalage ni cascade ; *le reste (« rien au remplacement des résultats ni
    quand une section disparaît ») est remplacé par « Étape 7 : résultats pendant la frappe » ci-dessous* ;
  - *recherche en vol* : liste à `--meili-busy-opacity` (0.55) après `--meili-duration-busy-delay` (150 ms), fondu
    150 ms, retour 120 ms — la grammaire d'ANIM-10, sans code de plus (`aria-busy` du panneau existait) ;
  - *ligne* : désignée au clavier sans transition, **par la teinte seule** (*2026-09-29, `R-193`* : la barre
    `inset 2px` dessinait une arête sur le coin arrondi) ; survol : couleur seule, 150 ms `ease`, sous `(hover: hover) and
    (pointer: fine)` et `no-preference` ; loupe `scale(0.97)` à l'appui, 150 ms ; flèche de « voir tous » +2 px au
    survol (`inline-block`) ; *tranché le 2026-09-29* : le soulignement couvre **le texte seul**, partout — un
    soulignement sous une flèche qui avance de 2 px se décalerait de celui du texte ;
  - *mouvement réduit* : aucune translation ni échelle, fondus gardés (panneau, voile, sections, atténuation) ;
  - *mesure de la place* (`PanelRoom`) : depuis l'ancre (`offsetParent` + `offsetTop`), plus depuis la boîte du
    panneau, que la translation d'entrée décalait de 8 px (place mesurée 734 au lieu de 726 à 1440 × 806) ;
  - *loupe* : `display: flex` + `inline-size: fit-content` au lieu d'`inline-flex` : posée sur la ligne de base d'une
    racine `block`, elle laissait sous elle la place des jambages (racine 26,5 px, bouton 20, centre 3,2 px trop haut).
  Coût : chargeur 7 154 → 7 526 o (2 717 → 2 833 o gzip) ; `site-search.css` 10 046 → 13 099 o (2 352 → 2 864 o
  gzip) ; un attribut posé deux fois par ouverture (panneau, et racine au clavier).

- **Étape 7 : résultats pendant la frappe** (`R-193`, 2026-09-29, valeurs demandées par Louis, à valider) :
  - *réconciliation par `ID`* : un résultat retrouvé garde son nœud ; titre et résumé réécrits seulement s'ils changent,
    comme le compte ; ordre remis en ne déplaçant que les nœuds hors place ; une section masquée garde ses cartes ; un
    résultat sans `ID` est toujours neuf ;
  - *option atteinte* gardée tant qu'elle est proposée, au nouveau rang ; sinon lâchée (`aria-activedescendant` et
    `data-active` retirés) ; identifiant d'option émis une fois par nœud ;
  - *entrée d'un résultat* : `opacity` 0 → 1 et `translateY(4px)` → 0, **120 ms** (`--meili-duration-settle`),
    `--meili-ease`, sans décalage entre lignes ; aucune dans une section qui entre elle-même ;
  - *sortie* : fondu **80 ms** (`--meili-duration-leave`, nouveau) — *révisé le 2026-09-29 (`R-198`)* : **120 ms** avec
    un recul `translateY(-4px)` (opacité et `transform`), identique en mobile et en desktop, fondu seul en mouvement
    réduit ; à 80 ms la sortie ne se voyait pas en desktop, où rien d'autre ne bouge —, hors flux immédiatement (`data-leaving` :
    `position: absolute` à la place mesurée, `overflow: hidden`, `inert`, `aria-hidden`), borné au bas visible du
    panneau et abandonné au-delà ; une section ou un message part en **copie** sans `id`, la carte part elle-même ;
  - *changement de rang* : FLIP **150 ms** (`--meili-duration-move`, nouveau), `--meili-ease`, `composite: 'add'`,
    décalage d'une carte net de celui de sa section ; une lecture groupée avant l'écriture, une après, aucune entre deux
    écritures ; en dessous d'un demi-pixel, rien ;
  - *interruption* : additive — rien n'est annulé, la nouvelle glissade part de la position vue (écart de mise en page,
    le reste étant porté par les animations en cours) ; un fantôme part de l'opacité courante ;
  - *compte* : fondu + `translateY(2px)`, 120 ms, `--meili-ease` (le compte devient `inline-block`, chiffres tabulaires
    déjà en place) ;
  - *section qui apparaît ou disparaît* : fondu 120 ms / 120 ms sur `--meili-ease-fade` (**`ease`**, nouveau jeton : un
    fondu de 80 ms sur la courbe forte était à 3 % dès 40 ms, un saut) ; hauteur sans animation ;
  - *hauteur du panneau* (*2026-09-29, `R-198`*) : quand elle change d'une réponse à l'autre, WAAPI `height` de la
    hauteur vue à la hauteur naturelle, **200 ms** `--meili-ease` (`--meili-duration-resize` et `--meili-ease-resize`, qui vaut `--meili-ease` par défaut,
    déclarés sur la racine de recherche), `overflow-y: hidden` le temps du mouvement. Seul un panneau qui suit son contenu change de hauteur : en
    desktop (`height: auto`), jamais en mobile (hauteur de la place), sans largeur codée en dur. **Exception assumée à
    « `transform` et `opacity` seulement »** : le panneau est en `position: absolute` avec `contain: layout paint`,
    animer sa hauteur ne remet en page que lui (mesuré : aucun coût sur l'image de la réponse à ×4, aucune image perdue
    pendant l'animation) ; une échelle (`scaleY`) déformerait le texte et une découpe (`clip-path`) laisserait la bordure
    et le fond à l'ancienne hauteur. Interruption : repart de la hauteur vue. Rien pendant l'entrée ou la sortie du panneau (ses seules transitions d'`opacity` et de `transform`
    comptent : une transition de thème n'arrête rien), panneau fermé, ni en mouvement réduit (hauteur immédiate) ; au clavier, ce qui joue encore sur le panneau est terminé. Les
    fantômes restent visibles dans ce que le panneau montre encore sous son nouveau bord. `align-content: flex-start` à
    partir de `48em` : sinon les lignes flex s'étirent dans la hauteur en trop et les sections descendent. Coût : une
    lecture de boîte de plus avant et après chaque réponse, une mise en page du panneau par image pendant 200 ms ;
  - *vide ↔ résultats* : fondu enchaîné **150 ms** (`--meili-duration-fade`), **sans flou** : message centré et cartes
    alignées à gauche ne partagent aucun pixel, les deux états ne se superposent pas ;
  - *recherche lente* : `::after` du champ sous `aria-busy`, 2 px (`--meili-search-bar`), balayage linéaire `translateX` +
    `scaleX` dans la largeur du champ (jamais au-delà, le panneau défile en `auto`), cycle **1,2 s**
    (`--meili-duration-bar`), après `--meili-duration-busy-delay` (150 ms) ; retiré à la réponse ; mouvement réduit :
    barre fixe à 40 % en fondu. Aucun crochet ajouté ;
  - *sans animation* : touche, surlignage, texte du champ, et tout le rendu tant que le panneau entre ;
  - *mouvement réduit* : fondus seuls — ni glissade, ni translation d'entrée, ni flou ;
  - *vignette* à taille fixe (`--meili-search-thumb` en largeur et hauteur, texte alternatif masqué) : une image lente
    ou absente agrandissait la rangée après la mesure.
  Coût : client 9 333 → 15 775 o (3 765 → 5 979 gzip) ; feuille 13 099 → 14 368 o (2 864 → 3 078 gzip) ; deux lectures
  de mise en page par réponse ; `Entrance::play()` prend une durée **et** une courbe partielles (`{ duration }` pour les
  sections du tiroir) et `timingOf()` lit d'avance ; un attribut d'état de plus (`data-leaving`).

- **Publication d'un paquet du client, partagée par le listing et la recherche** (`R-188`, 2026-09-28,
  **validé par Louis**). `ListingScript` devient `ClientScript`, paramétré par le paquet (`ScriptModule`, ensemble fermé :
  `Listing`, `SiteSearch`) et par une **source de description paresseuse** (`Closure`), lue seulement quand
  le paquet est effectivement inscrit — l'ancienne classe ne calculait pas non plus la description sans
  connexion ni paquet. Le filtre `script_module_data_<paquet>` est posé à la première inscription (WordPress
  le nomme d'après le paquet, aucun attribut ne peut le déclarer pour chacun) ; l'exclusion du Delay JS ne
  nomme que les paquets **publiés** ; `meilifacets/script_fetchpriority` reçoit l'identifiant du paquet en
  second argument. Coût : un filtre de plus posé à l'exécution plutôt que découvert, et `ScriptModule::SiteSearch`
  nomme dès maintenant un paquet que l'étape 4 construira.
- **Deux racines de recherche du même nom lèvent** (`R-188`, **validé par Louis le 2026-09-28**). Le listing refuse l'ambiguïté
  (`onlyOne()`, ex-`sole()`, renommé le 2026-10-08), jamais un doublon — ses déclarations sont construites au premier usage, une fois (`R-222`), son `add()` reste
  idempotent. Une racine de recherche, elle, est rendue : deux du même nom publieraient une seule
  description et rendraient les mêmes identifiants. Coût : un en-tête rendu deux fois dans une même requête
  (gabarit inclus deux fois) casse au lieu de dupliquer en silence.
- **L'origine à préchauffer voyage dans la description de la racine** (`preconnect`, `R-188`, **validé par Louis le 2026-09-28**).
  S-4 veut la préconnexion à la première intention, par le chargeur ; `Preconnect::origin()` la fournit, sans
  copie JavaScript de `BrowserConnection::origin()`. La balise `<link rel="preconnect">` du `<head>` reste
  réservée aux pages de listing. Coût : une clé de plus dans la description, redondante avec `connection.url`.

- **Feuilles du module nommées par un enum** (`R-189`, proposé le 2026-09-28). `Enums\Stylesheet` (valeur =
  poignée WordPress, `source()` = chemin publié), sur le modèle de `ScriptModule` ; le service devient
  `View\ClientStylesheet` (`register()` inscrit chaque feuille publiée, `require(Stylesheet)`), comme
  `ClientScript`. Un seul cas, `Listing` = `meilifacets`, inchangé ; la poignée de la recherche est validée
  (voir « Validées »). Coût : un renommage de classe, sans alias ; aucune référence dans le thème ni dans
  les plugins du projet (`grep`).

- **Alléger la requête principale des archives.** Le listing ne vient jamais de WordPress, mais
  sa requête principale s'exécute quand même — elle porte le routage, le contexte et le SEO, donc
  elle ne peut pas disparaître. On pourrait la réduire par `pre_get_posts` (configuration, pas
  interception : `posts_pre_query` reste banni) avec `no_found_rows` et un champ réduit. Deux
  réserves : le gain n'est pas mesuré, et une archive sans post peut basculer en 404. À traiter
  après une mesure sur un catalogue réel — suspendu d'ici là par `D-08` (`Q-30`).

- **Compteurs exacts sous variations** — le disjonctif ne corrige pas le surcomptage relevé
  dans [pieges.md](pieges.md) : `facetDistribution` n'est pas dédupliqué par produit. La seule
  voie connue est une sous-requête par **valeur**, dont on lit `estimatedTotalHits`. Le coût
  change d'ordre — cinq facettes de dix valeurs font cinquante sous-requêtes au lieu de cinq.
  Tranchable au lot 4, sur un catalogue qui contient enfin des variations.
- **`card.title` dans `searchableAttributes`** — `["*"]` rend le titre cherchable deux fois,
  dans `post_title` et dans `card.title`, ce qui dilue la pertinence. À traiter au lot 5.
  *Réponse proposée le 2026-09-25 (`R-181`, à valider par Louis)* : **`card` n'est jamais cherché**, aucun de
  ses champs — la carte est de l'affichage. La liste cherchable est explicite et ordonnée : `post_title`, ce
  sous WooCommerce `labels.product_brand`, `labels.product_cat`,
  `metas._sku`, les `labels.*` des autres taxonomies hors techniques (`R-185`), `excerpt`, puis
  `content`. **Choix de Louis le 2026-09-25** : `excerpt` et `content` sont deux champs projetés par le module,
  nettoyés de la même façon (shortcodes, balises, délimiteurs de blocs, entités ; vides pour un post protégé par
  mot de passe) ; l'extrait se classe au-dessus du corps. `post_excerpt` et `post_content` bruts de MeiliScout
  sortent de l'ensemble : leur balisage serait cherchable. *Mesuré après la réindexation de Louis* :
  `attributesToHighlight: ["card.title"]` ne rend plus de `_formatted`, `["card"]` et `["*"]` surlignent bien
  `card.title` — le client de l'étape 4 demandera `["card"]` et ne lira que `_formatted.card.title`.
- **L'ordre de recherche est un contrat** (Louis, 2026-09-25, `R-184`) : `SearchableAttributes::all()` rend la
  liste complète, défaut du module en `scopedIf`, surchargeable en entier par le projet — « la modularité reste
  valable ». `IndexAttributes::searchable()`, qui ne portait que la contribution de WooCommerce au rang, est
  retiré : deux notions pour un même rang. `exactlyMatched()` reste à `IndexAttributes` : quels champs
  correspondent sans faute est une propriété du champ contribué, pas de son rang, et un projet qui réordonne
  n'a pas à la redéclarer. Coût : le défaut du module connaît les champs WooCommerce (marque, catégorie, SKU),
  comme `WooCommerceFacets` ; pas de `taxonomy_exists('product_brand')`, Louis n'installe que des WooCommerce
  récents. *Complété le 2026-09-25 (`R-185`)* : un contrat plutôt qu'un filtre WordPress — typé, cohérent avec
  `ProductFacets`, `ProductSorts` et `CardProjector`, testable sans état global ; coût : une classe et une
  liaison pour le projet, là où un filtre ne demanderait qu'une méthode `#[Filter]`. Le défaut
  (`DefaultSearchableAttributes`) est lié par nom de classe en `scopedIf` ; un projet le décore. La liste des
  taxonomies techniques reste figée dans le module (laissé ouvert, `R-185`).
- **Autres choix de l'étape « pertinence et index »** (`R-181`, 2026-09-25, à valider par Louis) :
  - *Recherche produit* : `exclude-from-search` **remplace** `exclude-from-catalog` sur une recherche, comme
    WooCommerce (`class-wc-query.php:929`) ; le plan disait « en plus ». Effet : un produit « résultats de
    recherche uniquement » apparaît dans la recherche ; un produit « boutique uniquement » ou « masqué » n'y
    apparaît pas. « En plus » aurait écarté les deux premiers, à tort.
  - *Libellés* — **remplacé le 2026-09-25 (Louis, `R-185`)** : la règle « taxonomies visibles »
    (`is_taxonomy_viewable()`) écartait les attributs `pa_*` sans archives — « 100ml » et « 50ml » ne trouvaient
    rien alors que la facette les comptait. Règle en vigueur : **toutes** les taxonomies des types indexés ont
    des `labels`, sauf une liste **figée** de taxonomies techniques de WooCommerce (`ProductTaxonomy::technical()` :
    `product_visibility`, `product_type`, `product_shipping_class`, `pos_product_visibility`, lues dans
    `class-wc-post-types.php`). Écrite une fois (`IndexedTaxonomies::labelled()`), lue par l'ordre par défaut et
    par les documents. Sans WooCommerce, ces taxonomies n'existent pas : la liste n'écarte rien. Pas de second
    point de surcharge : un projet ajoute ou retire des `labels.*` en décorant `SearchableAttributes`.
  - *Extrait de carte* (`card.summary`) : sur toute carte qui n'est pas un produit. L'extrait écrit par l'auteur
    est rendu **entier** ; seul le repli sur le début du contenu est borné par `excerpt_length` — ce que fait
    `get_the_excerpt()` (R-185). Rien pour un article protégé par mot de passe, ni dans `excerpt` ni dans
    `content` : la carte est publique et ces champs cherchables avec la clé publique, aucun ne doit révéler ce
    qu'un mot de passe garde. **Noms tranchés par Louis (2026-09-25)** : `card.summary` pour la carte (extrait de l'auteur, sinon début du contenu), `excerpt` pour le champ cherchable du document (extrait de l'auteur seul).
  - *Bornage avant décodage* : `wp_trim_words()` retire les balises ; le début du contenu est donc compté
    encore encodé, sinon un `&lt;` décodé serait pris pour une balise et effacé.
  - *SKU* : cherchable, sans tolérance aux fautes (`typoTolerance.disableOnAttributes`), déclaré par la couche
    WooCommerce ; absent si `indexed_meta_keys` est renseigné sans `_sku`.
- **Stock et variations WooCommerce.** Le prix est tranché : projection `price` du module (`D-b`,
  `D-i`, `D-e`, [prix.md](prix.md)). Le stock est différé (`D-f`, `D-g`) ; les variations relèvent
  du lot 4.
- **Schéma d'index persisté** — le principe d'une résolution en amont, hors requête, a été
  évoqué sans être arrêté.
- **Comportement après échecs répétés** — le client abandonne une requête au bout de cinq
  secondes et annule la précédente à chaque nouvelle ; ce qu'il fait après plusieurs échecs
  d'affilée n'est pas tranché.
- **Stratégie de cache HTTP** des pages de listing.
- **Tiroir, barre de filtres et repliables : choix des étapes 5a, 4b et 5b** (`R-173`, `R-174`,
  `R-175`, 2026-09-25, à valider par Louis ; les points marqués « Louis » sont ses consignes).
  - *État ouvert/fermé* : porté par `aria-modal`, que la feuille lit ; fermé, le tiroir mobile est
    `visibility: hidden`, hors de la tabulation et de l'arbre d'accessibilité. **Au repos, aucune
    transition** (2026-09-25, bug de Louis « le tiroir descend au chargement ») : les transitions de
    sortie ne vivent que sous `[data-closing]`, posé par `Drawer` à la fermeture et retiré quand les
    animations du tiroir (`getAnimations({ subtree: true })`) sont finies ; une réouverture ou une
    seconde fermeture entre-temps l'emporte (compteur de fermetures). Coût : un attribut d'état en plus
    de l'ARIA — l'ARIA dit « ouvert », `data-closing` dit « en train de partir », deux faits
    distincts. Sans lui, une transition portée par l'état fermé joue dès qu'un style arrive après le
    premier rendu et à chaque passage du seuil `48em`. *Précision* : une transition l'emporte sur une
    déclaration `!important` dans la cascade ; `hidden` + `display … allow-discrete` fonctionne donc
    malgré `[data-meili][hidden]{display:none !important}` (panneaux, poubelle — mesuré). La phrase
    précédente de cette décision affirmait le contraire.
  - *Sections refermées « a posteriori »* (Louis, 2026-09-25) : à la fin de la sortie du tiroir,
    `Drawer` rappelle `DisclosureGroup::collapseWithin()`, qui ferme ses sections sans animation
    (`PanelMotion::drop()`). En desktop, « Appliquer » ferme le panneau flottant comme tout clic
    extérieur (déjà le cas, test ajouté).
  - *Valeurs gardées en place* (Louis, 2026-09-25) : amende « Une valeur de facette est rendue dès
    que le listing non filtré la propose » — une valeur à 0 visible dans un panneau **ouvert** reste à
    sa place, **`aria-disabled="true"`** (sauf cochée) et atténuée (`opacity: 0.4`, neutre), et garde
    son rang pour le repli ; elle part à la fermeture du panneau (`DisclosureGroup` →
    `FacetsView::refold()`, après la sortie). Une valeur à 0 absente ne revient pas. *Amendé le
    2026-09-25 (Louis)* : `aria-disabled` plutôt que `disabled`, pour que la case garde le focus
    qu'elle tenait et reste annoncée « indisponible » ; le client annule le clic (donc Espace) sur une
    case `aria-disabled` non cochée (`FacetsView::refuses()`, `preventDefault()` avant tout `change`)
    et refuse un `change` qui la cocherait. Une case cochée n'est jamais `aria-disabled` : elle reste
    décochable. Coût : le refus est du code client, là où `disabled` était natif.
  - *Morph poubelle ↔ « Appliquer »* (Louis, 2026-09-25) : dans le pied du tiroir, la poubelle
    (`reset` `data-shape="icon"`) est hors flux, au bord de début ; « Appliquer » a une largeur
    explicite (`100 %` ou `100 % − poubelle − 16 px`), seule propriété de mise en page animée, et
    seulement tiroir ouvert — jamais au chargement ni au passage du seuil. Pas d'`interpolate-size` :
    les deux bornes sont des longueurs. Sortie de la poubelle par `hidden` + `display … allow-discrete`
    (même mécanisme que les panneaux), `interactivity: inert` et `pointer-events: none` pendant ses
    150 ms. Écarté : un attribut d'état + `visibility` (un état de plus pour ce que `hidden` dit déjà).
  - *Badge `active-count`* : entrée par WAAPI au seul passage 0 → 1 (`CountEntry`, devenu `Entrance`
    le 2026-09-25, `R-179`), pas par `@starting-style`, qui jouerait au premier rendu et quand un seuil
    réaffiche l'ouvreur.
  - *Une seule entrée scriptée* (`R-179`, Louis, 2026-09-25) : `shared/entrance.ts` (départ, jeton de durée,
    jeton de courbe) sert le badge, les pastilles actives et les sections ; une durée mesurée (section) passe
    en argument. Les panneaux flottants n'en ont pas besoin : leur entrée est une transition CSS.
  - *Pastilles actives* (ANIM-9, `R-179`) : seule une pastille dont l'identité (`kind`, `name`, `value`)
    n'était pas dans la liste entre, `scale(0.95)` 150 ms ; aucune sortie (décision UX). Coût : une identité
    relue dans le DOM à chaque redessin.
  - *Grille occupée* (ANIM-10, `R-179`) : `aria-busy` du départ de la première recherche à la fin de la
    dernière (`Listing` compte les recherches en vol et annonce `searching`/`settled` ; `BusyGrid` écrit
    l'attribut) ; atténuation par la feuille seule, après `--meili-duration-busy-delay` — pas de minuterie
    à annuler ; jamais derrière un tiroir qui couvre la page. Coût : deux événements de plus sur `Listing`,
    et trois jetons (`--meili-duration-busy-delay`, `--meili-duration-settle`, `--meili-busy-opacity`).
  - *« Appliquer » en `immediate`* (Louis, 2026-09-25) : `visible-in-drawer` le rend avec `data-only="sheet"`, masqué partout par la feuille sauf
    dans le tiroir en sheet (JS actif, `< 48em`), où il ferme sans rechercher ; absent en desktop ; en
    `submit`, visible partout. Pas de seuil en TypeScript.
  - *Focus après « Tout effacer »* (Louis, 2026-09-25) : une remise à zéro qui se masque rend le focus
    à « Appliquer » du même tiroir (ou voisin hors tiroir), sinon au titre du tiroir en sheet, sinon à
    la racine du listing, qui reçoit `tabindex="-1"` à ce moment-là (`ResetFocus`) ; jamais `body`. Un
    focus déjà ailleurs n'est pas déplacé. Coût : un attribut posé par le client sur la racine.
  - *Grille différée derrière le sheet* (Louis, 2026-09-25) : tant qu'un tiroir couvre la page
    (ouvert, ou en train de sortir), la grille et la pagination ne sont pas repeintes ; la dernière
    réponse seulement l'est, l'image qui suit la fin de la sortie ou le passage du seuil
    (`HeldPaint`, `ListingDrawers`). Compteurs du tiroir, total et pastilles actives restent immédiats.
    Ne touche pas `D-10` (l'état et la recherche partent comme avant ; seul le dessin attend). Coût :
    derrière le voile, grille et total peuvent diverger le temps de la sortie.
  - *Styles en ligne du sheet* (Louis, 2026-09-25) : la hauteur en ligne n'existe que tiroir ouvert en
    sheet ; retirée à la fin de la sortie et au passage du seuil, remesurée depuis zéro à chaque
    ouverture ; la position et le voile d'un glisser sont retirés si le tiroir ferme ou dépasse le
    seuil en cours de geste (`DrawerGesture::cancel()`).
  - *Variantes plutôt que remplacement* (Louis, 2026-09-25) : une brique déjà rendue en `25a5aa3`
    garde son dessin sans attribut ; le nouveau vit derrière une variante explicite. `reset` :
    `shape="pill"` et `shape="icon"` (`ResetShape`, `data-shape`) ; pastilles de valeur :
    style « barre » (bordure `currentColor`, cochée inversée `CanvasText`/`Canvas`, appui
    `scale(0.96)`) sous `:has([data-meili="toggle"])`, c'est-à-dire `collapsible` ; appui
    `scale(0.97)` d'« Appliquer » réservé au composant `apply` (`:has(active-count)`, devenu `data-shape="pill"` le 2026-09-25, voir « Un seul « Appliquer » » plus bas) ; survol 150 ms
    des rangées réservé aux repliables — levé le 2026-09-25 : tous les survols lisent
    `--meili-duration-hover` (150 ms, `--meili-ease`), verdict Emil « cohesion matters » (coût : les
    rangées de la colonne et la poignée du prix passent de 120 à 150 ms). Rendus à l'ancien dessin : `active-value` (padding `0.85em`,
    gap `0.5em` — le thème de test repose les 24 px), `sort-trigger` (padding `0.85em`), `reset`
    texte (rayon `0.25em`). Seule la hauteur (`--meili-control`) change pour tous.
  - *Un seul « Appliquer »* (Louis, 2026-09-25, `R-178` lot C) : le groupe ne rend plus son propre
    bouton, il rend le composant `<x-meilifacets::apply shape="block" />`. Deux variantes
    (`ApplyShape`) : `pill` (défaut du composant, `data-shape="pill"`, « Apply » suivi du compte,
    rayon 999px, appui `scale(0.97)`) et `block` (la colonne : aucune marque, « Apply filters », pas
    de compte, rayon `0.25em`, pleine largeur). Le libellé suit la variante : le compte de la pastille
    nomme ce qu'elle applique ; le bloc, seul sous une colonne, le dit en mots. La feuille distingue
    les deux par `[data-shape="pill"]` au lieu de `:has([data-meili="active-count"])`. **Coût : fin
    de l'identité à l'octet de la colonne pour ce bouton** — sa classe passe de
    `meilifacetsFacetsApply` (visée par aucune feuille) à `meilifacetsApply`, et le gabarit
    `configuration.md` promettait « comme avant, à l'octet » ; accepté pour n'avoir qu'un markup à
    maintenir. Rendu mesuré inchangé (styles calculés avant/après, 393 et 1440 px, `submit`).
  - *Panneaux flottants desktop* (Louis, 2026-09-25) : `width: max-content` entre `--meili-panel-min`
    (18rem) et `--meili-panel-max` (28rem, borné au viewport), prix fixe `--meili-panel-price`
    (20rem, piste ≥ 240 px).
  - *Mobile first* (Louis) : la base d'un repliable est une section d'accordéon en ligne ; le panneau
    flottant n'existe qu'à partir de `48em`. `DisclosureGroup` décide « flotte / en ligne » par
    `getComputedStyle(panel).position`, pour ne pas avoir de second seuil en TypeScript. Coût : une
    lecture de style par ouverture.
  - *Événement consommé* : Échap marqué `preventDefault()` par qui l'a traité (liste du tri, tiroir) ;
    `DisclosureGroup` et le tiroir ignorent un Échap déjà consommé. Le marquage des clics, essayé
    d'abord, est devenu inutile avec le mobile first (les sections du tiroir ne flottent jamais) : il
    a été retiré.
  - *Poignée* : un vrai élément `aria-hidden` qui porte le crochet `drawer-close` (un tap ferme), pour
    ne pas ajouter de crochet au contrat ; les styles du bouton ✕ sont donc limités à
    `button[data-meili="drawer-close"]`.
  - *Hauteur du sheet* : `SheetHeight` somme les hauteurs de ses parties en flux (le corps compté par
    son contenu) et l'écrit à chaque changement signalé par `ResizeObserver` ; la feuille interpole.
    C'est la seule propriété de mise en page animée, sur un seul conteneur. Le client prend le sheet
    comme **le premier enfant du tiroir** : c'est une règle de structure, pas un crochet (en
    ajouter un demandait l'accord de Louis). *Levé le 2026-09-25 (`R-178`, lot C, accord de Louis)* :
    le sheet et le pied portent les crochets `drawer-sheet` et `drawer-footer`, la rangée du tri en
    radios `sort-choice-row` ; feuille du module, thème et client les visent au lieu des classes et
    des balises. Additifs et hors de `RULES` : un tiroir surchargé sans eux démarre encore (sans
    hauteur animée ni glisser), donc `Contract::VERSION` reste à 1.
  - *Sections* : entrée par WAAPI, dont la durée se calcule une fois la hauteur connue ; sortie par la
    transition `[hidden]` de la feuille, chronométrée avant de masquer. Un `@starting-style` ne
    pouvait pas recevoir une durée mesurée après l'affichage.
  - *Glisser* : seuils de Vaul (un quart de la hauteur, 0,11 px/ms), vitesse mesurée sur les 100
    dernières ms. Le voile suit le geste par une propriété enregistrée **non héritée**
    (`@property --meili-scrim-shown`), que seul `::before` hérite explicitement : le reste du tiroir
    ne recalcule rien. La sortie passe par la transition CSS du tiroir, pas par un ressort (aucune
    dépendance). *Complété le 2026-09-25 (`R-176`)* : les zones qui gèrent leur propre geste — champs,
    `price-track`, `price-handle`, bouton ✕ — sont exclues **par sélecteur**, plus par
    `hasPointerCapture()` : au doigt, Chrome capture implicitement le pointeur sur la cible du
    `pointerdown`, si bien que le test était toujours vrai et que le glisser ne démarrait jamais.
    Coût : une liste de crochets à tenir à jour si une brique neuve gère son propre glisser.
  - *Tiroir `inert` pendant la sortie* (`R-176`, 2026-09-25) : posé dès `data-closing`, **après**
    que le focus a été rendu à l'ouvreur (un nœud `inert` qui tient le focus le lâche sur `body`),
    retiré à l'ouverture, à la fin de la sortie et au passage du seuil.
  - *Panneaux flottants* (ANIM-3/ANIM-4, `R-176`, Louis, 2026-09-25) : entrée **180 ms** (WAAPI,
    `--meili-duration-panel-in`, lu par `PanelMotion::pop()`), sortie **120 ms**
    (`--meili-duration-panel-out`) — durées fixes, le panneau ne pousse rien autour de lui ; *amendé le
    2026-09-25 (`R-179`)* : l'entrée n'est plus un WAAPI mais une transition CSS depuis `@starting-style`
    (`translateY(-4px) scale(0.97)`, `--meili-ease`), interruptible et surchargeable par le thème, et un clic
    que le clavier a levé (`detail === 0`) ouvre ou ferme sans animation ; les
    sections gardent la durée selon la hauteur. **Aucune animation** à la fermeture par Échap, par
    Tab qui quitte le panneau, ni au passage d'une pill à l'autre : `DisclosureGroup` pose
    `data-instant` sur le panneau, change son état, vide le style (`getAnimations()`) puis retire
    l'attribut. Le clic souris d'ouverture et de fermeture garde son animation. Coût : un drapeau
    « pointeur enfoncé » dans `DisclosureGroup`, parce qu'un appui déplace le focus **avant** son
    clic — sans lui, un clic sur une autre pill passerait par la sortie « Tab » et ouvrirait la
    suivante animée.
  - *Bouton ✕* (Louis, 2026-09-25) : plus de `scale(0.95)` au `:focus-visible` (une action clavier
    n'anime pas, et le bouton restait rétréci) ; `:active` garde `scale(0.75)` (Family drawer).
  - *Mouvement réduit* (`R-176`) : la sortie d'une section passe à `--meili-duration-fade` (150 ms,
    120 ms pour un panneau flottant) ; la liste du tri garde un fondu `opacity` de 160 ms au lieu de
    rien.
  - *Dimensions* : `--meili-control` passé à 3rem, padding latéral 24 px des pills (maquette,
    Louis). Espacements du tiroir **exacts de la maquette** (Figma `17:754`, corrigé le 2026-09-25 :
    le plafond à 24 px venait d'un malentendu, les « 24 px » de Louis visaient les pills) :
    `--meili-drawer-gutter` 2rem, `--meili-drawer-block` 2.5rem. **Aucune couleur du thème dans le
    module** : l'encre du thème de test (`#xxxxxx`) des pastilles cochées et de `filters.svg` est retirée (défaut neutre
    `CanvasText`/`Canvas` ; trait de `filters.svg` en `#000` explicite, comme `trash.svg`, puisque
    `currentColor` est sans effet dans un `<img>` — Louis, 2026-09-25) ; le projet de test la pose dans son
    thème par les crochets (et garde son icône en ligne, en `currentColor`). « Tout effacer » en mots
    en pastille (rayon 999px, padding des pills — Louis) : **variante** `shape="pill"`, le bouton texte
    par défaut garde son dessin (voir « Variantes plutôt que remplacement »).
  - *« Appliquer »* : plusieurs sur une page sont légitimes (une commande, pas un contrôle, comme
    `reset`). Pas de garde. `active-count` est désormais **vidé** à zéro en plus d'être masqué : il
    décrit un bouton, et un nœud masqué décrit quand même.
  - *Tri en radios* : jamais de badge sur son déclencheur ; un tri est un ordre, pas un filtre, et
    `active-count` ne le compte pas.
- **Structure de dossiers du module**, noms de commandes, format de configuration. *Dossiers
  tranchés en partie le 2026-09-24 : `ts/drawer/` et `ts/collapsible/` autorisés (voir « Validées »,
  [chantier-filtres.md](chantier-filtres.md) C-8) ; le reste demeure ouvert.*

## Dettes

- ~~**`amphibee/meiliscout` pointe une branche non mergée.**~~ *Soldée le 2026-10-19 (`R-242`)* : le module
  exige le tag `^2.5.1`.
- **`Modules/MeiliFacets` contient son propre dépôt git**, donc le projet ne peut pas versionner
  ses fichiers. **Voulu** (D-02) : le module est un produit à part. À rouvrir avant la première mise
  en production, pour choisir la forme de distribution — submodule déclaré ou paquet Composer.
- **Le plan de requête existe des deux côtés.** Le premier rendu le construit en PHP, le
  filtrage en JavaScript : une même règle, deux implémentations à tenir en phase. Inhérent au
  rendu serveur suivi d'un filtrage client. Bornée en couvrant les deux avec les mêmes cas.
  *Au 2026-09-22, rien ne la borne pour le plan : aucun jeu de cas commun entre `QueryPlan` et
  `listing-query.ts` (`R-32`). Au 2026-10-06, `search-scope-cases.json` et `variant-plan-cases.json` couvrent la portée
  et le mode variantes (`R-220` n°13).*
- **Prix par rôle client ou par géolocalisation devient impossible**, le prix étant formaté à
  l'indexation. Limite assumée, pas un travail à prévoir.
- **Le `503` ne sortait pas : Pollora écrase le statut HTTP de WordPress.** *Réglé le 2026-10-05 (`R-217`, `58f5b33`) :
  un middleware global du module applique le statut et les en-têtes ; le correctif amont reste à proposer.*
  `WordPressHeaders::handle()` ne reporte jamais `http_response_code()` sur la réponse Symfony, qui
  part donc en `200` — et `shouldApplyPublicCache()` ne regarde pas le statut, si bien qu'un
  `Cache-Control: public, max-age=3600` est ajouté par-dessus notre `no-store`. Mesuré : moteur
  arrêté, la page répond `200` avec deux en-têtes `Cache-Control` contradictoires ; seul
  `Retry-After` survit. Correctif à proposer en amont, dans `WordPressHeaders::handle()` :

  ```php
  $status = http_response_code();

  if (is_int($status) && $status !== $response->getStatusCode()) {
      $response->setStatusCode($status);
  }
  ```

  et un `$response->isServerError()` en garde de `shouldApplyPublicCache()`. Tant que ce n'est pas
  corrigé, la vue de repli s'affiche mais la recette « 503 non mis en cache » n'est pas tenue.

- **La suite `Plugin` du projet est cassée** — 43 erreurs, la commande `ReplayOrderCommand`
  d'un plugin du projet introuvable, plus un échec sur la structure des permaliens. Antérieur à
  MeiliFacets, vérifié en revenant au `phpunit.xml` d'origine. Sans rapport avec le module,
  mais il rend `vendor/bin/phpunit` sans argument inutilisable comme signal. *Au 2026-09-22, la
  classe citée existe (dans ce plugin) ; l'état de la
  suite n'a pas été remesuré — la lancer écrit en base.*

## Historique

- **2026-09-02** — session de conception. Nom retenu. Documents réduits en fin de session aux
  seules décisions validées ; tout le reste a été reversé en questions ouvertes.
- **2026-09-02** — ouverture du lot 3. Quinze décisions prises, dont trois qui n'étaient pas
  prévues : la carte est projetée dans le document, les ancêtres de catégorie aussi, et le
  comptage des facettes passe par `multi-search`. Étape 3a livrée.

# MeiliFacets — constats techniques

Voir aussi : [installation.md](installation.md) · [architecture.md](architecture.md) · [configuration.md](configuration.md) · [lots.md](lots.md) · [decisions.md](decisions.md) · [revue.md](revue.md)

Faits relevés en lisant le code de MeiliScout, de Pollora et du projet, ou consignés sur le
projet blaupunkt. Ce sont des constats, pas des décisions.

## MeiliScout

**`Indexer::configureIndices()` est du code mort.** Elle déclare des attributs `taxonomies.*`
alors que le chemin réellement exécuté — `PostIndexable::getIndexSettings()` — produit
`terms.*`. Deux conventions contradictoires dans le même fichier, dont une n'est jamais
appelée.

**Les metas filtrables sont choisies dans un écran d'administration.**
`Settings::get('indexed_meta_keys')` est alimenté depuis le back-office, donc stocké en base :
non versionné, non reproductible d'un environnement à l'autre.

**Le journal d'indexation est un fichier maison.** `IndexingLogger` écrit du JSON dans
`wp_upload_dir()` via `file_put_contents` — hors de `storage/logs`, hors du monitoring,
invisible de `artisan pail`.

**Le code de facettes existe mais est inopérant.** `QueryIntegration::interceptQuery()` envoie
bien `facets` et lit bien `getFacetDistribution()` — mais il demande `terms.*` et cherche
ensuite des clés commençant par `taxonomies.` dans la réponse. La boucle de reformatage ne
matche jamais : `$query->facet_distribution` est toujours vide. Même contradiction de convention
que `configureIndices()`. Il ne se déclenche par ailleurs que si `use_meilisearch` est posé dans
les query vars, ce que rien ne fait sur ce projet.

⚠️ Formulation corrigée le 2026-09-02 : ce document affirmait que « `facets` n'est jamais
envoyé, `facetDistribution` jamais lu ». La conclusion tenait, la lettre était fausse.

**Chaque enregistrement d'un post écrasait les réglages d'index.**
`AbstractSingleIndexer::indexItem()` appelle `ensureIndexExists()`, qui repousse
`$this->indexable->getIndexSettings()` — avec un indexable construit en dur par
`createIndexable()`. Les attributs déclarés par un indexable substitué étaient donc rétablis à
leur valeur par défaut à chaque sauvegarde, sans erreur ni trace. Observé dans les tâches du
moteur : un `settingsUpdate` à 23 attributs filtrables, suivi immédiatement d'un autre à 7.

Corrigé en amont dans MeiliScout — branche `feat/meilifacets`, commit `1c59a05` — par une
méthode `resolveIndexable()` qui fait passer les deux indexeurs temps réel par le filtre
`meiliscout/indexables`. Sans ce correctif, les facettes fonctionnent après une indexation
complète puis cassent dès la première mise à jour d'un contenu.

**Surcharger `formatForIndexing()` dans une sous-classe de `PostIndexable` était sans effet**, jusqu'au
correctif amont de `R-79`. `Indexer::indexItemsBatch()` délègue toujours le formatage à `PostSingleIndexer`,
mais celui-ci résout désormais son indexable par le filtre `meiliscout/indexables`, au premier usage
(`PostSingleIndexer.php:35-38`, `AbstractSingleIndexer.php:225-234`) : une sous-classe substituée par ce filtre
formate bien les documents, en lot comme en temps réel.

Le module continue d'ajouter ses champs par le filtre `meiliscout/post/document`, appliqué **à l'intérieur**
de `formatForIndexing()` ; sa sous-classe ne sert qu'aux réglages d'index.

Le piège est silencieux : les réglages seraient corrects, les documents dépourvus des champs
attendus, et les facettes vides sans qu'aucune erreur soit levée.

**Le réglage « taxonomies indexées » ne s'applique pas au champ `terms` des posts.**
`indexed_taxonomies` n'est lu, pour construire des documents, que par `TaxonomyIndexable` et
`TaxonomySingleIndexer`, soit
l'index `taxonomies` qui traite les termes comme des documents. Le champ `terms` d'un produit est
construit par `buildTermsFromCache()`, qui appelle `get_object_taxonomies($post->post_type)` sans
consulter ce réglage : **toutes** les taxonomies du post type s'y retrouvent, cochées ou non.
`PostIndexable` ne lit que `indexed_post_types` et `indexed_meta_keys`.

## Vérifié sur l'index réel

Première indexation du 2 septembre 2026 : 38 documents dans `posts`, dont 12 produits.

**Les réglages appliqués sont bien ceux de `PostIndexable::getIndexSettings()`**, pas ceux du
code mort :

```
filterableAttributes : post_type, post_status,
                       terms.term_id, terms.slug, terms.name,
                       terms.taxonomy, terms.term_taxonomy_id
sortableAttributes   : post_date, post_title
searchableAttributes : ["*"]
displayedAttributes  : ["*"]
```

**`terms` mélange bien toutes les taxonomies dans un tableau plat** — `product_brand`,
`product_type`, `product_cat` et `pa_contenance` côte à côte sur le même produit. La projection
par taxonomie reste donc nécessaire.

**Le prix et le stock sont déjà indexés**, dans `metas` : `_price`, `_regular_price`,
`_stock_status`, `_manage_stock`, `_backorders`, `_thumbnail_id`. Rien à ajouter au document
pour eux, seulement à les déclarer filtrables — ce que le module fait depuis le lot prix pour `_price` et
`_stock_status`.

**`_price` est stocké en numérique** (`42`, `28.5`, `18`), pas en chaîne : un filtre par plage et
un tri numérique fonctionneront nativement. `_stock_status` est la chaîne `instock`, filtrable en
égalité. Vérifié depuis : sur un produit variable, `metas._price` ne porte que la première ligne, le prix le
plus bas. C'est ce qui a imposé `price.min`/`price.max` (`prix.md`, D-b).

**Des metas parasites sont indexées** : `_edit_lock`, `_edit_last`, `_yoast_wpseo_content_score`,
`_projet_test_fixture`. Elles gonflent le document et confirment que n'importe quelle meta
déclenche une réindexation.

**`displayedAttributes` vaut `["*"]`, et c'est ce qui transite qui coûte.** Mesuré le
2026-09-02 sur une page de douze produits : 33,7 Ko de JSON sans restriction, 5,1 Ko avec
`attributesToRetrieve: ["ID", "card"]`. Facteur 6,6 sur ce qui part à **chaque filtre**.

Deux points distincts, qu'il ne faut pas confondre : `attributesToRetrieve` règle le transfert,
`displayedAttributes` règle ce que la clé de recherche **autorise** à lire. Il valait `["*"]` à la première
indexation ; il est restreint à `ID` et `card` depuis (`decisions.md`, « `displayedAttributes` ») : la clé
publique ne **lit** plus `post_content` ni les metas. Elle peut encore les **cibler** tant que
`searchableAttributes` reste à `["*"]` (`R-27`).
`displayedAttributes` n'agit pas non plus sur le poids stocké : `avgDocumentSize` est resté à
4 519 octets avant comme après l'ajout de la carte.

## WordPress et WooCommerce

**Un nom de taxonomie est une query var publique.** Vérifié sur ce projet :
`/boutique?product_cat=visage` faisait passer la grille de 12 à 8 produits le 2026-09-02, quand elle était
encore rendue par WordPress, qui filtre sa propre requête. La grille vient désormais de Meilisearch, donc la
collision ne se voit plus à l'écran : elle reste réelle, le nom restant une query var publique. `product_brand`, `product_cat`, `product_tag`, `post_kind`,
`product_highlight` et `product_selection` sont tous des query vars publiques, avec `page`, `paged`, `p`,
`order` et `orderby`. Un paramètre de filtre portant l'un de ces noms produit un double filtrage
silencieux, WordPress d'un côté et Meilisearch de l'autre. Vérifier un nom avec
`meilifacets:check-parameters`, jamais en testant une URL — `?page=2` répond `200` aujourd'hui sans que
rien ne garantisse qu'il le fera demain — ni en lisant `$wp->public_query_vars` en console : le
filtre `query_vars` n'y est jamais appliqué, la propriété y tient 74 noms au lieu de 95 et manque
`categories`, `brands` ou `checkout-link` (`R-139`).

**L'archive produit affiche 16 produits, pas `posts_per_page`.** WooCommerce dérive
`loop_shop_per_page` de 4 colonnes × 4 lignes ; l'option WordPress vaut 10 et ne sert pas ici.

**WooCommerce avale les exceptions levées dans ses hooks de transition** (consigné dans les
notes du projet de test) : une erreur d'indexation temps réel peut disparaître sans trace ailleurs que dans
`wc-logs/`. Journaliser au point de détection, ne pas compter sur une exception qui remonte.

**WP Rocket ne met pas en cache une URL portant une query string non déclarée** : elle est
régénérée par PHP à chaque appel. Déclarer ces paramètres comme cachables produirait une entrée
de cache par combinaison de filtres.

**Mais en production, c'est Varnish qui décide** — la configuration VCL versionnée du projet de test.
Constats de lecture, le 2026-09-02 :

- il **ne normalise pas** les query strings de filtres : une URL filtrée est sa propre entrée de
  cache, donc la grille pré-rendue qui lui correspond est bien celle qui sera servie ;
- `vcl_backend_response` force `Cache-Control: public, max-age=180` sur toute réponse qui n'en
  porte pas : **chaque combinaison de filtres devient une entrée de cache**, sans qu'on l'ait
  déclarée ;
- les réponses `503` ne sont **jamais** cachées (`return (pass)`), indépendamment de
  `Cache-Control: no-store` ;
- un visiteur portant un cookie `woocommerce_cart`/`wp_woocommerce_session` passe en `pass` :
  une part du trafic e-commerce ne touche jamais ce cache ;
- ⚠️ `vcl_recv` **supprime toute la query string** si le premier paramètre est `utm_campaign`,
  `utm_medium`, `utm_source`, `utm_term`, `ref`,
  `refid`, `refsrc`, `client`, `cx`, `eid`, `fbid`, `feed`, `ver`, `view` ou `adParams`. Aucun
  paramètre du module ne doit porter l'un de ces noms.

**`admin-ajax.php` est le point d'entrée le plus lourd de WordPress** : `wp-load.php` charge le
cœur, tous les plugins actifs et le thème, puis `admin.php` ajoute la couche d'administration.

**Et `wc_get_loop_prop('per_page')` dépend de la requête principale.** `wc_setup_loop()` pose
`per_page` à zéro ; la vraie valeur est écrite par `WC_Query::product_query()` sur la requête
WordPress principale. Y recourir imposerait donc la `WP_Query` qu'on bannit. La source sans
dépendance est le filtre lui-même :
`apply_filters('loop_shop_per_page', wc_get_default_products_per_row() * wc_get_default_product_rows_per_page())`.

## Pollora

**Le cœur de WordPress est chargé sur toute requête HTTP.** `PolloraServiceProvider` enregistre
`WordPressServiceProvider` inconditionnellement, et `Bootstrap::boot()` fait
`require_once ABSPATH.'wp-settings.php'`. Le mode allégé de Pollora retire les plugins, pas
WordPress.

**Une route REST déclarée par attribut est intestable via `wp eval` + `rest_do_request`**
(consigné dans les notes du projet de test) : `WpGlobals::wrap()` capture `$GLOBALS['current_user']` au moment de
l'enregistrement de la route.

**Un module du projet de test expose son API par `#[WpRestRoute(namespace: 'app/v1')]`**, donc par
`/wp-json/` : chaque appel démarre WooCommerce en entier. Son `routes/api.php` déclare par
ailleurs un préfixe `wp-json/app/v1` auquel le `RouteServiceProvider` ajoute `api`, produisant
`/api/wp-json/app/v1/<ressource>` — une seconde route qui fait double emploi.

**Un réglage déclaré par un module ne peut pas être surchargé par le projet.**
`ModuleServiceProvider::registerConfig()` de nwidart fusionne par
`array_replace_recursive($existing, $moduleConfig)`, où `$existing` est le `config/<module>.php`
du projet : **c'est le module qui gagne**. Vérifié le 2026-09-02 — un `card.image_size` posé à
`portrait` côté projet ressort à `medium`. Et `merge_config_from()` retourne immédiatement si la
configuration est cachée, donc sous `config:cache` rien de ce que déclare le module n'existe.

Conséquence pour tout module Pollora : un réglage surchargeable se lit avec son défaut dans le
code, jamais depuis le `config/config.php` du module. Voir [configuration.md](configuration.md).

## Meilisearch, d'après le projet blaupunkt

**Les instances persistent par snapshots poussés environ une fois par heure.** Tout ce qui est
écrit entre deux snapshots disparaît au redémarrage — documents indexés **comme clés API**.
Deux clés ont été perdues ainsi le 20 août 2026.

**Une clé est dérivée de la clé maître et de son uid.** La recréer avec le même uid redonne
exactement la même valeur, ce qui permet à une clé de recherche de survivre à un redémarrage
sans redéploiement.

**Une panne du moteur casse le back-office.** `ClientFactory::getClient()` de MeiliScout renvoie
`null`, puis `AbstractSingleIndexer::indexExists()` lève une `Error` que le `catch (Exception)`
ne rattrape pas — 500 sur toute page d'édition. Une `Error` n'est pas une `Exception`.

**Un moteur vide répond `200 OK`.** Déploiement vert, recherche morte.

**Le plafond `maxTotalHits` promet des pages qu'il ne sert pas.** Mesuré le 2026-09-07 sur une
instance 1.53.1, avec des index fabriqués pour l'occasion.

Le réglage vaut **1 000 par défaut** chez Meilisearch ; le module l'écrit désormais lui-même, avec la même
valeur par défaut, surchargeable par `meilifacets.engine.reachable_hits`. Ce qu'il borne est la **profondeur de pagination**, pas la recherche :

| Ce qui est mesuré | Résultat |
| --- | --- |
| `facetDistribution` sur 2 500 documents | `{a: 1500, b: 1000}` — **exact**, bien au-delà du plafond |
| Filtre `brand = a` sur 1 500 documents | `totalHits: 1500` — **exact** |
| `totalHits` / `totalPages` sur 1 570 documents | 1 570 et 157 — **non plafonnés** |
| Pages réellement servies, 10 par page | **1 à 100**. De 101 à 157 : `200` avec **zéro résultat** |

**Facettes et filtres ne sont donc jamais faux ; la pagination l'est.** Le moteur annonce 157 pages
et en refuse 57 — il ne se tait pas, il se contredit. Un catalogue de 1 570 produits a un tiers de
ses fiches hors d'atteinte par la pagination.

⚠️ Le constat de l'audit du 2026-09-04 disait l'inverse : « `estimatedTotalHits` n'est pas un total,
et le moteur plafonne à 1 000 ». Sur cette version, `totalHits` est exact et c'est la pagination qui
ment.

**Relever le plafond ne coûte rien.** Mesuré sur 20 000 documents, moyenne de 10 requêtes :

| | plafond 1 000 | plafond 20 000 |
| --- | --- | --- |
| Page 1 | 1 ms | **0 ms** |
| Page 62 (990ᵉ résultat) | 10 ms | **11 ms** |
| Page 1200 (19 200ᵉ résultat) | interdite | **181 ms** |

Le réglage **autorise** un travail coûteux, il ne le provoque pas : à profondeur égale le prix est
identique. Ce qui coûte, c'est d'aller loin — 181 ms au 19 200ᵉ résultat contre 0 ms au premier. Et
c'est un réglage d'index, donc **aucun aller-retour supplémentaire** dans aucun cas.

**`distinct` ne déduplique pas les distributions de facettes.** Vérifié le 2 septembre 2026 sur
une instance 1.53.1, avec cinq documents fictifs représentant des variations :

| Produit | Variations |
| --- | --- |
| 100 | 50 ml à 10 €, 100 ml à 20 € |
| 200 | 50 ml à 12 €, 50 ml à 14 € |
| 300 | 30 ml à 25 € |

```
facets sans distinct :  { "100ml": 1, "30ml": 1, "50ml": 3 }
facets avec distinct :  { "100ml": 1, "30ml": 1, "50ml": 3 }   ← identique
```

Le produit 200 a deux variations en 50 ml, il est donc compté deux fois : la facette affiche
« 50 ml (3) » pour deux produits seulement. **Le compteur est faux dès qu'un produit possède
plusieurs variations partageant la même valeur de l'attribut facetté** — typiquement plusieurs
teintes au même format. Rien d'autre n'est faux : la liste des produits derrière ce filtre est
correcte.

Ce que le même test confirme, en revanche :

| Requête | Résultat | Lecture |
| --- | --- | --- |
| `distinct: product_id` | `100-A`, `200-C`, `300-E` | un document par produit |
| `prix < 15` + distinct | `100-A` (10 €), `200-C` (12 €) | le produit sort avec **la variation qui correspond** |
| `contenance = 100ml ET prix < 15` | aucun résultat | pas de faux positif |
| `estimatedTotalHits` sous distinct | 3 au lieu de 5 | le **total** est dédupliqué, lui |

La dernière ligne ouvre la seule voie connue vers des compteurs exacts : une requête
`multi-search` portant une sous-requête par valeur de facette, chacune sous `distinct`, dont on
lit le total. Un aller-retour HTTP, mais N recherches côté moteur.

L'avant-dernière ligne est décisive pour la forme de l'index : indexer au produit avec des
tableaux de valeurs aurait renvoyé ce produit à tort, puisque les deux conditions auraient été
satisfaites par deux variations différentes. **Indexer à la variation préserve la corrélation
entre attributs d'une même déclinaison.**

Mesure toujours pas faite. Le catalogue compte désormais 8 produits variables, mais l'index est au produit :
aucune déclinaison n'y est un document. La mesure attend `D-g` (`prix.md`).

**Une facette plafonnait à cent valeurs avant que le module n'en voie une seule** (constaté le 2026-09-08).
`faceting.maxValuesPerFacet` vaut `100` par défaut chez Meilisearch ; le module l'écrit désormais, 1 000 par
défaut (`EngineLimits::DEFAULT_MAX_FACET_VALUES`, surchargeable par `meilifacets.engine.max_facet_values`). Le
piège subsiste sur un index qui n'a pas été réindexé depuis, ce que `EngineLimits::looksTruncated()` signale.
Sur une taxonomie de plusieurs centaines de termes, la distribution est donc tronquée aux cent
mieux comptées avant même que `Facet::$cap` ne s'applique, et une facette déclarée `cap: 200` en
rendra cent sans un mot. Vérifié le 2026-09-08 sur l'index du projet :
`{"maxValuesPerFacet":100,"sortFacetValuesBy":{"*":"count"}}`.

Ce n'est visible sur aucun catalogue de démonstration — `pa_contenance` remonte 24 valeurs — et
c'est ce qui le rend piégeux : le jour où ça mord, rien dans le code du module ne l'explique.

## Relevés de l'audit du 2026-09-04

Points rapportés par une revue externe du lot 3b, vérifiés ou marqués comme non vérifiés.

**Varnish protège la mauvaise moitié de l'audience.** `vcl_recv` fait `return (pass)` dès qu'un
cookie `wordpress_`, `wp-settings-`, `woocommerce_(cart|session)` ou `wp_woocommerce_session` est
présent. Sur un site marchand, **tout visiteur ayant touché au panier paie un rendu PHP complet à
chaque URL filtrée** : « Varnish cache 180 s » ne couvre pas le public qui convertit.

**Le premier appel du navigateur au moteur coûte un préflight.** `MEILI_PUBLIC_URL` est une
seconde origine (port distinct), donc pas de mutualisation de connexion avec la page ; et le
client envoie `Content-Type: application/json` **et** `Authorization`, ce qui rend la requête non
simple au sens CORS. Sur mobile, le premier filtre paie DNS + TCP + TLS + `OPTIONS`, soit 500 ms
à 1 s, contre 1 à 10 ms de travail moteur. Le levier — `preconnect` et une requête de chauffe à
l'`idle` — vaut plus que tout arbitrage sur le poids du markup. Depuis, le module émet un `preconnect` vers
l'origine du moteur sur les pages de listing (`Preconnect`) ; la requête de chauffe n'existe pas, et le
préflight `OPTIONS` reste à payer au premier filtre.

**`estimatedTotalHits` n'est pas un total, et le moteur plafonne à 1000.** ⚠️ Démenti plus haut, mesuré le
2026-09-07 : `totalHits` est exact, c'est la profondeur de pagination qui plafonne ; le module pagine en
`page`/`hitsPerPage`. `pagination.maxTotalHits`
vaut 1000 par défaut : au-delà, la pagination s'arrête sans le dire. Passer à `page`/`hitsPerPage`
donne `totalHits` et `totalPages` exhaustifs.

**Une promotion qui expire réindexe, si la file avance.** `wc_scheduled_sales()` et l'action
`wc_product_end_scheduled_sale` passent par `wc_apply_sale_state_for_product()`, qui écrit `_price` par
`update_post_meta()` (`wc-product-functions.php:647`) : MeiliScout l'entend sur `updated_post_meta`. Condition :
la file Action Scheduler doit avancer (« Action Scheduler n'avance que sur une requête d'admin »). L'audit du
2026-09-04 affirmait l'inverse ; le code installé (WooCommerce 11.0.1) le dément.

**Non vérifié, contrairement à ce que l'audit avançait : les brouillons ne fuient pas.**
`PostIndexable::getItems()` demande bien `'post_status' => 'any'`, mais le test a montré
l'inverse : quatre produits créés en `draft`, `pending`, `private` et `future`, réindexés
complètement puis sauvegardés pour déclencher l'indexation temps réel, **n'entrent dans l'index ni
par l'un ni par l'autre chemin** — l'index ne contient que les 38 documents publiés. Le risque
théorique demeure, puisque rien dans le module ne le garantit ; un tenant token Meilisearch
(`searchRules` imposant `post_status = "publish"`) le fermerait pour de bon.

**Le markup d'un prix change selon le type de produit, et une liste blanche établie sur un seul
cas en supprime une partie en silence.** Mesuré le 2026-09-04 sur quatre produits fabriqués pour
l'occasion, le catalogue local n'ayant ni variable ni promo :

| Produit | `get_price_html()` ajoute |
| --- | --- |
| simple | `class`, `translate="no"` sur le symbole |
| **promo** | `<del aria-hidden="true">`, `<ins aria-hidden="true">`, un `<span class="screen-reader-text">` |
| **variable** | des `<span aria-hidden="true">` autour de la fourchette, plus le `screen-reader-text` |
| gratuit | comme le simple |

`aria-hidden` n'est pas décoratif : WooCommerce marque ainsi le prix **visuel** qu'il double d'un
texte pour lecteur d'écran. Le retirer fait annoncer le prix deux fois. Une première version de
`PriceMarkup::ALLOWED` l'omettait — les deux seuls cas cassés étaient précisément promo et
variable, ceux que le catalogue ne contient pas.

Conséquence retenue le 2026-09-04 : **le prix n'est pas filtré du tout.** Une liste blanche
défendrait contre un scénario où l'adversaire écrit déjà dans l'index — ce qui exige la clé
maître, jamais exposée, et lui permet bien pire. En échange elle casse du markup légitime, comme
ci-dessus, et recassera à la prochaine version de WooCommerce ou au premier plugin branché sur
`woocommerce_get_price_html`. Cela contredisait aussi la décision du lot 3a : on laisse à
WooCommerce toute la logique du prix, formatage compris.

*Renversé le 2026-12-02* (`decisions.md`, « Markup du prix » ; `R-26`) : le prix est reconstruit sur liste blanche au
serveur et au navigateur. Le tableau ci-dessus est ce que cette liste doit laisser passer.

Le tableau ci-dessus reste utile à qui serait tenté de refiltrer : la liste devrait alors
comporter `aria-hidden`, et être vérifiée sur les quatre types.

## Chaîne de diagnostic

Trois maillons sur quatre échouent sans lever d'exception.

| Maillon | Symptôme | Exception levée |
| --- | --- | --- |
| Schéma → settings d'index | facette absente, `400 invalid_search_filter` | oui, mais souvent avalée |
| Settings → documents | facette affichée, toujours vide | non |
| MeiliScout → contenu indexé | zéro résultat, page vide | non (`200 OK`) |
| Requête → rendu | résultats incohérents avec le catalogue | non |

L'`ApiException` du SDK porte `errorCode`, `errorType` et `errorLink` — ce dernier pointe vers
la page de documentation exacte. Les écraser détruit l'information la plus utile.

## Rendu des cartes

**`hidden` n'a aucune spécificité, le module la défend lui-même.** Les valeurs de facettes repliées, les
messages et les panneaux sont masqués par cet attribut (une image ou un prix absents ne sont plus dans le DOM,
`R-203`) : une seule règle
`.meilifacetsCardImage { display: block }` dans une feuille du thème les ferait tous réapparaître.

La contre-règle vit dans la feuille du module,
`resources/assets/css/meilifacets.css`, restreinte à ses propres classes **et** à `[data-meili]`, que conserve
une vue surchargée par le thème (`decisions.md`, « Défense de `hidden` ») :

```css
[class^="meilifacets"][hidden],
[class*=" meilifacets"][hidden],
[data-meili][hidden] { display: none !important; }
```

Elle est plus spécifique (0,2,0) qu'une règle de classe (0,1,0), donc elle gagne même face à un
`!important` du thème — vérifié en navigateur : un nœud masqué reste à `display: none` après
injection de `.meilifacetsCardPrice { display: block !important }`. Et son sélecteur ne touche pas
les `[hidden]` du thème, qui a les siens (`.site-panel[hidden]`, `.site-drawer[hidden]`).

⚠️ **`Modules/` est hors du docroot** : la feuille n'est servie qu'une fois publiée dans
`public/modules/meilifacets/` (voir [installation.md](installation.md)). `ClientStylesheet` ne l'inscrit
que si le fichier existe, donc une publication oubliée ne produit pas de 404 — elle produit des
nœuds `hidden` visibles à l'écran, ce qui se voit tout de suite. Le module n'écrit jamais dans
`public/` à l'exécution.

**Une image sans URL n'est plus dans le DOM** (`R-203`) : la carte rendue l'omet, le client la retire d'un
clone. Le `<template>` garde un `<img>` sans `src` : inerte dans un `<template>`, il ne demande rien. Le GIF
transparent de `CardImage::BLANK`, qui évitait à un `<img src="">` visible de demander la page courante, n'a plus
d'usage et a été retiré.

> Corrigé le 2026-09-04. Ce passage justifiait ces règles par `ResolvedListing::slots()`, qui
> rendait une page pleine d'emplacements vides pour qu'Alpine n'ait jamais à créer un nœud. Ce
> pool a été retiré : la grille ne rend que ses résultats, et les cartes sont clonées depuis un
> `<template>` rendu par le même composant Blade. Les deux règles restent nécessaires pour les images et les prix absents.

**Les dimensions viennent de l'index, pas du rendu.** `DefaultCardProjector` stocke
`image_width`/`image_height` avec l'URL, pour que la carte réserve sa place avant même que la
feuille de style soit chargée. Un document indexé avant ce changement ne les porte pas : les
attributs sont alors omis plutôt que devinés, et le CLS revient jusqu'à la réindexation
(`ddev wp meiliscout index --clear`). Le repli n'est pas une valeur par défaut arbitraire —
mentir au navigateur sur la taille provoque exactement le décalage qu'on veut éviter.

**Le prix est le seul champ écrit en HTML.** La vue l'imprime sans échappement (`{{ $price }}`, un `Htmlable`) :
`CardBinding::price()` le reconstruit donc sur liste blanche (`View\PriceMarkup`), comme le navigateur
(`results/price-markup.ts`). Un élément ajouté à l'une des deux listes s'ajoute à l'autre, avec son cas dans
`tests/price-markup-cases.json`. La liste ne doit contenir ni élément à texte brut, ni contenu étranger, ni élément de
tableau : la sortie est relue par le navigateur (`R-26`).

**Les classes CSS du module sont en camelCase** (`meilifacetsCardImage`), pas en BEM kebab-case
comme celles du thème du projet de test (`site-product-card`). Choix assumé du projet, appliqué à
tous les composants du module : ne pas réintroduire de tiret en ajoutant une vue.

## Un filtre de MeiliScout ne peut pas être posé avant son plugin

MeiliScout est un **plugin WordPress** : son `plugin.php` construit son application au moment de
l'inclusion, pendant le chargement des plugins. Le module, lui, enregistre ses `#[Filter]` par la
découverte d'attributs de Pollora, qui vient **après** — vérifié : `add_filter` existe déjà quand le
provider du module démarre, donc WordPress et ses plugins sont chargés.

Conséquence : **tout ce que MeiliScout résout dans un constructeur est résolu avant nous.** Ce fut
le cas de l'indexable utilisé par l'indexation à l'unité (`R-79`), avec pour effet que chaque
enregistrement d'article réécrivait les réglages d'index sans les nôtres — facettes filtrables et
`metas._price` compris, donc listing vide jusqu'à la réindexation suivante.

Corrigé en amont le 2026-09-08 : la résolution est devenue paresseuse. La règle reste vraie pour la
suite — **ne jamais supposer qu'un filtre du module est en place quand MeiliScout construit ses
objets**. Ce qui doit être substituable chez lui doit l'être au premier usage, pas à la
construction.

## MeiliScout est une dépendance du module, installée en plugin par le projet

`Modules/MeiliFacets/composer.json` requiert `amphibee/meiliscout`, et le `merge-plugin` du projet
inclut `Modules/*/composer.json` : la dépendance remonte donc au projet, qui l'installe en
`type: wordpress-plugin` vers `public/content/plugins/meiliscout` grâce à ses `installer-paths`.

Ce répertoire est ignoré par git **parce que c'est une sortie de Composer**. Ne pas le lire comme une
installation manuelle, et surtout **ne rien y corriger à la main** : le correctif se fait dans le
dépôt amont, puis `composer update amphibee/meiliscout` le rapatrie et fige la référence dans la
`composer.lock` du projet.

## Deux colonnes de date dans Action Scheduler

La table `actionscheduler_actions` porte `scheduled_date_local` **et** `scheduled_date_gmt`. Les
métadonnées de WooCommerce, elles, sont des horodatages **UTC** — `_sale_price_dates_from`,
`_sale_price_dates_to`, et tout ce que `set_date_prop()` écrit (`abstract-wc-data.php` : un nombre
est traité comme UTC, une chaîne comme heure locale du site puis convertie).

Comparer `scheduled_date_local` à l'une de ces métadonnées fait apparaître un décalage qui n'existe
pas : il vaut exactement le décalage du site. Constaté le 2026-09-09 en cadrant `prix.md` — **2
heures annoncées, 0 seconde réelles**, sur un site en UTC+2. La conclusion fausse qui en découlait :
« il existe une fenêtre où `is_on_sale()` dit oui mais `_price` vaut encore le prix normal ».
WooCommerce planifie en réalité la bascule à la borne exacte.

Corollaire pour l'admin : une promo « du 14 » commence à **minuit heure du site**, pas à minuit UTC —
la boîte à métadonnées force `Y-m-d 00:00:00` et `Y-m-d 23:59:59` en heure locale avant conversion.

## Changer `filterable()` ou `sortable()` sans repousser les réglages casse le listing

Les attributs filtrables et triables sont un **réglage de l'index**, pas une propriété du document.
Modifier `IndexAttributes` ne suffit donc pas : tant que les réglages ne sont pas repoussés,
Meilisearch refuse la requête — `Attribute \`price.min\` is not sortable` — `ResolvedListing` attrape
l'échec, et le visiteur reçoit la vue « indisponible » **à la place de tout le listing**.

Constaté le 2026-09-15 en changeant les tris de prix : réindexation faite *avant* le changement de
`sortable()`, donc page vide et aucune erreur visible côté serveur. `wp meiliscout index` repousse les
réglages en même temps que les documents ; une sauvegarde de produit aussi, depuis le correctif de `R-79`
(`AbstractSingleIndexer.php:178`, `:262`) — mais rien ne garantit qu'un produit soit enregistré entre la mise
en production et la première visite.

**Corollaire de déploiement** : livrer un lot qui touche `filterable()` ou `sortable()` **impose une
réindexation**, sans quoi la boutique perd son listing en silence. À écrire dans la note de version.

## Lire le prix d'une carte avec une expression régulière conclut de travers

`card.price` porte le HTML de `get_price_html()`. Pour un produit en promotion il contient **deux**
montants — l'ancien barré et le nouveau — et pour un produit variable une **fourchette**. Prendre le
premier nombre, ou le plus grand, donne le prix barré : trois vérifications de tri ont conclu à un
désordre inexistant le 2026-09-15 avant qu'un parcours du DOM ne rétablisse les faits.

Vérifier un tri se fait contre l'index (`facetStats`, un filtre sur la valeur), jamais contre le
rendu.


## Action Scheduler n'avance que sur une requête d'admin

`ActionScheduler_QueueRunner::maybe_dispatch_async_request()` teste `is_admin()`
(`ActionScheduler_QueueRunner.php:141`) avant de lancer son runner asynchrone. WP-Cron est le seul
autre chemin, et **Pollora le désactive en dur** — `Constant::queue('DISABLE_WP_CRON', true)`,
`Bootstrap.php:336`, sans condition et sur tous les environnements, sans rien mettre à la place.
Conséquence, mesurée le 2026-09-15 : **six visites de `/boutique` laissent une action `pending`**,
un seul appel à `admin-ajax.php` la termine.

Ce n'est donc pas une particularité du poste de développement : c'est le comportement par défaut de
tout site Pollora. Il faut un cron système sur `wp-cron.php`, ou le lancer à la main — voir
`configuration.md`, « Le cron doit tourner ». Arbitré par Louis le 2026-09-15 : la préprod a bien un
cron actif, le local se lance à la main, et l'exigence est écrite dans la documentation.

Deux corollaires :

- **Vérifier une bascule programmée en visitant le front ne prouve rien.** Il faut une requête
  d'admin — `admin-ajax.php` suffit, même déconnecté — ou `wp action-scheduler run`, qui n'emprunte
  pas le même chemin (voir ci-dessous).
- **Le runner réel passe par `admin-ajax.php`, donc `DOING_AJAX` est vrai** pendant tout ce qu'il
  exécute. Un code qui se protège de « l'AJAX » se protège donc aussi de la file. C'est `R-112`, fermé le
  2026-09-15 : MeiliScout ne teste plus `DOING_AJAX` (`SingleIndexingServiceProvider.php:373-399`).
  `wp action-scheduler run` ne reproduit **pas** ce contexte : un test qui passe en WP-CLI ne dit
  rien du comportement en production.

Et `wp cron event list` ne montre rien de tout cela : `woocommerce_scheduled_sales` est planifié
par `as_schedule_recurring_action()` (`class-woocommerce.php:1709`), pas par WP-Cron —
`wp_next_scheduled('woocommerce_scheduled_sales')` répond `false` sur un site où la promo bascule
très bien. La file se lit dans `actionscheduler_actions`.

## `module:publish-config MeiliFacets --force` détruit la configuration du projet

La commande existe et vise bien `config/meilifacets.php` :

```
$ ddev exec php artisan module:publish-config MeiliFacets
   INFO  Publishing [config] assets.
  File [config/meilifacets.php] already exists ....................... SKIPPED
```

Sans `--force` elle ne fait rien, puisque le fichier existe. **Avec `--force`, elle l'écrase par
`Modules/MeiliFacets/config/config.php`** — qui ne contient que `['name' => 'MeiliFacets']`. Le
projet perdrait `browser`, `apply_mode`, `url_parameters` et `query_parameters` d'un coup, sans
avertissement.

C'est la conséquence directe de la règle inverse, écrite en tête de `config/config.php` : **une clé
déclarée là ne peut pas être surchargée par le projet**, parce que la fusion de nwidart fait gagner
le module. Les réglages surchargeables sont donc lus avec leur défaut **là où ils sont lus** — un provider, ou
`#[Config]` sur un constructeur —, et
documentés dans `configuration.md` — jamais déclarés dans `config/config.php`.

Autrement dit, il n'y a **rien à publier** : `config/meilifacets.php` côté projet n'est pas une
copie du fichier du module, c'est un fichier que le projet écrit lui-même, dont le module ne connaît
aucune clé à l'avance. La commande n'a pas d'usage ici, et son `--force` est un piège.

## En local, réécrire un fichier du module pendant une requête fait disparaître le listing

En mode debug (`APP_DEBUG=true`), Pollora n'a pas de cache de découverte (`NullDiscoverCacheDriver`,
`DiscoveryCacheManager::resolveCacheDriver()`) : chaque requête rescanne `Modules/MeiliFacets/app`. Une requête qui
tombe pendant qu'un fichier est réécrit sur place lit un fichier incomplet, ne trouve pas `ProductListing`, et la page
répond 500 avec `Name the listing: none is declared` — sans exception rapportée avant. **Reproduit le 2026-10-08**
(`R-222`) : `ProductListing.php` réécrit à l'identique en boucle, 35 réponses 500 sur 40 requêtes. Sans réécriture,
120 requêtes pendant une suite `Modules` complète : toutes en 200.

Conséquence : une erreur isolée de ce type pendant qu'on édite le module n'est pas une régression — la rejouer à
fichiers immobiles avant de chercher plus loin. En production (debug coupé), la découverte est mise en cache et le
code n'est pas réécrit sous le trafic.


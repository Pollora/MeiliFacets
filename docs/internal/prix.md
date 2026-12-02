# Filtrer par prix — cadrage

Document de cadrage pour `R-43` (fermé le 2026-09-15) et `Q-08`. Les §§ 1 à 4 décrivent ce qui a été mesuré
sur le catalogue de recette, mis à jour le 2026-09-22 où l'état a changé ; les décisions prises sont au § 5.

---

## 1. Ce qui existe aujourd'hui, vérifié

**Dans l'index** — réglages relevés sur `posts` le 2026-09-22 :

```
filterable : metas._price, metas._stock_status, price.min, price.max, price.onsale
sortable   : price.min, price.max, post_date, post_title
displayed  : ID, card
```

Le module filtre et trie sur `price.*`, plus sur `metas._price`, qui ne porte que le prix le plus bas d'un
variable. `metas._price` reste numérique : `metas._price >= 40 AND metas._price <= 70` rendait 9 résultats le
2026-09-09.
La note de `ProductMeta.php` (« `_price` is stored as a number, so range filters need no typed
projection ») est donc exacte.

**Dans la carte** — `WooCommerceCardProjector` projette `get_price_html()`, c'est-à-dire du **HTML
figé au moment de l'indexation** (`decisions.md`, « Carte produit »). Ce n'est pas un nombre : la carte affiche ce
que WooCommerce affichait ce jour-là.

**Ce qui n'existe pas** : aucune facette de disponibilité (`D-f`). `_sale_price` et ses dates sont dans les
`metas` du document, mais ni filtrables ni triables ; l'état « en promotion » est indexé en drapeau,
`price.onsale`.

---

## 2. Ce que fait WooCommerce, à lire avant de concevoir

Il ne filtre **pas par tranches**. Il filtre par **min/max**, via `?min_price=&max_price=`, et sa
clause est un test de **chevauchement d'intervalles** (`class-wc-query.php:815`) :

```sql
AND NOT (%f < wc_product_meta_lookup.min_price OR %f > wc_product_meta_lookup.max_price)
```

Deux conséquences :

- il compare à l'**intervalle** du produit (`min_price`/`max_price` de la table de correspondance),
  jamais à un prix unique — parce qu'un produit peut couvrir une plage ;
- son widget dimensionne son curseur avec `SELECT MIN(min_price), MAX(max_price)` **sur l'ensemble
  filtré** (`class-wc-widget-price-filter.php:176`). L'équivalent Meilisearch est `facetStats`, que
  le module demande pour borner son curseur (`D-c`).

### Comment il calcule `min_price` et `max_price`

Lu dans `class-wc-product-data-store-cpt.php:2491-2505` — c'est plus simple qu'on ne l'imagine :

```php
$price_meta = (array) get_post_meta( $id, '_price', false );   // toutes les lignes
'min_price' => reset( $price_meta ),
'max_price' => end( $price_meta ),
'onsale'    => $sale_price && $price === $sale_price ? 1 : 0,
```

C'est valide parce que `sync_price()` (`class-wc-product-variable-data-store-cpt.php:883`) écrit les
prix des **enfants visibles**, dédoublonnés et **triés numériquement**, une ligne `_price` par prix
distinct. Le cœur le dit dans un commentaire : « *To allow sorting and filtering by multiple values,
we have no choice but to store child prices in this manner.* »

Deux conséquences fidèles :

- **`min_price`/`max_price` ne sont pas une agrégation savante**, c'est la première et la dernière
  ligne d'un tableau trié. Le port est direct ;
- **`onsale` est un drapeau figé** dans la table, calculé `_sale_price && _price === _sale_price` —
  **jamais depuis les dates**. La couche de filtrage de WooCommerce gèle donc l'état promotionnel
  exactement comme un index le ferait, et le rafraîchit quand `_price` bascule.

### Chevauchement, pas « une valeur dans la plage »

La distinction est fine et elle décide du résultat. Sur un produit `[10, 100]` filtré 40–70 :

| approche | résultat |
| --- | --- |
| WooCommerce — chevauchement `NOT (70 < 10 OR 40 > 100)` | **trouvé** |
| indexer le tableau des prix et tester « une valeur dans 40–70 » | **absent** |

Indexer le tableau reproduirait l'astuce *MySQL* de WooCommerce, pas sa *sémantique*. Être fidèle
veut dire : deux champs, et un test de chevauchement.

Il **retire la taxe** des bornes saisies quand la boutique affiche TTC et que les prix sont stockés
HT (`class-wc-query.php:800-810`). Le module, lui, indexe le prix affiché et ne convertit rien au filtrage
(`D-e`, 2026-09-22). Dormant ici — la boutique de recette a les taxes désactivées, prix stockés HT,
affichage HT.

> Proposer « une facette de tranches de prix », comme le fait `R-43`, reviendrait à inventer une
> forme que la plateforme résout autrement. C'est le travers de `MeasureOrder` (`R-81`).

---

## 3. Les cas, et ce qui casse

Catalogue de recette : **64 simples, 8 variables, 2 groupés, 2 externes**.

| cas | état | ce qui se passe |
| --- | --- | --- |
| **produit simple, prix fixe** | ✅ | `price.min = price.max` = le prix affiché ; filtre et tri portent sur `price.*` |
| **produit variable** | ✅ | la fourchette de sa carte (`get_variation_prices(true)`) ; `metas._price` ne porte toujours que le plus bas, le module ne s'en sert plus |
| **produit groupé** | ✅ | min et max de ses enfants visibles, un enfant sans prix sauté comme sur la carte ; rien si aucun n'a de prix |
| **produit externe** | ✅ | un seul prix, rien de particulier |
| **promo en cours** | ✅ | prix promo dans `price.*` ; « Promotions » filtre sur `price.onsale` (`D-d` amendé, `R-130`) |
| **promo planifiée** | ⚠️ | voir § 4 |
| **promo terminée** | ⚠️ | voir § 4 |
| **taxes** | ✅ | le prix indexé est le prix affiché, calculé par WooCommerce à l'indexation (`D-e`, `R-146`) ; dormant ici (taxes désactivées) |
| **prix à 0** | ✅ | 1 produit (#410) ; les bornes partent de `floor(min)` de `facetStats`, soit 0 |
| **prix absent** | ⚠️ | aucun aujourd'hui, mais `metas._price >= x` **exclut tout document sans le champ** — le piège déjà connu du module. Un prix **vidé** n'est pas absent : WooCommerce écrit `_price = ''` (admin, API REST, import CSV), que le module projetait à 0 jusqu'à `R-148`. Depuis `R-146`, un simple ou un externe dont `get_price()` vaut `''` n'a pas de `price` — une ligne `null` y étant ramenée par `wc_format_decimal()` ; un variable ignore la déclinaison vidée, un groupé l'enfant vidé, comme leur carte (`D-e`) ; un groupé sans aucun enfant à prix n'a pas de `price`. Le filtre du module porte sur `price.min`/`price.max`, pas sur `metas._price` |
| **hors catalogue** | ✅ | 2 produits (#370 `hidden`, #439 `search`) sont **dans l'index** mais absents du listing : le filtre de base les écarte ; #400, exclu de la recherche seulement, y reste. `facetStats` les compterait si on ne lui passait pas ce filtre |
| **stock d'une variation** | ❌ | voir § 4 bis |

**La preuve du défaut variable/groupé**, sur le produit #416 « Sérum Hydratant » dont la base porte
`_price = [28.00, 35.20, 62.00]` :

```
metas._price = 28                          →  #416 trouvé
metas._price = 62                          →  #416 ABSENT
metas._price = 35.2                        →  #416 ABSENT
metas._price >= 40 AND metas._price <= 70   →  #416 ABSENT
```

Sur `metas._price`, un visiteur filtrant 40–70 € ne verrait pas un produit vendu de 28 à 62 € : c'est ce qui a
imposé `price.min`/`price.max` (`D-b`). Avec eux, #416 est trouvé (mesuré le 2026-09-22).

---

## 4. Les promotions planifiées — ce qui est vrai et ce qui ne l'est pas

**L'inquiétude de départ** : une promo définie aujourd'hui pour dans deux jours ne s'afficherait
jamais, faute d'être indexée.

**Ce que la mesure dit** : la chaîne existe et fonctionne.

- WooCommerce planifie un événement **par produit** dans Action Scheduler. Relevé en base :
  `wc_product_start_scheduled_sale` le **2026-09-14 13:27**, `wc_product_end_scheduled_sale` le
  **2026-10-14** — exactement la fenêtre du produit #361 ;
- le balai quotidien `woocommerce_scheduled_sales` tourne : `complete` les 05, 07 et 08/09,
  `pending` le 09/09. (Il n'est **pas** dans le cron WP — `wp cron event list` ne le montre pas,
  c'est Action Scheduler qui le porte. Chercher au mauvais endroit fait conclure à tort qu'il
  n'existe pas.) ;
- à la bascule, `wc_apply_sale_state_for_product()` appelle `save()` — qui, pour ce seul changement de prix,
  ne passe pas par `wp_update_post()` et ne déclenche donc pas `save_post` —, puis écrit `_price` à la main
  (`wc-product-functions.php:638`, `:647`) : c'est ce `updated_post_meta`, écouté par MeiliScout
  (`SingleIndexingServiceProvider:98`), qui réindexe. **L'indexation suit donc la bascule.**

**Vérifié sur un cas réel passé** : #362 « Huile de nuit », promo terminée le 2026-08-25.
`_price` est revenu à `46.00`, et l'index affiche `46,00 €`. La bascule de fin a bien eu lieu et a
bien réindexé.

⚠️ **Démenti mesuré le 2026-09-15.** La promo de #361 devait s'ouvrir la veille. Constaté :

```
wc_product_start_scheduled_sale   pending   2026-09-14 13:27:02   ← échéance passée
_price = 34.00   _sale_price = 25.50   is_on_sale() = OUI
index : 34,00 €
```

La bascule **n'a pas eu lieu**, et l'action est toujours en attente plus de 24 h après. Cause, sur cet
environnement : `DISABLE_WP_CRON` vaut `true` et `action_scheduler_run_queue` est **absent** du cron
WP. Dernière exécution le 2026-09-09 ; **15 actions en retard**.

Ce n'est pas un défaut du module, c'est une panne d'ordonnanceur — mais elle démontre ce que la suite
de ce paragraphe affirmait trop vite. **Rien ne garantit la bascule.** Et pendant qu'elle manque,
**WooCommerce est incohérent avec lui-même** : la fiche produit affiche le badge et le prix barré
(`is_on_sale()`, calculé à la volée), tandis que le panier, le tri et le filtre facturent 34 € (`_price`,
figé). Le listing, lui, est d'accord avec le panier.

**Conséquence pour la conception** : suivre `_price` et le drapeau figé, c'est être d'accord avec ce
qui sera facturé. Suivre les dates, c'est être d'accord avec le badge — donc promettre une remise que
le panier n'applique pas. La première divergence est visible et sans conséquence financière ; la
seconde est un litige.

**À faire côté exploitation, indépendamment du module** : un vrai cron système sur
`action_scheduler_run_queue`, ou WP-Cron réactivé. Sans lui, les promos planifiées attendent la première
requête d'administration — une visite du front ne fait pas avancer la file —, dans le listing comme dans le
panier.

**Donc, en une phrase** : quand la bascule a lieu, l'affichage se corrige tout seul. Ce qui manque
n'est pas la fraîcheur : le prix promo et ses dates sont dans les `metas`, mais ni filtrables ni triables —
pas de tri sur la remise, pas de filtre « promos qui commencent bientôt ». L'état « en promotion » est indexé
en drapeau (`price.onsale`) et proposé comme option « Promotions » du tri (`D-d` amendé).

**Les risques résiduels, réels mais différents :**

1. **Action Scheduler dépend des requêtes d'administration, pas des visites.** Sans cron système, la
   bascule attend le premier passage d'un admin. WooCommerce a le même retard que le listing — ils ne divergent pas, ils attendent
   ensemble.
2. **La carte est du HTML figé.** Tout ce qui change un prix sans passer par `save()` laisse la carte
   périmée. À inventorier : un changement de devise, une remise par rôle, un import direct en base.
3. **Un prix affiché par rôle ou par géolocalisation devient impossible** — déjà consigné
   (`decisions.md`, « Dettes »), le prix étant formaté à l'indexation.

---

## 4 bis. Le stock d'une variation — le cas le plus concret

`pa_contenance`, **l'une des trois facettes en production**, pilote les variations. Le produit #416 :

```
parent #416   stock = instock    _price indexé = 28.00
  variation 15ml   28.00   instock
  variation 30ml   35.20   instock
  variation 50ml   62.00   OUTOFSTOCK
```

Le module indexe le `_stock_status` du **parent**. Donc un visiteur qui filtre sur « 50ml » voit ce
produit, et une future case « en stock » le montrerait disponible — alors que le 50ml qu'il vient de
demander est en rupture.

C'est la bonne pratique que la littérature nomme explicitement : *« A jacket may appear when a
shopper filters by "size medium" even if every medium jacket has sold out. To avoid this,
variant-level stock data needs to feed into the facets alongside the product data. »*

**Mesuré : 2 produits en stock portent 2 variations indisponibles.** Peu, mais le mécanisme est là et
la facette concernée est déjà livrée.

Corollaire : **une case « en stock » n'est pas gratuite**, contrairement à ce que je disais en
séance. Elle l'est pour les 64 produits simples ; elle ment pour les variables dès qu'elle croise une
facette de variation.

Et le stock a **trois** valeurs, pas deux : `instock 70 · outofstock 4 · onbackorder 2` — auxquelles
s'ajoute, relevé par Louis le 2026-09-09 et **différé**, le mode « gestion par quantité » :
`_manage_stock` à `yes` et `_stock` porteur d'un nombre, avec un seuil de rupture faible
(`woocommerce_notify_low_stock_amount` = 2) et une politique de réassort par produit
(`_backorders`). Mesuré ici : **1 produit** gère une quantité (3 en stock), aucun n'accepte le
réassort. Ni `_manage_stock`, ni `_stock`, ni `_backorders` ne sont filtrables : ils sont dans les `metas`,
mais seul `metas._stock_status` est déclaré filtrable. À reprendre quand la disponibilité sera le sujet ; ce document reste sur le prix. FacetWP
expose d'ailleurs les deux formes au choix — un facet « Stock Status » à deux valeurs qui range les
réassorts avec les disponibles, ou `_stock_status` à trois valeurs. C'est un choix de produit, pas
un détail technique. (`woocommerce_hide_out_of_stock_items` vaut `no` ici : rien n'est masqué en
amont.)

---

## 4 ter. Ce que font les autres

**FacetWP** — la référence du filtrage WooCommerce. Filtre le prix, le stock, l'état « en
promotion », et s'appuie sur `wc_product_meta_lookup`, la table plate que WooCommerce maintient avec
`min_price` et `max_price` **indexés par produit**, précisément pour qu'un filtre de plage soit un
`BETWEEN` sur des colonnes indexées.

**Algolia + WooCommerce** — un cas publié qui est notre défaut, mot pour mot : les pages catégorie
n'affichaient que le prix minimum des produits variables, parce que `min_price` et `max_price`
manquaient à l'index. Leur correctif :

- indexer `min_price` et `max_price` ;
- indexer `sale_start_date` et `sale_end_date` **plutôt qu'un drapeau `is_on_sale`**, et laisser le
  rendu calculer l'état promotionnel. **Recommandation écartée après lecture du cœur** — voir § 4
  quater : c'est un contournement d'un déclencheur cassé chez eux, et il produirait chez nous une
  divergence entre ce que le listing promet et ce que le panier applique ;
- ils ont buté sur « les promos planifiées ne déclenchaient pas de synchronisation Algolia ». Notre
  chaîne diffère : c'est `updated_post_meta`, et lui seul, qui fait suivre la bascule — WooCommerce écrit
  `_price` hors de `save()`. Cela ne tient qu'à ce hook-là.

**Deux détails d'implémentation qu'ils citent** et qui nous concernent : des décimales rognées
(`108.5` au lieu de `108.50`) et des prix invalides ou à zéro. Nous avons déjà un produit à 0 €.

**Elasticsearch** est cité pour ses agrégations, qui calculent des plages de prix dynamiques. C'est
l'équivalent de `facetStats` chez Meilisearch, que le module demande pour borner son curseur (`D-c`).

---

## 4 quater. Les fuseaux, et pourquoi « en promotion » doit rester un drapeau

**Les dates de promo sont stockées en horodatage UTC.** `set_date_prop()`
(`abstract-wc-data.php`) le dit : un nombre est traité comme UTC, une chaîne comme heure locale du
site puis convertie. L'admin force `Y-m-d 00:00:00` et `Y-m-d 23:59:59` **en heure locale**, donc
une promo « du 14 » commence à minuit heure du site, pas à minuit UTC.

WooCommerce planifie la bascule **exactement à la borne** de la promo — mesuré à 0 seconde d'écart.
Un piège de mesure guette qui vérifierait ce point : voir `pieges.md`, « Deux colonnes de date dans
Action Scheduler ».

**WooCommerce a deux mécanismes, et ils ne répondent pas à la même question :**

| | évalué | gouverne |
| --- | --- | --- |
| `is_on_sale()` | **à la volée**, `dates > time()`, UTC des deux côtés | le badge, le prix barré |
| `_price` et `onsale` de la table | **à la bascule** Action Scheduler | le panier, le tri, le filtre |

Le filtrage de WooCommerce s'appuie sur le **drapeau figé**, pas sur les dates. Donc un booléen
dérivé à l'indexation n'est pas un pis-aller : **c'est ce que fait la plateforme**. Il périme au même
rythme que `_price`, c'est-à-dire à la latence d'Action Scheduler près — la même que WooCommerce
s'impose à lui-même. Listing et boutique restent d'accord.

Indexer les dates et calculer au rendu ferait l'inverse : le listing annoncerait une remise avant que
`_price` n'ait basculé, donc **une remise que le panier n'appliquerait pas**. Et si le calcul était
fait dans le navigateur, il comparerait un horodatage UTC à une horloge locale, potentiellement
décalée.

---

## 4 quinquies. Recette de bout en bout, 2026-09-15

Le filtre a été confronté à la base, pas seulement au rendu.

**L'index dit la même chose que WooCommerce**, produit par produit. Quatre des huit produits variables du
catalogue, dont `metas._price` ne porte que le prix le plus bas — la raison d'être de
`price.min`/`price.max` :

```
 420 Crème de nuit     index 33.6 – 46.4    WooCommerce 33.60 – 46.40
 430 Eau de parfum     index 55   – 109     WooCommerce 55.00 – 109.00
 436 Gel douche        index 12   – 15.2    WooCommerce 12.00 – 15.20
 416 Sérum Hydratant   index 28   – 62      WooCommerce 28.00 – 62.00
```

**C'est bien le prix en vigueur qui est indexé**, pas le prix barré. Vingt et un produits portent un
`_sale_price` ; deux ont une fenêtre datée, l'une courante et l'autre expirée :

```
 361 Crème barrière  promo 25,50 € du 14/09 au 14/10, courante   index 25.5  onsale true
 362 Huile de nuit   promo 32,00 € du 06/07 au 25/08, expirée    index 46    onsale false
```

**Et le filtre répond en conséquence**, sur la boutique réelle :

```
361  fourchette 24–27 (le prix promo)          → trouvé
361  fourchette 33–35 (le prix barré)          → absent
362  fourchette 31–33 (l'ancien prix promo)    → absent
362  fourchette 45–47 (le prix courant)        → trouvé
416  fourchette 28–30 (déclinaison basse)      → trouvé
416  fourchette 60–64 (déclinaison haute)      → trouvé
416  fourchette 40–45 (entre les deux)         → trouvé   ← le chevauchement, voulu
416  fourchette 70–90 (au-delà)                → absent
```

**L'indexation en direct d'une bascule programmée ne marchait pas** le jour de la recette : le garde
`DOING_AJAX` de MeiliScout la refusait sous `admin-ajax.php` (`R-112`). Corrigé en amont le jour même. Reste la
condition que la file avance (§ 4).

## 5. Ce qui a été décidé

**D-a · La forme du filtre — ✅ tranché le 2026-09-15 : min/max, façon WooCommerce**, en réutilisant
`min_price`/`max_price`. On hérite du vocabulaire d'URL de la plateforme, une URL reste lisible par
un autre outil, et c'est ce que fait FacetWP. Les tranches auraient été une invention du module ;
elles restent constructibles au-dessus d'un min/max indexé, l'inverse est faux.

**D-b · Le préalable d'indexation — ✅ tranché le 2026-09-15 : dans le lot.** L'intervalle par produit
est indexé d'abord, puis le filtre est livré par-dessus. Le filtre est donc juste dès le premier jour,
pour les 76 produits. Livrer le filtre avant aurait été faux pour 10 d'entre eux **et silencieux** —
la forme exacte de défaut que `R-109` vient de coûter une matinée à débusquer.

**D-c · Les bornes du curseur — ✅ tranché le 2026-09-15 : `facetStats`.** L'équivalent exact du
`SELECT MIN()/MAX()` du widget natif, rendu par le moteur avec les résultats, sans requête
supplémentaire. Vérifié sur l'index réel avant de trancher :

```
tout le catalogue   →  { min: 0, max: 199 }
facets.product_brand = globex  →  { min: 9.5, max: 36 }   (10 produits)
```

Les bornes suivent donc le filtrage courant. L'ajouter touche `ListingSearch` et la description JSON.
À noter : `min: 0` est réel — un produit du catalogue est gratuit, le curseur doit l'accepter.

**D-d · La facette « en promotion » — ✅ tranché le 2026-09-15 : oui, dans ce lot, en drapeau.**
**Amendé le 2026-09-16** (`decisions.md`, « Promotions est une option du tri qui filtre ») : ni facette ni
`is_on_sale()` — une option « Promotions » du menu de tri, sur le prix réellement facturé ; 20 produits.
Le paragraphe ci-dessous est l'état du 2026-09-15.
Dérivé de `is_on_sale()` à l'indexation, à l'image de la colonne `onsale` de
`wc_product_meta_lookup` — pas les dates (§ 4 quater). Le coût marginal est faible puisque le lot
touche déjà l'indexation et impose une réindexation. 14 produits sont en promotion aujourd'hui.

⚠️ **Précision d'implémentation** : `_onsale` n'existe pas en base — la colonne `onsale` ne vit que
dans la table de correspondance. Comme `min_price` et `max_price`, c'est un champ **dérivé**, pas une
meta. Le module a déjà le mécanisme : `MeiliScoutBridge` ajoute `facets` et `card` par
`#[Filter('meiliscout/post/document')]`, dont le docblock note qu'il « runs inside
`formatForIndexing()`, so it applies on every indexing path » — exactement la garantie que `R-109` a
restaurée. Étendre `ProductMeta` serait le mauvais outil : il mappe des clés de meta réelles.

**D-i · Où vivent les champs dérivés — ✅ tranché le 2026-09-15 : sous un champ `price` du module.**

```json
{
  "ID": 416,
  "card":   { "title": "…", "price": "<del>…" },
  "facets": { "product_cat": ["…"] },
  "metas":  { "_price": 28, "_stock_status": "instock" },
  "price":  { "min": 28, "max": 62, "onsale": false }
}
```

Le module possède déjà `card` et `facets`, posés par ses propres filtres ; `price` les rejoint. Trois
valeurs calculées qui se présenteraient comme des metas tromperaient le prochain lecteur — aucune
n'existe dans `postmeta`. Et la racine du document appartient à MeiliScout (`url`, `terms`) : y poser
des champs exposerait à une collision avec un nom futur du paquet amont.

Le filtre s'écrit alors `price.min <= :max AND price.max >= :min`, la transposition directe du
`NOT (max_saisi < min_produit OR min_saisi > max_produit)` de WooCommerce.

**D-j · Un prix vidé n'est pas un prix — ✅ tranché le 2026-09-17 par Louis** (`R-148`). Vider le prix d'un
produit enregistre `_price = ''` (`handle_updated_props()` de WooCommerce, que l'admin, l'API REST, l'import
CSV et la modification rapide traversent tous), que le module projetait à 0. Le module écarte désormais la
valeur vide : le produit n'a pas de `price`, n'entre dans aucune plage et ne tire plus le curseur à 0. Un `0`
saisi reste 0 (`D-c` : un produit gratuit est réel).

Ce que ça coûte : le module s'écarte de WooCommerce, dont la table de correspondance range ce produit à 0
et le liste sous « jusqu'à 10 € » ; en tri « prix croissant » comme « prix décroissant », il passe en fin de
liste (vérifié le 2026-09-17), au lieu d'être en tête du premier ; les documents déjà indexés gardent 0
jusqu'à leur réindexation.

**D-e · Les taxes — ✅ tranché le 2026-09-22 par Louis : indexer le prix que la boutique affiche**
(`R-146`). *Renverse la décision du 2026-09-15 et son complément du 2026-09-17, conservés ci-dessous.* Le
module se fie au back-office : un prix saisi HT dans une boutique qui affiche TTC est indexé TTC, un prix
saisi TTC dans une boutique qui affiche HT est indexé HT, un prix affiché comme il est saisi est indexé tel
quel. Le prix affiché se calcule **à l'indexation**, en PHP, par WooCommerce lui-même
(`wc_get_price_to_display()`, avec la classe de taxe de chaque produit) — une fois par produit enregistré ou
réindexé, jamais pendant une interaction, qui reste navigateur et Meilisearch. Au filtrage, plus aucune
conversion d'un côté comme de l'autre : la borne tapée, le curseur, la carte et le document parlent la
même unité.

Pourquoi : la conversion au filtrage n'existait qu'en PHP, au premier affichage ; dès le premier geste, le
navigateur interroge Meilisearch sans PHP, et le complément du 2026-09-17 aurait recopié en JavaScript les
calculs de taxe de WooCommerce (`calc_inclusive_tax`, `calc_exclusive_tax`, taux composés).

Ce que ça coûte : le module s'écarte de WooCommerce, dont la table de prix garde le prix saisi et convertit
au filtrage ; un changement de taux ou du réglage d'affichage demande une réindexation ; le prix indexé est
celui de l'adresse de la boutique, comme la carte, pas celui d'un client connecté ailleurs. En échange, un
produit à taux réduit n'est plus exclu à tort près d'une borne, chaque produit étant converti avec sa propre
classe de taxe.

Précisé par Louis le même jour, sur la passe de conformité :

- **l'adresse de la boutique, toujours** : WooCommerce prend l'adresse du client en session quand il y en a
  une (`class-wc-tax.php:469-488`) — une modification rapide faite par un admin belge indexerait la TVA
  belge. Le module impose l'adresse de la boutique pendant l'indexation, par le filtre natif
  `woocommerce_get_tax_location`, pour le prix indexé comme pour la carte ;
- **les méthodes de WooCommerce, sans rien réécrire ni arrondir** : `wc_get_price_to_display()` pour un
  produit simple ou externe, `get_variation_prices(true)` pour un variable (la fourchette de sa carte),
  pour un groupé, le modèle de sa carte (`get_price_html()`, `class-wc-product-grouped.php:94-111`) : ses
  enfants visibles (`get_visible_children()`), `wc_get_price_to_display()` pour chacun, un enfant sans prix
  sauté, puis le minimum et le maximum. Le module garde ces valeurs telles quelles — 40.833333 pour un produit
  affiché 40,83 € — et WooCommerce arrondit lui-même celles des variables. Un groupé dont un enfant est
  gratuit a un minimum de 0, comme sa carte ;
- **un groupé sans aucun enfant à prix n'est pas indexé avec un prix** (`D-j`), quel que soit le libellé
  qu'un thème affiche à la place.

  > *Précisé par Louis le 2026-09-22, après le second tour de passes de `R-146` : « reprendre le modèle
  > WooCommerce ». La première version passait par `get_min_price()`/`get_max_price()` (WooCommerce 10.1),
  > gardée par un test sur le HTML de la carte. Mesuré : un enfant au prix vidé y comptait pour 0 (indexé
  > 0–21 € pour une carte à 16–21 €, `class-wc-product-grouped.php:168-176`), et un thème qui affiche un
  > libellé sur un groupé sans prix faisait indexer 0–0, le HTML passant par deux filtres (`:128`, `:131`).*
- **les URL ne changent pas** : `min_price` et `max_price` comparent au prix affiché. Qu'un réglage du
  back-office change les résultats des pages déjà filtrées une fois l'index reconstruit est normal ;
- **un changement de taux ou de réglage de taxe ne réindexe rien** : c'est écrit dans `configuration.md`,
  sans crochet de réindexation automatique.

Coûts relevés par les passes, écrits aussi dans `configuration.md` : sans arrondi, un produit saisi 49 € TTC
dans une boutique affichée HT à 20 % est indexé 40.833333, et `?max_price=40.83` l'exclut alors que sa carte
affiche 40,83 € ; `get_visible_children()` exige WooCommerce 9.8. Carte et prix sont projetés en visiteur
anonyme, donc un enfant non publié ne compte jamais, quel que soit l'utilisateur qui déclenche l'indexation
(`R-154`).

*Ancienne décision, 2026-09-15 — reprendre la conversion de WooCommerce.* Quand les
prix sont stockés HT et affichés TTC, il retire la taxe des bornes saisies avant de filtrer
(`class-wc-query.php:800-810`, via `WC_Tax::calc_inclusive_tax` et le filtre
`woocommerce_price_filter_widget_tax_class`). Le module fait pareil, pour qu'un curseur « jusqu'à
50 € » porte sur le prix que le visiteur voit.

Dormant sur le projet de test — `wc_tax_enabled()` est `false`, prix stockés HT, affichage HT — donc **rien
ne le testera ici**. À couvrir par un test unitaire sur la conversion elle-même plutôt que par le
rendu, et à écrire dans `configuration.md`.

*Complément du 2026-09-17, renversé avant d'être codé — bornes affichées TTC, règle de taxe publiée au
client* (`R-146`). La décision ne visait que les bornes saisies, et seul le serveur les convertissait :
le client filtrait sur la valeur brute, et le curseur montrait des bornes HT. Désormais le serveur publie
au client la règle qu'il applique (taux standard de la classe `woocommerce_price_filter_widget_tax_class`,
comme `class-wc-query.php:800-810`), le client convertit les bornes saisies comme lui, et les deux côtés
ajoutent la taxe aux bornes mesurées avant de les afficher, comme le widget classique
(`class-wc-widget-price-filter.php:101-107`). Les blocs WooCommerce, eux, affichent les bornes brutes : le
module suit le widget, parce que D-e veut qu'un curseur porte sur le prix que le visiteur voit.

Ce que ça coûte : la description publiée change, donc `Contract::VERSION` monte des deux côtés ; le client
calcule en flottants, l'accord avec le serveur tient au centime près ; la règle est celle du taux standard,
comme le widget classique, pas celle des blocs qui convertissent par classe de taxe et par `tax_status`.

**D-h · Les paramètres d'URL — ✅ tranché le 2026-09-15 : `min_price` et `max_price` en défauts
renommables**, deux cas de plus dans `QueryParameter`.

Le choix initial était de les figer, pour qu'un lien WooCommerce natif fonctionne toujours. Il
contredisait `decisions.md` (« Défauts des paramètres réservés ») — « `sort`, `q`, `pg` : en anglais, **le projet les habille** » — que
`UrlParameters::reserved()` applique littéralement. Signalé à Louis, qui a laissé la décision au
module ; elle est donc prise **pour la cohérence** :

- les figer aurait demandé deux réservés qui, seuls, refusent d'être habillés — une exception à
  écrire, à justifier et à se rappeler ;
- renverser la décision aurait retiré aux projets une faculté déjà promise sur trois paramètres ;
- les défauts restent `min_price`/`max_price`, donc un lien WooCommerce marche **tant qu'un projet
  ne renomme rien** — et un projet qui francise son URL assume cette perte, exactement comme il
  l'assume déjà en renommant `sort`.

Conséquence gratuite : `meilifacets:check-parameters` refusera qu'une taxonomie se mappe sur ces
noms, puisque `UrlParameters::taxonomies()` écarte déjà les réservés. ⚠️ *Constaté le 2026-09-22, en lisant
la source : cette conséquence ne tient pas.* `UrlParameters::taxonomies()` rend les seuls noms de taxonomies,
sans rien écarter, et `check-parameters` ne compare jamais les paramètres entre eux (`R-56`) : une taxonomie
mappée sur `min_price` ne reçoit que l'avertissement prévu pour la borne, et une taxonomie mappée sur `sort`,
`q` ou `pg` ne déclenche rien.

**D-f · La disponibilité — ⏸ différée le 2026-09-15**, avec le reste du stock. `metas._stock_status`
est déjà filtrable et personne ne s'en sert. Deux formes possibles, comme chez FacetWP : deux valeurs
(le réassort compte comme disponible) ou trois. Livrable sans préalable **pour les produits
simples** ; pour les variables, elle hérite du § 4 bis.

**D-g · Le stock au niveau de la variation — ⏸ différée le 2026-09-15.** Faut-il indexer la
disponibilité par variation, pour qu'une facette de variation ne propose pas une valeur épuisée ?
C'est ce que la littérature appelle la bonne pratique, et cela change la forme du document indexé,
pas seulement ses champs. À reprendre avec `D-f` et le mode « gestion par quantité » (§ 4 bis).

---

## 6. Ce qui est déjà tranché et qu'il ne faut pas rouvrir sans le dire

- le prix de la carte est du **HTML reconstruit sur liste blanche**, au serveur comme au navigateur (`decisions.md`,
  « Markup du prix », `R-26`, `Q-11` ; renversé le 2026-12-02) ;
- `displayedAttributes` est restreint à `ID` et `card` (`decisions.md`, « `displayedAttributes` ») — un filtre prix n'a pas
  besoin de le rouvrir, `price.min`/`price.max` sont filtrables sans être affichés ;
- **une couture s'ouvre quand un projet en a besoin** (`CLAUDE.md` § 2). Les tranches de prix par
  projet seraient une couture ; le min/max n'en est pas une.

---

## Sources

- [WooCommerce | FacetWP](https://facetwp.com/help-center/using-facetwp-with/woocommerce/)
- [Using FacetWP with Stock status and Catalog visibility settings](https://facetwp.com/help-center/using-facetwp-with/woocommerce/using-facetwp-with-stock-status-and-catalog-visibility-settings/)
- [Fixing variable product price range display in WooCommerce + Algolia](https://freshysites.com/resources/woocommerce-algolia-variable-price-fix/)
- [WooCommerce product filters: attribute, price and faceted filtering that scales](https://stackharbor.com/en/knowledge-base/woo-product-filters-widgets/)
- [Faceted Search Best Practices for E-commerce Retailers](https://voyado.com/resources/blog/faceted-search-ecommerce/)
- [Sieve – Faceted Filter for WooCommerce](https://wordpress.org/plugins/sieve/)

Le reste — clauses SQL, hooks, Action Scheduler — vient de la lecture du code de WooCommerce et de
MeiliScout installés, et des mesures sur le catalogue de recette.


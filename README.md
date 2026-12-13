<p align="center">
  <img src="docs/icon.svg" width="112" alt="">
</p>

<h1 align="center">SR Views</h1>

<p align="center">
  <b>Des listes back-office PrestaShop rapides et configurables, avec des champs personnalisés sur les entités.</b><br>
  Choisis n'importe quelle colonne de l'entité et de ses relations, filtre, trie, modifie dans la grille ou en masse, enregistre ta vue, puis exporte-la. Le module fonctionne de PrestaShop 1.7 à 9 sans override.
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PrestaShop-1.7%20%E2%86%92%209-25b9d7?style=flat-square&labelColor=161a21" alt="PrestaShop 1.7 à 9">
  <img src="https://img.shields.io/badge/PHP-7.1%2B-8a7fd0?style=flat-square&labelColor=161a21" alt="PHP 7.1+">
  <img src="https://img.shields.io/badge/UI-React%2019%20%2B%20AG%20Grid%20Community-8a7fd0?style=flat-square&labelColor=161a21" alt="React 19 + AG Grid Community">
  <img src="https://img.shields.io/badge/overrides-aucun-7bc47f?style=flat-square&labelColor=161a21" alt="Aucun override">
  <a href="LICENSE"><img src="https://img.shields.io/badge/licence-MIT%20%2B%20Commons%20Clause-8a7fd0?style=flat-square&labelColor=161a21" alt="Licence MIT + Commons Clause"></a>
  <img src="https://img.shields.io/badge/version-0.3.0-7d8796?style=flat-square&labelColor=161a21" alt="Version 0.3.0">
</p>

<p align="center">
  <a href="#installer">Installer</a> ·
  <a href="#ce-que-ça-fait">Fonctions</a> ·
  <a href="#comment-ça-marche">Fonctionnement</a> ·
  <a href="#les-colonnes">Colonnes</a> ·
  <a href="#champs-personnalisés">Champs perso</a> ·
  <a href="#colonnes-calculées">Calculs</a> ·
  <a href="#droits-et-sécurité">Sécurité</a> ·
  <a href="#développer">Développer</a> ·
  <a href="#limites">Limites</a> ·
  <a href="#licence">Licence</a>
</p>

<p align="center"><img src="docs/overview.svg" width="100%" alt="La grille React appelle en JSON le contrôleur admin du module, qui construit le SQL et écrit via les ObjectModel du core. Les colonnes viennent des définitions ObjectModel, des relations, des calculs et des champs personnalisés."></p>

<p align="center"><img src="docs/screens/orders.png" width="100%" alt="Liste des commandes dans SR Views : 200 005 commandes, colonnes client, total, paiement, statut coloré et pays de livraison"></p>

## Installer

1. Récupère le zip prêt à installer :
   ```sh
   git clone https://github.com/Samuel871933/sr_views.git
   cd sr_views
   git archive --prefix=sr_views/ -o ../sr_views.zip HEAD
   ```
   Le zip contient un dossier `sr_views/` sans `_dev/` ni `docs/`. L'interface compilée (`views/dist/`) est déjà dans le dépôt, il n'y a rien à builder.
   > Si tu passes par le bouton « Download ZIP » de GitHub, renomme le dossier `sr_views-main/` en `sr_views/` avant de le zipper de nouveau.
2. Dans le back-office : **Modules › Module Manager › Installer un module**, puis envoie le zip.
3. Ouvre **Vendre › Vues avancées**, ou clique sur le bouton **Vue avancée** ajouté en haut des listes natives Commandes, Clients et Produits.

<p align="center"><img src="docs/screens/native-button.png" width="80%" alt="Bouton Vue avancée ajouté à côté de « Ajouter une commande » sur la liste native de PrestaShop 9"></p>

L'installation crée quatre tables (`sr_views_view`, `sr_views_field`, `sr_views_calc` et `sr_views_entity`) ainsi qu'un onglet admin. Elle branche aussi quatre hooks. La désinstallation supprime tout cela, **y compris les valeurs des champs personnalisés**.

Prérequis : PrestaShop 1.7.0 à 9.x et PHP 7.1 ou plus. Le module a été testé sur 1.7.8.11, 8.2.9 et 9.0.0, avec 200 000 commandes et 50 000 clients.

## Ce que ça fait

| | |
|---|---|
| **Colonnes à la carte** | Tous les champs de l'entité et de ses relations (client, adresses, pays, statut, transporteur, marque, catégorie, stock…), les colonnes calculées et les champs personnalisés. Une recherche est intégrée au sélecteur. |
| **Filtres** | Un filtre par colonne, adapté à son type : texte, nombre, date à la journée, liste, oui/non. Tu peux combiner deux conditions ET/OU et utiliser une recherche rapide sur les colonnes texte affichées. |
| **Tri** | Jusqu'à 3 colonnes à la fois. Les listes (statut, pays…) se trient par libellé. |
| **Défilement infini** | Les lignes arrivent par blocs de 100, et le total est compté à part. La première page est déjà dans le HTML, sans aller-retour. Le temps SQL s'affiche à côté du total. |
| **Vues enregistrées** | Chaque employé a ses vues (colonnes, filtres, tri). Il peut les partager avec les autres employés en lecture. Seul l'auteur (ou un super admin) peut les modifier. |
| **Édition inline** | Double-clic sur une cellule. L'enregistrement passe par l'`ObjectModel` du core, avec la validation et les hooks des modules. |
| **Édition et suppression en masse** | Sélectionne des lignes, choisis une colonne et une valeur. Le traitement est limité à 1 000 lignes par lot et les erreurs s'affichent ligne par ligne. Le statut des commandes change via `OrderHistory`, donc les e-mails et les factures suivent. |
| **Champs personnalisés** | Texte, texte long, entier, décimal, oui/non, date ou liste. Chaque champ est stocké dans une vraie colonne typée, indexée si tu le déclares filtrable. |
| **Colonnes calculées** | Prêtes à l'emploi : nombre de commandes, CA, dernière commande, quantité vendue… Tu peux aussi créer les tiennes sans SQL. |
| **Toutes les entités** | Commandes, Clients, Produits et Déclinaisons sont réglés à la main. En plus, toute classe `ObjectModel` de la boutique peut devenir un onglet en un clic (adresses, transporteurs, mouvements de stock, valeurs d'attributs…). |
| **Lien vers la fiche** | L'ID de chaque ligne ouvre la page d'édition PrestaShop correspondante, qu'elle soit legacy ou Symfony, quelle que soit la version. |
| **Export CSV** | Exporte toute la vue filtrée au format Excel FR (`;`, virgule décimale, BOM UTF-8). Le fichier est protégé contre l'injection de formules. |
| **Traductions** | Les textes sont en anglais dans le code, avec le français dans `translations/fr.php`. Les autres langues se traduisent depuis le BO. |

<table>
  <tr>
    <td width="50%"><img src="docs/screens/columns.png" alt="Sélecteur de colonnes avec recherche, 9 colonnes affichées sur 182"></td>
    <td width="50%"><img src="docs/screens/bulk-edit.png" alt="Édition en masse : choix de la colonne à modifier, groupée par entité"></td>
  </tr>
  <tr>
    <td align="center"><sub>182 colonnes disponibles sur les commandes</sub></td>
    <td align="center"><sub>Édition en masse</sub></td>
  </tr>
</table>

## Comment ça marche

Le module tient en un contrôleur admin et six classes. La règle de compatibilité est de n'utiliser que des API présentes partout de 1.7 à 9 : `ModuleAdminController`, `Db`, `ObjectModel::$definition`, `Tab`, `Profile` et les hooks `actionAdminControllerSetMedia` et `actionObject*DeleteAfter`. Il n'y a ni override, ni service Symfony, ni dépendance PHP.

```
sr_views.php                       install / désinstall, onglet, hooks, bouton sur les listes natives
controllers/admin/
  AdminSrViewsController.php       la page (React) et son API JSON : ?controller=AdminSrViews&ajax=1&action=…
classes/
  SrViewsSchema.php                catalogue des entités et des colonnes (entités soignées + colonnes ObjectModel)
  SrViewsRegistry.php              découverte des autres entités ObjectModel de la boutique
  SrViewsQuery.php                 requête de vue → SQL (liste blanche, jointures à la demande)
  SrViewsFields.php                champs personnalisés (ALTER TABLE sur sr_views_extra_<entité>)
  SrViewsCalc.php                  colonnes calculées créées par l'utilisateur
  SrViewsI18n.php                  textes de l'interface React, traduits côté PHP
views/dist/                        interface compilée (app.js, app.css), versionnée
views/js/native-button.js          bouton « Vue avancée » sur les listes natives
_dev/                              sources React + Vite
```

### Le trajet d'une ligne

1. **Ouverture de la page.** Le contrôleur envoie dans le HTML le schéma de chaque onglet autorisé et les 100 premières lignes de l'onglet demandé. La grille s'affiche sans requête supplémentaire.
2. **Défilement, filtre ou tri.** La grille envoie à `rows` les colonnes affichées, le modèle de filtres AG Grid, le tri et la recherche rapide. `SrViewsQuery` refuse toute colonne absente du catalogue, type ou échappe chaque valeur, et ne joint que les tables utilisées.
3. **Pas de COUNT pour paginer.** `rows` lit une ligne de plus que le bloc demandé pour savoir s'il y a une suite. Le total vient d'un appel `count` séparé, en parallèle, qui ne joint que les tables utiles aux filtres.
4. **Modification.** `save` et `bulk` chargent l'objet du core, appellent `validateField()` puis `update()`. Les règles de PrestaShop et les hooks des autres modules s'appliquent donc comme dans les écrans natifs.

### API JSON

Toutes les actions sont en `POST` (corps JSON) sur `index.php?controller=AdminSrViews&ajax=1&action=<action>&token=…`, sauf `export` et `open`, qui sont en `GET`.

| Action | Rôle | Droit requis |
|---|---|---|
| `schema` | colonnes, champs perso, calculs, vues enregistrées | voir |
| `rows`, `count` | un bloc de lignes, le total filtré (avec le temps SQL en ms) | voir |
| `save`, `bulk` | modifier une cellule, ou une colonne sur jusqu'à 1 000 lignes | modifier |
| `bulkDelete` | supprimer via `ObjectModel::delete()` (hors entités transactionnelles) | supprimer |
| `saveView`, `deleteView` | vues enregistrées (auteur ou super admin) | voir |
| `createField`, `deleteField` | champs personnalisés | ajouter / supprimer |
| `createCalc`, `deleteCalc` | colonnes calculées | ajouter / supprimer |
| `availableEntities`, `addEntity`, `removeEntity` | onglets d'entités découvertes | voir / ajouter / supprimer |
| `export` | CSV de toute la vue filtrée, lu par blocs de 500 lignes | voir |
| `open` | redirige vers la fiche PrestaShop de la ligne | voir |

## Les colonnes

Une colonne a pour identifiant `<alias de table>.<colonne SQL>`. Voici les familles :

| Exemple | D'où elle vient |
|---|---|
| `main.email`, `main_l.name`, `main_s.price` | champs de l'entité. `_l` désigne la table de langue, `_s` la table par boutique |
| `customer.lastname`, `delivery_country_l.name` | relations, jointes seulement si la colonne est affichée, filtrée ou triée |
| `state_l.name` | relation de type liste : le filtre porte sur la clé étrangère, sans jointure |
| `calc.orders_count` | calcul livré avec le module |
| `calc.u12` | calcul créé par un utilisateur |
| `extra.f_segment` | champ personnalisé |

Le catalogue est lu depuis `ObjectModel::$definition`. Les champs ajoutés par un module ou par une version plus récente de PrestaShop apparaissent donc sans configuration. Les champs sensibles (`passwd`, `secure_key`, tout ce qui contient `token`, `secret` ou `api_key`…) ne sont **jamais** exposés, même à un super admin.

### Ajouter une entité

- **Sans code :** le bouton **+** des onglets liste toutes les classes `ObjectModel` de la boutique qui ont une table. Les relations sont déduites des champs `id_xxx`, les petites tables de référence (300 lignes au plus) deviennent des listes filtrables, et les relations inverses servent de sources pour les calculs. La liste est mise en cache dans `var/cache` par version de PrestaShop et du module.
- **Entité soignée :** ajoute une entrée dans `SrViewsSchema::curated()` avec la classe, les relations, les calculs, les colonnes par défaut et le lien vers la fiche. Les filtres, l'édition, les champs perso et l'export suivent seuls.

## Champs personnalisés

<p align="center"><img src="docs/screens/custom-fields.png" width="90%" alt="Fenêtre Champs personnalisés : un champ Segment client de type liste (VIP, Pro, Standard), formulaire de création avec 7 types"></p>

- Chaque champ est une **vraie colonne typée** (`VARCHAR`, `TEXT`, `INT`, `DECIMAL(20,6)`, `TINYINT`, `DATE`) dans `ps_sr_views_extra_<entité>`, à raison d'une ligne par objet. Ce n'est pas un stockage clé/valeur, donc les filtres et les tris restent rapides.
- Un champ **filtrable** reçoit un index.
- C'est le même modèle que les « extra properties » de PrestaShop 9.2, pour pouvoir migrer les données vers le core plus tard.
- Les valeurs sont validées côté serveur selon le type : entier, décimal (la virgule est acceptée), date `AAAA-MM-JJ`, valeur présente dans la liste, 255 caractères au plus pour un texte court.
- Quand une commande, un client ou un produit est supprimé dans PrestaShop, ses valeurs sont supprimées aussi.

## Colonnes calculées

Fenêtre **Colonnes calculées** : choisis une source, un calcul (nombre, nombre distinct, somme, moyenne, min, max) et un champ. Tu peux ajouter des conditions :

- **commandes valides seulement**,
- **statuts** précis,
- **sur les N derniers jours**.

Exemples : *CA TTC des commandes livrées sur 90 jours* par client, *quantité vendue sur 30 jours* par produit, *nombre de paniers* par client.

La configuration enregistrée ne contient que des clés et des nombres. Le SQL est toujours généré depuis les sources déclarées par le module, jamais depuis la saisie. Les montants sont convertis dans la devise par défaut (`/ conversion_rate`).

## Droits et sécurité

- **Les droits suivent PrestaShop.** Un employé ne voit un onglet que s'il a accès à la page native correspondante : pas de clients ici si on ne voit pas les clients dans PrestaShop. Les entités sans page native sont réservées aux super admins. Les actions modifier, supprimer et ajouter (champs, calculs, onglets) suivent les droits du profil sur l'onglet « Vues avancées ».
- **SQL.** Les colonnes passent par une liste blanche du catalogue, les valeurs sont typées ou échappées (`pSQL`, `LIKE` échappé), le nombre de conditions et de valeurs est plafonné, et les pages font 500 lignes au plus.
- **Écritures.** Elles passent uniquement par les `ObjectModel` du core. Les commandes, paiements, stocks, paniers, historiques, boutiques, langues et devises sont en lecture seule et ne peuvent pas être supprimés ici.
- **Champs cachés.** Mots de passe, clés et tokens ne sont jamais exposés.
- **Export.** Les cellules commençant par `= + - @` sont préfixées pour neutraliser les formules Excel.
- **Erreurs.** Elles sont écrites dans les logs PrestaShop. Le détail n'est montré qu'en mode debug.

## Développer

```sh
cd _dev
npm install
npm run build     # compile dans views/dist/
npm run dev       # recompile à chaque modification
```

- Les dépendances front sont React 19, AG Grid Community 37 (grille et traductions) et Vite. Il n'y a aucune dépendance PHP.
- Pour un nouveau texte d'interface, utilise `t('Text')` en React (`_dev/src/api.js`) et `Sr_Views::t('Text')` en PHP. Ajoute la clé dans `classes/SrViewsI18n.php`, puis la traduction dans `translations/fr.php`.
- Recommite `views/dist/` après chaque build : c'est ce qui rend le dépôt installable tel quel.

### Versions

- `main` est la branche de développement.
- Chaque version publiée a sa branche `release/x.y.z` et son tag `vx.y.z`.
- Pour publier : monte `$this->version` dans `sr_views.php`, builde, commite, puis crée la branche et le tag.

## Limites

- Le stock des produits et des déclinaisons est lu pour la boutique courante. Le partage de stock entre boutiques d'un groupe n'est pas encore géré.
- Les commandes ne sont modifiables que par leur statut et leurs champs personnalisés. Les totaux restent gérés par les écrans du core.
- Les entités découvertes n'ont pas de colonnes calculées prêtes à l'emploi, seulement celles que tu crées.
- La liste des entités découvertes est en cache. Après l'installation d'un module qui ajoute des classes, vide le cache de PrestaShop.
- Il n'y a pas d'historique des modifications faites depuis la grille, en dehors de ce que le core et les modules enregistrent déjà via leurs hooks.

## Licence

[MIT + Commons Clause](LICENSE) : gratuit, avec interdiction de revendre.

- **Autorisé :** utiliser le module gratuitement, y compris sur ta propre boutique en production, le modifier, le copier et le redistribuer gratuitement, en gardant le fichier `LICENSE`.
- **Interdit :** vendre le module ou un dérivé, ou faire payer un produit ou un service dont la valeur repose essentiellement sur lui : revente sur une marketplace, hébergement, installation ou support payants. Pour un usage commercial de ce type, contacte l'auteur.

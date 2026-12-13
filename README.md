# SR Views (POC)

Listings back-office rapides et configurables (React + AG Grid Community) et champs personnalisés sur les entités, pour PrestaShop 1.7 → 9.

## Ce que ça fait
- Onglets Commandes / Clients / Produits (menu « Vendre › Vues avancées », et bouton « Vue avancée » sur les listes natives).
- Choix de n'importe quelle colonne de l'entité et de ses relations (client, adresses, pays, statut, transporteur, marque, catégorie, stock…) + colonnes calculées (nb commandes, CA…). Le catalogue est généré depuis `ObjectModel::$definition`.
- Filtres par colonne (texte, nombre, date, listes, oui/non), tri multi-colonnes, recherche rapide, défilement infini.
- Vues enregistrées par employé, partageables.
- Édition inline et édition de masse via les `ObjectModel` du core (validation + hooks) ; changement de statut de commande via `OrderHistory`.
- Champs personnalisés (texte, nombre, date, oui/non, liste) stockés en vraies colonnes typées dans `ps_sr_views_extra_<entité>` (même modèle que les « extra properties » de PrestaShop 9.2), indexés si filtrables.
- Export CSV de la vue filtrée (Excel FR, protégé contre l'injection de formules).

## Structure
- `sr_views.php` : install (tables, onglet, hooks).
- `classes/SrViewsSchema.php` : catalogue des entités/colonnes (à étendre pour ajouter une entité).
- `classes/SrViewsQuery.php` : SQL (liste blanche de colonnes, jointures à la demande, comptage séparé).
- `classes/SrViewsFields.php` : champs personnalisés.
- `controllers/admin/AdminSrViewsController.php` : page + API JSON.
- `_dev/` : sources React (`npm install && npm run build` → `views/dist/`). Ne pas livrer `_dev/node_modules`.

## Traductions
- Textes source en anglais, français dans `translations/fr.php` (traductions de module PrestaShop, 1.7 → 9 ; autres langues : même format ou via le BO).
- PHP : `Sr_Views::t('Text')`. React : `t('Text')` (`_dev/src/api.js`), textes listés dans `classes/SrViewsI18n.php` — vérifier avec `node tools/check-i18n.mjs`.

## Ajouter une entité
Ajouter une entrée dans `SrViewsSchema::entities()` (classe ObjectModel, relations, colonnes par défaut). Le reste (colonnes, filtres, édition, champs perso) suit.

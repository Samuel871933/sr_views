<?php
/**
 * Auto-discovered entities: every concrete ObjectModel class of the running shop (core 1.7 → 9 reads its own
 * definitions, so nothing is mapped per version). Relations are inferred from `id_xxx` fields, reverse relations
 * become rollup sources for calculated columns. Discovered entities are read-only.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SrViewsRegistry
{
    /** System, security-sensitive or duplicate-purpose classes never offered. */
    const EXCLUDED = ['Access', 'Configuration', 'ConfigurationKPI', 'TranslatedConfiguration', 'EmployeeSession', 'CustomerSession', 'WebserviceKey',
        'RequestSql', 'Profile', 'Tab', 'Hook', 'QuickAccess', 'Page', 'DateRange', 'Employee', 'PrestaShopLogger', 'Mail', 'Risk', 'SearchEngine', 'FeatureFlag'];
    /** Money, stock, history or system records: read-only and never deleted here (core screens keep them consistent). */
    const TRANSACTIONAL = ['Order', 'OrderCarrier', 'OrderCartRule', 'OrderDetail', 'OrderHistory', 'OrderInvoice', 'OrderPayment', 'OrderSlip',
        'OrderReturn', 'Cart', 'Stock', 'StockAvailable', 'StockMvt', 'Connection', 'ConnectionsSource', 'Guest', 'Message', 'CustomerMessage',
        'CustomerThread', 'SupplyOrder', 'SupplyOrderDetail', 'SupplyOrderHistory', 'SupplyOrderReceiptHistory', 'Shop', 'ShopGroup', 'ShopUrl',
        'Language', 'Currency'];
    /** Bump when the shape of the cached scan changes. */
    const CACHE_REV = 9;
    /** Enum (dropdown filter, name shown) only for small referential tables. */
    const ENUM_MAX_ROWS = 300;

    const LABELS = [
        'Address' => 'Addresses', 'AddressFormat' => 'Address formats', 'Alias' => 'Search aliases', 'Attachment' => 'Attachments',
        'Attribute' => 'Attribute values', 'ProductAttribute' => 'Attribute values', 'AttributeGroup' => 'Attribute groups', 'CMS' => 'CMS pages', 'CMSCategory' => 'CMS categories', 'CMSRole' => 'CMS roles', 'Meta' => 'Pages and URLs (SEO)',
        'Carrier' => 'Carriers', 'Cart' => 'Carts', 'CartRule' => 'Cart rules', 'Category' => 'Categories', 'Connection' => 'Connections',
        'ConnectionsSource' => 'Connection sources', 'Contact' => 'Customer service contacts', 'Country' => 'Countries', 'Currency' => 'Currencies',
        'CustomerMessage' => 'Customer messages', 'CustomerThread' => 'Customer service threads', 'Customization' => 'Customizations',
        'CustomizationField' => 'Customization fields', 'Delivery' => 'Shipping rates', 'Feature' => 'Features',
        'FeatureValue' => 'Feature values', 'Gender' => 'Social titles', 'Group' => 'Customer groups', 'GroupReduction' => 'Group discounts',
        'Guest' => 'Visitors', 'Image' => 'Product images', 'ImageType' => 'Image types', 'Language' => 'Languages', 'Manufacturer' => 'Brands',
        'Message' => 'Messages', 'OrderCarrier' => 'Shipments', 'OrderCartRule' => 'Order discounts', 'OrderDetail' => 'Order lines',
        'OrderHistory' => 'Status history', 'OrderInvoice' => 'Invoices', 'OrderMessage' => 'Predefined messages', 'OrderPayment' => 'Payments',
        'OrderReturn' => 'Merchandise returns', 'OrderReturnState' => 'Return statuses', 'OrderSlip' => 'Credit slips', 'OrderState' => 'Order statuses',
        'ProductDownload' => 'Downloadable products', 'ProductSupplier' => 'Product suppliers', 'RangePrice' => 'Price ranges',
        'RangeWeight' => 'Weight ranges', 'Referrer' => 'Referrers', 'Shop' => 'Shops', 'ShopGroup' => 'Shop groups', 'ShopUrl' => 'Shop URLs',
        'SpecificPrice' => 'Specific prices', 'SpecificPriceRule' => 'Catalog price rules', 'State' => 'States', 'Stock' => 'Stock (warehouses)',
        'StockAvailable' => 'Available stock', 'StockMvt' => 'Stock movements', 'StockMvtReason' => 'Stock movement reasons', 'Store' => 'Stores',
        'Supplier' => 'Suppliers', 'SupplyOrder' => 'Supply orders', 'SupplyOrderDetail' => 'Supply order lines',
        'SupplyOrderHistory' => 'Supply order history', 'SupplyOrderReceiptHistory' => 'Supply order receptions',
        'SupplyOrderState' => 'Supply order statuses', 'Tag' => 'Tags', 'Tax' => 'Taxes', 'TaxRule' => 'Tax rules',
        'TaxRulesGroup' => 'Tax rule groups', 'Warehouse' => 'Warehouses', 'WarehouseProductLocation' => 'Warehouse locations', 'Zone' => 'Zones',
        'Order' => 'Orders', 'Customer' => 'Customers', 'Product' => 'Products', 'Combination' => 'Combinations',
    ];

    private static $discovered;
    private static $enabled;

    /** [key => meta] of every offerable class; cached on disk per PrestaShop + module version. */
    public static function discovered()
    {
        if (self::$discovered !== null) {
            return self::$discovered;
        }
        $file = _PS_CACHE_DIR_ . 'sr_views_registry_' . md5(_PS_VERSION_ . '|' . Module::getInstanceByName('sr_views')->version . '|' . self::CACHE_REV) . '.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!$data) {
            $data = self::scan();
            @file_put_contents($file, json_encode($data));
        }
        // The cache is shared by all languages: labels are stored in English and translated here.
        foreach ($data as &$m) {
            $m['label'] = Sr_Views::t($m['label']);
        }
        unset($m);

        return self::$discovered = $data;
    }

    private static function scan()
    {
        $db = Db::getInstance();
        $rows = [];
        foreach ($db->executeS('SELECT TABLE_NAME, TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') ?: [] as $t) {
            $rows[$t['TABLE_NAME']] = (int) $t['TABLE_ROWS'];
        }
        $pages = self::adminPages();
        $out = [];
        foreach (self::classNames() as $class) {
            if (!preg_match('/^[A-Z]\w*$/', $class) || substr($class, -4) === 'Core' || in_array($class, self::EXCLUDED, true)) {
                continue;
            }
            try {
                if (!class_exists($class) || !is_subclass_of($class, 'ObjectModel') || (new ReflectionClass($class))->isAbstract()) {
                    continue;
                }
            } catch (Throwable $e) {
                continue;
            }
            $def = $class::$definition;
            if (empty($def['table']) || empty($def['primary']) || !isset($rows[_DB_PREFIX_ . $def['table']])) {
                continue;
            }
            // CustomerAddress → Address, Pack → Product, OrderDiscount → OrderCartRule: keep the parent only.
            $parent = get_parent_class($class);
            if ($parent && substr($parent, -4) === 'Core') { // Address extends AddressCore: look one level higher
                $parent = get_parent_class($parent);
            }
            if ($parent && $parent !== 'ObjectModel' && isset($parent::$definition['table']) && $parent::$definition['table'] === $def['table']) {
                continue;
            }
            $fields = [];
            foreach ($def['fields'] as $name => $f) {
                $type = isset($f['type']) ? SrViewsSchema::mapType($f['type']) : null;
                if ($type && !SrViewsSchema::isHidden($name)) {
                    $fields[$name] = ['type' => $type === 'html' ? 'text' : $type, 'lang' => !empty($f['lang']), 'shop' => !empty($f['shop'])];
                }
            }
            $out[mb_strtolower($class)] = [
                'class' => $class, 'table' => $def['table'], 'primary' => $def['primary'],
                'label' => isset(self::LABELS[$class]) ? self::LABELS[$class] : trim(preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $class)),
                'rows' => $rows[_DB_PREFIX_ . $def['table']], 'fields' => $fields,
                'admin' => isset($pages[$def['table']]) ? $pages[$def['table']] : null,
            ];
        }
        ksort($out);

        return $out;
    }

    /**
     * table => [controller, action] of the BO edit page, read from the running shop: legacy controllers ($this->table)
     * and Symfony routes (1.7.5+ declare the legacy action they replace: `_legacy_link: AdminX:updatetable`).
     */
    private static function adminPages()
    {
        $pages = [];
        foreach (glob(_PS_ADMIN_CONTROLLER_DIR_ . 'Admin*Controller.php') ?: [] as $file) {
            $src = (string) file_get_contents($file);
            if (preg_match('/\$this->table\s*=\s*\'(\w+)\'/', $src, $m) && !isset($pages[$m[1]])) {
                // List-only pages (carts, threads…) have a view action but no edit form.
                $action = strpos($src, "addRowAction('edit')") === false && strpos($src, "addRowAction('view')") !== false ? 'view' : 'update';
                $pages[$m[1]] = ['controller' => basename($file, 'Controller.php'), 'action' => $action];
            }
        }
        $routed = $unusable = [];
        $dir = _PS_ROOT_DIR_ . '/src/PrestaShopBundle/Resources/config/routing/';
        if (is_dir($dir)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f->getExtension() !== 'yml') {
                    continue;
                }
                // One block per route; routes behind a feature flag may be disabled, the legacy page stays the safe target.
                foreach (preg_split('/^(?=[A-Za-z_][\w.]*:\s*$)/m', (string) file_get_contents($f)) as $block) {
                    // A commented-out link means "not migrated yet": the legacy page still edits it (attribute values in 1.7/8).
                    if (preg_match('/^\s*#\s*_legacy_link:\s*[\'"]?(Admin\w+):update(\w+)[\'"]?\s*$/m', $block, $m) && !isset($pages[$m[2]])) {
                        $pages[$m[2]] = ['controller' => $m[1], 'action' => 'update'];
                    }
                    if (!preg_match('/^\s*_legacy_link:\s*[\'"]?(Admin\w+):update(\w+)[\'"]?\s*$/m', $block, $m) || strpos($block, '_legacy_feature_flag') !== false
                        || !preg_match('/^([A-Za-z_][\w.]*):/', $block, $name) || !preg_match('/^\s+path:\s*[\'"]?(\S+?)[\'"]?\s*$/m', $block, $path)) {
                        continue;
                    }
                    $legacy = [];
                    if (preg_match('/_legacy_parameters:\s*\n((?:\s{6,}\w+:\s*\w+\s*\n)+)/', $block, $lp)) {
                        preg_match_all('/(\w+):\s*(\w+)/', $lp[1], $pairs, PREG_SET_ORDER);
                        foreach ($pairs as $x) {
                            $legacy[$x[2]] = $x[1]; // route placeholder => legacy id_xxx
                        }
                    }
                    preg_match_all('/\{(\w+)\}/', $path[1], $ph);
                    $free = array_diff($ph[1], array_keys($legacy));
                    if (count($free) > 1 || array_filter($legacy, function ($k) { return strpos($k, 'id_') !== 0; })) {
                        $unusable[$m[2]] = true; // not a "page of one row by id" (positions, search terms…)
                        continue;
                    }
                    if (isset($routed[$m[2]]) && substr($name[1], -5) !== '_edit') {
                        continue;
                    }
                    $routed[$m[2]] = true;
                    $pages[$m[2]] = ['controller' => $m[1], 'action' => 'update', 'route' => $name[1], 'placeholders' => $ph[1], 'legacy' => $legacy];
                }
            }
        }

        // Migrated page we cannot address by id: the core would convert the legacy link to it and fail, so no link.
        return array_diff_key($pages, array_diff_key($unusable, $routed));
    }

    /** Core class names: autoloader index (1.7 → 9), or the classes/ folder if that internal API ever changes. */
    private static function classNames()
    {
        $names = class_exists('PrestaShopAutoload') && is_array(PrestaShopAutoload::getInstance()->index) ? array_keys(PrestaShopAutoload::getInstance()->index) : [];
        if (!$names) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(_PS_CLASS_DIR_, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() === 'php') {
                    $names[] = $file->getBasename('.php');
                }
            }
        }

        return $names;
    }

    /** Auto entity keys enabled by the admins, in tab order. */
    public static function enabled()
    {
        if (self::$enabled === null) {
            $keys = Db::getInstance()->executeS('SELECT entity FROM `' . _DB_PREFIX_ . 'sr_views_entity` ORDER BY position, entity') ?: [];
            self::$enabled = array_column($keys, 'entity');
        }

        return self::$enabled;
    }

    /** Entity config (same shape as the curated ones in SrViewsSchema::entities()). */
    public static function entity($key)
    {
        $d = self::discovered();
        $m = $d[$key];
        $relations = [];
        foreach ($m['fields'] as $name => $f) {
            if ($f['lang'] || $f['shop'] || $name === $m['primary'] || strpos($name, 'id_') !== 0 || $f['type'] !== 'int') {
                continue;
            }
            $target = self::byPrimary($name);
            if (!$target || $target === $key) {
                continue;
            }
            $t = $d[$target];
            $rel = ['class' => $t['class'], 'fk' => $name, 'label' => $t['label']];
            if ($t['rows'] <= self::ENUM_MAX_ROWS && isset($t['fields']['name'])) {
                $rel['enum'] = 'name';
                $rel['editable'] = !in_array($m['class'], self::TRANSACTIONAL, true); // pick the parent in a list instead of typing its id
            }
            $relations['r_' . substr($name, 3)] = $rel;
        }

        $out = [
            'class' => $m['class'], 'label' => $m['label'], 'editable' => !in_array($m['class'], self::TRANSACTIONAL, true), 'auto' => true,
            'relations' => $relations, 'computed' => [], 'sources' => self::reverseSources($m['primary'], $key),
        ];
        if (!empty($m['admin']) && ($m['class'] !== 'Shop' || Shop::isFeatureActive())) {
            // Other id_xxx of the object are added at click time (SrViews open action): some pages need the parent id.
            $out['admin'] = ['controller' => $m['admin']['controller'], 'params' => $m['admin']['action'] . $m['table'] . '=1&' . $m['primary'] . '=', 'withParents' => true]
                + array_intersect_key($m['admin'], ['route' => 1, 'placeholders' => 1, 'legacy' => 1]);
        }

        return $out;
    }

    /** Rollup sources: every other entity holding this primary key as a plain column. */
    public static function reverseSources($primary, $selfKey, array $skipTables = [])
    {
        $out = [];
        foreach (self::discovered() as $k => $m) {
            $f = isset($m['fields'][$primary]) ? $m['fields'][$primary] : null;
            if ($k === $selfKey || !$f || $f['lang'] || $f['shop'] || $m['primary'] === $primary || in_array($m['table'], $skipTables, true)) {
                continue;
            }
            $fields = [];
            foreach ($m['fields'] as $name => $x) {
                if ($x['lang'] || $x['shop'] || $x['type'] === 'bool' || $x['type'] === 'text' || $name === $primary) {
                    continue;
                }
                $isId = strpos($name, 'id_') === 0;
                $fields[$name] = ['label' => SrViewsSchema::humanize($name), 'type' => $isId ? 'id' : $x['type'], 'sql' => 'x.`' . $name . '`'];
            }
            $src = ['label' => $m['label'], 'from' => '`{p}' . $m['table'] . '` x', 'link' => 'x.`' . $primary . '` = main.`' . $primary . '`', 'fields' => $fields];
            if (isset($m['fields']['date_add']) && !$m['fields']['date_add']['shop']) {
                $src['date'] = 'x.date_add';
            }
            $out['r_' . $m['table']] = $src;
        }

        return $out;
    }

    private static function byPrimary($primary)
    {
        foreach (self::discovered() as $k => $m) {
            if ($m['primary'] === $primary) {
                return $k;
            }
        }

        return null;
    }

    public static function add($key)
    {
        $d = self::discovered();
        if (!isset($d[$key]) || isset(SrViewsSchema::curated()[$key])) {
            throw new SrViewsException(Sr_Views::t('Entity not available'));
        }
        if (!in_array($key, self::enabled(), true)) {
            Db::getInstance()->insert('sr_views_entity', ['entity' => pSQL($key), 'position' => count(self::enabled())]);
        }
        self::$enabled = null;
    }

    public static function remove($key)
    {
        Db::getInstance()->delete('sr_views_entity', 'entity = \'' . pSQL($key) . '\'');
        self::$enabled = null;
    }

    public static function installSql()
    {
        return 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'sr_views_entity` (
            `entity` VARCHAR(64) NOT NULL PRIMARY KEY,
            `position` INT UNSIGNED NOT NULL DEFAULT 0
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';
    }
}

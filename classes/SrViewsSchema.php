<?php
/**
 * Catalogue of listable entities. Columns are derived from ObjectModel::$definition
 * (same API from PrestaShop 1.7 to 9), so core/module fields show up without config.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SrViewsSchema
{
    /** Never exposed, even to super admins. */
    const HIDDEN_FIELDS = ['passwd', 'secure_key', 'reset_password_token', 'reset_password_validity', 'last_passwd_gen', 'ip_registration_newsletter'];
    /** Readable but never editable inline. */
    const READONLY_FIELDS = ['date_add', 'date_upd', 'id_shop', 'id_shop_group', 'id_lang', 'cache_default_attribute', 'cache_is_pack', 'cache_has_attachments', 'indexed', 'link_rewrite', 'id_risk', 'last_passwd_gen', 'id_product'];

    private static $entities;

    /** Curated entities + the auto-discovered ones the admins enabled (tab order). */
    public static function entities()
    {
        if (self::$entities === null) {
            $all = self::curated();
            foreach (SrViewsRegistry::enabled() as $key) {
                if (!isset($all[$key]) && isset(SrViewsRegistry::discovered()[$key])) {
                    $all[$key] = SrViewsRegistry::entity($key);
                }
            }
            self::$entities = $all;
        }

        return self::$entities;
    }

    public static function resetCache()
    {
        self::$entities = null;
    }

    /** Hand-tuned entities: labels, links, presets; always shown. */
    public static function curated()
    {
        return [
            'order' => [
                'class' => 'Order',
                'label' => Sr_Views::t('Orders'),
                'admin' => ['controller' => 'AdminOrders', 'params' => 'vieworder=1&id_order='],
                'editable' => false, // totals/state go through core services; only state (OrderHistory) + custom fields are editable
                'relations' => [
                    'customer' => ['class' => 'Customer', 'fk' => 'id_customer', 'label' => Sr_Views::t('Customer')],
                    'delivery' => ['class' => 'Address', 'fk' => 'id_address_delivery', 'label' => Sr_Views::t('Delivery address')],
                    'delivery_country' => ['class' => 'Country', 'from' => 'delivery', 'fk' => 'id_country', 'label' => Sr_Views::t('Delivery country'), 'enum' => 'name'],
                    'invoice' => ['class' => 'Address', 'fk' => 'id_address_invoice', 'label' => Sr_Views::t('Invoice address')],
                    'state' => ['class' => 'OrderState', 'fk' => 'current_state', 'label' => Sr_Views::t('Status'), 'enum' => 'name', 'editable' => true],
                    'carrier' => ['class' => 'Carrier', 'fk' => 'id_carrier', 'label' => Sr_Views::t('Carrier'), 'enum' => 'name'],
                    'currency' => ['class' => 'Currency', 'fk' => 'id_currency', 'label' => Sr_Views::t('Currency'), 'enum' => 'iso_code'],
                ],
                'computed' => [
                    'customer_orders' => ['label' => Sr_Views::t('Number of the customer\'s valid orders'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}orders` x WHERE x.id_customer = main.id_customer AND x.valid = 1)'],
                    'new_customer' => ['label' => Sr_Views::t('New customer'), 'type' => 'bool', 'sql' => '(NOT EXISTS (SELECT 1 FROM `{p}orders` x WHERE x.id_customer = main.id_customer AND x.valid = 1 AND x.id_order < main.id_order))'],
                    'lines_count' => ['label' => Sr_Views::t('Number of distinct products'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}order_detail` x WHERE x.id_order = main.id_order)'],
                    'items_count' => ['label' => Sr_Views::t('Number of items'), 'type' => 'int', 'sql' => '(SELECT COALESCE(SUM(x.product_quantity), 0) FROM `{p}order_detail` x WHERE x.id_order = main.id_order)'],
                ],
                'default' => ['main.id_order', 'main.reference', 'customer.firstname', 'customer.lastname', 'main.total_paid_tax_incl', 'main.payment', 'state_l.name', 'delivery_country_l.name', 'main.date_add'],
                'sources' => [
                    'lines' => self::orderLines('Lines of this order', 'x.id_order = main.id_order'),
                    'customer_orders' => self::orders('Orders of the same customer', 'o.id_customer = main.id_customer'),
                    'history' => ['label' => Sr_Views::t('Status changes'), 'from' => '`{p}order_history` x', 'link' => 'x.id_order = main.id_order', 'date' => 'x.date_add',
                        'fields' => ['state' => ['label' => Sr_Views::t('Status'), 'type' => 'id', 'sql' => 'x.id_order_state'], 'date' => ['label' => Sr_Views::t('Date'), 'type' => 'date', 'sql' => 'x.date_add']]],
                ],
            ],
            'customer' => [
                'class' => 'Customer',
                'label' => Sr_Views::t('Customers'),
                'admin' => ['controller' => 'AdminCustomers', 'params' => 'viewcustomer=1&id_customer='],
                'relations' => [
                    'group' => ['class' => 'Group', 'fk' => 'id_default_group', 'label' => Sr_Views::t('Default group'), 'enum' => 'name'],
                    'gender' => ['class' => 'Gender', 'fk' => 'id_gender', 'label' => Sr_Views::t('Social title'), 'enum' => 'name'],
                ],
                'computed' => [
                    'orders_count' => ['label' => Sr_Views::t('Number of valid orders'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}orders` x WHERE x.id_customer = main.id_customer AND x.valid = 1)'],
                    'orders_total' => ['label' => Sr_Views::t('Revenue tax incl. (valid orders)'), 'type' => 'float', 'sql' => '(SELECT COALESCE(SUM(x.total_paid_tax_incl / x.conversion_rate), 0) FROM `{p}orders` x WHERE x.id_customer = main.id_customer AND x.valid = 1)'],
                    'last_order' => ['label' => Sr_Views::t('Last order'), 'type' => 'date', 'sql' => '(SELECT MAX(x.date_add) FROM `{p}orders` x WHERE x.id_customer = main.id_customer)'],
                    'products_bought' => ['label' => Sr_Views::t('Number of distinct products bought'), 'type' => 'int', 'sql' => '(SELECT COUNT(DISTINCT od.product_id) FROM `{p}order_detail` od JOIN `{p}orders` x ON x.id_order = od.id_order WHERE x.id_customer = main.id_customer AND x.valid = 1)'],
                    'addresses_count' => ['label' => Sr_Views::t('Number of addresses'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}address` x WHERE x.id_customer = main.id_customer AND x.deleted = 0)'],
                    'abandoned_carts' => ['label' => Sr_Views::t('Number of abandoned carts'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}cart` x WHERE x.id_customer = main.id_customer AND NOT EXISTS (SELECT 1 FROM `{p}orders` o WHERE o.id_cart = x.id_cart))'],
                ],
                'default' => ['main.id_customer', 'main.firstname', 'main.lastname', 'main.email', 'group_l.name', 'main.newsletter', 'main.active', 'main.date_add'],
                'sources' => [
                    'orders' => self::orders('Orders', 'o.id_customer = main.id_customer'),
                    'lines' => self::orderLines('Products ordered', 'o.id_customer = main.id_customer'),
                    'addresses' => ['label' => Sr_Views::t('Addresses'), 'from' => '`{p}address` x', 'link' => 'x.id_customer = main.id_customer AND x.deleted = 0', 'date' => 'x.date_add',
                        'fields' => ['country' => ['label' => Sr_Views::t('Country'), 'type' => 'id', 'sql' => 'x.id_country'], 'city' => ['label' => Sr_Views::t('City'), 'type' => 'text', 'sql' => 'x.city']]],
                    'carts' => ['label' => Sr_Views::t('Carts'), 'from' => '`{p}cart` x', 'link' => 'x.id_customer = main.id_customer', 'date' => 'x.date_add',
                        'fields' => ['date' => ['label' => Sr_Views::t('Creation date'), 'type' => 'date', 'sql' => 'x.date_add']]],
                ],
            ],
            'product' => [
                'class' => 'Product',
                'label' => Sr_Views::t('Products'),
                'admin' => ['controller' => 'AdminProducts', 'params' => 'updateproduct=1&id_product='],
                'relations' => [
                    'manufacturer' => ['class' => 'Manufacturer', 'fk' => 'id_manufacturer', 'label' => Sr_Views::t('Brand'), 'enum' => 'name'],
                    'supplier' => ['class' => 'Supplier', 'fk' => 'id_supplier', 'label' => Sr_Views::t('Supplier'), 'enum' => 'name'],
                    'category' => ['class' => 'Category', 'fk' => 'id_category_default', 'label' => Sr_Views::t('Default category')],
                    // shortcut: stock read for the context shop only, no shop-group sharing; use StockAvailable::getQuantityAvailableByProduct semantics if a client shares stock.
                    'stock' => ['class' => 'StockAvailable', 'pk' => 'id_product', 'fk' => 'id_product', 'label' => Sr_Views::t('Stock'), 'on' => 'AND {a}.id_product_attribute = 0 AND {a}.id_shop = {shop}'],
                ],
                'computed' => [
                    'sold_qty' => ['label' => Sr_Views::t('Quantity sold (valid orders)'), 'type' => 'int', 'sql' => '(SELECT COALESCE(SUM(od.product_quantity - od.product_quantity_refunded), 0) FROM `{p}order_detail` od JOIN `{p}orders` x ON x.id_order = od.id_order WHERE od.product_id = main.id_product AND x.valid = 1)'],
                    'orders_count' => ['label' => Sr_Views::t('Number of valid orders'), 'type' => 'int', 'sql' => '(SELECT COUNT(DISTINCT od.id_order) FROM `{p}order_detail` od JOIN `{p}orders` x ON x.id_order = od.id_order WHERE od.product_id = main.id_product AND x.valid = 1)'],
                    'combinations_count' => ['label' => Sr_Views::t('Number of combinations'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}product_attribute` x WHERE x.id_product = main.id_product)'],
                    'categories_count' => ['label' => Sr_Views::t('Number of categories'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}category_product` x WHERE x.id_product = main.id_product)'],
                    'images_count' => ['label' => Sr_Views::t('Number of images'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}image` x WHERE x.id_product = main.id_product)'],
                    'features_count' => ['label' => Sr_Views::t('Number of features'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}feature_product` x WHERE x.id_product = main.id_product)'],
                ],
                'default' => ['main.id_product', 'main_l.name', 'main.reference', 'category_l.name', 'main_s.price', 'stock.quantity', 'main_s.active'],
                'sources' => [
                    'lines' => self::orderLines('Sales (order lines)', 'x.product_id = main.id_product'),
                    'combinations' => ['label' => Sr_Views::t('Combinations'), 'from' => '`{p}product_attribute` x', 'link' => 'x.id_product = main.id_product',
                        'fields' => ['price' => ['label' => Sr_Views::t('Price impact'), 'type' => 'float', 'sql' => 'x.price'], 'weight' => ['label' => Sr_Views::t('Weight impact'), 'type' => 'float', 'sql' => 'x.weight'], 'wholesale' => ['label' => Sr_Views::t('Cost price'), 'type' => 'float', 'sql' => 'x.wholesale_price']]],
                    'stock' => ['label' => Sr_Views::t('Combination stock'), 'from' => '`{p}stock_available` x', 'link' => 'x.id_product = main.id_product AND x.id_product_attribute > 0 AND x.id_shop = {shop}',
                        'fields' => ['qty' => ['label' => Sr_Views::t('Quantity'), 'type' => 'int', 'sql' => 'x.quantity']]],
                    'images' => ['label' => Sr_Views::t('Images'), 'from' => '`{p}image` x', 'link' => 'x.id_product = main.id_product', 'fields' => []],
                    'categories' => ['label' => Sr_Views::t('Associated categories'), 'from' => '`{p}category_product` x', 'link' => 'x.id_product = main.id_product', 'fields' => []],
                    'features' => ['label' => Sr_Views::t('Features'), 'from' => '`{p}feature_product` x', 'link' => 'x.id_product = main.id_product', 'fields' => []],
                ],
            ],
            'combination' => [
                'class' => 'Combination',
                'label' => Sr_Views::t('Combinations'),
                // The product page needs id_product: added from the object at click time (withParents).
                'admin' => ['controller' => 'AdminProducts', 'params' => 'updateproduct=1&id_product_attribute=', 'withParents' => true],
                'relations' => [
                    'product' => ['class' => 'Product', 'fk' => 'id_product', 'label' => Sr_Views::t('Product')],
                    'category' => ['class' => 'Category', 'from' => 'product', 'fk' => 'id_category_default', 'label' => Sr_Views::t('Default category')],
                    'manufacturer' => ['class' => 'Manufacturer', 'from' => 'product', 'fk' => 'id_manufacturer', 'label' => Sr_Views::t('Brand'), 'enum' => 'name'],
                    // shortcut: stock read for the context shop only, same limit as the product entity.
                    'stock' => ['class' => 'StockAvailable', 'pk' => 'id_product_attribute', 'fk' => 'id_product_attribute', 'label' => Sr_Views::t('Stock'), 'on' => 'AND {a}.id_shop = {shop}'],
                ],
                'computed' => [
                    'attributes' => ['label' => Sr_Views::t('Combination'), 'type' => 'text', 'sql' => '(SELECT GROUP_CONCAT(CONCAT(agl.public_name, \' : \', al.name) ORDER BY ag.position SEPARATOR \', \') FROM `{p}product_attribute_combination` pac JOIN `{p}attribute` a ON a.id_attribute = pac.id_attribute JOIN `{p}attribute_lang` al ON al.id_attribute = a.id_attribute AND al.id_lang = {lang} JOIN `{p}attribute_group` ag ON ag.id_attribute_group = a.id_attribute_group JOIN `{p}attribute_group_lang` agl ON agl.id_attribute_group = ag.id_attribute_group AND agl.id_lang = {lang} WHERE pac.id_product_attribute = main.id_product_attribute)'],
                    'sold_qty' => ['label' => Sr_Views::t('Quantity sold (valid orders)'), 'type' => 'int', 'sql' => '(SELECT COALESCE(SUM(od.product_quantity - od.product_quantity_refunded), 0) FROM `{p}order_detail` od JOIN `{p}orders` x ON x.id_order = od.id_order WHERE od.product_attribute_id = main.id_product_attribute AND x.valid = 1)'],
                    'images_count' => ['label' => Sr_Views::t('Number of images'), 'type' => 'int', 'sql' => '(SELECT COUNT(*) FROM `{p}product_attribute_image` x WHERE x.id_product_attribute = main.id_product_attribute AND x.id_image > 0)'],
                ],
                'default' => ['main.id_product_attribute', 'product_l.name', 'calc.attributes', 'main.reference', 'main_s.price', 'stock.quantity', 'main_s.default_on'],
                'sources' => [
                    'lines' => self::orderLines('Sales (order lines)', 'x.product_attribute_id = main.id_product_attribute'),
                    'images' => ['label' => Sr_Views::t('Images'), 'from' => '`{p}product_attribute_image` x', 'link' => 'x.id_product_attribute = main.id_product_attribute AND x.id_image > 0', 'fields' => []],
                ],
            ],
        ];
    }

    /** Rollup source on order lines (x = order_detail, o = its order); amounts converted to the default currency. */
    private static function orderLines($label, $link)
    {
        return [
            'label' => Sr_Views::t($label), 'from' => '`{p}order_detail` x JOIN `{p}orders` o ON o.id_order = x.id_order', 'link' => $link,
            'date' => 'o.date_add', 'valid' => 'o.valid = 1', 'state' => 'o.current_state',
            'fields' => [
                'qty' => ['label' => Sr_Views::t('Quantity'), 'type' => 'int', 'sql' => 'x.product_quantity'],
                'qty_net' => ['label' => Sr_Views::t('Net quantity (excl. refunded)'), 'type' => 'int', 'sql' => '(x.product_quantity - x.product_quantity_refunded)'],
                'total_ti' => ['label' => Sr_Views::t('Total (tax incl.)'), 'type' => 'float', 'sql' => '(x.total_price_tax_incl / o.conversion_rate)'],
                'total_te' => ['label' => Sr_Views::t('Total (tax excl.)'), 'type' => 'float', 'sql' => '(x.total_price_tax_excl / o.conversion_rate)'],
                'unit_te' => ['label' => Sr_Views::t('Unit price (tax excl.)'), 'type' => 'float', 'sql' => '(x.unit_price_tax_excl / o.conversion_rate)'],
                'product' => ['label' => Sr_Views::t('Product'), 'type' => 'id', 'sql' => 'x.product_id'],
                'combination' => ['label' => Sr_Views::t('Combination'), 'type' => 'id', 'sql' => 'NULLIF(x.product_attribute_id, 0)'],
                'order' => ['label' => Sr_Views::t('Order'), 'type' => 'id', 'sql' => 'x.id_order'],
                'customer' => ['label' => Sr_Views::t('Customer'), 'type' => 'id', 'sql' => 'o.id_customer'],
                'date' => ['label' => Sr_Views::t('Order date'), 'type' => 'date', 'sql' => 'o.date_add'],
            ],
        ];
    }

    /** Rollup source on orders (o). */
    private static function orders($label, $link)
    {
        return [
            'label' => Sr_Views::t($label), 'from' => '`{p}orders` o', 'link' => $link,
            'date' => 'o.date_add', 'valid' => 'o.valid = 1', 'state' => 'o.current_state',
            'fields' => [
                'total_ti' => ['label' => Sr_Views::t('Total paid (tax incl.)'), 'type' => 'float', 'sql' => '(o.total_paid_tax_incl / o.conversion_rate)'],
                'total_te' => ['label' => Sr_Views::t('Total paid (tax excl.)'), 'type' => 'float', 'sql' => '(o.total_paid_tax_excl / o.conversion_rate)'],
                'products_ti' => ['label' => Sr_Views::t('Products total (tax incl.)'), 'type' => 'float', 'sql' => '(o.total_products_wt / o.conversion_rate)'],
                'shipping_ti' => ['label' => Sr_Views::t('Shipping (tax incl.)'), 'type' => 'float', 'sql' => '(o.total_shipping_tax_incl / o.conversion_rate)'],
                'discounts_ti' => ['label' => Sr_Views::t('Discounts (tax incl.)'), 'type' => 'float', 'sql' => '(o.total_discounts_tax_incl / o.conversion_rate)'],
                'carrier' => ['label' => Sr_Views::t('Carrier'), 'type' => 'id', 'sql' => 'o.id_carrier'],
                'payment' => ['label' => Sr_Views::t('Payment method'), 'type' => 'text', 'sql' => 'o.payment'],
                'customer' => ['label' => Sr_Views::t('Customer'), 'type' => 'id', 'sql' => 'o.id_customer'],
                'date' => ['label' => Sr_Views::t('Order date'), 'type' => 'date', 'sql' => 'o.date_add'],
            ],
        ];
    }

    public static function entity($key)
    {
        $all = self::entities();
        if (!isset($all[$key])) {
            throw new SrViewsException(Sr_Views::t('Unknown entity'));
        }
        $e = $all[$key];
        $e['key'] = $key;
        $class = $e['class'];
        if (empty($e['auto'])) {
            // Curated entities also get every reverse relation not already hand-written (messages, carts, stock movements…).
            $skip = [];
            foreach (isset($e['sources']) ? $e['sources'] : [] as $src) {
                if (preg_match('/^`\{p\}(\w+)`/', $src['from'], $m)) {
                    $skip[] = $m[1];
                }
            }
            $e['sources'] = (isset($e['sources']) ? $e['sources'] : []) + SrViewsRegistry::reverseSources($class::$definition['primary'], $key, $skip);
        }
        if (!isset($e['default'])) {
            $e['default'] = self::autoDefault(self::columns($e));
        }

        return $e;
    }

    /**
     * Full column catalogue of an entity, indexed by column id.
     * Column id = "<tableAlias>.<sqlColumn>", e.g. main.email, customer_l.name, extra.f_note, calc.orders_count.
     */
    public static function columns(array $entity)
    {
        $cols = [];
        self::addClassColumns($cols, 'main', $entity['class'], $entity['label'], !isset($entity['editable']) || $entity['editable']);
        foreach ($entity['relations'] as $alias => $rel) {
            self::addClassColumns($cols, $alias, $rel['class'], $rel['label'], false, $rel);
        }
        foreach ($entity['computed'] as $code => $c) {
            $cols['calc.' . $code] = ['id' => 'calc.' . $code, 'group' => Sr_Views::t('Calculations'), 'label' => $c['label'], 'type' => $c['type'], 'sql' => $c['sql'], 'join' => null, 'editable' => false];
        }
        $cols += SrViewsCalc::columns($entity);
        foreach (SrViewsFields::getAll($entity['key']) as $f) {
            $cols['extra.f_' . $f['code']] = [
                'id' => 'extra.f_' . $f['code'], 'group' => Sr_Views::t('Custom fields'), 'label' => $f['label'],
                'type' => $f['type'] === 'select' ? 'enum' : $f['type'], 'join' => 'extra', 'editable' => true, 'extra' => true,
                'options' => $f['type'] === 'select' ? array_map(function ($o) { return ['value' => $o, 'label' => $o]; }, $f['options']) : null,
            ];
        }

        return $cols;
    }

    private static function addClassColumns(array &$cols, $alias, $class, $groupLabel, $isMain, array $rel = [])
    {
        $def = $class::$definition;
        $multiShop = !empty($def['multishop']) || Shop::isTableAssociated($def['table']);
        $pk = $def['primary'];
        $enumField = isset($rel['enum']) ? $rel['enum'] : null;
        $cols[$alias . '.' . $pk] = ['id' => $alias . '.' . $pk, 'group' => $groupLabel, 'label' => 'ID', 'type' => 'int', 'join' => $alias, 'editable' => false];
        foreach ($def['fields'] as $name => $f) {
            if (self::isHidden($name) || !isset($f['type'])) {
                continue;
            }
            $type = self::mapType($f['type']);
            if (!$type) {
                continue;
            }
            if (!empty($f['lang'])) {
                $tableAlias = $alias . '_l';
            } elseif (!empty($f['shop']) && $multiShop) {
                $tableAlias = $alias . '_s';
            } else {
                $tableAlias = $alias;
            }
            $col = [
                'id' => $tableAlias . '.' . $name,
                'group' => $groupLabel,
                'label' => self::humanize($name),
                'type' => $type,
                'join' => $tableAlias,
                'editable' => $isMain && !in_array($name, self::READONLY_FIELDS, true) && $name !== $pk && $type !== 'html',
                'field' => $name,
            ];
            if ($type === 'html') {
                $col['type'] = 'text';
            }
            if ($enumField === $name) {
                // Filter on the foreign key of the parent: no join needed to filter.
                $col['type'] = 'enum';
                $col['label'] = $groupLabel;
                $col['enumKey'] = (isset($rel['from']) ? $rel['from'] : 'main') . '.' . $rel['fk'];
                $col['options'] = self::enumOptions($class, $name);
                $col['editable'] = !empty($rel['editable']);
            }
            $cols[$col['id']] = $col;
        }
    }

    public static function mapType($t)
    {
        switch ($t) {
            case ObjectModel::TYPE_INT: return 'int';
            case ObjectModel::TYPE_BOOL: return 'bool';
            case ObjectModel::TYPE_FLOAT: return 'float';
            case ObjectModel::TYPE_DATE: return 'date';
            case ObjectModel::TYPE_STRING: return 'text';
            case ObjectModel::TYPE_HTML: return 'html';
            default: return null;
        }
    }

    private static function enumOptions($class, $field)
    {
        $def = $class::$definition;
        $pk = $def['primary'];
        $isLang = !empty($def['fields'][$field]['lang']);
        $hasColor = isset($def['fields']['color']);
        $sql = 'SELECT t.`' . $pk . '` AS value, ' . ($isLang ? 'l' : 't') . '.`' . $field . '` AS label' . ($hasColor ? ', t.color' : '')
            . ' FROM `' . _DB_PREFIX_ . $def['table'] . '` t'
            . ($isLang ? ' LEFT JOIN `' . _DB_PREFIX_ . $def['table'] . '_lang` l ON l.`' . $pk . '` = t.`' . $pk . '` AND l.id_lang = ' . (int) Context::getContext()->language->id
                . (!empty($def['multilang_shop']) ? ' AND l.id_shop = ' . (int) Context::getContext()->shop->id : '') : '')
            . (isset($def['fields']['deleted']) ? ' WHERE t.deleted = 0' : '')
            . ' ORDER BY label LIMIT 500';
        $rows = Db::getInstance()->executeS($sql) ?: [];
        foreach ($rows as &$r) {
            $r['value'] = (int) $r['value'];
        }

        return $rows;
    }

    /** Primary key, up to 7 readable main fields (names/references first), relation names, creation date. */
    private static function autoDefault(array $cols)
    {
        $main = [];
        $rels = [];
        $date = null;
        $first = null;
        foreach ($cols as $id => $c) {
            if ($first === null) {
                $first = $id;
                continue;
            }
            if ($c['type'] === 'enum') {
                $rels[] = $id;
            } elseif (preg_match('/^main(_[ls])?\.(date_add)$/', $id)) {
                $date = $id;
            } elseif (preg_match('/^main(_[ls])?\./', $id) && !preg_match('/\.(id_\w+|position|date_upd|description\w*|content|meta_\w+|link_rewrite)$/', $id)) {
                $main[] = $id;
            }
        }
        usort($main, function ($a, $b) {
            $rank = function ($id) {
                return preg_match('/\.(name|reference|lastname|firstname|title|email|alias|code)$/', $id) ? 0 : 1;
            };

            return $rank($a) - $rank($b);
        });

        return array_values(array_filter(array_merge([$first], array_slice($main, 0, 7), array_slice($rels, 0, 3), [$date])));
    }

    public static function isHidden($name)
    {
        return in_array($name, self::HIDDEN_FIELDS, true) || preg_match('/passw|token|secure_key|secret|api_?key|^key$/i', $name);
    }

    public static function humanize($name)
    {
        static $common = [
            'id_order' => 'Order ID', 'reference' => 'Reference', 'firstname' => 'First name', 'lastname' => 'Last name', 'email' => 'Email',
            'company' => 'Company', 'date_add' => 'Created on', 'date_upd' => 'Updated on', 'active' => 'Active', 'newsletter' => 'Newsletter',
            'optin' => 'Partner offers', 'total_paid_tax_incl' => 'Total (tax incl.)', 'total_paid_tax_excl' => 'Total (tax excl.)', 'payment' => 'Payment',
            'name' => 'Name', 'price' => 'Price (tax excl.)', 'quantity' => 'Quantity', 'city' => 'City', 'postcode' => 'Zip code', 'phone' => 'Phone',
            'phone_mobile' => 'Mobile phone', 'address1' => 'Address', 'address2' => 'Address (2)', 'birthday' => 'Birthday',
            'total_shipping_tax_incl' => 'Shipping (tax incl.)', 'total_discounts_tax_incl' => 'Discounts (tax incl.)', 'invoice_number' => 'Invoice number',
            'invoice_date' => 'Invoice date', 'delivery_date' => 'Delivery date', 'note' => 'Note', 'ean13' => 'EAN13', 'wholesale_price' => 'Cost price',
            'description_short' => 'Summary', 'description' => 'Description', 'iso_code' => 'ISO code', 'valid' => 'Valid', 'weight' => 'Weight',
            'shipping_number' => 'Tracking number', 'gift' => 'Gift', 'recyclable' => 'Recyclable', 'website' => 'Website', 'siret' => 'SIRET',
            'color' => 'Color', 'mpn' => 'MPN', 'upc' => 'UPC', 'isbn' => 'ISBN', 'available_for_order' => 'Available for order',
            'visibility' => 'Visibility', 'condition' => 'Condition', 'on_sale' => 'On sale', 'is_guest' => 'Guest', 'deleted' => 'Deleted',
        ];

        static $more = [
            'id_shop_default' => 'Default shop', 'id_manufacturer' => 'Brand', 'id_supplier' => 'Supplier', 'id_category_default' => 'Default category',
            'id_tax_rules_group' => 'Tax rule', 'id_customer' => 'Customer', 'id_carrier' => 'Carrier', 'id_currency' => 'Currency', 'id_lang' => 'Language',
            'id_cart' => 'Cart', 'id_address_delivery' => 'Delivery address', 'id_address_invoice' => 'Invoice address', 'current_state' => 'Status',
            'id_gender' => 'Social title', 'id_default_group' => 'Default group', 'id_country' => 'Country', 'id_state' => 'Region', 'id_zone' => 'Zone',
            'supplier_reference' => 'Supplier reference', 'location' => 'Location', 'width' => 'Width', 'height' => 'Height', 'depth' => 'Depth',
            'quantity_discount' => 'Quantity discounts', 'minimal_quantity' => 'Minimum quantity', 'unity' => 'Unit price unit', 'unit_price_ratio' => 'Unit price ratio',
            'additional_shipping_cost' => 'Additional shipping costs', 'customizable' => 'Customizable', 'text_fields' => 'Text fields', 'uploadable_files' => 'Uploadable files',
            'out_of_stock' => 'Out-of-stock behavior', 'is_virtual' => 'Virtual product', 'show_price' => 'Show price', 'online_only' => 'Web only',
            'ecotax' => 'Ecotax', 'meta_title' => 'Meta title', 'meta_description' => 'Meta description', 'meta_keywords' => 'Meta keywords',
            'available_now' => 'In-stock label', 'available_later' => 'Out-of-stock label', 'available_date' => 'Availability date', 'redirect_type' => 'Redirection',
            'low_stock_threshold' => 'Low stock threshold', 'low_stock_alert' => 'Low stock alert', 'delivery_in_stock' => 'Delivery time (in stock)', 'delivery_out_stock' => 'Delivery time (out of stock)',
            'additional_delivery_times' => 'Delivery times', 'pack_stock_type' => 'Pack stock', 'show_condition' => 'Show condition', 'advanced_stock_management' => 'Advanced stock management',
            'outstanding_allow_amount' => 'Allowed outstanding amount', 'show_public_prices' => 'Show public prices', 'max_payment_days' => 'Max payment days',
            'ape' => 'APE code', 'id_risk' => 'Risk', 'conversion_rate' => 'Conversion rate', 'module' => 'Payment module', 'gift_message' => 'Gift message',
            'mobile_theme' => 'Mobile theme', 'total_discounts' => 'Discounts', 'total_discounts_tax_excl' => 'Discounts (tax excl.)', 'total_paid' => 'Total paid',
            'total_paid_real' => 'Total paid (real)', 'total_products' => 'Products total (tax excl.)', 'total_products_wt' => 'Products total (tax incl.)', 'total_shipping' => 'Shipping',
            'total_shipping_tax_excl' => 'Shipping (tax excl.)', 'carrier_tax_rate' => 'Carrier tax rate (%)', 'total_wrapping' => 'Wrapping', 'total_wrapping_tax_incl' => 'Wrapping (tax incl.)',
            'total_wrapping_tax_excl' => 'Wrapping (tax excl.)', 'round_mode' => 'Rounding mode', 'round_type' => 'Rounding type', 'delivery_number' => 'Delivery slip number',
            'vat_number' => 'VAT number', 'dni' => 'Identification number', 'other' => 'Other', 'alias' => 'Address alias', 'is_free' => 'Free shipping',
            'shipping_handling' => 'Handling costs', 'range_behavior' => 'Out-of-range behavior', 'max_width' => 'Max width', 'max_height' => 'Max height', 'max_depth' => 'Max depth',
            'max_weight' => 'Max weight', 'grade' => 'Grade', 'url' => 'Tracking URL', 'delay' => 'Transit time', 'position' => 'Position', 'id_parent' => 'Parent',
            'level_depth' => 'Depth level', 'nleft' => 'Left bound', 'nright' => 'Right bound', 'is_root_category' => 'Root category', 'physical_quantity' => 'Physical quantity',
            'reserved_quantity' => 'Reserved quantity', 'depends_on_stock' => 'Depends on stock', 'id_product_attribute' => 'Combination', 'reduction' => 'Reduction (%)',
            'price_display_method' => 'Price display', 'logable' => 'Considered as validated', 'invoice' => 'Invoice', 'send_email' => 'Send email',
            'shipped' => 'Shipped', 'paid' => 'Paid', 'pdf_invoice' => 'PDF invoice', 'pdf_delivery' => 'PDF delivery slip', 'hidden' => 'Hidden', 'unremovable' => 'Unremovable',
            'template' => 'Email template', 'module_name' => 'Module', 'sign' => 'Symbol', 'numeric_iso_code' => 'Numeric ISO code', 'precision' => 'Decimals',
            'call_prefix' => 'Call prefix', 'contains_states' => 'Contains states', 'need_identification_number' => 'Identification number required',
            'need_zip_code' => 'Zip code required', 'zip_code_format' => 'Zip code format', 'display_tax_label' => 'Display tax label',
            'id_reference' => 'Carrier reference', 'external_module_name' => 'External module', 'is_module' => 'Module', 'need_range' => 'Ranges required',
            'state' => 'State', 'product_type' => 'Product type', 'cache_has_attachments' => 'Has attachments', 'id_type_redirected' => 'Redirection target',
            'id_product_redirected' => 'Redirection product', 'id_shop_group' => 'Shop group', 'id_shop' => 'Shop', 'type' => 'Type', 'quantity' => 'Quantity',
        ];
        if (isset($common[$name])) {
            return Sr_Views::t($common[$name]);
        }
        if (isset($more[$name])) {
            return Sr_Views::t($more[$name]) . (strpos($name, 'id_') === 0 || $name === 'current_state' ? ' (ID)' : '');
        }
        $label = ucfirst(str_replace('_', ' ', preg_replace('/^id_(.+)$/', '$1', $name)));

        return strpos($name, 'id_') === 0 ? $label . ' (ID)' : $label;
    }
}

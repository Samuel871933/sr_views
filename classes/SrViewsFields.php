<?php
/**
 * Custom fields stored as real typed columns in `{p}sr_views_extra_<entity>` (one row per entity id),
 * the same layout as PrestaShop 9.2 "extra properties", so data can be migrated to the core later.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SrViewsFields
{
    const TYPES = [
        'text' => 'VARCHAR(255) NULL',
        'longtext' => 'TEXT NULL',
        'int' => 'INT NULL',
        'float' => 'DECIMAL(20,6) NULL',
        'bool' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'date' => 'DATE NULL',
        'select' => 'VARCHAR(255) NULL',
    ];

    private static $cache = [];

    public static function table($entityKey)
    {
        return _DB_PREFIX_ . 'sr_views_extra_' . preg_replace('/[^a-z_]/', '', $entityKey);
    }

    public static function getAll($entityKey)
    {
        if (!isset(self::$cache[$entityKey])) {
            $rows = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'sr_views_field` WHERE entity = \'' . pSQL($entityKey) . '\' ORDER BY position, id_field') ?: [];
            foreach ($rows as &$r) {
                $r['options'] = $r['options'] ? (json_decode($r['options'], true) ?: []) : [];
                $r['filterable'] = (bool) $r['filterable'];
                if ($r['type'] === 'longtext') {
                    $r['type'] = 'text';
                    $r['long'] = true;
                }
            }
            self::$cache[$entityKey] = $rows;
        }

        return self::$cache[$entityKey];
    }

    public static function create($entityKey, array $in)
    {
        $entity = SrViewsSchema::entity($entityKey);
        $code = mb_strtolower(trim((string) ($in['code'] ?? '')));
        $type = (string) ($in['type'] ?? '');
        $label = trim((string) ($in['label'] ?? ''));
        if (!preg_match('/^[a-z][a-z0-9_]{1,40}$/', $code)) {
            throw new SrViewsException(Sr_Views::t('Invalid code (lowercase letters, digits, _; 2 to 41 characters)'));
        }
        if (!isset(self::TYPES[$type])) {
            throw new SrViewsException(Sr_Views::t('Invalid type'));
        }
        if ($label === '' || mb_strlen($label) > 128) {
            throw new SrViewsException(Sr_Views::t('Label required (128 characters max)'));
        }
        foreach (self::getAll($entityKey) as $f) {
            if ($f['code'] === $code) {
                throw new SrViewsException(Sr_Views::t('This code already exists'));
            }
        }
        $options = [];
        if ($type === 'select') {
            $options = array_values(array_filter(array_map('trim', (array) ($in['options'] ?? [])), 'strlen'));
            if (!$options) {
                throw new SrViewsException(Sr_Views::t('A list needs at least one option'));
            }
        }
        $filterable = !empty($in['filterable']) && $type !== 'longtext';
        self::ensureTable($entity);
        $db = Db::getInstance();
        $col = 'f_' . $code;
        if (!$db->execute('ALTER TABLE `' . self::table($entityKey) . '` ADD COLUMN `' . $col . '` ' . self::TYPES[$type])) {
            throw new SrViewsException(Sr_Views::t('Column creation failed:') . ' ' . $db->getMsgError());
        }
        if ($filterable) {
            $db->execute('ALTER TABLE `' . self::table($entityKey) . '` ADD INDEX `idx_' . $col . '` (`' . $col . '`)');
        }
        $db->insert('sr_views_field', [
            'entity' => pSQL($entityKey), 'code' => pSQL($code), 'label' => pSQL($label), 'type' => pSQL($type),
            'options' => pSQL(json_encode($options)), 'filterable' => (int) $filterable, 'position' => count(self::getAll($entityKey)),
        ]);
        unset(self::$cache[$entityKey]);
    }

    public static function delete($entityKey, $code)
    {
        SrViewsSchema::entity($entityKey);
        foreach (self::getAll($entityKey) as $f) {
            if ($f['code'] === $code) {
                Db::getInstance()->execute('ALTER TABLE `' . self::table($entityKey) . '` DROP COLUMN `f_' . bqSQL($code) . '`');
                Db::getInstance()->delete('sr_views_field', 'id_field = ' . (int) $f['id_field']);
                unset(self::$cache[$entityKey]);

                return;
            }
        }
        throw new SrViewsException(Sr_Views::t('Field not found'));
    }

    public static function ensureTable(array $entity)
    {
        $class = $entity['class'];
        $pk = $class::$definition['primary'];
        Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS `' . self::table($entity['key']) . '` (`' . $pk . '` INT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');
    }

    /** Normalised value for storage, or exception. */
    public static function castValue(array $field, $value)
    {
        if ($value === '' || $value === null) {
            return $field['type'] === 'bool' ? 0 : null;
        }
        switch ($field['type']) {
            case 'int':
                if (!is_numeric($value)) {
                    throw new SrViewsException(Sr_Views::t('Whole number expected'));
                }

                return (int) $value;
            case 'float':
                $value = str_replace(',', '.', (string) $value);
                if (!is_numeric($value)) {
                    throw new SrViewsException(Sr_Views::t('Number expected'));
                }

                return (float) $value;
            case 'bool':
                return in_array($value, [true, 1, '1', 'true', 'on', 'oui'], true) ? 1 : 0;
            case 'date':
                $d = substr((string) $value, 0, 10);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !Validate::isDate($d)) {
                    throw new SrViewsException(Sr_Views::t('Date expected (YYYY-MM-DD)'));
                }

                return $d;
            case 'select':
                if (!in_array((string) $value, $field['options'], true)) {
                    throw new SrViewsException(Sr_Views::t('Value not in the list'));
                }

                return (string) $value;
            default:
                $value = (string) $value;
                if (empty($field['long']) && mb_strlen($value) > 255) {
                    throw new SrViewsException(Sr_Views::t('255 characters maximum'));
                }

                return $value;
        }
    }

    public static function saveValue($entityKey, $id, $code, $value)
    {
        $entity = SrViewsSchema::entity($entityKey);
        foreach (self::getAll($entityKey) as $f) {
            if ($f['code'] === $code) {
                $v = self::castValue($f, $value);
                $pk = $entity['class']::$definition['primary'];
                $sqlVal = $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : '\'' . pSQL($v, true) . '\'');
                Db::getInstance()->execute('INSERT INTO `' . self::table($entityKey) . '` (`' . $pk . '`, `f_' . $code . '`) VALUES (' . (int) $id . ', ' . $sqlVal . ') ON DUPLICATE KEY UPDATE `f_' . $code . '` = VALUES(`f_' . $code . '`)');

                return $v;
            }
        }
        throw new SrViewsException(Sr_Views::t('Field not found'));
    }

    public static function deleteRow($entityKey, $id)
    {
        $entity = SrViewsSchema::entity($entityKey);
        if (self::getAll($entityKey)) {
            Db::getInstance()->delete(substr(self::table($entityKey), strlen(_DB_PREFIX_)), '`' . $entity['class']::$definition['primary'] . '` = ' . (int) $id);
        }
    }
}

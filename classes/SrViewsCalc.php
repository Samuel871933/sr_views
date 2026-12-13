<?php
/**
 * User-built calculated columns ("rollups"): aggregate of a whitelisted related source, with optional conditions.
 * The stored config only holds keys and numbers; SQL is generated from SrViewsSchema sources, never from input.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SrViewsCalc
{
    const AGGS = [
        'count' => 'Count',
        'count_distinct' => 'Distinct count of',
        'sum' => 'Sum of',
        'avg' => 'Average of',
        'min' => 'Minimum of',
        'max' => 'Maximum of',
    ];

    private static $cache = [];

    public static function table()
    {
        return _DB_PREFIX_ . 'sr_views_calc';
    }

    public static function getAll($entityKey)
    {
        if (!isset(self::$cache[$entityKey])) {
            $rows = Db::getInstance()->executeS('SELECT * FROM `' . self::table() . '` WHERE entity = \'' . pSQL($entityKey) . '\' ORDER BY position, id_calc') ?: [];
            foreach ($rows as &$r) {
                $r['id_calc'] = (int) $r['id_calc'];
                $r['config'] = json_decode($r['config'], true) ?: [];
            }
            self::$cache[$entityKey] = $rows;
        }

        return self::$cache[$entityKey];
    }

    /** Columns for SrViewsSchema::columns(); a calc whose source vanished is skipped, not fatal. */
    public static function columns(array $entity)
    {
        $cols = [];
        foreach (self::getAll($entity['key']) as $c) {
            try {
                $b = self::build($entity, $c['config']);
            } catch (SrViewsException $e) {
                continue;
            }
            $id = 'calc.u' . $c['id_calc'];
            $cols[$id] = ['id' => $id, 'group' => Sr_Views::t('Calculations'), 'label' => $c['label'], 'type' => $b['type'], 'sql' => $b['sql'], 'join' => null, 'editable' => false, 'userCalc' => $c['id_calc']];
        }

        return $cols;
    }

    /** Sources as sent to the UI (no SQL). */
    public static function catalog(array $entity)
    {
        $out = [];
        foreach ($entity['sources'] ?? [] as $key => $s) {
            $fields = [];
            foreach ($s['fields'] as $fk => $f) {
                $fields[] = ['key' => $fk, 'label' => $f['label'], 'type' => $f['type']];
            }
            $out[] = ['key' => $key, 'label' => $s['label'], 'fields' => $fields, 'date' => isset($s['date']), 'valid' => isset($s['valid']), 'state' => isset($s['state'])];
        }

        return $out;
    }

    /**
     * @return array{sql: string, type: string}
     */
    public static function build(array $entity, array $cfg)
    {
        $src = $entity['sources'][$cfg['source'] ?? ''] ?? null;
        if (!$src) {
            throw new SrViewsException(Sr_Views::t('Unknown source'));
        }
        $agg = (string) ($cfg['agg'] ?? '');
        if (!isset(self::AGGS[$agg])) {
            throw new SrViewsException(Sr_Views::t('Unknown calculation'));
        }
        $field = null;
        if ($agg !== 'count') {
            $field = $src['fields'][$cfg['field'] ?? ''] ?? null;
            if (!$field) {
                throw new SrViewsException(Sr_Views::t('Choose the field to calculate'));
            }
            $numeric = in_array($field['type'], ['int', 'float'], true);
            if (($agg === 'sum' || $agg === 'avg') && !$numeric) {
                throw new SrViewsException(Sr_Views::t('Sum and average need a numeric field'));
            }
            if (($agg === 'min' || $agg === 'max') && !$numeric && $field['type'] !== 'date') {
                throw new SrViewsException(Sr_Views::t('Minimum and maximum need a number or a date'));
            }
        }
        switch ($agg) {
            case 'count':
                $expr = 'COUNT(*)';
                $type = 'int';
                break;
            case 'count_distinct':
                $expr = 'COUNT(DISTINCT ' . $field['sql'] . ')';
                $type = 'int';
                break;
            case 'sum':
                $expr = 'COALESCE(SUM(' . $field['sql'] . '), 0)';
                $type = $field['type'];
                break;
            case 'avg':
                $expr = 'AVG(' . $field['sql'] . ')';
                $type = 'float';
                break;
            default:
                $expr = strtoupper($agg) . '(' . $field['sql'] . ')';
                $type = $field['type'];
        }
        $where = [$src['link']];
        if (!empty($cfg['valid']) && isset($src['valid'])) {
            $where[] = $src['valid'];
        }
        $states = array_values(array_filter(array_map('intval', (array) ($cfg['states'] ?? []))));
        if ($states && isset($src['state'])) {
            $where[] = $src['state'] . ' IN (' . implode(',', $states) . ')';
        }
        $days = (int) ($cfg['days'] ?? 0);
        if ($days > 0 && isset($src['date'])) {
            $where[] = $src['date'] . ' >= NOW() - INTERVAL ' . min($days, 36500) . ' DAY';
        }

        return ['sql' => '(SELECT ' . $expr . ' FROM ' . $src['from'] . ' WHERE ' . implode(' AND ', $where) . ')', 'type' => $type];
    }

    public static function create($entityKey, array $in)
    {
        $entity = SrViewsSchema::entity($entityKey);
        $label = trim((string) ($in['label'] ?? ''));
        if ($label === '' || mb_strlen($label) > 128) {
            throw new SrViewsException(Sr_Views::t('Label required (128 characters max)'));
        }
        $c = (array) ($in['config'] ?? []);
        $cfg = [
            'source' => (string) ($c['source'] ?? ''),
            'agg' => (string) ($c['agg'] ?? ''),
            'field' => (string) ($c['field'] ?? ''),
            'valid' => !empty($c['valid']),
            'states' => array_values(array_filter(array_map('intval', (array) ($c['states'] ?? [])))),
            'days' => max(0, (int) ($c['days'] ?? 0)),
        ];
        self::build($entity, $cfg); // validates
        Db::getInstance()->insert('sr_views_calc', [
            'entity' => pSQL($entityKey), 'label' => pSQL($label), 'config' => pSQL(json_encode($cfg)), 'position' => count(self::getAll($entityKey)),
        ]);
        unset(self::$cache[$entityKey]);

        return (int) Db::getInstance()->Insert_ID();
    }

    public static function delete($entityKey, $id)
    {
        SrViewsSchema::entity($entityKey);
        if (!Db::getInstance()->delete('sr_views_calc', 'id_calc = ' . (int) $id . ' AND entity = \'' . pSQL($entityKey) . '\'')) {
            throw new SrViewsException(Sr_Views::t('Column not found'));
        }
        unset(self::$cache[$entityKey]);
    }

    public static function installSql()
    {
        return 'CREATE TABLE IF NOT EXISTS `' . self::table() . '` (
            `id_calc` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `entity` VARCHAR(32) NOT NULL,
            `label` VARCHAR(128) NOT NULL,
            `config` TEXT NOT NULL,
            `position` INT UNSIGNED NOT NULL DEFAULT 0,
            KEY `entity` (`entity`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';
    }
}

<?php
/**
 * Turns a view request (columns, AG Grid filter model, sort model, quick search) into SQL.
 * Only catalogue columns are accepted (whitelist); every value is typed or escaped.
 * Joins are added only for the columns actually used, and the count query only joins what filters need.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class SrViewsQuery
{
    const MAX_PAGE = 500;

    private $entity;
    private $cols;
    private $idLang;
    private $idShop;
    private $shopIds;

    public function __construct(array $entity, array $cols, Context $context)
    {
        $this->entity = $entity;
        $this->cols = $cols;
        $this->idLang = (int) $context->language->id;
        $this->idShop = (int) $context->shop->id;
        $this->shopIds = array_map('intval', Shop::getContextListShopID());
    }

    public function rows(array $req)
    {
        $select = $this->selectedColumns($req);
        $pk = $this->pk();
        $parts = ['main.`' . $pk . '` AS `__id`'];
        $used = [];
        foreach ($select as $id) {
            $c = $this->cols[$id];
            if (isset($c['enumKey'])) {
                // Enum columns return their key; the grid shows the label from the options (no join needed).
                $parts[] = '`' . str_replace('.', '`.`', $c['enumKey']) . '` AS `' . $id . '`';
                $alias = explode('.', $c['enumKey'])[0];
                if ($alias !== 'main') {
                    $used[] = $this->firstColOfAlias($alias);
                }
            } else {
                $parts[] = $this->expr($id) . ' AS `' . $id . '`';
                $used[] = $id;
            }
        }
        list($where, $whereCols) = $this->where($req);
        list($order, $orderCols) = $this->orderBy($req, $select);
        $used = array_merge($used, $orderCols);
        $start = max(0, (int) ($req['startRow'] ?? 0));
        $limit = min(self::MAX_PAGE, max(1, (int) ($req['endRow'] ?? 100) - $start));
        $sql = 'SELECT ' . implode(', ', $parts) . ' FROM ' . $this->from(array_merge($used, $whereCols))
            . ($where ? ' WHERE ' . $where : '') . ' ORDER BY ' . $order . ' LIMIT ' . $start . ', ' . ($limit + 1);
        $rows = Db::getInstance()->executeS($sql) ?: [];
        // One extra row tells the grid whether there is a next block, without a COUNT.
        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }
        $this->castRows($rows, $select);

        return ['rows' => $rows, 'lastRow' => $hasMore ? -1 : $start + count($rows)];
    }

    public function count(array $req)
    {
        list($where, $whereCols) = $this->where($req);
        $sql = 'SELECT COUNT(*) FROM ' . $this->from($whereCols) . ($where ? ' WHERE ' . $where : '');

        return (int) Db::getInstance()->getValue($sql, false);
    }

    /** Yields all rows of the view (CSV export), in chunks to keep memory flat. */
    public function each(array $req, $chunk = 2000)
    {
        $start = 0;
        do {
            $q = $req;
            $q['startRow'] = $start;
            $q['endRow'] = $start + self::MAX_PAGE;
            $res = $this->rows($q);
            foreach ($res['rows'] as $r) {
                yield $r;
            }
            $start += self::MAX_PAGE;
        } while ($res['lastRow'] === -1);
    }

    private function pk()
    {
        $class = $this->entity['class'];

        return $class::$definition['primary'];
    }

    public function selectedColumns(array $req)
    {
        $ids = array_values(array_filter((array) ($req['columns'] ?? []), function ($id) {
            return is_string($id) && isset($this->cols[$id]);
        }));

        return $ids ?: array_values(array_filter($this->entity['default'], function ($id) {
            return isset($this->cols[$id]);
        }));
    }

    private function col($id)
    {
        if (!is_string($id) || !isset($this->cols[$id])) {
            throw new SrViewsException(Sr_Views::t('Unknown column:') . ' ' . (is_string($id) ? $id : '?'));
        }

        return $this->cols[$id];
    }

    private function expr($id)
    {
        $c = $this->col($id);
        if (isset($c['sql'])) {
            return str_replace(['{p}', '{lang}', '{shop}'], [_DB_PREFIX_, (int) $this->idLang, (int) $this->idShop], $c['sql']);
        }
        list($alias, $field) = explode('.', $id, 2);

        return '`' . $alias . '`.`' . $field . '`';
    }

    /** FROM clause with only the joins needed by the given column ids. */
    private function from(array $colIds)
    {
        $needed = [];
        foreach ($colIds as $id) {
            $c = $this->col($id);
            if (!empty($c['join'])) {
                $needed[$c['join']] = true;
            }
            if (isset($c['sql']) && preg_match_all('/\b(main_[ls])\./', $c['sql'], $m)) {
                foreach ($m[1] as $a) {
                    $needed[$a] = true;
                }
            }
        }
        $class = $this->entity['class'];
        $def = $class::$definition;
        $sql = '`' . _DB_PREFIX_ . $def['table'] . '` main';
        $joins = [];
        $this->addJoins($joins, 'main', $def, null, $needed);
        foreach ($this->entity['relations'] as $alias => $rel) {
            $relClass = $rel['class'];
            $rdef = $relClass::$definition;
            if (!isset($needed[$alias]) && !isset($needed[$alias . '_l']) && !isset($needed[$alias . '_s'])) {
                continue;
            }
            $this->requireRelation($joins, $alias, $needed);
            $this->addJoins($joins, $alias, $rdef, $rel, $needed);
        }
        if (isset($needed['extra'])) {
            $joins['extra'] = 'LEFT JOIN `' . SrViewsFields::table($this->entity['key']) . '` extra ON extra.`' . $def['primary'] . '` = main.`' . $def['primary'] . '`';
        }

        return $sql . ($joins ? ' ' . implode(' ', $this->orderJoins($joins)) : '');
    }

    private function requireRelation(array &$joins, $alias, array &$needed)
    {
        $rel = $this->entity['relations'][$alias];
        if (isset($rel['from']) && !isset($joins[$rel['from']])) {
            $needed[$rel['from']] = true;
            $this->requireRelation($joins, $rel['from'], $needed);
            $parent = $this->entity['relations'][$rel['from']];
            $parentClass = $parent['class'];
            $this->addJoins($joins, $rel['from'], $parentClass::$definition, $parent, $needed);
        }
    }

    private function addJoins(array &$joins, $alias, array $def, $rel, array $needed)
    {
        $pk = $def['primary'];
        $table = _DB_PREFIX_ . $def['table'];
        if ($rel !== null && !isset($joins[$alias])) {
            $from = isset($rel['from']) ? $rel['from'] : 'main';
            $on = '`' . $alias . '`.`' . (isset($rel['pk']) ? $rel['pk'] : $pk) . '` = `' . $from . '`.`' . $rel['fk'] . '`';
            if (isset($rel['on'])) {
                $on .= ' ' . str_replace(['{a}', '{shop}'], ['`' . $alias . '`', $this->idShop], $rel['on']);
            }
            $joins[$alias] = 'LEFT JOIN `' . $table . '` `' . $alias . '` ON ' . $on;
        }
        if (isset($needed[$alias . '_l']) && !isset($joins[$alias . '_l'])) {
            $joins[$alias . '_l'] = 'LEFT JOIN `' . $table . '_lang` `' . $alias . '_l` ON `' . $alias . '_l`.`' . $pk . '` = `' . $alias . '`.`' . $pk . '` AND `' . $alias . '_l`.id_lang = ' . $this->idLang
                . (!empty($def['multilang_shop']) ? ' AND `' . $alias . '_l`.id_shop = ' . $this->idShop : '');
        }
        if (isset($needed[$alias . '_s']) && !isset($joins[$alias . '_s'])) {
            $joins[$alias . '_s'] = 'LEFT JOIN `' . $table . '_shop` `' . $alias . '_s` ON `' . $alias . '_s`.`' . $pk . '` = `' . $alias . '`.`' . $pk . '` AND `' . $alias . '_s`.id_shop = ' . $this->idShop;
        }
    }

    /** Parent relations must be joined before the relations built on them. */
    private function orderJoins(array $joins)
    {
        $out = [];
        $visit = function ($alias) use (&$visit, &$out, $joins) {
            if (isset($out[$alias]) || !isset($joins[$alias])) {
                return;
            }
            $base = preg_replace('/_[ls]$/', '', $alias);
            if ($base !== $alias) {
                $visit($base);
            } elseif (isset($this->entity['relations'][$alias]['from'])) {
                $visit($this->entity['relations'][$alias]['from']);
            }
            $out[$alias] = $joins[$alias];
        };
        foreach (array_keys($joins) as $a) {
            $visit($a);
        }

        return array_values($out);
    }

    /** @return array [sql, column ids used] */
    private function where(array $req)
    {
        $conds = [];
        $used = [];
        $class = $this->entity['class'];
        $def = $class::$definition;
        if (isset($def['fields']['id_shop']) && Shop::isFeatureActive()) {
            $conds[] = 'main.id_shop IN (' . implode(',', $this->shopIds) . ')';
        }
        if (isset($def['fields']['deleted'])) {
            $conds[] = 'main.deleted = 0';
        }
        if ($this->entity['key'] === 'product') {
            // The product must exist in the context shop.
            $used[] = 'main_s.active';
            $conds[] = 'main_s.id_product IS NOT NULL';
        }
        foreach ((array) ($req['filterModel'] ?? []) as $id => $model) {
            $c = $this->col($id);
            $sql = $this->filterSql($id, $c, (array) $model);
            if ($sql !== '') {
                $conds[] = $sql;
                $used[] = isset($c['enumKey']) && strpos($c['enumKey'], 'main.') !== 0 ? $this->firstColOfAlias(explode('.', $c['enumKey'])[0]) : $id;
            }
        }
        $q = trim((string) ($req['quickSearch'] ?? ''));
        if ($q !== '') {
            $or = [];
            if (ctype_digit($q)) {
                $or[] = 'main.`' . $this->pk() . '` = ' . (int) $q;
            }
            foreach ($this->selectedColumns($req) as $id) {
                if ($this->cols[$id]['type'] === 'text' && !isset($this->cols[$id]['sql'])) {
                    $or[] = $this->expr($id) . ' LIKE \'%' . $this->like($q) . '%\'';
                    $used[] = $id;
                }
            }
            if ($or) {
                $conds[] = '(' . implode(' OR ', $or) . ')';
            }
        }

        return [implode(' AND ', $conds), $used];
    }

    /** Any column living in the given table alias, so from() joins it. */
    private function firstColOfAlias($alias)
    {
        foreach ($this->cols as $id => $c) {
            if (isset($c['join']) && $c['join'] === $alias) {
                return $id;
            }
        }
        throw new SrViewsException(Sr_Views::t('Unknown alias'));
    }

    private function filterSql($id, array $c, array $m)
    {
        if (isset($m['operator'], $m['conditions']) && is_array($m['conditions'])) {
            $op = strtoupper($m['operator']) === 'OR' ? ' OR ' : ' AND ';
            $parts = array_filter(array_map(function ($sub) use ($id, $c) {
                return $this->filterSql($id, $c, (array) $sub);
            }, array_slice($m['conditions'], 0, 5)));

            return $parts ? '(' . implode($op, $parts) . ')' : '';
        }
        $e = $this->expr($id);
        $type = $m['type'] ?? '';
        if ($type === 'blank') {
            return '(' . $e . ' IS NULL OR ' . $e . ' = \'\')';
        }
        if ($type === 'notBlank') {
            return '(' . $e . ' IS NOT NULL AND ' . $e . ' <> \'\')';
        }
        switch ($m['filterType'] ?? '') {
            case 'text':
                $v = (string) ($m['filter'] ?? '');
                $l = $this->like($v);
                $map = [
                    'contains' => "LIKE '%$l%'", 'notContains' => "NOT LIKE '%$l%'", 'startsWith' => "LIKE '$l%'",
                    'endsWith' => "LIKE '%$l'", 'equals' => "= '" . pSQL($v) . "'", 'notEqual' => "<> '" . pSQL($v) . "'",
                ];

                return isset($map[$type]) ? $e . ' ' . $map[$type] : '';
            case 'number':
                $a = (float) ($m['filter'] ?? 0);
                $b = (float) ($m['filterTo'] ?? 0);

                return $this->compare($e, $type, $a, $b);
            case 'date':
                $a = $this->date($m['dateFrom'] ?? null);
                $b = $this->date($m['dateTo'] ?? null);
                if ($a === null) {
                    return '';
                }
                // Compare on whole days so "equals 2026-12-01" matches every time of that day.
                if ($type === 'equals') {
                    return '(' . $e . " >= '$a 00:00:00' AND " . $e . " <= '$a 23:59:59')";
                }
                if ($type === 'notEqual') {
                    return '(' . $e . " < '$a 00:00:00' OR " . $e . " > '$a 23:59:59')";
                }
                if ($type === 'greaterThan') {
                    return $e . " > '$a 23:59:59'";
                }
                if ($type === 'lessThan') {
                    return $e . " < '$a 00:00:00'";
                }
                if ($type === 'inRange' && $b !== null) {
                    return '(' . $e . " >= '$a 00:00:00' AND " . $e . " <= '$b 23:59:59')";
                }

                return '';
            case 'enum':
                $vals = array_slice((array) ($m['values'] ?? []), 0, 500);
                if (!$vals) {
                    return '';
                }
                $target = isset($c['enumKey']) ? '`' . str_replace('.', '`.`', $c['enumKey']) . '`' : $e;
                $isInt = isset($c['enumKey']);
                $list = implode(',', array_map(function ($v) use ($isInt) {
                    return $isInt ? (int) $v : '\'' . pSQL((string) $v) . '\'';
                }, $vals));

                return $target . ' IN (' . $list . ')';
            case 'bool':
                if (!isset($m['value']) || $m['value'] === '') {
                    return '';
                }

                return $m['value'] ? $e . ' = 1' : '(' . $e . ' = 0 OR ' . $e . ' IS NULL)';
        }

        return '';
    }

    private function compare($e, $type, $a, $b)
    {
        $ops = ['equals' => '=', 'notEqual' => '<>', 'greaterThan' => '>', 'greaterThanOrEqual' => '>=', 'lessThan' => '<', 'lessThanOrEqual' => '<='];
        if (isset($ops[$type])) {
            return $e . ' ' . $ops[$type] . ' ' . $a;
        }
        if ($type === 'inRange') {
            return '(' . $e . ' BETWEEN ' . min($a, $b) . ' AND ' . max($a, $b) . ')';
        }

        return '';
    }

    private function orderBy(array $req, array $selected)
    {
        $parts = [];
        $cols = [];
        foreach (array_slice((array) ($req['sortModel'] ?? []), 0, 3) as $s) {
            $id = $s['colId'] ?? null;
            if (is_string($id) && isset($this->cols[$id]) && in_array($id, $selected, true)) {
                $dir = (isset($s['sort']) && $s['sort'] === 'asc') ? ' ASC' : ' DESC';
                $c = $this->cols[$id];
                if (isset($c['enumKey']) && !empty($c['options'])) {
                    // Options are already sorted by label: sort on the key position, no join needed.
                    $parts[] = 'FIELD(`' . str_replace('.', '`.`', $c['enumKey']) . '`, ' . implode(',', array_map(function ($o) {
                        return (int) $o['value'];
                    }, $c['options'])) . ')' . $dir;
                    $alias = explode('.', $c['enumKey'])[0];
                    if ($alias !== 'main') {
                        $cols[] = $this->firstColOfAlias($alias);
                    }
                } else {
                    $parts[] = $this->expr($id) . $dir;
                    $cols[] = $id;
                }
            }
        }
        // Stable paging: always end with the primary key.
        $parts[] = 'main.`' . $this->pk() . '` DESC';

        return [implode(', ', $parts), $cols];
    }

    private function like($v)
    {
        return pSQL(addcslashes((string) $v, '%_\\'));
    }

    private function date($v)
    {
        if (!is_string($v) || !preg_match('/^(\d{4}-\d{2}-\d{2})/', $v, $m)) {
            return null;
        }

        return $m[1];
    }

    private function castRows(array &$rows, array $select)
    {
        $types = [];
        foreach ($select as $id) {
            $types[$id] = $this->cols[$id]['type'];
        }
        foreach ($rows as &$r) {
            $r['__id'] = (int) $r['__id'];
            foreach ($types as $id => $t) {
                if ($r[$id] === null) {
                    continue;
                }
                if ($t === 'int') {
                    $r[$id] = (int) $r[$id];
                } elseif ($t === 'float') {
                    $r[$id] = (float) $r[$id];
                } elseif ($t === 'bool') {
                    $r[$id] = (bool) $r[$id];
                } elseif ($t === 'enum' && isset($this->cols[$id]['enumKey'])) {
                    $r[$id] = (int) $r[$id];
                } elseif ($t === 'date' && strpos($r[$id], '0000-00-00') === 0) {
                    $r[$id] = null;
                }
            }
        }
    }
}

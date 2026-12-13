<?php
/**
 * Hosts the React app and its JSON API (index.php?controller=AdminSrViews&ajax=1&action=...).
 * Uses the legacy ModuleAdminController on purpose: it is the one admin controller API stable from 1.7 to 9.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminSrViewsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
    }

    public function initContent()
    {
        $entities = [];
        $links = [];
        foreach (SrViewsSchema::entities() as $key => $e) {
            if (!$this->entityAccess($e, 'view')) {
                continue;
            }
            $entities[] = ['key' => $key, 'label' => $e['label'], 'auto' => !empty($e['auto'])];
            if (isset($e['admin'])) {
                $links[$key] = $this->context->link->getAdminLink('AdminSrViews') . '&ajax=1&action=open&entity=' . urlencode($key) . '&id=999999999';
            }
        }
        if (!$entities) {
            $this->errors[] = Sr_Views::t('You do not have access to any list of this module');
            parent::initContent();

            return;
        }
        // Preload schemas + the first page of the requested listing: the grid renders without any extra round trip.
        $preload = ['schemas' => [], 'rows' => null];
        foreach ($entities as $e) {
            $preload['schemas'][$e['key']] = $this->schemaPayload($e['key']);
        }
        $first = Tools::getValue('entity');
        $first = isset($preload['schemas'][$first]) ? $first : $entities[0]['key'];
        $query = $this->query(['entity' => $first]);
        $preload['rows'] = ['entity' => $first, 'count' => $query->count([])] + $query->rows(['startRow' => 0, 'endRow' => 100]);
        $dist = $this->module->getLocalPath() . 'views/dist/';
        $this->context->smarty->assign([
            'sr_views_config' => json_encode([
                'ajaxUrl' => $this->context->link->getAdminLink('AdminSrViews'),
                'entities' => $entities,
                'detailLinks' => $links,
                'canEdit' => (bool) $this->access('edit'),
                'canDelete' => (bool) $this->access('delete'),
                'canManageFields' => (bool) ($this->access('add') && $this->access('delete')),
                'employeeId' => (int) $this->context->employee->id,
                'locale' => $this->context->language->locale ?? $this->context->language->language_code,
                'currencySign' => $this->context->currency->sign,
                'preload' => $preload,
                'i18n' => SrViewsI18n::all(),
            ]),
            'sr_views_js' => $this->module->getPathUri() . 'views/dist/app.js?v=' . @filemtime($dist . 'app.js'),
            'sr_views_css' => $this->module->getPathUri() . 'views/dist/app.css?v=' . @filemtime($dist . 'app.css'),
        ]);
        $this->content = $this->context->smarty->fetch($this->module->getLocalPath() . 'views/templates/admin/app.tpl');
        parent::initContent();
    }

    // ---- JSON API -----------------------------------------------------------------

    public function ajaxProcessSchema()
    {
        $this->api(function ($in) {
            return $this->schemaPayload($in['entity'] ?? '');
        });
    }

    private function schemaPayload($key)
    {
        $entity = $this->entity($key, 'view');
        $out = [];
        foreach (SrViewsSchema::columns($entity) as $c) {
            unset($c['sql'], $c['join'], $c['field']);
            $out[] = $c;
        }

        return [
            'columns' => $out,
            'default' => $entity['default'],
            'fields' => SrViewsFields::getAll($entity['key']),
            'calcs' => array_map(function ($c) {
                return ['id' => $c['id_calc'], 'label' => $c['label'], 'config' => $c['config']];
            }, SrViewsCalc::getAll($entity['key'])),
            'calcSources' => SrViewsCalc::catalog($entity),
            'orderStates' => array_map(function ($s) {
                return ['id' => (int) $s['id_order_state'], 'name' => $s['name'], 'color' => $s['color']];
            }, OrderState::getOrderStates((int) $this->context->language->id)),
            'views' => $this->listViews($entity['key']),
            'canDelete' => $this->deletable($entity) && $this->entityAccess($entity, 'delete'),
        ];
    }

    public function ajaxProcessRows()
    {
        $this->api(function ($in) {
            $t = microtime(true);
            $res = $this->query($in)->rows($in);
            $res['ms'] = (int) round((microtime(true) - $t) * 1000);

            return $res;
        });
    }

    public function ajaxProcessCount()
    {
        $this->api(function ($in) {
            $t = microtime(true);

            return ['count' => $this->query($in)->count($in), 'ms' => (int) round((microtime(true) - $t) * 1000)];
        });
    }

    public function ajaxProcessSave()
    {
        $this->api(function ($in) {
            $this->requireAccess('edit');

            return ['value' => $this->saveCell($in['entity'] ?? '', (int) ($in['id'] ?? 0), (string) ($in['col'] ?? ''), $in['value'] ?? null)];
        });
    }

    public function ajaxProcessBulk()
    {
        $this->api(function ($in) {
            $this->requireAccess('edit');
            $ids = array_slice(array_unique(array_map('intval', (array) ($in['ids'] ?? []))), 0, 1000);
            $errors = [];
            foreach ($ids as $id) {
                try {
                    $this->saveCell($in['entity'] ?? '', $id, (string) ($in['col'] ?? ''), $in['value'] ?? null);
                } catch (SrViewsException $e) {
                    $errors[] = '#' . $id . ' : ' . $e->getMessage();
                }
            }

            return ['done' => count($ids) - count($errors), 'errors' => array_slice($errors, 0, 20)];
        });
    }

    public function ajaxProcessBulkDelete()
    {
        $this->api(function ($in) {
            $this->requireAccess('delete');
            $entity = $this->entity($in['entity'] ?? '', 'delete');
            if (!$this->deletable($entity)) {
                throw new SrViewsException(Sr_Views::t('These records cannot be deleted here'));
            }
            $class = $entity['class'];
            $ids = array_slice(array_unique(array_map('intval', (array) ($in['ids'] ?? []))), 0, 1000);
            $errors = [];
            foreach ($ids as $id) {
                // Through ObjectModel::delete(): core cleanup (images, stock, associations…) and delete hooks run.
                $obj = new $class($id);
                try {
                    if (!Validate::isLoadedObject($obj) || !$obj->delete()) {
                        $errors[] = '#' . $id . ' : ' . Sr_Views::t('deletion refused by PrestaShop');
                    }
                } catch (Exception $e) {
                    $errors[] = '#' . $id . ' : ' . $e->getMessage();
                }
            }

            return ['done' => count($ids) - count($errors), 'errors' => array_slice($errors, 0, 20)];
        });
    }

    /** ID link target: redirects to the PrestaShop edit page of the row (legacy or Symfony, resolved by the core). */
    public function ajaxProcessOpen()
    {
        $entity = SrViewsSchema::entities()[(string) Tools::getValue('entity')] ?? [];
        $id = (int) Tools::getValue('id');
        if (empty($entity['admin']) || $id <= 0 || !$this->access('view') || !$this->entityAccess($entity, 'view')) {
            Tools::redirectAdmin($this->context->link->getAdminLink('AdminSrViews'));
        }
        $params = [];
        parse_str($entity['admin']['params'] . $id, $params);
        if (!empty($entity['admin']['withParents'])) {
            // e.g. an attribute value page needs its group id: pass every id_xxx of the object, the core keeps what the route uses.
            $class = $entity['class'];
            $obj = new $class($id);
            foreach ($class::$definition['fields'] as $name => $f) {
                if (strpos($name, 'id_') === 0 && empty($f['lang']) && !isset($params[$name]) && isset($obj->{$name}) && is_numeric($obj->{$name}) && (int) $obj->{$name} > 0) {
                    $params[$name] = (int) $obj->{$name};
                }
            }
        }
        $sf = [];
        if (!empty($entity['admin']['route'])) {
            // Symfony page: fill its placeholders (the free one is the row id, the others come from _legacy_parameters).
            $sf = ['route' => $entity['admin']['route']];
            $mapped = $entity['admin']['legacy'];
            $free = array_diff($entity['admin']['placeholders'], array_keys($mapped));
            foreach ($entity['admin']['placeholders'] as $ph) {
                $key = isset($mapped[$ph]) ? $mapped[$ph] : null;
                if ($key !== null && isset($params[$key])) {
                    $sf[$ph] = $params[$key];
                } elseif ($key === null && count($free) === 1) {
                    $sf[$ph] = $id;
                } else {
                    $sf = []; // cannot fill it: let the core convert the legacy link
                    break;
                }
            }
        }
        // Without a route, getAdminLink converts legacy params to the Symfony page itself when it is migrated (1.7.5+).
        Tools::redirectAdmin($this->context->link->getAdminLink($entity['admin']['controller'], true, $sf, $sf ? [] : $params));
    }

    /** CSV export of the whole filtered view (GET with ?payload=<json>, opened in a new tab). */
    public function ajaxProcessExport()
    {
        try {
            $this->requireAccess('view');
            $in = json_decode((string) Tools::getValue('payload'), true) ?: [];
            $entity = $this->entity($in['entity'] ?? '', 'view');
            $cols = SrViewsSchema::columns($entity);
            $query = new SrViewsQuery($entity, $cols, $this->context);
            $select = $query->selectedColumns($in);
            @set_time_limit(0);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $entity['key'] . '-' . date('Ymd-His') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
            fputcsv($out, array_map(function ($id) use ($cols) {
                return $cols[$id]['group'] . ' - ' . $cols[$id]['label'];
            }, $select), ';');
            $labels = [];
            foreach ($select as $id) {
                if (!empty($cols[$id]['enumKey'])) {
                    foreach ($cols[$id]['options'] as $o) {
                        $labels[$id][$o['value']] = $o['label'];
                    }
                }
            }
            foreach ($query->each($in) as $row) {
                $line = [];
                foreach ($select as $id) {
                    $v = $row[$id];
                    if (isset($labels[$id])) {
                        $v = isset($labels[$id][$v]) ? $labels[$id][$v] : $v;
                    } elseif (is_bool($v)) {
                        $v = Sr_Views::t($v ? 'Yes' : 'No');
                    } elseif (is_float($v)) {
                        $v = str_replace('.', ',', (string) $v);
                    } elseif (is_string($v) && $v !== '' && strpbrk($v[0], '=+-@') !== false) {
                        $v = "'" . $v; // CSV/formula injection guard
                    }
                    $line[] = $v;
                }
                fputcsv($out, $line, ';');
            }
            fclose($out);
        } catch (SrViewsException $e) {
            header('Content-Type: text/plain; charset=utf-8', true, 400);
            echo $e->getMessage();
        }
        exit;
    }

    public function ajaxProcessSaveView()
    {
        $this->api(function ($in) {
            $entity = $this->entity($in['entity'] ?? '', 'view');
            $name = trim((string) ($in['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 128) {
                throw new SrViewsException(Sr_Views::t('View name required (128 characters max)'));
            }
            $config = json_encode($in['config'] ?? []);
            if (strlen($config) > 200000) {
                throw new SrViewsException(Sr_Views::t('View too large'));
            }
            $data = ['name' => pSQL($name), 'shared' => (int) !empty($in['shared']), 'config' => pSQL($config, true), 'date_upd' => date('Y-m-d H:i:s')];
            $id = (int) ($in['id'] ?? 0);
            $db = Db::getInstance();
            if ($id) {
                $this->ownedView($id);
                $db->update('sr_views_view', $data, 'id_view = ' . $id);
            } else {
                $db->insert('sr_views_view', $data + ['id_employee' => (int) $this->context->employee->id, 'entity' => pSQL($entity['key'])]);
                $id = (int) $db->Insert_ID();
            }

            return ['id' => $id, 'views' => $this->listViews($entity['key'])];
        });
    }

    public function ajaxProcessDeleteView()
    {
        $this->api(function ($in) {
            $view = $this->ownedView((int) ($in['id'] ?? 0));
            Db::getInstance()->delete('sr_views_view', 'id_view = ' . (int) $view['id_view']);

            return ['views' => $this->listViews($view['entity'])];
        });
    }

    public function ajaxProcessCreateField()
    {
        $this->api(function ($in) {
            $this->requireAccess('add');
            $this->entity($in['entity'] ?? '', 'view');
            SrViewsFields::create($in['entity'] ?? '', (array) ($in['field'] ?? []));

            return ['ok' => true];
        });
    }

    public function ajaxProcessDeleteField()
    {
        $this->api(function ($in) {
            $this->requireAccess('delete');
            $this->entity($in['entity'] ?? '', 'view');
            SrViewsFields::delete($in['entity'] ?? '', (string) ($in['code'] ?? ''));

            return ['ok' => true];
        });
    }

    public function ajaxProcessCreateCalc()
    {
        $this->api(function ($in) {
            $this->requireAccess('add');
            $this->entity($in['entity'] ?? '', 'view');

            return ['id' => SrViewsCalc::create($in['entity'] ?? '', (array) ($in['calc'] ?? []))];
        });
    }

    public function ajaxProcessDeleteCalc()
    {
        $this->api(function ($in) {
            $this->requireAccess('delete');
            $this->entity($in['entity'] ?? '', 'view');
            SrViewsCalc::delete($in['entity'] ?? '', (int) ($in['id'] ?? 0));

            return ['ok' => true];
        });
    }

    /** Entities that can be added as a view (discovered, not shown yet). */
    public function ajaxProcessAvailableEntities()
    {
        $this->api(function () {
            $shown = SrViewsSchema::entities();
            $out = [];
            foreach (SrViewsRegistry::discovered() as $key => $m) {
                if (!isset($shown[$key])) {
                    $out[] = ['key' => $key, 'label' => $m['label'], 'class' => $m['class'], 'table' => $m['table'], 'rows' => $m['rows']];
                }
            }
            usort($out, function ($a, $b) {
                return strcmp(mb_strtolower($a['label']), mb_strtolower($b['label']));
            });

            return ['entities' => $out];
        });
    }

    public function ajaxProcessAddEntity()
    {
        $this->api(function ($in) {
            $this->requireAccess('add');
            SrViewsRegistry::add((string) ($in['entity'] ?? ''));

            return ['ok' => true];
        });
    }

    public function ajaxProcessRemoveEntity()
    {
        $this->api(function ($in) {
            $this->requireAccess('delete');
            SrViewsRegistry::remove((string) ($in['entity'] ?? ''));

            return ['ok' => true];
        });
    }

    // ---- internals ------------------------------------------------------------------

    private function api(callable $fn)
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            // Ajax actions run before the core's own view check (Controller::run), so it is enforced here.
            $this->requireAccess('view');
            $in = json_decode((string) file_get_contents('php://input'), true);
            echo json_encode(['ok' => true] + $fn(is_array($in) ? $in : []));
        } catch (SrViewsException $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            http_response_code(500);
            PrestaShopLogger::addLog('sr_views: ' . $e->getMessage(), 3);
            echo json_encode(['ok' => false, 'error' => _PS_MODE_DEV_ ? $e->getMessage() : Sr_Views::t('Server error (see the logs)')]);
        }
        exit;
    }

    private function query(array $in)
    {
        $entity = $this->entity($in['entity'] ?? '', 'view');

        return new SrViewsQuery($entity, SrViewsSchema::columns($entity), $this->context);
    }

    private function deletable(array $entity)
    {
        return !in_array($entity['class'], SrViewsRegistry::TRANSACTIONAL, true);
    }

    /** Entity config, if the employee holds $action on it. */
    private function entity($key, $action)
    {
        $entity = SrViewsSchema::entity($key);
        if (!$this->entityAccess($entity, $action)) {
            throw new SrViewsException(Sr_Views::t('You do not have access to this data'));
        }

        return $entity;
    }

    /**
     * Rights on an entity follow its native back-office page: whoever cannot see customers in PrestaShop
     * cannot see them here either. Entities without a native page are super admin only.
     */
    private function entityAccess(array $entity, $action)
    {
        $employee = $this->context->employee;
        if ($employee->isSuperAdmin()) {
            return true;
        }
        $idTab = empty($entity['admin']['controller']) ? 0 : (int) Tab::getIdFromClassName($entity['admin']['controller']);
        $access = $idTab ? Profile::getProfileAccess((int) $employee->id_profile, $idTab) : false;

        return !empty($access[$action]);
    }

    private function requireAccess($action)
    {
        if (!$this->access($action)) {
            throw new SrViewsException(Sr_Views::t('You do not have permission for this action'));
        }
    }

    private function listViews($entityKey)
    {
        $rows = Db::getInstance()->executeS('SELECT v.id_view, v.id_employee, v.name, v.shared, v.config, CONCAT(e.firstname, " ", e.lastname) AS owner
            FROM `' . _DB_PREFIX_ . 'sr_views_view` v LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.id_employee = v.id_employee
            WHERE v.entity = \'' . pSQL($entityKey) . '\' AND (v.id_employee = ' . (int) $this->context->employee->id . ' OR v.shared = 1)
            ORDER BY v.name') ?: [];
        foreach ($rows as &$r) {
            $r['id_view'] = (int) $r['id_view'];
            $r['shared'] = (bool) $r['shared'];
            $r['mine'] = (int) $r['id_employee'] === (int) $this->context->employee->id;
            $r['config'] = json_decode($r['config'], true) ?: [];
            unset($r['id_employee']);
        }

        return $rows;
    }

    private function ownedView($id)
    {
        $view = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'sr_views_view` WHERE id_view = ' . (int) $id);
        if (!$view) {
            throw new SrViewsException(Sr_Views::t('View not found'));
        }
        if ((int) $view['id_employee'] !== (int) $this->context->employee->id && !$this->context->employee->isSuperAdmin()) {
            throw new SrViewsException(Sr_Views::t('Only the author of the view can change it'));
        }

        return $view;
    }

    /** Saves one cell through the core ObjectModel (so validation and core/module hooks run). */
    private function saveCell($entityKey, $id, $colId, $value)
    {
        $entity = $this->entity($entityKey, 'edit');
        $cols = SrViewsSchema::columns($entity);
        if (!isset($cols[$colId]) || empty($cols[$colId]['editable']) || $id <= 0) {
            throw new SrViewsException(Sr_Views::t('This column cannot be edited'));
        }
        $col = $cols[$colId];
        if (!empty($col['extra'])) {
            return SrViewsFields::saveValue($entityKey, $id, substr($colId, strlen('extra.f_')), $value);
        }
        if ($entityKey === 'order' && $colId === 'state_l.name') {
            return $this->changeOrderState($id, (int) $value);
        }
        $class = $entity['class'];
        $field = $col['field'];
        if (!empty($col['enumKey']) && strpos($col['enumKey'], 'main.') === 0) {
            $field = substr($col['enumKey'], 5); // relation list: store the chosen id in the foreign key
            $col['type'] = 'int';
        }
        $def = $class::$definition['fields'][$field];
        $idLang = !empty($def['lang']) ? (int) $this->context->language->id : null;
        $obj = $class === 'Product' ? new Product($id, false, $idLang) : new $class($id, $idLang);
        if (!Validate::isLoadedObject($obj)) {
            throw new SrViewsException(Sr_Views::t('Record not found'));
        }
        switch ($col['type']) {
            case 'bool': $value = in_array($value, [true, 1, '1', 'true'], true) ? 1 : 0; break;
            case 'int': $value = (int) $value; break;
            case 'float': $value = (float) str_replace(',', '.', (string) $value); break;
            case 'date': $value = $value ? substr((string) $value, 0, 19) : null; break;
            default: $value = (string) $value;
        }
        $check = $obj->validateField($field, $value, $idLang, [], true);
        if ($check !== true) {
            throw new SrViewsException(strip_tags((string) $check));
        }
        $obj->{$field} = $value;
        if (!$obj->update()) {
            throw new SrViewsException(Sr_Views::t('Save refused by PrestaShop'));
        }

        return $value;
    }

    private function changeOrderState($idOrder, $idState)
    {
        $order = new Order($idOrder);
        $state = new OrderState($idState, (int) $this->context->language->id);
        if (!Validate::isLoadedObject($order) || !Validate::isLoadedObject($state)) {
            throw new SrViewsException(Sr_Views::t('Order or status not found'));
        }
        if ((int) $order->current_state === $idState) {
            return $idState;
        }
        $history = new OrderHistory();
        $history->id_order = $order->id;
        $history->id_employee = (int) $this->context->employee->id;
        $history->changeIdOrderState($idState, $order, !$order->hasInvoice());
        // addWithemail() also returns false when only the e-mail fails; the state is changed once the history row exists.
        if (!$history->addWithemail(true) && !$history->id) {
            throw new SrViewsException(Sr_Views::t('Status change failed'));
        }

        return $idState;
    }
}

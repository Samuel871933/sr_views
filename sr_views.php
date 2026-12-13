<?php
/**
 * SR Views: configurable, fast back-office listings (React UI) + custom fields on entities.
 * Compatible PrestaShop 1.7.x to 9.x: relies only on ModuleAdminController, Db, ObjectModel::$definition
 * and hooks that exist in every version.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/SrViewsException.php';
require_once __DIR__ . '/classes/SrViewsSchema.php';
require_once __DIR__ . '/classes/SrViewsFields.php';
require_once __DIR__ . '/classes/SrViewsCalc.php';
require_once __DIR__ . '/classes/SrViewsRegistry.php';
require_once __DIR__ . '/classes/SrViewsQuery.php';
require_once __DIR__ . '/classes/SrViewsI18n.php';

class Sr_Views extends Module
{
    const NATIVE_PAGES = ['AdminOrders' => 'order', 'AdminCustomers' => 'customer', 'AdminProducts' => 'product'];

    public function __construct()
    {
        $this->name = 'sr_views';
        $this->tab = 'administration';
        $this->version = '0.3.0';
        $this->author = 'SR Views';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => '9.99.99'];
        parent::__construct();
        $this->displayName = $this->l('SR Views - fast listings and custom fields');
        $this->description = $this->l('Fast, configurable back-office listings (columns, filters, saved views, editing) and custom fields on entities.');
    }

    public function install()
    {
        // PrestaShop 1.7.0-1.7.6 can still run on PHP 5.6; this module needs 7.1+ (PS 9 needs 8.1+ anyway).
        if (PHP_VERSION_ID < 70100) {
            $this->_errors[] = sprintf($this->l('SR Views requires PHP 7.1 or later (current version: %s).'), PHP_VERSION);

            return false;
        }

        return parent::install()
            && $this->installDb()
            && $this->installTab()
            && $this->registerHook('actionAdminControllerSetMedia')
            && $this->registerHook('actionObjectOrderDeleteAfter')
            && $this->registerHook('actionObjectCustomerDeleteAfter')
            && $this->registerHook('actionObjectProductDeleteAfter');
    }

    public function uninstall()
    {
        $db = Db::getInstance();
        foreach (array_keys(SrViewsSchema::entities()) as $key) {
            $db->execute('DROP TABLE IF EXISTS `' . SrViewsFields::table($key) . '`');
        }
        $db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'sr_views_field`, `' . _DB_PREFIX_ . 'sr_views_view`, `' . SrViewsCalc::table() . '`, `' . _DB_PREFIX_ . 'sr_views_entity`');
        $idTab = (int) Tab::getIdFromClassName('AdminSrViews');
        if ($idTab) {
            (new Tab($idTab))->delete();
        }

        return parent::uninstall();
    }

    private function installDb()
    {
        $e = _MYSQL_ENGINE_;
        $p = _DB_PREFIX_;

        return Db::getInstance()->execute("CREATE TABLE IF NOT EXISTS `{$p}sr_views_view` (
                `id_view` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `id_employee` INT UNSIGNED NOT NULL,
                `entity` VARCHAR(32) NOT NULL,
                `name` VARCHAR(128) NOT NULL,
                `shared` TINYINT(1) NOT NULL DEFAULT 0,
                `config` MEDIUMTEXT NOT NULL,
                `date_upd` DATETIME NOT NULL,
                KEY `entity_employee` (`entity`, `id_employee`)
            ) ENGINE=$e DEFAULT CHARSET=utf8mb4")
            && Db::getInstance()->execute("CREATE TABLE IF NOT EXISTS `{$p}sr_views_field` (
                `id_field` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `entity` VARCHAR(32) NOT NULL,
                `code` VARCHAR(64) NOT NULL,
                `label` VARCHAR(128) NOT NULL,
                `type` VARCHAR(16) NOT NULL,
                `options` TEXT NULL,
                `filterable` TINYINT(1) NOT NULL DEFAULT 0,
                `position` INT UNSIGNED NOT NULL DEFAULT 0,
                UNIQUE KEY `entity_code` (`entity`, `code`)
            ) ENGINE=$e DEFAULT CHARSET=utf8mb4")
            && Db::getInstance()->execute(SrViewsCalc::installSql())
            && Db::getInstance()->execute(SrViewsRegistry::installSql());
    }

    private function installTab()
    {
        if (Tab::getIdFromClassName('AdminSrViews')) {
            return true;
        }
        $tab = new Tab();
        $tab->class_name = 'AdminSrViews';
        $tab->module = $this->name;
        $tab->id_parent = (int) Tab::getIdFromClassName('SELL');
        $tab->icon = 'view_list';
        $tab->active = 1;
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[$lang['id_lang']] = self::t('Advanced views', isset($lang['locale']) ? $lang['locale'] : null);
        }

        return $tab->add();
    }

    public function getContent()
    {
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminSrViews'));
    }

    /**
     * Module text in the employee's language (translations/<iso>.php), for the classes and the React UI.
     * Not HTML-escaped: callers output it as JSON or plain text.
     */
    public static function t($string, $locale = null)
    {
        return Translate::getModuleTranslation('sr_views', $string, 'sr_views', null, false, $locale, true, false);
    }

    /** "Advanced view" button on the native listings (PrestaShop pages differ by version, so the JS tries several anchors). */
    public function hookActionAdminControllerSetMedia()
    {
        $controller = isset($this->context->controller->controller_name) ? $this->context->controller->controller_name : Tools::getValue('controller');
        // Listings only: detail pages carry the id as a param (legacy) or a path segment (Symfony: /products/1/edit).
        $path = (string) parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
        if (!isset(self::NATIVE_PAGES[$controller]) || Tools::getIsset('id_order') || Tools::getIsset('id_customer') || Tools::getIsset('id_product') || preg_match('#/\d+(/|$)#', $path)) {
            return;
        }
        // The link carries the module page token: only for employees allowed on that page.
        $access = Profile::getProfileAccess((int) $this->context->employee->id_profile, (int) Tab::getIdFromClassName('AdminSrViews'));
        if (empty($access['view'])) {
            return;
        }
        $url = $this->context->link->getAdminLink('AdminSrViews') . '&entity=' . self::NATIVE_PAGES[$controller] . '#' . self::NATIVE_PAGES[$controller];

        Media::addJsDef(['srViewsNativeLink' => $url, 'srViewsNativeLabel' => self::t('Advanced view')]);
        $this->context->controller->addJS($this->getPathUri() . 'views/js/native-button.js');
    }

    public function hookActionObjectOrderDeleteAfter($params)
    {
        $this->deleteExtra('order', $params);
    }

    public function hookActionObjectCustomerDeleteAfter($params)
    {
        $this->deleteExtra('customer', $params);
    }

    public function hookActionObjectProductDeleteAfter($params)
    {
        $this->deleteExtra('product', $params);
    }

    private function deleteExtra($entity, $params)
    {
        if (isset($params['object']->id)) {
            SrViewsFields::deleteRow($entity, (int) $params['object']->id);
        }
    }
}

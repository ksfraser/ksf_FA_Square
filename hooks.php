<?php
/**
 * KSF FrontAccounting Module Hooks -- Square Integration
 *
 * Heavy debug logging: every function logs entry/exit, decision points,
 * and data being set/get. Log level is controlled via ksf_FA_Logging
 * (0_ksf_log_levels table, module='square').
 */

define('SS_ksf_FA_Square', 108 << 8);
define('KSF_SQUARE_MODULE_NAME', 'ksf_FA_Square');
define('KSF_SQUARE_CAPABILITIES', 'export,import,payments,config');

require_once __DIR__ . '/ComposerDependencies.php';
\ksfraser\FrontAccounting\Common\Utils\ComposerDependencies::ensure(__DIR__);

$autoload_path = __DIR__ . '/vendor/autoload.php';
if (file_exists($autoload_path)) {
    require_once $autoload_path;
}

use ksfraser\FrontAccounting\Square\Services\SquareInvoiceService;
use ksfraser\FrontAccounting\Square\Services\SquareNoteService;
use ksfraser\FrontAccounting\Square\DAO\SquareInvoiceMapDAO;

@file_put_contents('/var/www/html/company/0/logs/square_hooks_load_' . date('Y-m-d') . '.log', date('Y-m-d H:i:s.u') . " hooks.php file scope loaded\n", FILE_APPEND | LOCK_EX);

class hooks_ksf_FA_Square extends hooks {

    const RESPONDERS = array('getModuleConstants', 'getModuleCapabilities', 'hasCapability', 'respondToCapabilityRequest');

    var $module_name = 'ksf_FA_Square';
    var $version = '2.4.4';

    function __construct() {
        global $Hooks;
        $this->module_name = 'ksf_FA_Square';
        @file_put_contents('/var/www/html/company/0/logs/square_hooks_load_' . date('Y-m-d') . '.log', date('Y-m-d H:i:s.u') . " hooks_ksf_FA_Square constructed\n", FILE_APPEND | LOCK_EX);
        $this->sqLog('debug', 'construct called', [
            'hooks_array_keys' => is_array($Hooks) ? array_keys($Hooks) : 'not_array',
            'square_in_hooks' => is_array($Hooks) && array_key_exists('ksf_FA_Square', $Hooks) ? 'yes' : 'no',
            'hook_count' => is_array($Hooks) ? count($Hooks) : 0,
        ]);
    }

    private function sqLog($level, $message, array $context = []) {
        // Never let logging break the invoice flow
        try {
            if (function_exists("ksf_log")) {
                ksf_log("square", $level, $message, $context);
            }
        } catch (\Throwable $e) {
            // Swallow — logging must never interrupt invoice processing
        }
        $logDir = "/var/www/html/company/0/logs";
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        $entry = [
            "ts" => date("Y-m-d H:i:s.u"),
            "level" => strtoupper($level),
            "msg" => $message,
            "ctx" => $context,
            "pid" => getmypid(),
        ];
        @file_put_contents($logDir . "/square_" . date("Y-m-d") . ".log", json_encode($entry) . "\n", FILE_APPEND | LOCK_EX);
    }

    public function getModuleConstants(&$data, $opts = null) {
        $this->sqLog('debug', 'getModuleConstants ENTRY', [
            'data_keys' => array_keys($data ?? []),
            'opts' => $opts ?? [],
        ]);
        $data['constants'] = [
            'KSF_SQUARE_MODULE_NAME' => KSF_SQUARE_MODULE_NAME,
            'KSF_SQUARE_CAPABILITIES' => KSF_SQUARE_CAPABILITIES,
        ];
        $this->sqLog('debug', 'getModuleConstants EXIT', [
            'constants' => $data['constants'],
        ]);
        return $data;
    }

    public function getModuleCapabilities(&$data, $opts = null) {
        $this->sqLog('debug', 'getModuleCapabilities ENTRY');
        $data['capabilities'] = self::RESPONDERS;
        $this->sqLog('debug', 'getModuleCapabilities EXIT', [
            'capabilities' => $data['capabilities'],
        ]);
        return $data;
    }

    public function hasCapability(&$data, $opts = null) {
        $cap = $opts['capability'] ?? $data['capability'] ?? null;
        $hasCapability = in_array($cap, self::RESPONDERS, true);
        $this->sqLog('debug', 'hasCapability ENTRY/EXIT', [
            'capability' => $cap,
            'has_capability' => $hasCapability,
        ]);
        $data['has_capability'] = $hasCapability;
        return $hasCapability;
    }

    public function respondToCapabilityRequest(&$data, $opts = null) {
        $req = $opts['request'] ?? $data['request'] ?? 'capabilities';
        $this->sqLog('debug', 'respondToCapabilityRequest ENTRY', [
            'request' => $req,
        ]);
        if (strpos($req, 'has:') === 0) {
            return $this->hasCapability($data, ['capability' => substr($req, 4)]);
        }
        $data['request'] = $req;
        $data['module'] = $this->module_name;
        switch ($req) {
            case 'capabilities': return $this->getModuleCapabilities($data, $opts);
            case 'constants':    return $this->getModuleConstants($data, $opts);
            default:
                $data['error'] = 'Unknown request: ' . $req;
                $this->sqLog('warning', 'respondToCapabilityRequest unknown request', [
                    'request' => $req,
                ]);
                return null;
        }
    }

    function install_tabs($app) { }
    function install_options($app) {
        global $path_to_root;

        $this->sqLog('debug', 'install_options ENTRY');
        $hasExternal = false;
        foreach ($app->modules as $mod) {
            if ($mod->name === _("External")) {
                $hasExternal = true;
                break;
            }
        }
        if (!$hasExternal) {
            $app->add_module(_("External"));
        }

        $externalLevel = 3;
        foreach ($app->modules as $idx => $mod) {
            if ($mod->name === _("External")) {
                $externalLevel = $idx;
                break;
            }
        }

        $app->add_lapp_function($externalLevel, _('Square Dashboard'),
          $path_to_root.'/modules/'.$this->module_name.'/index.php?action=dashboard', 'SA_SQUARE_VIEW');
        $app->add_rapp_function($externalLevel, _('Square Configuration'),
          $path_to_root.'/modules/'.$this->module_name.'/index.php?action=config', 'SA_SQUARE_MANAGE');
        $app->add_lapp_function($externalLevel, _('Import Square Orders'),
          $path_to_root.'/modules/'.$this->module_name.'/index.php?action=import', 'SA_SQUARE_MANAGE');
        $app->add_lapp_function($externalLevel, _('Export to Square'),
          $path_to_root.'/modules/'.$this->module_name.'/index.php?action=export', 'SA_SQUARE_MANAGE');
        $this->sqLog('debug', 'install_options EXIT');
    }

    function install_access() {
        $this->sqLog('debug', 'install_access ENTRY');
        $security_sections[SS_ksf_FA_Square] = _("Square POS");
        $security_areas['SA_SQUARE_VIEW']     = array(SS_ksf_FA_Square | 1, _("View Square integration"));
        $security_areas['SA_SQUARE_MANAGE']   = array(SS_ksf_FA_Square | 2, _("Manage Square integration"));
        $security_areas['SA_SQUARE_CONFIG']   = array(SS_ksf_FA_Square | 4, _("Configure Square settings"));
        $this->sqLog('debug', 'install_access EXIT', [
            'security_areas' => array_keys($security_areas ?? []),
        ]);
        return array($security_areas, $security_sections);
    }

    function activate_extension($company, $check_only = true) {
        $this->sqLog('debug', 'activate_extension ENTRY', [
            'company' => $company,
            'check_only' => $check_only,
        ]);
        if ($check_only) {
            $this->sqLog('debug', 'activate_extension check_only=true, returning true');
            return true;
        }
        $this->ensure_composer_dependencies();
        $this->update_databases($company, [
            '0_ksf_Square_map.sql'       => array('ksf_Square_map'),
            '0_ksf_Square_customer.sql'  => array('ksf_Square_customer'),
            '0_ksf_Square_token.sql'     => array('ksf_Square_token'),
            '0_ksf_Square_webhook.sql'   => array('ksf_Square_webhook'),
        ], false);
        $this->sqLog('debug', 'activate_extension EXIT');
        return true;
    }

    private function ensure_composer_dependencies() {
        $this->sqLog('debug', 'ensure_composer_dependencies ENTRY');
        \ksfraser\FrontAccounting\Common\Utils\ComposerDependencies::ensure(__DIR__);
        $this->sqLog('debug', 'ensure_composer_dependencies EXIT');
    }

    // =========================================================================
    // PREWRITE HOOK -- detect Square payment destination, suppress auto-payment
    // =========================================================================

    function db_prewrite(&$cart, $trans_type) {
        $this->sqLog("info", "db_prewrite ENTRY", [
            "trans_type" => $trans_type,
            "terms_indicator" => isset($cart->payment_terms['terms_indicator']) ? $cart->payment_terms['terms_indicator'] : 'not set',
            "session_id" => session_id(),
            "cart_customer_id" => isset($cart->customer_id) ? $cart->customer_id : 'not set',
        ]);
        if ($trans_type !== ST_SALESINVOICE) {
            $this->sqLog("debug", "db_prewrite EXIT: trans_type mismatch (got " . $trans_type . ", expected " . ST_SALESINVOICE . ")");
            return null;
        }
        if (!isset($cart->payment_terms['terms_indicator'])) {
            $this->sqLog("debug", "db_prewrite EXIT: no terms_indicator");
            return null;
        }

        $destination = $this->resolvePaymentDestination((int)$cart->payment_terms['terms_indicator']);
        $this->sqLog("info", "db_prewrite resolved destination", [
            "destination" => $destination,
            "terms_indicator" => (int)$cart->payment_terms['terms_indicator'],
        ]);
        if ($destination === null || (strpos($destination, 'square_invoice') !== 0 && strpos($destination, 'square invoice') !== 0)) {
            $this->sqLog("debug", "db_prewrite EXIT: destination not square_invoice");
            return null;
        }

        $cart->payment_terms['cash_sale'] = 0; // Suppress auto-payment
        $this->sqLog("info", "db_prewrite Set payment_terms cash_sale to 0", [
            "destination" => $destination,
            "cash_sale" => $cart->payment_terms['cash_sale'],
        ]);
        $this->sqLog("info", "db_prewrite EXIT: returning true");
        return true;
    }

    // =========================================================================
    // POSTWRITE HOOK -- create Square Invoice after FA invoice committed
    // =========================================================================

    function db_postwrite(&$cart, $trans_type) {
        $this->sqLog("info", "db_postwrite ENTRY", [
            "trans_type" => $trans_type,
            "session_id" => session_id(),
        ]);
        
        if ($trans_type !== ST_SALESINVOICE) {
            $this->sqLog("debug", "db_postwrite EXIT: trans_type mismatch");
            return null;
        }
        
        // Check if this is a Square Invoice payment
        if (!isset($cart->payment_terms['terms_indicator'])) {
            $this->sqLog("debug", "db_postwrite EXIT: no terms_indicator");
            return null;
        }
        
        $destination = $this->resolvePaymentDestination((int)$cart->payment_terms['terms_indicator']);
        if ($destination === null || (strpos($destination, 'square_invoice') !== 0 && strpos($destination, 'square invoice') !== 0)) {
            $this->sqLog("debug", "db_postwrite EXIT: destination not square_invoice", ["destination" => $destination]);
            return null;
        }

        // Resolve FA invoice number from cart/session
        $faInvoiceNo = $this->resolveInvoiceNumber($cart);
        $this->sqLog("info", "Resolved invoice number", [
            "faInvoiceNo" => $faInvoiceNo,
            "cart_trans_no" => is_array($cart->trans_no ?? null) ? key($cart->trans_no ?? []) : ($cart->trans_no ?? 'none'),
            "session_trans_no" => $_SESSION['items']->trans_no ?? 'none',
        ]);
        if ($faInvoiceNo <= 0) {
            $this->sqLog("warning", "Could not resolve invoice number", ["faInvoiceNo" => $faInvoiceNo]);
            return null;
        }

        try {
            $this->sqLog("info", "About to build SquareInvoiceService", ["faInvoiceNo" => $faInvoiceNo]);
            $service = $this->buildSquareInvoiceService();
            $this->sqLog("info", "Built SquareInvoiceService", ["service" => $service ? "ok" : "null", "class" => is_object($service) ? get_class($service) : 'null']);
            if ($service === null) {
                $this->sqLog("warning", "SquareInvoiceService is null");
                return null;
            }

            $dueDate = date('Y-m-d', strtotime('+30 days'));
            $deliveryMethod = $destination === 'square_invoice_email' ? 'EMAIL' : 'SHARE_MANUALLY';
            $autoPaymentSource = $destination === 'square_invoice_card' ? 'CARD_ON_FILE' : null;

            $this->sqLog("info", "About to call createInvoiceFromFA", [
                "faInvoiceNo" => $faInvoiceNo,
                "customer_id" => (int)$cart->customer_id,
                "delivery_method" => $deliveryMethod,
            ]);
            $result = $service->createInvoiceFromFA(
                $faInvoiceNo,
                (int)$cart->customer_id,
                $this->extractLineItems($cart),
                $dueDate,
                $deliveryMethod,
                $autoPaymentSource
            );

            $squareInvoiceId = $result['square_invoice_id'] ?? '';
            $this->sqLog("info", "Square API response", ["result" => $result]);
            $squareInvoiceShortId = SquareNoteService::extractShortSquareId($squareInvoiceId);

            $this->sqLog("info", "Creating CRM note via SquareNoteService");
            $noteService = new SquareNoteService();
            $noteService->createSquareInvoiceNote(
                $faInvoiceNo,
                $squareInvoiceShortId,
                $result['public_url'] ?? '',
                ['trans_no' => $faInvoiceNo, 'customer_id' => (string)$cart->customer_id],
                $result,
                [
                    'customer_id' => (int)$cart->customer_id,
                    'branch_code' => isset($cart->Branch) ? (string)$cart->Branch : (isset($cart->branch_code) ? (string)$cart->branch_code : ''),
                    'destination' => $destination,
                ],
                ['loginname' => $_SESSION['wa_current_user']->loginname ?? '']
            );
            $this->sqLog("info", "SquareNoteService::createSquareInvoiceNote completed");

            $url = $result['public_url'] ?? '';
            if (!empty($result['created'])) {
                $msg = _("Square Invoice created") . ': #' . $faInvoiceNo;
                if ($url) $msg .= ' -- <a href="' . htmlspecialchars($url) . '" target="_blank">' . _("View Square Payment Link") . '</a>';
                $this->sqLog('info', $msg);
            } else {
                $this->sqLog('info', 'Square Invoice already exists: #', ['faInvoiceNo' => $faInvoiceNo]);
            }

            $this->sqLog("info", "db_postwrite EXIT: success");
            return $result;

        } catch (\Throwable $e) {
            $this->sqLog('error', 'Square Invoice creation/update failed', [
                'faInvoiceNo' => $faInvoiceNo,
                'error' => $e->getMessage(),
                'class' => get_class($e),
            ]);
            if (function_exists('display_error')) display_error(_("Square Invoice creation/update failed") . ': ' . $e->getMessage());
            return null;
        }
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Resolve FA invoice number from cart/session/db.
     */
    private function resolveInvoiceNumber($cart): int {
        $this->sqLog('debug', 'resolveInvoiceNumber ENTRY', [
            'cart_trans_no' => $cart->trans_no ?? 'not set',
            'cart_customer_id' => $cart->customer_id ?? 'not set',
            'session_trans_no' => $_SESSION['items']->trans_no ?? 'not set',
        ]);
        $faInvoiceNo = 0;

        // Priority 1: cart->trans_no set by write_sales_invoice before postwrite hooks fire
        // FA sets trans_no to array($invoice_no=>0) for new invoices
        if (isset($cart->trans_no)) {
            $trans_no = $cart->trans_no;
            if (is_array($trans_no)) {
                $faInvoiceNo = (int)key($trans_no);
            } elseif ($trans_no > 0) {
                $faInvoiceNo = (int)$trans_no;
            }
        }
        // Priority 2: session items trans_no (FA sets this after write_sales_invoice)
        elseif (isset($_SESSION['items']->trans_no)) {
            $trans_no = $_SESSION['items']->trans_no;
            if (is_array($trans_no)) {
                $faInvoiceNo = (int)key($trans_no);
            } elseif ($trans_no > 0) {
                $faInvoiceNo = (int)$trans_no;
            }
        }
        // Priority 3: db_insert_id() - only as fallback
        elseif (($lastInsertId = (int)db_insert_id()) > 0) {
            $faInvoiceNo = $lastInsertId;
        }
        // Last resort: query debtor_trans for most recent invoice for this customer
        if ($faInvoiceNo <= 0 && isset($cart->customer_id) && $cart->customer_id > 0) {
            $today = date('Y-m-d');
            $sql = "SELECT trans_no FROM " . TB_PREF . "debtor_trans
                    WHERE debtor_no = " . db_escape($cart->customer_id) . "
                      AND type = " . ST_SALESINVOICE . "
                      AND tran_date = " . db_escape($today) . "
                    ORDER BY trans_no DESC LIMIT 1";
            $result = db_query($sql);
            if ($result && ($row = db_fetch($result))) {
                $faInvoiceNo = (int)$row['trans_no'];
                $this->sqLog('info', 'Resolved invoice number via customer+date query', ['faInvoiceNo' => $faInvoiceNo]);
            }
        }

        if ($faInvoiceNo <= 0) {
            $this->sqLog('warning', 'Could not resolve invoice number', [
                'cart_trans_no' => $cart->trans_no ?? 'unset',
                'session_trans_no' => $_SESSION['items']->trans_no ?? 'unset',
                'db_insert_id' => (int)db_insert_id(),
            ]);
        }

        $lastInsertId = (int)db_insert_id();
        if ($lastInsertId > 0 && $lastInsertId !== $faInvoiceNo) {
            $this->sqLog('warning', 'db_insert_id mismatch', ['db_insert_id' => $lastInsertId, 'resolved' => $faInvoiceNo]);
        }

        $this->sqLog('debug', 'resolveInvoiceNumber EXIT', ['faInvoiceNo' => $faInvoiceNo]);
        return $faInvoiceNo;
    }

    /**
     * Resolve payment destination from terms indicator.
     */
    private function resolvePaymentDestination(int $termsIndicator): ?string {
        $this->sqLog('debug', 'resolvePaymentDestination ENTRY', ['terms_indicator' => $termsIndicator]);
        if (!function_exists('db_query')) {
            $this->sqLog('debug', 'resolvePaymentDestination EXIT: no db_query');
            return null;
        }

        $tablePrefix = defined('TB_PREF') ? TB_PREF : '0_';
        
        // First check the ksf_payment_destinations table
        $sql = "SELECT destination FROM " . $tablePrefix . "ksf_payment_destinations
                WHERE terms_indicator = " . (int)$termsIndicator . " LIMIT 1";
        $result = db_query($sql);
        if ($result && ($row = db_fetch($result))) {
            $dest = trim((string)$row['destination']);
            if ($dest !== '') {
                $this->sqLog('debug', 'resolvePaymentDestination EXIT: found in ksf_payment_destinations', ['destination' => $dest]);
                return $dest;
            }
        }

        // Fallback: check payment term name for square_invoice pattern
        $sql = "SELECT terms FROM " . $tablePrefix . "payment_terms
                WHERE terms_indicator = " . (int)$termsIndicator . " LIMIT 1";
        $result = db_query($sql);
        if ($result && ($row = db_fetch($result))) {
            $termName = strtolower(trim((string)$row['terms']));
            if (strpos($termName, 'square_invoice') === 0 || strpos($termName, 'square invoice') === 0) {
                $this->sqLog('debug', 'resolvePaymentDestination EXIT: found square_invoice pattern in payment_terms', ['term_name' => $termName]);
                return 'square_invoice';
            }
        }
        $this->sqLog('debug', 'resolvePaymentDestination EXIT: null');
        return null;
    }

    /**
     * Extract line items from cart.
     */
    private function extractLineItems($cart): array {
        $this->sqLog('debug', 'extractLineItems ENTRY', [
            'has_line_items' => isset($cart->line_items) && is_array($cart->line_items),
            'freight_cost' => $cart->freight_cost ?? 0,
        ]);
        $items = [];
        if (isset($cart->line_items) && is_array($cart->line_items)) {
            foreach ($cart->line_items as $line) {
                // line_details object properties
                $stock_id = isset($line->stock_id) ? $line->stock_id : '';
                $item_description = isset($line->item_description) ? $line->item_description : '';
                $quantity = isset($line->quantity) ? $line->quantity : 1;
                $price = isset($line->price) ? $line->price : 0;
                $tax_type_id = isset($line->tax_type_id) ? $line->tax_type_id : 0;
                $discount_percent = isset($line->discount_percent) ? $line->discount_percent : 0;

                // Apply per-line discount
                $discountedPrice = $price * (1 - $discount_percent / 100);

                if (!empty($stock_id)) {
                    $items[] = [
                        'stock_id'       => $stock_id,
                        'item_description' => $item_description,
                        'quantity'       => $quantity,
                        'price'          => round($discountedPrice, user_price_dec()),
                        'tax_type_id'    => $tax_type_id,
                    ];
                } elseif (!empty($item_description)) {
                    $items[] = [
                        'stock_id'       => '',
                        'item_description' => $item_description,
                        'quantity'       => $quantity,
                        'price'          => round($discountedPrice, user_price_dec()),
                        'tax_type_id'    => $tax_type_id,
                    ];
                }
            }
        }
        
        // Add shipping / freight as its own line item
        $freight = (float)($cart->freight_cost ?? 0);
        if ($freight > 0) {
            $items[] = [
                'stock_id'         => 'SHIPPING',
                'item_description' => _('Shipping'),
                'quantity'         => 1,
                'price'            => $freight,
                'tax_type_id'      => 0,
            ];
        }
        
        $this->sqLog('debug', 'extractLineItems EXIT', ['item_count' => count($items)]);
        return $items;
    }

    /**
     * Build SquareInvoiceService instance.
     */
    private function buildSquareInvoiceService(): ?SquareInvoiceService {
        $this->sqLog('debug', 'buildSquareInvoiceService ENTRY');
        if (!function_exists('db_query')) {
            $this->sqLog('debug', 'buildSquareInvoiceService EXIT: no db_query');
            return null;
        }

        // The 0_square table already includes the company prefix in its name
        $sql = "SELECT name, value FROM 0_square WHERE name IN ('access_token', 'sandbox_access_token', 'environment', 'location_id')";
        $result = db_query($sql);
        $config = [];
        while ($row = db_fetch($result)) {
            $config[$row['name']] = $row['value'];
        }

        $accessToken = trim((string)($config['access_token'] ?? $config['sandbox_access_token'] ?? ''));
        $locationId = trim((string)($config['location_id'] ?? ''));
        $environment = trim((string)($config['environment'] ?? 'sandbox'));

        $this->sqLog('debug', 'buildSquareInvoiceService config', [
            'access_token_set' => $accessToken !== '',
            'location_id' => $locationId,
            'environment' => $environment,
        ]);

        if ($accessToken === '' || $locationId === '') {
            $this->sqLog('debug', 'buildSquareInvoiceService EXIT: missing token or location');
            return null;
        }

        try {
            $client = new \Square\SquareClient([
                'accessToken' => $accessToken,
                'environment' => $environment === 'production' ? \Square\Environment::PRODUCTION : \Square\Environment::SANDBOX,
            ]);

            $mapDao = new SquareInvoiceMapDAO();
            $service = new SquareInvoiceService($client, $mapDao, $locationId);
            $this->sqLog('debug', 'buildSquareInvoiceService EXIT: service created');
            return $service;

        } catch (\Throwable $e) {
            $this->sqLog('error', 'Failed to build SquareInvoiceService', ['error' => $e->getMessage()]);
            return null;
        }
    }

    // =========================================================================
    // PRODUCT SAVE CONSUMER + CRON SYNC HOOKS
    // =========================================================================

    function fa_product_attributes_after_save(&$payload, $opts = null) {
        try {
            $consumer = new \ksfraser\FrontAccounting\Square\Cron\CatalogSyncConsumer();
            $result = $consumer->handleAfterSave(is_array($payload) ? $payload : []);
            $this->sqLog('info', 'PA after_save queued Square sync', $result);
        } catch (\Throwable $e) {
            $this->sqLog('error', 'PA after_save Square queue failed', ['error' => $e->getMessage()]);
        }
        return null;
    }

    function product_attributes_after_save(&$payload, $opts = null) {
        return $this->fa_product_attributes_after_save($payload, $opts);
    }

    function ksf_square_cron_sync_item(&$payload, $opts = null) {
        try {
            $consumer = new \ksfraser\FrontAccounting\Square\Cron\CatalogSyncConsumer();
            $result = $consumer->handleCronSync(is_array($payload) ? $payload : []);
            if (isset($result['error'])) {
                $payload['error'] = $result['error'];
            } elseif (isset($result['message'])) {
                $payload['message'] = $result['message'];
            }
            $this->sqLog('info', 'Cron Square item sync completed', $result);
        } catch (\Throwable $e) {
            $payload['error'] = $e->getMessage();
            $this->sqLog('error', 'Cron Square item sync failed', ['error' => $e->getMessage()]);
        }
        return null;
    }

    // =========================================================================
    // PAGE HOOKS
    // =========================================================================

    function pre_header($fun_args) {
        $this->sqLog('debug', 'pre_header ENTRY', [
            'page' => $fun_args['page'] ?? 'not set',
            'stock_id' => $fun_args['stock_id'] ?? 'not set',
        ]);
        if (!isset($fun_args['page']) || $fun_args['page'] !== 'inventory/manage/items.php') {
            $this->sqLog('debug', 'pre_header EXIT: not items page');
            return;
        }

        // Add Square Invoice tab to items page
        if (isset($fun_args['stock_id'])) {
            $stockId = $fun_args['stock_id'];
            // Tab logic handled by FA_ProductAttributes
        }
        $this->sqLog('debug', 'pre_header EXIT');
    }
}

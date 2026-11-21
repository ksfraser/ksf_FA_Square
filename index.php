<?php
declare(strict_types=1);

/**
 * KSF FrontAccounting - Square Import Staging Module
 * Single entry point for all module UI requests.
 *
 * All requests route through this file via .htaccess rewrite.
 * Actions are dispatched based on the 'action' GET parameter,
 * which maps to pages/*.php files.
 *
 * Extensive logging is performed throughout using ksf_log() from ksf_FA_Common.
 * All log messages are tagged with module='square'.
 *
 * @BABOK Related: FR-ISU-007
 * @BABOK Related: NFR-ISU-007
 * @BABOK Related: FR-COM-MATCH-017
 */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Bootstrap FrontAccounting
// ---------------------------------------------------------------------------
$path_to_root = "../../..";

include_once $path_to_root . "/includes/session.inc";
add_access_extensions();

// Include module autoloader if available
$moduleDir = __DIR__;
$autoloadPath = $moduleDir . '/../vendor/autoload.php';
if (file_exists($autoload_path)) {
    require_once $autoload_path;
}

// ksf_FA_Common logging helper (ksf_log) may not be loaded yet
if (!function_exists('ksf_log')) {
    require_once $path_to_root . '/modules/ksf_FA_Common/src/logging_functions.php';
}

// ---------------------------------------------------------------------------
// Module security - check that the user has access to this module
// -------------------------------------------------------------------------
$page_security = 'SA_SQUARE_MANAGE';

// ---------------------------------------------------------------------------
// Resolve company id and table prefix
// -------------------------------------------------------------------------
$companyId = $_SESSION['wa_current_user']->id ?? 0;
$tablePrefix = defined('TB_PREF') ? TB_PREF : '0_';

// ---------------------------------------------------------------------------
// Route based on action parameter
// -------------------------------------------------------------------------
$action = $_REQUEST['action'] ?? 'dashboard';

sqLog('info', 'Square module entry point', [
    'action'      => $action,
    'company_id'  => $companyId,
    'table_prefix' => $tablePrefix,
    'user_id'     => isset($_SESSION['wa_current_user']->id) ? $_SESSION['wa_current_user']->id : null,
    'session_id'  => session_id(),
    'referer'     => $_SERVER['HTTP_REFERER'] ?? '',
    'user_agent'  => $_SERVER['HTTP_USER_AGENT'] ?? '',
    'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
    'method'      => $_SERVER['REQUEST_METHOD'] ?? 'GET',
]);

// ---------------------------------------------------------------------------
// Load dependencies
// ---------------------------------------------------------------------------
$settings = null;
$client   = null;
$importService = null;

try {
    require_once $path_to_root . '/modules/ksf_FA_Common/src/autoload.php';
} catch (Throwable $e) {
    // ksf_FA_Common may not be installed; continue without it
}

try {
    require_once __DIR__ . '/../vendor/autoload.php';
} catch (Throwable $e) {
    sqLog('warning', 'Vendor autoload not found', ['error' => $e->getMessage()]);
}

try {
    use ksfraser\FrontAccounting\Square\Config\Settings;
    $settings = new Settings($tablePrefix);
} catch (Throwable $e) {
    sqLog('error', 'Failed to load Square settings', ['error' => $e->getMessage()]);
    $settings = null;
}

if ($settings !== null) {
    $accessToken = $settings->getAccessToken();
    sqLog('info', 'Square settings loaded', [
        'has_access_token' => !empty($accessToken),
    ]);
} else {
    $accessToken = '';
    sqLog('warning', 'Settings could not be loaded');
}

try {
    use ksfraser\FrontAccounting\Square\Infrastructure\SquareClientFactory;
    $client = SquareClientFactory::create($settings);
    sqLog('info', 'SquareClientFactory created successfully');
} catch (Throwable $e) {
    sqLog('error', 'SquareClientFactory creation failed', ['error' => $e->getMessage()]);
    $client = null;
}

try {
    use ksfraser\FrontAccounting\Square\Services\ImportService;
    $importService = new ImportService($tablePrefix, $settings, $client);
    $importService->ensureStagingTablesExist();
    $gateway = $importService->getGateway();
    $statusCounts = $gateway->getStatusCounts('square');
    sqLog('info', 'ImportService initialized', [
        'staging_status_counts' => $statusCounts,
    ]);
} catch (Exception $e) {
    sqLog('error', 'ImportService initialization failed', ['error' => $e->getMessage()]);
    $statusCounts = [];
    $gateway = null;
    $importService = null;
}

// ---------------------------------------------------------------------------
// Route based on action parameter - delegate to page scripts
// -------------------------------------------------------------------------
switch ($action) {
    case 'dashboard':
        require __DIR__ . '/pages/dashboard.php';
        break;

    case 'config':
    case 'config_save':
        require __DIR__ . '/pages/config.php';
        break;

    case 'import':
    case 'staging':
        require __DIR__ . '/pages/import.php';
        break;

    case 'export':
        require __DIR__ . '/pages/export.php';
        break;

    case 'transactions':
    case 'fa_transactions':
        require __DIR__ . '/pages/fa_transactions.php';
        break;

    case 'reconcile':
    case 'reconciliation':
        require __DIR__ . '/pages/review_match.php';
        break;

    case 'process_staged':
        require __DIR__ . '/pages/process_statements.php';
        break;

    case 'view_log':
        require __DIR__ . '/pages/view_log.php';
        break;

    case 'webhook':
        require __DIR__ . '/pages/webhook.php';
        break;

    case 'webhook_management':
        require __DIR__ . '/pages/webhook_management.php';
        break;

    default:
        // Default to dashboard
        sqLog('warning', 'Unknown action requested', ['action' => $action]);
        $action = 'dashboard';
        require __DIR__ . '/pages/dashboard.php';
        break;
}
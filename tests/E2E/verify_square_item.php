<?php
$path_to_root = $argv[1] ?? '/var/www/html';
$company = (int)($argv[2] ?? 0);
$stockId = $argv[3] ?? '';
$env = $argv[4] ?? 'sandbox';
chdir($path_to_root);
include_once($path_to_root . '/config_db.php');
include_once($path_to_root . '/includes/db/connect_db.inc');
$c = $db_connections[$company];
$db = mysqli_connect($c['host'], $c['dbuser'], $c['dbpassword'], $c['dbname'], !empty($c['port']) ? (int)$c['port'] : 3306);
define('TB_PREF', $c['tbpref']);
$_SESSION['wa_current_user'] = (object)['cur_con' => $company];
$_SESSION['language'] = (object)['code' => 'en_US', 'encoding' => 'UTF-8'];
$SysPrefs = (object)['show_sql' => false, 'sql_trail' => false, 'go_debug' => false];
function check_db_error($msg, $sql, $exit = false) { if (mysqli_errno($GLOBALS['db']) !== 0) { echo "DBERR:$msg:" . mysqli_error($GLOBALS['db']) . "\n"; exit(2); } }
function html_specials_encode($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function set_ext_domain($d = null) {}
include_once($path_to_root . '/modules/ksf_FA_Common/src/autoload.php');
include_once($path_to_root . '/modules/ksf_FA_Square/vendor/autoload.php');
require_once($path_to_root . '/modules/ksf_FA_Square/src/DAO/SquareTokenDAO.php');
require_once($path_to_root . '/modules/ksf_FA_Square/src/Push/CatalogExporter.php');
require_once($path_to_root . '/modules/ksf_FA_Square/src/Config/Settings.php');
require_once($path_to_root . '/modules/ksf_FA_Square/src/Infrastructure/SquareClientFactory.php');

$tokenDao = new \ksfraser\FrontAccounting\Square\DAO\SquareTokenDAO(TB_PREF, $env);
$tokenDao->ensureTableExists();
$token = $tokenDao->getTokenByStockId($stockId);
$out = ['stock_id' => $stockId, 'env' => $env, 'token' => $token];
if (!$token) { echo json_encode($out); exit(0); }
$settings = \ksfraser\FrontAccounting\Square\Config\Settings::fromFADatabase(TB_PREF);
$client = \ksfraser\FrontAccounting\Square\Infrastructure\SquareClientFactory::create($settings);
$exporter = new \ksfraser\FrontAccounting\Square\Push\CatalogExporter($client, $settings);
$resp = $client->getCatalogApi()->retrieveCatalogObject($token['square_catalog_object_id'], true);
if (!$resp->isSuccess()) {
    $out['square_error'] = array_map(function($e){ return ['code'=>$e->getCode(),'detail'=>$e->getDetail(),'field'=>$e->getField()]; }, $resp->getErrors() ?? []);
    echo json_encode($out); exit(0);
}
$obj = $resp->getResult()->getObject();
$itemData = $obj->getItemData();
$vars = [];
if ($itemData && $itemData->getVariations()) {
    foreach ($itemData->getVariations() as $v) {
        $vd = $v->getItemVariationData();
        $pm = $vd ? $vd->getPriceMoney() : null;
        $vars[] = [
            'id' => $v->getId(),
            'version' => $v->getVersion(),
            'sku' => $vd ? $vd->getSku() : null,
            'price_cents' => $pm ? $pm->getAmount() : null,
            'currency' => $pm ? $pm->getCurrency() : null,
        ];
    }
}
$out['square'] = [
    'id' => $obj->getId(),
    'version' => $obj->getVersion(),
    'name' => $itemData ? $itemData->getName() : null,
    'description' => $itemData ? $itemData->getDescription() : null,
    'image_ids' => $itemData && method_exists($itemData,'getImageIds') ? $itemData->getImageIds() : null,
    'variations' => $vars,
];
echo json_encode($out);

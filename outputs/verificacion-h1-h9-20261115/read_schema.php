<?php
// Read-only production inspection. Credentials remain inside the application container.
require '/app/vendor/autoload.php';
Dotenv\Dotenv::createImmutable('/app')->safeLoad();
$cfg = is_file('/app/bootstrap/cache/config.php') ? require '/app/bootstrap/cache/config.php' : null;
$db = $cfg['database']['connections']['mysql'] ?? [];
$get = static fn($k, $fallback = null) => $_ENV[$k] ?? getenv($k) ?: $fallback;
$pdo = new PDO('mysql:host='.($db['host'] ?? $get('DB_HOST')).';port='.($db['port'] ?? $get('DB_PORT',3306)).';dbname='.($db['database'] ?? $get('DB_DATABASE')).';charset=utf8mb4', $db['username'] ?? $get('DB_USERNAME'), $db['password'] ?? $get('DB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('SET SESSION MAX_EXECUTION_TIME=30000');
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$pdo->exec('SET TRANSACTION READ ONLY');
$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
$out = [];
$out['server'] = $pdo->query('SELECT DATABASE() AS db, VERSION() AS version, UTC_TIMESTAMP() AS captured_utc, @@session.time_zone AS db_timezone')->fetchAll();
$out['app_timezone'] = $cfg['app']['timezone'] ?? $get('APP_TIMEZONE', 'UTC');
$out['schema'] = $pdo->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('charging_sessions','wallets','wallet_transactions','tariffs','vehicles','users','rfid_tags','system_settings','transaction','transaction_start','transaction_stop','connector_meter_value','charge_point_actions') ORDER BY TABLE_NAME,ORDINAL_POSITION")->fetchAll();
$out['related_tables'] = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME LIKE '%log%' OR TABLE_NAME LIKE '%action%' OR TABLE_NAME LIKE '%transaction%' OR TABLE_NAME LIKE '%vehicle%')")->fetchAll();
$pdo->rollBack();
echo json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);

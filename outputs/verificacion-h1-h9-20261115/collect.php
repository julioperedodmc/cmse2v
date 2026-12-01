<?php
require '/app/vendor/autoload.php';
Dotenv\Dotenv::createImmutable('/app')->safeLoad();
$cfg = is_file('/app/bootstrap/cache/config.php') ? require '/app/bootstrap/cache/config.php' : null;
$db = $cfg['database']['connections']['mysql'] ?? [];
$get = static fn($k, $fallback = null) => $_ENV[$k] ?? getenv($k) ?: $fallback;
$pdo = new PDO('mysql:host='.($db['host'] ?? $get('DB_HOST')).';port='.($db['port'] ?? $get('DB_PORT',3306)).';dbname='.($db['database'] ?? $get('DB_DATABASE')).';charset=utf8mb4', $db['username'] ?? $get('DB_USERNAME'), $db['password'] ?? $get('DB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('SET SESSION MAX_EXECUTION_TIME=30000');
$pdo->exec("SET time_zone='+00:00'");
$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$pdo->exec('SET TRANSACTION READ ONLY');
$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
$queries = [
 'capture' => 'SELECT DATABASE() AS db, UTC_TIMESTAMP() AS captured_utc',
 'sessions' => 'SELECT id,transaction_id,station_id,connector_id,user_id,rfid_tag_id,tariff_id,applied_tariff_id,applied_tariff_snapshot,financial_locked_at,start_time,stop_time,total_energy_kwh,total_cost,session_fee,time_fee,energy_cost,discount_amount,debited_amount,currency,status,vehicle_id,vehicle_brand IS NOT NULL AS has_vehicle_brand,vehicle_model IS NOT NULL AS has_vehicle_model,vehicle_plate IS NOT NULL AS has_vehicle_plate,external_payment_id IS NOT NULL AS has_payment_id,invoice_url IS NOT NULL AS has_invoice,created_at,updated_at FROM charging_sessions ORDER BY id',
 'tariffs' => 'SELECT id,name,currency,price_session,free_minutes,is_time_fee_enabled,valid_from,valid_until,created_at,updated_at,b1_start,b1_end,b1_price_kwh,b1_price_min,b2_start,b2_end,b2_price_kwh,b2_price_min,b3_start,b3_end,b3_price_kwh,b3_price_min,b4_start,b4_end,b4_price_kwh,b4_price_min FROM tariffs ORDER BY id',
 'movements' => "SELECT id,user_id,wallet_id,type,amount,balance_after,currency,status,reference,reference_id,created_at,updated_at,description LIKE 'Carga #%' AS is_session_charge,description LIKE 'Reembolso Diferencia Carga #%' AS is_session_refund,JSON_EXTRACT(metadata,'$.billing_details') AS billing_details FROM wallet_transactions ORDER BY id",
 'wallets' => 'SELECT id,user_id,balance,currency,is_postpaid FROM wallets ORDER BY id',
 'tags' => 'SELECT id,user_id,company_id,is_virtual,balance,currency FROM rfid_tags ORDER BY id',
 'vehicle_counts' => 'SELECT user_id,COUNT(*) AS count,MIN(created_at) AS first_created_at FROM vehicles GROUP BY user_id',
 'physical_transactions' => 'SELECT transaction_pk,connector_pk,start_timestamp,stop_timestamp,start_value,stop_value,stop_reason FROM `transaction` ORDER BY transaction_pk',
 'log_schema' => "SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('remote_audit_logs','activity_log') ORDER BY TABLE_NAME,ORDINAL_POSITION",
 'safe_settings' => 'SELECT invoicing_policy,billing_grace_period,waive_parking_fee_for_cards,restrict_charging_without_vehicle FROM system_settings LIMIT 1',
 'meter_indexes' => "SHOW INDEX FROM connector_meter_value",
];
$out=[];
foreach ($queries as $key=>$sql) $out[$key]=$pdo->query($sql)->fetchAll();
$pdo->rollBack();
$out['app_timezone']=$cfg['app']['timezone'] ?? $get('APP_TIMEZONE','UTC');
$out['source_hashes']=[];
foreach (['app/Services/BillingService.php','app/Console/Commands/MonitorActiveTransactions.php','app/Console/Commands/SyncSteveSessions.php','app/Services/SteveDataSource.php','app/Http/Controllers/Api/V1/Mobile/ChargingSessionController.php','app/Models/ChargingSession.php','app/Models/Tariff.php'] as $file) $out['source_hashes'][$file]=hash_file('sha256','/app/'.$file);
$lock=json_decode(file_get_contents('/app/composer.lock'),true);
foreach ($lock['packages'] as $pkg) if (in_array($pkg['name'],['nesbot/carbon','laravel/framework'])) $out['versions'][$pkg['name']]=$pkg['version'];
echo gzencode(json_encode($out,JSON_UNESCAPED_SLASHES),6);

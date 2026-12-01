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
 'capture' => 'SELECT UTC_TIMESTAMP() AS captured_utc',
 'audit_counts' => 'SELECT action,COUNT(*) AS count,MIN(created_at) AS first_at,MAX(created_at) AS last_at FROM remote_audit_logs GROUP BY action',
 'stop_requests' => "SELECT id,operator_id,charge_box_id,created_at,REGEXP_SUBSTR(details,'Tx: [0-9]+') AS tx_label FROM remote_audit_logs WHERE action='STOP_REQUEST' ORDER BY id",
 'tariff_changes' => "SELECT id,event,subject_id,created_at,properties FROM activity_log WHERE subject_type LIKE '%Tariff' ORDER BY id",
 'user_flags' => 'SELECT id,is_admin,company_id FROM users ORDER BY id',
 'roles' => 'SELECT id,name FROM roles ORDER BY id',
 'role_assignments' => "SELECT role_id,model_type,model_id FROM model_has_roles",
 'vehicle_requests' => "SELECT COUNT(*) AS count FROM activity_log WHERE subject_type LIKE '%ChargingSession'",
];
$out=[];
foreach($queries as $key=>$sql) {
 try {$out[$key]=$pdo->query($sql)->fetchAll();} catch(Throwable $e) {$out[$key]=['unavailable'=>true];}
}
$pdo->rollBack();
date_default_timezone_set('UTC');
$start=Carbon\Carbon::parse('2026-11-01 00:00:00','America/La_Paz');
$stop=$start->copy()->addMinutes(120);
$out['carbon_time_fee_reproduction']=max(0,$stop->diffInMinutes($start)-30)*2;
$service=new App\Services\BillingService();
$method=new ReflectionMethod($service,'getSecondsOverlap');
$seconds=0;
foreach([['00:00','06:00'],['06:00','12:00'],['12:00','18:00'],['18:00','00:00']] as [$a,$b]) $seconds+=$method->invoke($service,$start,$start->copy()->addHours(96),$a,$b);
$out['synthetic_96h_allocated_kwh']=96*$seconds/(96*3600);
echo gzencode(json_encode($out,JSON_UNESCAPED_SLASHES),6);

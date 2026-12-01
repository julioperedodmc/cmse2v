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
$pdo->exec('SET SESSION MAX_EXECUTION_TIME=10000');
$out=[];
try {
 $st=$pdo->prepare('SELECT id,`event`,subject_id,created_at,properties FROM activity_log WHERE subject_type=? ORDER BY id DESC LIMIT 1000');
 $st->execute(['App\\Models\\Tariff']);
 $out['tariff_changes']=$st->fetchAll();
} catch (Throwable $e) { $out['error']=['code'=>$e->getCode(),'message'=>$e->getMessage()]; }
$pdo->rollBack();
echo json_encode($out,JSON_UNESCAPED_SLASHES);

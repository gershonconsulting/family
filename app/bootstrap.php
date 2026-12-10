<?php
declare(strict_types=1);

// Configuration is outside the document root; process variables take precedence.
$configPath=getenv('FAMILY_CONFIG_FILE') ?: dirname(__DIR__).'/.env';
foreach (is_file($configPath) ? file($configPath, FILE_IGNORE_NEW_LINES) : [] as $line) {
    if (trim($line) === '' || str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
    [$key, $value] = explode('=', $line, 2);
    if (getenv(trim($key)) === false) putenv(trim($key).'='.trim($value, " \t\n\r\0\x0B\"'"));
}
function env(string $key, string $default = ''): string { return getenv($key) === false ? $default : (string)getenv($key); }
function demo(): bool { return env('APP_ENV') === 'demo'; }
function uid(): string { return bin2hex(random_bytes(16)); }
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO(env('DB_DSN', 'sqlite:'.dirname(__DIR__).'/data/family.sqlite'), env('DB_USER'), env('DB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') $pdo->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
    }
    return $pdo;
}
function query(string $sql, array $args = []): PDOStatement { $s=db()->prepare($sql); $s->execute($args); return $s; }
function one(string $sql, array $args = []): ?array { return query($sql,$args)->fetch() ?: null; }
function rows(string $sql, array $args = []): array { return query($sql,$args)->fetchAll(); }
function fail(string $message, int $status = 400): never { throw new AppError($message, $status); }
class AppError extends RuntimeException {}
function jsonResponse(mixed $data, int $status = 200): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE); exit; }
function input(): array { $x=json_decode(file_get_contents('php://input'),true); if (!is_array($x)) fail('Invalid JSON.'); return $x; }
function member(): array {
    $m=isset($_SESSION['member_id']) ? one('SELECT * FROM members WHERE id=?',[$_SESSION['member_id']]) : null;
    if (!$m) fail('Sign in to see your family tree.',401);
    return $m;
}
function admin(array $m): void { if ($m['role']!=='admin') fail('Administrator access required.',403); }
function audit(array $m, string $action, string $personId, mixed $before, mixed $after): void {
    query('INSERT INTO audit_log (id,member_id,action,person_id,before_json,after_json,created_at) VALUES (?,?,?,?,?,?,?)',[uid(),$m['id'],$action,$personId,json_encode($before),json_encode($after),time()]);
}
function transaction(callable $callback): mixed { db()->beginTransaction(); try { $r=$callback(); db()->commit(); return $r; } catch(Throwable $e) { db()->rollBack(); throw $e; } }
function normalized(string $name): string { $s=iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name); return trim(preg_replace('/[^a-z0-9]+/',' ',strtolower($s === false ? $name : $s))); }
function httpJson(string $url, ?array $form=null, array $headers=[]): array {
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
    if ($form!==null) curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($form)]);
    $body=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
    if ($body===false || $code<200 || $code>=300) fail('The connected service is unavailable. Please try again.',502);
    $result=json_decode($body,true); if (!is_array($result)) fail('Invalid service response.',502); return $result;
}

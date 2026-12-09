<?php
declare(strict_types=1);

final class ApiError extends Exception {}
function reject(int $status, string $message): never {
    throw new ApiError($message, $status);
}
function input(): array {
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        reject(415, 'Envía los datos en formato JSON.');
    }
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) reject(400, 'El JSON recibido es incorrecto.');
    return $data;
}
function field(array $data, string $key, int $max, bool $required = false): string {
    $value = $data[$key] ?? '';
    if (!is_string($value)) reject(422, "Formato incorrecto en $key.");
    $value = trim($value);
    if (($required && $value === '') || mb_strlen($value) > $max) reject(422, "Revisa el campo $key (máximo $max caracteres).");
    return $value;
}
function run(string $sql, array $params = []): PDOStatement {
    global $db;
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
function rows(string $sql, array $params = []): array { return run($sql,$params)->fetchAll(); }
function one(string $sql, array $params = []): array {
    return run($sql,$params)->fetch() ?: throw new ApiError('El registro ya no está disponible.',404);
}
function transaction(callable $fn): mixed {
    global $db;
    $db->beginTransaction();
    try { $result = $fn(); $db->commit(); return $result; }
    catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
function dbConnect(array $conf): PDO {
    $db = new PDO($conf['dsn'], $conf['user'], $conf['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    try { $v = $db->query("SELECT value FROM sd_settings WHERE name='schema'")->fetchColumn(); }
    catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; $v=false; }
    if (!$v) {
        foreach (explode(';',file_get_contents(__DIR__.'/schema.sql')) as $sql) {
            if (trim($sql) !== '') $db->exec($sql);
        }
    }
    return $db;
}
function ensureDir(string $dir): void {
    if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Directorio privado no disponible.');
}
function authenticate(string $code): string {
    global $config, $storage;
    $dir = $storage.'/login';
    ensureDir($dir);
    $file = fopen($dir.'/'.hash('sha256',$_SERVER['REMOTE_ADDR'] ?? 'local'), 'c+');
    if (!$file || !flock($file,LOCK_EX)) throw new RuntimeException('Control de acceso no disponible.');
    try {
        $state = json_decode(stream_get_contents($file),true);
        if (!is_array($state) || time() >= $state['until']) $state=['count'=>0,'until'=>time()+300];
        if ($state['count'] >= 15) reject(429,'Demasiados intentos. Vuelve a probar en cinco minutos.');
        $user = null;
        if ($code !== '' && strlen($code)<=200) {
            foreach ($config['users'] as $name=>$hash) {
                if (password_verify($code,$hash)) { $user=$name; break; }
            }
        }
        $state['count'] = $user ? 0 : $state['count']+1;
        rewind($file); ftruncate($file,0); fwrite($file,json_encode($state));
        if (!$user) reject(401,'Código de acceso incorrecto.');
        return $user;
    } finally { flock($file,LOCK_UN); fclose($file); }
}
function timestamps(array $row): array {
    foreach (['created_at','updated_at'] as $key) {
        if (isset($row[$key])) $row[$key]=str_replace(' ','T',$row[$key]).'Z';
    }
    return $row;
}
function tags(array $data): array {
    $list=$data['tags'] ?? [];
    if (!is_array($list) || count($list)>40) reject(422,'Admite hasta 40 etiquetas.');
    $result=[];
    foreach ($list as $item) {
        if (!is_string($item) || mb_strlen(trim($item))>64) reject(422,'Comprueba la longitud de las etiquetas.');
        $item=trim($item);
        if ($item !== '') $result[mb_strtolower($item)]=$item;
    }
    return array_values($result);
}
function checkRevision(array $record, array $data): void {
    if (!isset($data['revision']) || (int)$data['revision'] !== (int)$record['revision']) {
        reject(409,'La ficha ha cambiado. Ábrela de nuevo antes de guardar.');
    }
}
const STATES = ['open'=>'Sin resolver','partial'=>'Resuelta parcialmente','resolved'=>'Resuelta totalmente'];
function jsonResult(mixed $value, int $status=200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    exit;
}

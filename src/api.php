<?php
declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/catalog.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
ini_set('display_errors','0');
try {
    $config=require $home.'/config.local.php';
    $storage=$config['storage'] ?? $home.'/var';
    $route=trim((string)($_GET['r'] ?? 'catalog'),'/');
    $method=$_SERVER['REQUEST_METHOD'];
    $auth=$_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    $apiCode=$_SERVER['HTTP_X_ACCESS_CODE'] ?? (preg_match('/^Bearer (.+)$/i',$auth,$m)?$m[1]:null);
    if ($apiCode===null) {
        session_name('stands_dudas');
        session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']),'/\\').'/',
            'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Strict']);
        ini_set('session.use_strict_mode','1'); session_start();
    }
    if ($route==='session' && $method==='POST') {
        $actor=authenticate(field(input(),'code',200,true));
        session_regenerate_id(true);
        $_SESSION=['actor'=>$actor,'csrf'=>bin2hex(random_bytes(24))];
        jsonResult(['actor'=>$actor,'csrf'=>$_SESSION['csrf']]);
    }
    $actor=$apiCode!==null ? authenticate($apiCode) : ($_SESSION['actor'] ?? null);
    if (!$actor) reject(401,'Introduce tu código de acceso.');
    if ($method!=='GET' && $apiCode===null && !hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) reject(403,'La sesión ha cambiado. Vuelve a entrar.');
    if ($route==='session' && $method==='GET') jsonResult(['actor'=>$actor,'csrf'=>$_SESSION['csrf'] ?? null]);
    if ($route==='session' && $method==='DELETE') {
        if (session_status()===PHP_SESSION_ACTIVE) {$_SESSION=[];session_destroy();}
        jsonResult(['ok'=>true]);
    }
    if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
    $db=dbConnect($config);
    if ($method==='GET' && in_array($route,['catalog','rules','export/json','export/pdf'],true)) {
        $data=catalog();
        if ($route==='export/pdf') { require __DIR__.'/pdf.php'; exportPdf($data); }
        if ($route==='export/json') header('Content-Disposition: attachment; filename="'.(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Ymd').'_Recopilatorio_dudas.json"');
        jsonResult($route==='rules'?$data['rules']:$data);
    }
    if ($route==='bases' && $method==='POST') {
        $name=field(input(),'name',150,true); run('INSERT INTO sd_bases(name) VALUES(?)',[$name]); jsonResult(['id'=>(int)$db->lastInsertId(),'name'=>$name],201);
    }
    if ($route==='doubts' && $method==='POST') jsonResult(saveDoubt(input(),null,$actor),201);
    if ($route==='assets' && $method==='POST') jsonResult(saveAsset(input(),null),201);
    if (preg_match('#^(doubts|assets)/([1-9]\d*)(?:/(images|comments|versions))?$#D',$route,$m)) {
        $isDoubt=$m[1]==='doubts'; $id=(int)$m[2]; $action=$m[3] ?? '';
        if ($action==='' && $method==='GET') jsonResult($isDoubt?doubt($id):asset($id));
        if ($action==='' && $method==='PATCH') jsonResult($isDoubt?saveDoubt(input(),$id,$actor):saveAsset(input(),$id));
        if ($action==='comments' && $isDoubt && $method==='POST') {
            $body=field(input(),'body',12000,true);
            one('SELECT id FROM sd_doubts WHERE id=?',[$id]);
            run('INSERT INTO sd_comments(doubt_id,body,author,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$id,$body,$actor]);
            jsonResult(doubt($id),201);
        }
        if ($method==='POST' && (($isDoubt && $action==='images') || (!$isDoubt && $action==='versions'))) jsonResult(upload($id,!$isDoubt,$actor),201);
    }
    if ($method==='GET' && preg_match('#^files/([1-9]\d*)$#D',$route,$m)) {
        $f=one('SELECT * FROM sd_files WHERE id=?',[(int)$m[1]]);
        $path=$storage.'/files/'.$f['storage_key']; if (!is_file($path)) reject(404,'Archivo no disponible.');
        header('Content-Type: '.$f['mime']); header('Content-Length: '.filesize($path));
        header("Content-Disposition: ".($f['doubt_id']?'inline':'attachment')."; filename*=UTF-8''".rawurlencode($f['filename']));
        readfile($path); exit;
    }
    reject(404,'Operación desconocida.');
} catch (ApiError $e) { jsonResult(['error'=>$e->getMessage()],$e->getCode()); }
catch (PDOException $e) {
    if (($e->errorInfo[1] ?? null)==1062) jsonResult(['error'=>'El identificador o nombre ya existe.'],409);
    error_log('StandsDudas: error de base de datos '.$e->getCode()); jsonResult(['error'=>'No se ha podido completar la operación en la base de datos.'],503);
} catch (Throwable $e) {
    error_log('StandsDudas: '.get_class($e).' en '.basename($e->getFile()).':'.$e->getLine());
    jsonResult(['error'=>'No se ha podido completar la operación.'],500);
}

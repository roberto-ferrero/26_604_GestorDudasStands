<?php
declare(strict_types=1);

function filesFor(string $column, int $id): array {
    $files=rows("SELECT id,version,note,filename,mime,bytes,author,created_at FROM sd_files WHERE $column=? ORDER BY id",[$id]);
    foreach ($files as &$file) {
        $file=timestamps($file);
        $file['url']='api.php?r=files/'.$file['id'];
    }
    return $files;
}
function asset(int $id): array {
    $a=one('SELECT a.*,b.name AS base FROM sd_assets a JOIN sd_bases b ON a.base_id=b.id WHERE a.id=?',[$id]);
    $a['active']=(bool)$a['active'];
    $a['versions']=filesFor('asset_id',$id);
    return $a;
}
function doubt(int $id): array {
    $d=timestamps(one('SELECT * FROM sd_doubts WHERE id=?',[$id]));
    $d['tags']=json_decode($d['tags'],true);
    $d['status_label']=STATES[$d['status']];
    $d['comments']=array_map('timestamps',rows('SELECT id,body,author,created_at FROM sd_comments WHERE doubt_id=? ORDER BY id',[$id]));
    $d['images']=filesFor('doubt_id',$id);
    $d['asset_ids']=array_map('intval',run('SELECT asset_id FROM sd_links WHERE doubt_id=? ORDER BY asset_id',[$id])->fetchAll(PDO::FETCH_COLUMN));
    return $d;
}
function ruleFrom(array $d): array {
    return ['code'=>'REGLA_'.substr($d['code'],5),'doubt_id'=>$d['id'],'doubt_code'=>$d['code'],'title'=>$d['title'],'text'=>$d['resolution'],'asset_ids'=>$d['asset_ids']];
}
function catalog(): array {
    return transaction(function(){
        $ds=array_map('doubt',run('SELECT id FROM sd_doubts ORDER BY seq,suffix')->fetchAll(PDO::FETCH_COLUMN));
        $assets=array_map('asset',run('SELECT id FROM sd_assets ORDER BY active DESC,name')->fetchAll(PDO::FETCH_COLUMN));
        $rules=array_map('ruleFrom',array_values(array_filter($ds,fn($d)=>$d['status']==='resolved')));
        return ['schema_version'=>1,'generated_at'=>gmdate('Y-m-d\TH:i:s\Z'),'doubts'=>$ds,'assets'=>$assets,'rules'=>$rules,
                'bases'=>rows('SELECT id,name FROM sd_bases ORDER BY name'),'next_code'=>formatCode((int)one("SELECT value FROM sd_settings WHERE name='next'")['value'])];
    });
}
function formatCode(int $num): string {return 'DUDA_'.str_pad((string)$num,3,'0',STR_PAD_LEFT);}
function saveDoubt(array $data, ?int $id, string $actor): array {
    global $db;
    return transaction(function() use ($data,$id,$actor,$db){
        $old=$id ? one('SELECT * FROM sd_doubts WHERE id=? FOR UPDATE',[$id]) : [];
        if ($id) checkRevision($old,$data);
        $merged=$data+$old;
        $title=field($merged,'title',240,true);
        $desc=field($merged,'description',60000,true);
        $state=$merged['status'] ?? 'open';
        if (!is_string($state) || !isset(STATES[$state])) reject(422,'Estado desconocido.');
        $sol=field($merged,'resolution',60000,$state!=='open');
        $labels=array_key_exists('tags',$data) ? tags($data) : ($id ? json_decode($old['tags'],true) : []);
        $values=[$title,$desc,json_encode($labels,JSON_UNESCAPED_UNICODE),$state,$sol,$actor];
        if ($id) {
            if (isset($data['code']) && $data['code']!==$old['code']) reject(422,'El identificador de una duda es permanente.');
            run('UPDATE sd_doubts SET title=?,description=?,tags=?,status=?,resolution=?,updated_by=?,updated_at=UTC_TIMESTAMP(),revision=revision+1 WHERE id=?',[...$values,$id]);
        } else {
            $next=(int)one("SELECT value FROM sd_settings WHERE name='next' FOR UPDATE")['value'];
            $code=field($data,'code',28) ?: formatCode($next);
            if (!preg_match('/^DUDA_(\d{3,8})([a-z]{0,8})$/D',$code,$m) || !(int)$m[1] || $code!==formatCode((int)$m[1]).$m[2]) reject(422,'Usa un identificador como DUDA_005 o DUDA_002b.');
            run('INSERT INTO sd_doubts(title,description,tags,status,resolution,updated_by,code,seq,suffix,created_by,updated_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[...$values,$code,(int)$m[1],$m[2],$actor]);
            $id=(int)$db->lastInsertId();
            if ((int)$m[1]>=$next) run("UPDATE sd_settings SET value=? WHERE name='next'",[(int)$m[1]+1]);
        }
        if (array_key_exists('asset_ids',$data)) {
            if (!is_array($data['asset_ids'])) reject(422,'Selección de assets incorrecta.');
            $ids=array_unique($data['asset_ids'],SORT_REGULAR);
            foreach ($ids as $aid) {
                if (!filter_var($aid,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])) reject(422,'Asset incorrecto.');
                $a=one('SELECT active FROM sd_assets WHERE id=? FOR UPDATE',[$aid]);
                if (!$a['active'] && !run('SELECT 1 FROM sd_links WHERE asset_id=? AND doubt_id=?',[$aid,$id])->fetchColumn()) reject(422,'El asset seleccionado está dado de baja.');
            }
            run('DELETE FROM sd_links WHERE doubt_id=?',[$id]);
            foreach ($ids as $aid) run('INSERT INTO sd_links(doubt_id,asset_id) VALUES(?,?)',[$id,$aid]);
        }
        return doubt($id);
    });
}
function saveAsset(array $data, ?int $id): array {
    global $db;
    return transaction(function() use ($data,$id,$db){
        $old=$id ? one('SELECT * FROM sd_assets WHERE id=? FOR UPDATE',[$id]) : [];
        if ($id) checkRevision($old,$data);
        $d=$data+$old;
        $name=field($d,'name',180,true);
        $placement=field($d,'placement',120);
        $compatibility=field($d,'compatibility',16000);
        $base=filter_var($d['base_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$base || !run('SELECT id FROM sd_bases WHERE id=?',[$base])->fetchColumn()) reject(422,'Selecciona una base de proyecto.');
        $price=$d['price'] ?? null;
        if ($price==='') $price=null;
        if ($price!==null && (!is_scalar($price) || !preg_match('/^\d{1,10}(\.\d{1,2})?$/D',(string)$price))) reject(422,'Introduce un precio válido con hasta dos decimales.');
        $active=$d['active'] ?? true;
        if (!in_array($active,[true,false,1,0,'1','0'],true)) reject(422,'Valor de alta o baja incorrecto.');
        $values=[$name,$price,$placement,$compatibility,$base,(int)$active];
        if ($id) {
            run('UPDATE sd_assets SET name=?,price=?,placement=?,compatibility=?,base_id=?,active=?,revision=revision+1 WHERE id=?',[...$values,$id]);
        } else {
            run('INSERT INTO sd_assets(name,price,placement,compatibility,base_id,active) VALUES(?,?,?,?,?,?)',$values);
            $id=(int)$db->lastInsertId();
        }
        return asset($id);
    });
}
function upload(int $id,bool $glb,string $actor): array {
    global $storage,$db;
    $f=$_FILES['file'] ?? [];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) reject(422,'No se recibió el archivo completo. Comprueba el tamaño permitido por el servidor.');
    $bytes=(int)$f['size'];
    if (!$bytes || $bytes>($glb ? 128 : 12)*1024*1024) reject(413,'El archivo supera el límite (12 MB por imagen y 128 MB por GLB).');
    $name=mb_substr(basename(str_replace('\\','/',$f['name'])),0,240);
    $name=preg_replace('/[\x00-\x1f\x7f]/u','_',$name);
    $note=field($_POST,'note',12000);
    if ($glb) {
        $header=file_get_contents($f['tmp_name'],false,null,0,20);
        $info=strlen($header)===20 ? unpack('a4magic/Vversion/Vsize/VjsonLen/a4chunk',$header) : [];
        if (($info['magic'] ?? '')!=='glTF' || $info['version']!==2 || $info['size']!==$bytes || $info['chunk']!=='JSON' || $info['jsonLen']>$bytes-20) reject(422,'Selecciona un GLB válido de glTF 2.0.');
        $mime='model/gltf-binary';
    } else {
        $info=@getimagesize($f['tmp_name']);
        $mime=$info['mime'] ?? '';
        if (!in_array($mime,['image/png','image/jpeg'],true) || $info[0]*$info[1]>18000000) reject(422,'Selecciona una imagen PNG o JPEG de hasta 18 megapíxeles.');
    }
    ensureDir($storage.'/files');
    $key=bin2hex(random_bytes(18));
    $path=$storage.'/files/'.$key;
    if (!move_uploaded_file($f['tmp_name'],$path)) throw new RuntimeException('Falló el almacenamiento.');
    try {
        return transaction(function() use ($db,$glb,$id,$note,$key,$name,$mime,$bytes,$actor){
            $table=$glb ? 'sd_assets' : 'sd_doubts';
            $parent=one("SELECT * FROM $table WHERE id=? FOR UPDATE",[$id]);
            if ($glb && !$parent['active']) reject(422,'Reactiva el asset antes de subir otra versión.');
            $version=$glb ? (int)one('SELECT COALESCE(MAX(version),0)+1 AS n FROM sd_files WHERE asset_id=?',[$id])['n'] : null;
            run('INSERT INTO sd_files(asset_id,doubt_id,version,note,filename,storage_key,mime,bytes,author,created_at) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$glb?$id:null,$glb?null:$id,$version,$note,$name,$key,$mime,$bytes,$actor]);
            return $glb ? asset($id) : doubt($id);
        });
    } catch (Throwable $e) { unlink($path); throw $e; }
}

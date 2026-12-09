<?php
declare(strict_types=1);

function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function para(string $v): string {return '<p>'.nl2br(e($v)).'</p>';}
function dateEs(string $v): string {
    return (new DateTimeImmutable($v))->setTimezone(new DateTimeZone('Europe/Madrid'))->format('d/m/Y H:i');
}
function pdfPhoto(array $f): string {
    global $storage;
    $key=one('SELECT storage_key FROM sd_files WHERE id=?',[$f['id']])['storage_key'];
    $path=$storage.'/files/'.$key;
    if (!is_file($path)) throw new RuntimeException('Falta una imagen del recopilatorio.');
    $data=file_get_contents($path);
    if (function_exists('imagecreatefromstring')) {
        $im=imagecreatefromstring($data);
        if ($im) {
            $w=imagesx($im); $h=imagesy($im); $scale=min(1,1100/$w,730/$h);
            $tw=max(1,(int)($w*$scale)); $th=max(1,(int)($h*$scale));
            $small=imagecreatetruecolor($tw,$th);
            imagefill($small,0,0,imagecolorallocate($small,255,255,255));
            imagecopyresampled($small,$im,0,0,0,0,$tw,$th,$w,$h);
            ob_start(); imagejpeg($small,null,82); $data=ob_get_clean(); $f['mime']='image/jpeg';
        }
    }
    return '<div class="photo"><img src="data:'.e($f['mime']).';base64,'.base64_encode($data).'"><p>'.e($f['filename']).' · '.e($f['author']).' · '.dateEs($f['created_at']).'</p></div>';
}
function exportPdf(array $data): never {
    global $home,$storage;
    $autoload=is_file($home.'/vendor/autoload.php') ? $home.'/vendor/autoload.php' : $home.'/dompdf/autoload.inc.php';
    require $autoload;
    $html='<html><head><meta charset="utf-8"><style>@page{margin:36pt}body{font-family:DejaVu Sans,sans-serif;color:#142b36;font-size:10pt;line-height:1.45}h1{font-size:21pt;line-height:1.17}h2{font-size:13pt;margin:8pt 0 3pt;color:#086963}p{margin:4pt 0 8pt;overflow-wrap:break-word}.meta,.photo p{font-size:8pt;color:#52666e}.next{page-break-before:always}.photo{page-break-inside:avoid}.photo img{max-width:475pt;max-height:210pt}hr{border:0;border-bottom:1pt solid #abc8c4}.code{color:#086963;font-weight:bold}</style></head><body>';
    $assets=array_column($data['assets'],null,'id');
    if (!$data['doubts']) $html.='<h1>Recopilatorio de dudas</h1><p>No hay consultas registradas.</p>';
    foreach ($data['doubts'] as $i=>$d) {
        $html.='<div class="'.($i?'next':'').'"><div class="meta">SEVERAL / CONFIGURADOR DE STANDS · '.dateEs($data['generated_at']).'</div><hr><p class="code">'.e($d['code']).' · '.e($d['status_label']).'</p><h1>'.e($d['title']).'</h1>';
        $html.='<p class="meta">Alta por '.e($d['created_by']).' · '.dateEs($d['created_at']).' | Edición por '.e($d['updated_by']).' · '.dateEs($d['updated_at']).'</p>';
        $html.='<h2>Consulta</h2>'.para($d['description']).'<p>Etiquetas · '.e(implode(', ',$d['tags']) ?: 'Sin etiquetas').'</p><h2>Resolución</h2>'.para($d['resolution'] ?: 'Pendiente de resolución.');
        if ($d['status']==='resolved') $html.='<p>Regla vigente · '.e(ruleFrom($d)['code']).'</p>';
        if ($d['comments']) $html.='<h2>Comentarios</h2>';
        foreach ($d['comments'] as $c) $html.='<b>'.e($c['author']).' · '.dateEs($c['created_at']).'</b>'.para($c['body']);
        if ($d['asset_ids']) $html.='<h2>Assets vinculados</h2>';
        foreach ($d['asset_ids'] as $id) {
            $a=$assets[$id]; $html.='<p><b>'.e($a['name']).'</b> · '.e($a['base']).' · '.($a['active']?'Activo':'De baja').'</p>';
            $html.=para('Colocación: '.($a['placement'] ?: 'Sin indicar').' · Precio: '.($a['price']===null?'Sin indicar':$a['price'].' €')).para('Compatibilidades: '.($a['compatibility'] ?: 'Sin indicar'));
            foreach ($a['versions'] as $v) $html.=para('GLB v'.$v['version'].' · '.$v['filename'].' · '.$v['bytes'].' bytes · '.$v['author'].' · '.dateEs($v['created_at']).($v['note'] ? "\n".$v['note'] : ''));
        }
        $empty=[];
        if (!$d['comments']) $empty[]='Sin comentarios';
        if (!$d['asset_ids']) $empty[]='Sin assets vinculados';
        if ($empty) $html.='<p class="meta">'.implode(' · ',$empty).'</p>';
        if ($d['images']) {
            $html.='<h2>Imágenes</h2>';
            foreach (array_chunk($d['images'],2) as $pair) {
                if (count($pair)===1) { $html.=pdfPhoto($pair[0]); continue; }
                $html.='<table style="width:100%;table-layout:fixed"><tr>';
                foreach ($pair as $f) $html.='<td style="width:48%;vertical-align:top">'.str_replace('<img src=', '<img style="max-width:235pt;max-height:168pt" src=', pdfPhoto($f)).'</td>';
                $html.='</tr></table>';
            }
        }
        $html.='</div>';
    }
    $options=new Dompdf\Options();
    ensureDir($storage.'/pdf');
    $options->set('isRemoteEnabled',false); $options->set('isPhpEnabled',false);
    $options->set('tempDir',$storage.'/pdf'); $options->set('fontCache',$storage.'/pdf');
    $pdf=new Dompdf\Dompdf($options);
    $pdf->loadHtml($html.'</body></html>','UTF-8'); $pdf->setPaper('A4'); $pdf->render();
    $pdf->stream((new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Ymd').'_Recopilatorio_dudas.pdf',['Attachment'=>true]);exit;
}

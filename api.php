<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Cache-Control: no-store');
function reply(array $v,int $status=200):never {http_response_code($status);header('Content-Type: application/json');echo json_encode($v,JSON_UNESCAPED_UNICODE);exit;}
function fail(string $m,int $s=400):never {reply(['error'=>$m],$s);}
$configFile='/www/monstermakers-private/config.php';
if(!is_file($configFile)) fail('Server nog niet ingesteld.',503);
$c=require $configFile;
$root=$c['storage'];
if(!is_dir($root)&&!mkdir($root,0700,true)) fail('Opslag niet beschikbaar.',503);
$a=$_GET['action']??'';
function auth(array $c):void {if(empty($c['sync_token'])||!hash_equals($c['sync_token'],$_SERVER['HTTP_AUTHORIZATION']??'')) fail('Geen toegang.',401);}
function saveMeta(string $dir,array $m):void {$tmp=tempnam($dir,'meta');if($tmp===false||file_put_contents($tmp,json_encode($m,JSON_THROW_ON_ERROR))===false||!rename($tmp,$dir.'/order.json')) throw new RuntimeException('Opslagfout');}
try {
if($a==='generate'){
 if($_SERVER['REQUEST_METHOD']!=='POST')fail('POST vereist',405);
 if(empty($c['customer_code'])||!hash_equals($c['customer_code'],(string)($_POST['code']??'')))fail('Onjuiste toegangscode',403);
 $name=trim((string)($_POST['name']??''));if($name===''||strlen($name)>240||empty($_POST['consent']))fail('Naam en toestemming vereist.');
 $f=$_FILES['photo']??null;if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']>10485760||!is_uploaded_file($f['tmp_name']))fail('Ongeldige foto.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$info=@getimagesize($f['tmp_name']);if(!in_array($mime,['image/jpeg','image/png'],true)||!$info||$info[0]*$info[1]>25000000)fail('Gebruik een JPEG of PNG van maximaal 25 megapixels.');
 $lock=fopen($root.'/quota.lock','c+');if(!$lock||!flock($lock,LOCK_EX))fail('Probeer later opnieuw',503);
 $quotaFile=$root.'/quota-'.gmdate('Y-m-d').'.txt';$n=is_file($quotaFile)?(int)file_get_contents($quotaFile):0;
 if($n>=($c['daily_limit']??30))fail('Daglimiet bereikt',429);
 if(file_put_contents($quotaFile,(string)($n+1))===false)fail('Opslagfout',503);flock($lock,LOCK_UN);fclose($lock);
 $id=bin2hex(random_bytes(12));$dir=$root.'/'.$id;if(!mkdir($dir,0700))fail('Opslagfout',503);
 $ch=curl_init('https://api.openai.com/v1/images/edits');
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>240,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$c['openai_key']],CURLOPT_POSTFIELDS=>['model'=>$c['model'],'image'=>new CURLFile($f['tmp_name'],$mime,$mime==='image/png'?'photo.png':'photo.jpg'),'prompt'=>'Transform this portrait into recognizable pure black and white stencil art for laser engraving. White background, no grayscale, no gradients, organic edges, medium detail, thick connected shapes, complete head and neck within frame, no text or logos.','size'=>'1024x1024','quality'=>'medium','n'=>'1']]);
 $raw=curl_exec($ch);$http=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
 $j=json_decode((string)$raw,true);$img=base64_decode($j['data'][0]['b64_json']??'',true);
 if($http!==200||!$img||!@getimagesizefromstring($img)){@rmdir($dir);fail('Genereren mislukt. Vraag de beheerder.',502);}
 if(file_put_contents($dir.'/stencil.png',$img)===false)throw new RuntimeException('Opslagfout');
 saveMeta($dir,['id'=>$id,'name'=>$name,'created'=>gmdate(DATE_ATOM),'status'=>'new']);reply(['id'=>$id]);
}
auth($c);
if($a==='pending'||$a==='orders'){
 $items=[];foreach(glob($root.'/*/order.json')?:[] as $p){$m=json_decode(file_get_contents($p),true);if(is_array($m)&&($a==='orders'||$m['status']==='new'))$items[]=$m;}reply(['items'=>$items]);
}
$id=$_GET['id']??'';if(!preg_match('/^[a-f0-9]{24}$/D',$id))fail('Ongeldig nummer');$dir=$root.'/'.$id;
if(!is_file($dir.'/order.json'))fail('Niet gevonden',404);
if($a==='download'){header('Content-Type: image/png');readfile($dir.'/stencil.png');exit;}
if($_SERVER['REQUEST_METHOD']!=='POST')fail('POST vereist',405);
if($a==='confirm'){$m=json_decode(file_get_contents($dir.'/order.json'),true);$m['status']='received';saveMeta($dir,$m);reply(['ok'=>true]);}
if($a==='delete'){unlink($dir.'/stencil.png');unlink($dir.'/order.json');rmdir($dir);reply(['ok'=>true]);}
fail('Onbekende actie',404);
}catch(Throwable $e){error_log('MonsterMakers: '.$e->getMessage());fail('Interne serverfout',500);}

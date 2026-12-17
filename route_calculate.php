<?php
declare(strict_types=1);

require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/optimizer.php';
$user=routerRequireAuth();routerRequireRole($user,['platform_admin','manager','autonomous']);
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Método não permitido.');}
routerVerifyCsrf();$accountId=(int)$user['account_id'];$jobId=(int)($_POST['job_id']??0);
$stmt=routerDb()->prepare("SELECT * FROM route_jobs WHERE id=? AND account_id=? AND created_by=? AND status IN ('draft','failed','previewed') LIMIT 1");$stmt->execute([$jobId,$accountId,(int)$user['id']]);$job=$stmt->fetch();
if(!$job){http_response_code(404);exit('Lote não encontrado.');}
$request=json_decode((string)($job['request_json']??''),true)?:[];
$originAddress=(string)$job['origin_address'];
if(($request['origin']['source']??'')==='company'){
    $company=routerDb()->prepare('SELECT postal_code,street,number,district,city,state,latitude,longitude FROM account_addresses WHERE account_id=? LIMIT 1');$company->execute([$accountId]);$companyAddress=$company->fetch();
    if($companyAddress&&$companyAddress['street']&&$companyAddress['number']&&$companyAddress['city']&&$companyAddress['state']){
        $originAddress=implode(', ',array_filter([$companyAddress['street'].', '.$companyAddress['number'],$companyAddress['district'],$companyAddress['city'].' - '.$companyAddress['state'],$companyAddress['postal_code']?'CEP '.preg_replace('/\D+/','',(string)$companyAddress['postal_code']):'']));
    }
}
$stmt=routerDb()->prepare("SELECT d.* FROM route_job_deliveries j JOIN deliveries d ON d.id=j.delivery_id WHERE j.route_job_id=? AND d.account_id=? ORDER BY d.id");$stmt->execute([$jobId,$accountId]);$deliveries=$stmt->fetchAll();
$unresolved=[];$origin=isset($companyAddress)&&$companyAddress['latitude']!==null&&$companyAddress['longitude']!==null?['lat'=>(float)$companyAddress['latitude'],'lng'=>(float)$companyAddress['longitude']]:routerGeocode($accountId,$originAddress);if(!$origin)$unresolved[]=['type'=>'origin','label'=>'Ponto inicial','address'=>$originAddress];elseif($origin)$origin['address']=$originAddress;
$stops=[];foreach($deliveries as $delivery){$coords=$delivery['geocode_status']==='manual'&&!empty($delivery['lat'])&&!empty($delivery['lng'])?['lat'=>(float)$delivery['lat'],'lng'=>(float)$delivery['lng']]:routerGeocode($accountId,(string)$delivery['address_text']);if(!$coords){$unresolved[]=['type'=>'delivery','id'=>(int)$delivery['id'],'label'=>$delivery['recipient_name']?:'Entrega #'.$delivery['id'],'address'=>$delivery['address_text']];continue;}routerDb()->prepare("UPDATE deliveries SET lat=?,lng=?,geocode_status=CASE WHEN geocode_status='manual' THEN 'manual' ELSE 'found' END WHERE id=? AND account_id=?")->execute([$coords['lat'],$coords['lng'],$delivery['id'],$accountId]);$stops[]=['delivery_id'=>(int)$delivery['id'],'label'=>$delivery['recipient_name']?:'Entrega #'.$delivery['id'],'address'=>$delivery['address_text'],'phone'=>$delivery['recipient_phone'],'lat'=>$coords['lat'],'lng'=>$coords['lng']];}
$destination=null;if($job['destination_mode']==='return_to_origin')$destination=$origin;elseif($job['destination_mode']==='custom'){$destination=routerGeocode($accountId,(string)$job['destination_address']);if($destination)$destination['address']=(string)$job['destination_address'];if(!$destination)$unresolved[]=['type'=>'destination','label'=>'Destino final','address'=>$job['destination_address']];}
if($unresolved||!$origin||count($stops)!==count($deliveries)){
    $payload=['unresolved'=>$unresolved];$pdo=routerDb();$pdo->beginTransaction();
    try{
        $linked=$pdo->prepare('SELECT delivery_id FROM route_job_deliveries WHERE route_job_id=? FOR UPDATE');$linked->execute([$jobId]);$deliveryIds=array_map('intval',array_column($linked->fetchAll(),'delivery_id'));
        $pdo->prepare("UPDATE route_jobs SET status='failed',response_json=?,error_message=? WHERE id=? AND account_id=?")->execute([json_encode($payload,JSON_UNESCAPED_UNICODE),'Existem endereços que precisam de correção.',$jobId,$accountId]);
        if($deliveryIds){$marks=implode(',',array_fill(0,count($deliveryIds),'?'));$pdo->prepare("UPDATE deliveries SET status='ready' WHERE account_id=? AND status='routed' AND id IN ($marks)")->execute(array_merge([$accountId],$deliveryIds));}
        $pdo->prepare('DELETE FROM route_job_deliveries WHERE route_job_id=?')->execute([$jobId]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    header('Location: '.routerUrl('route_view.php?id='.$jobId.'&error=unresolved'));exit;
}
$result=routerCalculateRoute($stops,$origin,$destination);$orderedPoints=array_merge([$origin],array_map(fn($s)=>['lat'=>$s['lat'],'lng'=>$s['lng']],$result['stops']));if($destination)$orderedPoints[]=$destination;$geometry=empty($result['geometry'])?routerRouteGeometry($orderedPoints):null;if($geometry){$result['distance_km']=$geometry['distance_km'];$result['duration_min']=$geometry['duration_min'];$result['geometry']=$geometry['coordinates'];$result['geometry_provider']=$geometry['provider']??null;}$result['origin']=$origin;$result['destination']=$destination;$result['destination_mode']=$job['destination_mode'];$result['geometry']=$result['geometry']??[];$result['road_geometry_available']=!empty($result['geometry']);$result['geometry_provider']=$result['geometry_provider']??null;$result['navigation_url']=routerGoogleMapsUrl($origin,$result['stops'],$destination);
routerDb()->prepare("UPDATE route_jobs SET status='previewed',origin_address=?,origin_lat=?,origin_lng=?,destination_lat=?,destination_lng=?,engine=?,total_distance_km=?,total_duration_min=?,response_json=?,error_message=NULL WHERE id=? AND account_id=?")->execute([$originAddress,$origin['lat'],$origin['lng'],$destination['lat']??null,$destination['lng']??null,$result['engine'],$result['distance_km'],(int)round($result['duration_min']),json_encode($result,JSON_UNESCAPED_UNICODE),$jobId,$accountId]);
header('Location: '.routerUrl('route_view.php?id='.$jobId.'&calculated=1'));exit;

<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

function routerHttpJson(string $url, array $headers = [], int $timeout = 10): ?array
{
    $userAgent = routerEnv('ROTEIRIZADOR_HTTP_USER_AGENT', 'ClicaDelivery-Roteirizador/1.0');
    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'User-Agent: '.$userAgent], $headers),
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if (is_string($raw) && $status >= 200 && $status < 300) {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }
    $context = stream_context_create(['http' => [
        'method' => 'GET', 'timeout' => $timeout, 'ignore_errors' => true,
        'header' => implode("\r\n", array_merge(['Accept: application/json','User-Agent: '.$userAgent], $headers)) . "\r\n",
    ]]);
    $raw = @file_get_contents($url, false, $context);
    if ($raw === false) return null;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function routerHttpJsonPost(string $url, array $payload, array $headers = [], int $timeout = 20): ?array
{
    $headers = array_merge(['Content-Type: application/json'], $headers);
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if (!is_string($body)) return null;
    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_CONNECTTIMEOUT=>min(5,$timeout),CURLOPT_TIMEOUT=>$timeout,CURLOPT_HTTPHEADER=>array_merge(['Accept: application/json','User-Agent: '.routerEnv('ROTEIRIZADOR_HTTP_USER_AGENT','Roteirizador/1.0')],$headers),CURLOPT_SSL_VERIFYPEER=>true]);
        $raw = curl_exec($curl); $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE); curl_close($curl);
        if (!is_string($raw) || $status < 200 || $status >= 300) return null;
        $decoded=json_decode($raw,true); return is_array($decoded)?$decoded:null;
    }
    $context=stream_context_create(['http'=>['method'=>'POST','timeout'=>$timeout,'ignore_errors'=>true,'header'=>implode("\r\n",array_merge(['Accept: application/json','User-Agent: '.routerEnv('ROTEIRIZADOR_HTTP_USER_AGENT','Roteirizador/1.0')],$headers))."\r\n",'content'=>$body]]);
    $raw=@file_get_contents($url,false,$context); $decoded=$raw===false?null:json_decode($raw,true);
    return is_array($decoded)?$decoded:null;
}

function routerOsrmJson(string $path, int $timeout = 15): ?array
{
    $configured = array_values(array_filter(array_map('trim', explode(',', (string)routerEnv('ROTEIRIZADOR_OSRM_URLS', 'https://router.project-osrm.org,https://routing.openstreetmap.de/routed-car')))));
    foreach ($configured as $server) {
        if(!preg_match('#^https://#i',$server))continue;
        $data = routerHttpJson(rtrim($server,'/') . $path, [], $timeout);
        if (($data['code'] ?? '') === 'Ok') {
            $data['_provider'] = parse_url($server, PHP_URL_HOST);
            return $data;
        }
    }
    return null;
}

function routerGeocodeDetails(int $accountId, string $address): ?array
{
    $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', trim($address)) ?? trim($address));
    if ($normalized === '') return ['reason' => 'invalid_address'];
    $hash = hash('sha256', $normalized);
    $pdo = routerDb();
    $stmt = $pdo->prepare("SELECT lat,lng,provider,confidence,status FROM geocode_cache WHERE account_id=? AND address_hash=? LIMIT 1");
    $stmt->execute([$accountId, $hash]);
    $cached = $stmt->fetch();
    // CEP identifica uma região, não a porta do imóvel. Resultados antigos de Photon
    // ou BrasilAPI são ignorados para que nunca sejam usados como parada exata.
    if ($cached && $cached['status'] === 'found' && $cached['provider'] === 'google_geocoding') {
        $precision = (float) ($cached['confidence'] ?? 0) >= 90 ? 'exact' : 'approximate';
        return ['lat'=>(float)$cached['lat'],'lng'=>(float)$cached['lng'],'precision'=>$precision,'provider'=>'google_geocoding','cached'=>true,'reason'=>$precision === 'exact' ? null : 'insufficient_precision'];
    }
    $key = trim((string) routerEnv('GOOGLE_MAPS_API_KEY', ''));
    if ($key === '') return ['reason' => 'provider_not_configured', 'provider' => 'google_geocoding'];
    $response = routerHttpJson('https://maps.googleapis.com/maps/api/geocode/json?address=' . rawurlencode($address . ', Brasil') . '&language=pt-BR&region=br&key=' . rawurlencode($key), [], 15);
    if (!is_array($response)) return ['reason' => 'provider_unavailable_or_rejected', 'provider' => 'google_geocoding'];
    $result = $response['results'][0] ?? null;
    $location = is_array($result) ? ($result['geometry']['location'] ?? null) : null;
    $save = $pdo->prepare("INSERT INTO geocode_cache(account_id,address_hash,address_text,lat,lng,provider,confidence,status) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE address_text=VALUES(address_text),lat=VALUES(lat),lng=VALUES(lng),provider=VALUES(provider),confidence=VALUES(confidence),status=VALUES(status)");
    if (!is_array($location) || !is_numeric($location['lat'] ?? null) || !is_numeric($location['lng'] ?? null)) {
        $save->execute([$accountId,$hash,$address,null,null,'google_geocoding',null,'not_found']);
        return ['reason' => 'not_found', 'provider' => 'google_geocoding'];
    }
    $locationType=(string)($result['geometry']['location_type'] ?? ''); $partial=!empty($result['partial_match']); $exact=!$partial&&in_array($locationType,['ROOFTOP','RANGE_INTERPOLATED'],true); $confidence=$exact?100:55;
    $coords=['lat'=>(float)$location['lat'],'lng'=>(float)$location['lng'],'precision'=>$exact?'exact':'approximate','provider'=>'google_geocoding','formatted_address'=>(string)($result['formatted_address'] ?? ''),'location_type'=>$locationType,'partial_match'=>$partial,'reason'=>$exact?null:'insufficient_precision'];
    $save->execute([$accountId,$hash,$address,$coords['lat'],$coords['lng'],'google_geocoding',$confidence,'found']);
    return $coords;
}

function routerGeocode(int $accountId, string $address): ?array
{
    $result = routerGeocodeDetails($accountId, $address);
    return $result && ($result['precision'] ?? null) === 'exact' ? ['lat'=>$result['lat'], 'lng'=>$result['lng']] : null;
}

/** Reaproveita apenas coordenadas já validadas para a própria entrega. */
function routerStoredDeliveryCoordinates(array $delivery): ?array
{
    if (!in_array((string)($delivery['geocode_status'] ?? ''), ['found','manual'], true)) return null;
    $lat=$delivery['lat'] ?? null;$lng=$delivery['lng'] ?? null;
    if (!is_numeric($lat)||!is_numeric($lng)||(float)$lat < -90||(float)$lat > 90||(float)$lng < -180||(float)$lng > 180) return null;
    return ['lat'=>(float)$lat,'lng'=>(float)$lng];
}

/** Retorna somente informações seguras para o consumidor corrigir a entrada. */
function routerGeocodeFailureDetails(?array $result): array
{
    if (!$result) return ['reason' => 'provider_unavailable_or_rejected'];
    $details = ['reason' => (string) ($result['reason'] ?? (($result['precision'] ?? null) === 'approximate' ? 'insufficient_precision' : 'not_found'))];
    foreach (['provider', 'precision', 'location_type', 'partial_match'] as $field) {
        if (array_key_exists($field, $result) && $result[$field] !== null) $details[$field] = $result[$field];
    }
    return $details;
}

function routerHaversine(float $lat1,float $lng1,float $lat2,float $lng2): float
{
    $r=6371.0088;$dLat=deg2rad($lat2-$lat1);$dLng=deg2rad($lng2-$lng1);
    $a=sin($dLat/2)**2+cos(deg2rad($lat1))*cos(deg2rad($lat2))*sin($dLng/2)**2;
    return $r*2*atan2(sqrt($a),sqrt(1-$a));
}

function routerDistanceMatrix(array $points): array
{
    $coords=implode(';',array_map(fn($p)=>$p['lng'].','.$p['lat'],$points));
    $osrm=routerOsrmJson("/table/v1/driving/$coords?annotations=distance,duration",12);
    if(($osrm['code']??'')==='Ok'){
        return ['engine'=>'osrm','distances'=>array_map(fn($r)=>array_map(fn($v)=>$v===null?INF:$v/1000,$r),$osrm['distances']),'durations'=>array_map(fn($r)=>array_map(fn($v)=>$v===null?INF:$v/60,$r),$osrm['durations'])];
    }
    $n=count($points);$dist=$dur=array_fill(0,$n,array_fill(0,$n,0.0));
    for($i=0;$i<$n;$i++)for($j=0;$j<$n;$j++)if($i!==$j){$km=routerHaversine($points[$i]['lat'],$points[$i]['lng'],$points[$j]['lat'],$points[$j]['lng'])*1.35;$dist[$i][$j]=$km;$dur[$i][$j]=$km/22*60;}
    return ['engine'=>'haversine_fallback','distances'=>$dist,'durations'=>$dur];
}

function routerOptimizeSequence(array $stops,array $origin,?array $destination): array
{
    $points=array_merge([$origin],array_map(fn($s)=>['lat'=>$s['lat'],'lng'=>$s['lng']],$stops));
    $destinationIndex=null;
    if($destination){$destinationIndex=count($points);$points[]=$destination;}
    $matrix=routerDistanceMatrix($points);$dist=$matrix['distances'];$dur=$matrix['durations'];$n=count($stops);
    $remaining=range(1,$n);$route=[0];$current=0;
    while($remaining){$best=null;$bestCost=INF;foreach($remaining as $candidate){$cost=$dist[$current][$candidate]+($destinationIndex!==null?$dist[$candidate][$destinationIndex]*.08:0);if($cost<$bestCost){$bestCost=$cost;$best=$candidate;}}$route[]=$best;$current=$best;$remaining=array_values(array_diff($remaining,[$best]));}
    if($destinationIndex!==null)$route[]=$destinationIndex;
    $totalKm=$totalMin=0.0;$ordered=[];$legs=[];
    for($i=1;$i<count($route);$i++){$from=$route[$i-1];$to=$route[$i];$km=(float)$dist[$from][$to];$min=(float)$dur[$from][$to];$totalKm+=$km;$totalMin+=$min;$legs[]=['km'=>round($km,2),'min'=>round($min,1)];if($to>=1&&$to<=$n){$stop=$stops[$to-1];$stop['distance_from_prev_km']=round($km,2);$stop['duration_from_prev_min']=round($min,1);$ordered[]=$stop;}}
    return ['engine'=>$matrix['engine'],'stops'=>$ordered,'distance_km'=>round($totalKm,2),'duration_min'=>round($totalMin,1),'legs'=>$legs];
}

function routerDecodePolyline(string $encoded): array
{
    $coordinates=[];$index=0;$lat=0;$lng=0;$length=strlen($encoded);
    while($index<$length){foreach([0,1] as $component){$shift=0;$result=0;do{$byte=ord($encoded[$index++])-63;$result|=($byte&31)<<$shift;$shift+=5;}while($byte>=32&&$index<$length);$delta=($result&1)?~($result>>1):($result>>1);if($component===0)$lat+=$delta;else $lng+=$delta;}$coordinates[]=[round($lng/1e5,6),round($lat/1e5,6)];}
    return $coordinates;
}

function routerGoogleRoute(array $stops,array $origin,?array $destination,bool $optimize=true): ?array
{
    $provider=strtolower((string)routerEnv('ROTEIRIZADOR_ROUTING_PROVIDER',routerEnv('ROUTING_PROVIDER','osrm')));
    $key=(string)routerEnv('GOOGLE_MAPS_API_KEY','');
    if($provider!=='google'||$key===''||!$stops)return null;
    $workingStops=$stops;$end=$destination;
    if(!$end){$workingStops=$optimize?routerOptimizeSequence($stops,$origin,null)['stops']:$stops;$end=array_pop($workingStops);}
    $point=static fn(array $p):array=>['location'=>['latLng'=>['latitude'=>(float)$p['lat'],'longitude'=>(float)$p['lng']]]];
    $payload=['origin'=>$point($origin),'destination'=>$point($end),'intermediates'=>array_map($point,$workingStops),'travelMode'=>'DRIVE','routingPreference'=>'TRAFFIC_AWARE','departureTime'=>gmdate('c'),'polylineQuality'=>'HIGH_QUALITY','languageCode'=>'pt-BR','units'=>'METRIC','optimizeWaypointOrder'=>$optimize&&count($workingStops)>1];
    $fields='routes.duration,routes.distanceMeters,routes.polyline.encodedPolyline,routes.optimizedIntermediateWaypointIndex,routes.legs.distanceMeters,routes.legs.duration';
    $data=routerHttpJsonPost('https://routes.googleapis.com/directions/v2:computeRoutes',$payload,['X-Goog-Api-Key: '.$key,'X-Goog-FieldMask: '.$fields],25);
    $route=$data['routes'][0]??null;if(!is_array($route)||empty($route['polyline']['encodedPolyline']))return null;
    $indexes=$route['optimizedIntermediateWaypointIndex']??array_keys($workingStops);$ordered=[];
    foreach($indexes as $index)if(isset($workingStops[(int)$index]))$ordered[]=$workingStops[(int)$index];
    if(!$destination)$ordered[]=$end;
    $legs=$route['legs']??[];$totalKm=round(((float)($route['distanceMeters']??0))/1000,2);$duration=(float)rtrim((string)($route['duration']??'0s'),'s')/60;
    foreach($ordered as $i=>&$stop){$leg=$legs[$i]??[];$stop['distance_from_prev_km']=round(((float)($leg['distanceMeters']??0))/1000,2);$stop['duration_from_prev_min']=round(((float)rtrim((string)($leg['duration']??'0s'),'s'))/60,1);}unset($stop);
    return ['engine'=>'google_routes','stops'=>$ordered,'distance_km'=>$totalKm,'duration_min'=>round($duration,1),'legs'=>[],'geometry'=>routerDecodePolyline((string)$route['polyline']['encodedPolyline']),'geometry_provider'=>'google_routes'];
}

function routerCalculateRoute(array $stops,array $origin,?array $destination): array
{
    return routerGoogleRoute($stops,$origin,$destination)??routerOptimizeSequence($stops,$origin,$destination);
}

function routerCalculateRouteInOrder(array $stops,array $origin,?array $destination): array
{
    $google=routerGoogleRoute($stops,$origin,$destination,false);
    if($google)return $google;
    $points=array_merge([$origin],$stops);if($destination)$points[]=$destination;
    $geometry=routerRouteGeometry($points);
    $totalKm=$geometry['distance_km']??0;$totalMin=$geometry['duration_min']??0;
    foreach($stops as $index=>&$stop){$stop['distance_from_prev_km']=0;$stop['duration_from_prev_min']=0;}unset($stop);
    return ['engine'=>$geometry?'osrm_manual':'manual_order','stops'=>$stops,'distance_km'=>$totalKm,'duration_min'=>$totalMin,'geometry'=>$geometry['coordinates']??[],'geometry_provider'=>$geometry['provider']??null];
}

function routerRouteGeometry(array $points): ?array
{
    if(count($points)<2)return null;$coords=implode(';',array_map(fn($p)=>$p['lng'].','.$p['lat'],$points));
    $data=routerOsrmJson("/route/v1/driving/$coords?overview=full&geometries=geojson",18);
    if(($data['code']??'')!=='Ok'||empty($data['routes'][0]))return null;
    return ['coordinates'=>$data['routes'][0]['geometry']['coordinates']??[],'distance_km'=>round($data['routes'][0]['distance']/1000,2),'duration_min'=>round($data['routes'][0]['duration']/60,1),'provider'=>$data['_provider']??'osrm'];
}

function routerGoogleMapsUrl(array $origin,array $stops,?array $destination): string
{
    $location = static fn(array $point): string => (string) $point['lat'] . ',' . (string) $point['lng'];
    $last=$destination?:$stops[count($stops)-1];
    $waypointStops=$destination?$stops:array_slice($stops,0,-1);
    $params=['api'=>'1','origin'=>$location($origin),'destination'=>$location($last),'travelmode'=>'driving'];
    if($waypointStops)$params['waypoints']=implode('|',array_map($location,$waypointStops));
    return 'https://www.google.com/maps/dir/?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
}

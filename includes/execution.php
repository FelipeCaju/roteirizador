<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function routerExecutionRoute(int $routeId, array $user, bool $forUpdate=false): ?array
{
    $sql="SELECT r.*,rj.origin_label,rj.origin_address,rj.destination_label,rj.destination_address,c.name courier_name,c.user_id courier_user_id
        FROM routes r JOIN route_jobs rj ON rj.id=r.route_job_id LEFT JOIN couriers c ON c.id=r.courier_id
        WHERE r.id=? AND r.account_id=? LIMIT 1".($forUpdate?' FOR UPDATE':'');
    $stmt=routerDb()->prepare($sql);$stmt->execute([$routeId,(int)$user['account_id']]);$route=$stmt->fetch();
    if(!$route)return null;
    if($user['role']==='courier'&&(int)($route['courier_user_id']??0)!==(int)$user['id'])return null;
    return $route;
}

function routerExecutionStops(int $routeId, int $accountId): array
{
    $stmt=routerDb()->prepare("SELECT rs.*,d.recipient_name,d.recipient_phone,d.address_text,d.lat,d.lng,d.source,d.external_id,(SELECT de.id FROM delivery_evidence de WHERE de.route_stop_id=rs.id AND de.account_id=rs.account_id ORDER BY de.id DESC LIMIT 1) evidence_id FROM route_stops rs JOIN deliveries d ON d.id=rs.delivery_id WHERE rs.route_id=? AND rs.account_id=? ORDER BY rs.sequence_no");
    $stmt->execute([$routeId,$accountId]);return $stmt->fetchAll();
}

function routerRemainingNavigationUrl(array $route,array $stops): ?string
{
    $remaining=array_values(array_filter($stops,fn($stop)=>in_array($stop['status'],['pending','in_progress'],true)&&$stop['lat']!==null&&$stop['lng']!==null));
    $destination=null;$waypoints=$remaining;
    if($route['destination_mode']==='return_to_origin'&&$route['origin_lat']!==null){$destination=['lat'=>$route['origin_lat'],'lng'=>$route['origin_lng']];}
    elseif($route['destination_mode']==='custom'&&$route['destination_lat']!==null){$destination=['lat'=>$route['destination_lat'],'lng'=>$route['destination_lng']];}
    elseif($remaining){$last=array_pop($waypoints);$destination=['lat'=>$last['lat'],'lng'=>$last['lng']];}
    if(!$destination)return null;
    $params=['api'=>'1','destination'=>$destination['lat'].','.$destination['lng'],'travelmode'=>'driving'];
    if($waypoints)$params['waypoints']=implode('|',array_map(fn($stop)=>$stop['lat'].','.$stop['lng'],$waypoints));
    return 'https://www.google.com/maps/dir/?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
}

function routerRefreshNavigationUrl(int $routeId, int $accountId): ?string
{
    $routeStmt=routerDb()->prepare('SELECT * FROM routes WHERE id=? AND account_id=? LIMIT 1');
    $routeStmt->execute([$routeId,$accountId]);$route=$routeStmt->fetch();
    if(!$route)return null;
    $stops=routerExecutionStops($routeId,$accountId);
    $url=in_array((string)$route['status'],['planned','in_progress'],true)?routerRemainingNavigationUrl($route,$stops):null;
    routerDb()->prepare('UPDATE routes SET navigation_url=? WHERE id=? AND account_id=?')->execute([$url,$routeId,$accountId]);
    return $url;
}

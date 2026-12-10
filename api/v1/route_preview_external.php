<?php
declare(strict_types=1);

require_once __DIR__.'/api.php';
routerApiMethod('POST');
$client=routerApiClient();
$input=routerApiInput();
$externalIds=array_values(array_unique(array_filter(array_map(static fn($value): string=>trim((string)$value),(array)($input['delivery_external_ids']??[])))));
if(count($externalIds)>100)routerApiError('validation_error','Envie no máximo 100 entregas por prévia.',422);
if($externalIds&&!empty($input['delivery_ids']))routerApiError('validation_error','Envie delivery_ids ou delivery_external_ids, mas não os dois.',422);
if($externalIds){
    $marks=implode(',',array_fill(0,count($externalIds),'?'));
    $stmt=routerDb()->prepare("SELECT id,external_id FROM deliveries WHERE account_id=? AND status='ready' AND external_id IN ($marks)");
    $stmt->execute(array_merge([(int)$client['account_id']],$externalIds));$rows=$stmt->fetchAll();$byExternal=[];foreach($rows as $row)$byExternal[(string)$row['external_id']]=(int)$row['id'];
    if(count($byExternal)!==count($externalIds))routerApiError('delivery_unavailable','Uma ou mais entregas externas não estão disponíveis.',409);
    $input['delivery_ids']=array_map(static fn(string $external): int=>$byExternal[$external],$externalIds);
}
$GLOBALS['router_api_input_override']=$input;
require __DIR__.'/route_preview.php';

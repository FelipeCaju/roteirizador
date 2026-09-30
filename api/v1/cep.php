<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
if(!routerCurrentUser()){http_response_code(401);echo json_encode(['ok'=>false,'error'=>['code'=>'unauthorized','message'=>'Autenticação necessária.']]);exit;}
$cep=preg_replace('/\D+/','',(string)($_GET['cep']??''));if(strlen($cep)!==8){http_response_code(422);echo json_encode(['ok'=>false,'error'=>['code'=>'invalid_postal_code','message'=>'Informe um CEP com 8 números.']]);exit;}
$ctx=stream_context_create(['http'=>['timeout'=>7,'ignore_errors'=>true,'header'=>"Accept: application/json\r\nUser-Agent: Roteirizador/1.0\r\n"]]);$raw=@file_get_contents("https://viacep.com.br/ws/$cep/json/",false,$ctx);$data=$raw?json_decode($raw,true):null;
if(!$data||!empty($data['erro'])){http_response_code(404);echo json_encode(['ok'=>false,'error'=>['code'=>'postal_code_not_found','message'=>'CEP não encontrado.']]);exit;}
echo json_encode(['ok'=>true,'data'=>['postal_code'=>$cep,'street'=>$data['logradouro']??'','district'=>$data['bairro']??'','city'=>$data['localidade']??'','state'=>$data['uf']??'']],JSON_UNESCAPED_UNICODE);

<?php
declare(strict_types=1);
function routerXmlText(SimpleXMLElement $node,string $name): string { $found=$node->xpath('./*[local-name()="'.$name.'"]');return trim((string)($found[0]??'')); }
function routerParseNfeXml(string $content,string $filename='documento.xml'): array
{
    $item=['file'=>$filename,'external_id'=>'','name'=>'','phone'=>'','postal_code'=>'','street'=>'','number'=>'','complement'=>'','district'=>'','city'=>'','state'=>'','address_text'=>'','errors'=>[]];
    if($content===''||stripos($content,'<!DOCTYPE')!==false){$item['errors'][]='XML inválido.';return $item;}
    libxml_use_internal_errors(true);$xml=simplexml_load_string($content,SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOBLANKS);if(!$xml){$item['errors'][]='Não foi possível ler o XML.';return $item;}
    $destNodes=$xml->xpath('//*[local-name()="dest"]');$enderNodes=$xml->xpath('//*[local-name()="enderDest"]');$dest=$destNodes[0]??null;$address=$enderNodes[0]??null;if(!$dest||!$address){$item['errors'][]='Destinatário/endereço não encontrado na NF-e.';return $item;}
    $idNodes=$xml->xpath('//*[local-name()="infNFe"]');$key=ltrim((string)(($idNodes[0]??null)['Id']??''),'NFe');$item['external_id']='xml-'.($key?:hash('sha256',$content));$item['name']=routerXmlText($dest,'xNome');$item['phone']=preg_replace('/\D+/','',routerXmlText($address,'fone'));$item['postal_code']=preg_replace('/\D+/','',routerXmlText($address,'CEP'));$item['street']=routerXmlText($address,'xLgr');$rawNumber=routerXmlText($address,'nro');$item['number']=preg_match('/^\d+$/',$rawNumber)?$rawNumber:'';$item['complement']=routerXmlText($address,'xCpl');$item['district']=routerXmlText($address,'xBairro');$item['city']=routerXmlText($address,'xMun');$item['state']=strtoupper(routerXmlText($address,'UF'));
    if(strlen($item['postal_code'])!==8)$item['errors'][]='CEP ausente ou inválido.';if($item['street']==='')$item['errors'][]='Logradouro ausente.';if($item['number']==='')$item['errors'][]='Número do imóvel ausente ou não numérico.';if($item['city']===''||!preg_match('/^[A-Z]{2}$/',$item['state']))$item['errors'][]='Cidade ou UF ausente.';if($item['phone']!==''&&!preg_match('/^\d{10,15}$/',$item['phone']))$item['errors'][]='Telefone inválido.';
    $item['address_text']=$item['street'].', '.$item['number'].($item['complement']?', '.$item['complement']:'').($item['district']?', '.$item['district']:'').', '.$item['city'].' - '.$item['state'].', CEP '.$item['postal_code'];return $item;
}

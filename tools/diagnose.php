<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
require_once dirname(__DIR__).'/includes/database.php';
$checks=[];$failed=0;
function checkItem(string $name,callable $check): void{global $checks,$failed;try{$detail=$check();$checks[]=['check'=>$name,'ok'=>true,'detail'=>$detail?:'ok'];}catch(Throwable $e){$failed++;$checks[]=['check'=>$name,'ok'=>false,'detail'=>$e->getMessage()];}}
checkItem('database',fn()=>routerDb()->query('SELECT 1')->fetchColumn()==1?'connected':throw new RuntimeException('query failed'));
checkItem('schema',function(){foreach(['accounts','deliveries','routes','route_stops','api_clients','billing_subscriptions','system_events','auth_login_attempts'] as $table)routerDb()->query('SELECT 1 FROM `'.$table.'` LIMIT 1');return 'required tables available';});
checkItem('evidence_storage',function(){$dir=dirname(__DIR__).'/storage';if(!is_dir($dir)||!is_writable($dir))throw new RuntimeException('storage not writable');return 'writable';});
checkItem('php_extensions',function(){foreach(['pdo_mysql','json','fileinfo','openssl','curl'] as $ext)if(!extension_loaded($ext))throw new RuntimeException('missing '.$ext);return 'required extensions loaded';});
checkItem('recent_failures',function(){$stmt=routerDb()->query("SELECT COUNT(*) FROM system_events WHERE severity IN ('error','critical') AND created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)");return $stmt->fetchColumn().' error(s) in 24h';});
echo json_encode(['ok'=>$failed===0,'checked_at'=>date(DATE_ATOM),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;exit($failed?1:0);

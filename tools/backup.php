<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
require_once dirname(__DIR__,2) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/database.php';

$checkOnly = in_array('--check', $argv, true);
$outputArg = null;
foreach ($argv as $arg) if (str_starts_with($arg, '--output=')) $outputArg = substr($arg, 9);
$outputRoot = $outputArg ?: dirname(__DIR__,2) . '/BANCO DE DADOS/backups_roteirizador';
$dump = getenv('MYSQLDUMP_BIN') ?: (PHP_OS_FAMILY === 'Windows' ? 'C:\\xampp\\mysql\\bin\\mysqldump.exe' : 'mysqldump');

if (!is_file($dump) && !str_contains($dump, DIRECTORY_SEPARATOR)) {
    $probe = PHP_OS_FAMILY === 'Windows' ? 'where ' . escapeshellarg($dump) : 'command -v ' . escapeshellarg($dump);
    exec($probe, $found, $code);
    if ($code !== 0 || !$found) { fwrite(STDERR,"mysqldump não encontrado. Configure MYSQLDUMP_BIN.\n"); exit(1); }
    $dump = trim($found[0]);
}

try { getDB()->getConnection()->query('SELECT 1'); routerDb()->query('SELECT 1'); }
catch (Throwable $e) { fwrite(STDERR,"Falha de conexão: {$e->getMessage()}\n"); exit(1); }

if ($checkOnly) { echo "OK: bancos acessíveis e mysqldump disponível em {$dump}.\n"; exit(0); }

$stamp = date('Ymd_His');
$target = rtrim(str_replace('\\','/',$outputRoot),'/') . '/' . $stamp;
if (!is_dir($target) && !mkdir($target,0770,true) && !is_dir($target)) { fwrite(STDERR,"Não foi possível criar {$target}.\n"); exit(1); }

$databases = [
    'clicadelivery' => ['host'=>DB_HOST,'user'=>DB_USER,'pass'=>DB_PASS,'name'=>DB_NAME],
    'roteirizador' => ['host'=>ROUTER_DB_HOST,'user'=>ROUTER_DB_USER,'pass'=>ROUTER_DB_PASS,'name'=>ROUTER_DB_NAME],
];
$files = [];
foreach ($databases as $label=>$cfg) {
    $raw = $target . '/' . $label . '.sql';
    putenv('MYSQL_PWD=' . $cfg['pass']);
    $cmd = escapeshellarg($dump) . ' --single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4'
        . ' --host=' . escapeshellarg((string)$cfg['host']) . ' --user=' . escapeshellarg((string)$cfg['user'])
        . ' --result-file=' . escapeshellarg($raw) . ' ' . escapeshellarg((string)$cfg['name']);
    passthru($cmd,$code);
    putenv('MYSQL_PWD');
    if ($code !== 0 || !is_file($raw) || filesize($raw) === 0) { fwrite(STDERR,"Falha no backup de {$label}.\n"); exit(1); }
    $gz = $raw . '.gz'; $in=fopen($raw,'rb'); $out=gzopen($gz,'wb9');
    while (!feof($in)) gzwrite($out,(string)fread($in,1024*1024));
    fclose($in); gzclose($out); unlink($raw); $files[]=$gz;
}

$evidence = dirname(__DIR__) . '/storage/evidence';
if (is_dir($evidence) && class_exists('ZipArchive')) {
    $zipPath=$target.'/evidence.zip';$zip=new ZipArchive();
    if($zip->open($zipPath,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true){
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($evidence,FilesystemIterator::SKIP_DOTS));
        foreach($it as $file)if($file->isFile())$zip->addFile($file->getPathname(),substr(str_replace('\\','/',$file->getPathname()),strlen(str_replace('\\','/',$evidence))+1));
        $zip->close();$files[]=$zipPath;
    }
}

$manifest=['created_at'=>date(DATE_ATOM),'host'=>gethostname(),'php'=>PHP_VERSION,'files'=>[]];
foreach($files as $file)$manifest['files'][]=['name'=>basename($file),'size'=>filesize($file),'sha256'=>hash_file('sha256',$file)];
file_put_contents($target.'/manifest.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo "Backup concluído e verificado em {$target}.\n";

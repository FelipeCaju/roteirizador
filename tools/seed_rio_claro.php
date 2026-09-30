<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Execução permitida somente por linha de comando.');
}

require_once dirname(__DIR__) . '/includes/database.php';

$email = $argv[1] ?? 'autonomo@roteirizador.local';
$pdo = routerDb();
$stmt = $pdo->prepare('SELECT id, account_id FROM users WHERE email = ? AND status = \'active\' LIMIT 1');
$stmt->execute([strtolower(trim($email))]);
$user = $stmt->fetch();
if (!$user) {
    fwrite(STDERR, "Usuário não encontrado: {$email}\n");
    exit(1);
}

$locations = [
    ['demo-rio-claro-01', 'Prefeitura de Rio Claro', 'Rua 3', '945', 'Centro', 'Rio Claro', 'SP', '13500000', -22.3920533, -47.5712896],
    ['demo-rio-claro-02', 'Núcleo Administrativo Municipal', 'Rua Doutor Elói Chaves', '3265', 'Alto do Santana', 'Rio Claro', 'SP', '13504050', -22.4113900, -47.5613900],
    ['demo-rio-claro-03', 'Santa Casa de Rio Claro', 'Rua 2', '297', 'Centro', 'Rio Claro', 'SP', '13500330', -22.4155031, -47.5659684],
    ['demo-rio-claro-04', 'Santa Casa Saúde', 'Avenida 15', '385', 'Saúde', 'Rio Claro', 'SP', '13500330', -22.4149430, -47.5549569],
    ['demo-rio-claro-05', 'NAPS Rio Claro', 'Avenida 29', '1311', 'Bairro do Estádio', 'Rio Claro', 'SP', '13505380', -22.4249039, -47.5634923],
    ['demo-rio-claro-06', 'PA Jardim Chervezon', 'Rua M-9', '66', 'Jardim Chervezon', 'Rio Claro', 'SP', '13505430', -22.3858783, -47.5648305],
    ['demo-rio-claro-07', 'CEU Mãe Preta', 'Avenida 1-MP', '159', 'Mãe Preta', 'Rio Claro', 'SP', '13506160', -22.3742608, -47.5418797],
    ['demo-rio-claro-08', 'Mercado Municipal', 'Rua 8', '1345', 'Centro', 'Rio Claro', 'SP', '13500144', -22.4092377, -47.5657477],
    ['demo-rio-claro-09', 'Parque Lago Azul', 'Avenida 40', '1000', 'Vila Operária', 'Rio Claro', 'SP', '13504000', -22.3928305, -47.5637353],
    ['demo-rio-claro-10', 'UNESP Rio Claro', 'Avenida 24-A', '1515', 'Bela Vista', 'Rio Claro', 'SP', '13506900', -22.3968813, -47.5488176],
];

$sql = "INSERT INTO deliveries
    (account_id, external_id, source, recipient_name, postal_code, street, number, district, city, state,
     address_text, reference_note, lat, lng, geocode_status, status, created_by)
    VALUES (?, ?, 'manual', ?, ?, ?, ?, ?, ?, ?, ?, 'Local público para teste de roteirização', ?, ?, 'found', 'ready', ?)
    ON DUPLICATE KEY UPDATE recipient_name=VALUES(recipient_name), postal_code=VALUES(postal_code),
      street=VALUES(street), number=VALUES(number), district=VALUES(district), city=VALUES(city),
      state=VALUES(state), address_text=VALUES(address_text), lat=VALUES(lat), lng=VALUES(lng),
      geocode_status='found', status=IF(deliveries.status IN ('routed','in_progress','delivered'), deliveries.status, 'ready')";
$insert = $pdo->prepare($sql);
$cache = $pdo->prepare("INSERT INTO geocode_cache
    (account_id, address_hash, address_text, lat, lng, provider, status)
    VALUES (?, ?, ?, ?, ?, 'seed_rio_claro', 'found')
    ON DUPLICATE KEY UPDATE address_text=VALUES(address_text), lat=VALUES(lat), lng=VALUES(lng),
      provider=VALUES(provider), status='found'");
$count = 0;
foreach ($locations as [$externalId,$name,$street,$number,$district,$city,$state,$cep,$lat,$lng]) {
    $address = "{$street}, {$number}, {$district}, {$city} - {$state}, CEP {$cep}";
    $insert->execute([(int)$user['account_id'],$externalId,$name,$cep,$street,$number,$district,$city,$state,$address,$lat,$lng,(int)$user['id']]);
    $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', trim($address)) ?? trim($address));
    $cache->execute([(int)$user['account_id'], hash('sha256', $normalized), $address, $lat, $lng]);
    $count++;
}

echo "{$count} locais públicos de Rio Claro preparados para a conta {$user['account_id']}.\n";

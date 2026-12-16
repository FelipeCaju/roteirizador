<?php
declare(strict_types=1);

function routerApiOperationalContext(array $client, array $input): array
{
    $connectionId = (int) ($input['integration_connection_id'] ?? 0);
    if ($connectionId <= 0) return ['account_id' => (int)$client['account_id'], 'connection_id' => null];
    $stmt = routerDb()->prepare("SELECT c.id,c.operational_account_id FROM integration_connections c JOIN accounts target ON target.id=c.operational_account_id WHERE c.id=? AND c.source_account_id=? AND c.status='active' AND target.status='active' LIMIT 1");
    $stmt->execute([$connectionId, (int)$client['account_id']]);
    $connection = $stmt->fetch();
    if (!$connection) routerApiError('integration_connection_unavailable', 'A conexão operacional não está ativa para esta credencial.', 403);
    return ['account_id' => (int)$connection['operational_account_id'], 'connection_id' => (int)$connection['id']];
}

/** Permite ao sistema de origem consultar apenas rotas criadas pela conexão autorizada. */
function routerApiRouteContext(array $client, int $connectionId): array
{
    return routerApiOperationalContext($client, $connectionId > 0 ? ['integration_connection_id' => $connectionId] : []);
}

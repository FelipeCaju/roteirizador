<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/integration_delivery_events.php';
$pdo=routerDb();$rows=$pdo->query("SELECT id FROM webhook_outbox WHERE status='pending' AND next_attempt_at<=NOW() ORDER BY id LIMIT 100")->fetchAll();foreach($rows as $row)routerIntegrationDispatchWebhook((int)$row['id']);echo 'processed='.count($rows).PHP_EOL;

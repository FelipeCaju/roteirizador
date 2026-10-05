<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';

$user = routerRequireAuth();
routerRequireRole($user, ['platform_admin', 'manager', 'autonomous']);

$accountId = (int) $user['account_id'];
$form = ['id'=>'', 'name'=>'', 'phone'=>'', 'vehicle_type'=>'motorcycle', 'status'=>'active'];
$errors = [];
$editing = (int) ($_GET['edit'] ?? $_POST['id'] ?? 0);
$showForm = isset($_GET['new']) || $editing > 0;

if ($editing > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = routerDb()->prepare('SELECT id, name, phone, vehicle_type, status FROM couriers WHERE id=? AND account_id=? LIMIT 1');
    $stmt->execute([$editing, $accountId]);
    $form = $stmt->fetch() ?: $form;
    if ((int) ($form['id'] ?? 0) !== $editing) {
        http_response_code(404);
        exit('Entregador não encontrado.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    routerVerifyCsrf();
    $form['id'] = (string) (int) ($_POST['id'] ?? 0);
    $form['name'] = trim((string) ($_POST['name'] ?? ''));
    $form['phone'] = preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? ''));
    $form['vehicle_type'] = (string) ($_POST['vehicle_type'] ?? 'motorcycle');
    $form['status'] = (string) ($_POST['status'] ?? 'active');

    if ($form['name'] === '' || mb_strlen($form['name']) > 160) $errors[] = 'Informe o nome do entregador (até 160 caracteres).';
    if ($form['phone'] !== '' && !preg_match('/^\d{10,13}$/', $form['phone'])) $errors[] = 'Informe um celular válido, com DDD.';
    if (!in_array($form['vehicle_type'], ['motorcycle', 'car', 'bike', 'other'], true)) $errors[] = 'Escolha um veículo válido.';
    if (!in_array($form['status'], ['active', 'inactive'], true)) $errors[] = 'Escolha uma situação válida.';

    $showForm = true;

    if (!$errors) {
        $courierId = (int) $form['id'];
        if ($courierId > 0) {
            $exists = routerDb()->prepare('SELECT id FROM couriers WHERE id=? AND account_id=? LIMIT 1');
            $exists->execute([$courierId, $accountId]);
            if (!$exists->fetchColumn()) {
                $errors[] = 'Entregador não encontrado.';
            } else {
            $stmt = routerDb()->prepare('UPDATE couriers SET name=?, phone=?, vehicle_type=?, status=? WHERE id=? AND account_id=?');
            $stmt->execute([$form['name'], $form['phone'] ?: null, $form['vehicle_type'], $form['status'], $courierId, $accountId]);
            }
        } else {
            $stmt = routerDb()->prepare('INSERT INTO couriers(account_id, name, phone, vehicle_type, status) VALUES(?,?,?,?,?)');
            $stmt->execute([$accountId, $form['name'], $form['phone'] ?: null, $form['vehicle_type'], $form['status']]);
        }
        if (!$errors) {
            header('Location: ' . routerUrl('couriers.php?saved=1'));
            exit;
        }
    }
}

$stmt = routerDb()->prepare('SELECT id, name, phone, vehicle_type, status FROM couriers WHERE account_id=? ORDER BY status="active" DESC, name');
$stmt->execute([$accountId]);
$couriers = $stmt->fetchAll();
$vehicleLabels = ['motorcycle'=>'Moto', 'car'=>'Carro', 'bike'=>'Bicicleta', 'other'=>'Outro'];

routerPageStart('Entregadores', $user);
?>
<section class="page-heading"><div><p class="eyebrow">EQUIPE DE ENTREGA</p><h1>Entregadores</h1><p>Consulte quem pode ser definido nas suas rotas.</p></div><?php if (!$showForm): ?><a class="button primary" href="<?= routerEscape(routerUrl('couriers.php?new=1')) ?>"><i class="fa-solid fa-plus"></i> Novo entregador</a><?php endif; ?></section>
<?php if (isset($_GET['saved'])): ?><script>document.addEventListener('DOMContentLoaded',()=>routerToast('success','Entregador salvo','Ele já está disponível para atribuição nas rotas.'));</script><?php endif; ?>
<?php if ($errors): ?><div class="alert"><strong>Revise os dados:</strong><ul><?php foreach ($errors as $error): ?><li><?= routerEscape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($showForm): ?><section class="panel"><div class="section-title"><span><i class="fa-solid fa-motorcycle"></i></span><div><h2><?= !empty($form['id']) ? 'Editar entregador' : 'Novo entregador' ?></h2><p>O telefone é opcional, mas recomendado para a operação.</p></div></div>
<form class="form-grid" method="post"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
<label class="wide">Nome<input name="name" maxlength="160" required value="<?= routerEscape($form['name']) ?>"></label>
<label>Celular (opcional)<input name="phone" inputmode="numeric" data-numeric maxlength="13" placeholder="19999999999" value="<?= routerEscape($form['phone']) ?>"></label>
<label>Veículo<select name="vehicle_type"><?php foreach ($vehicleLabels as $value => $label): ?><option value="<?= routerEscape($value) ?>" <?= $form['vehicle_type'] === $value ? 'selected' : '' ?>><?= routerEscape($label) ?></option><?php endforeach; ?></select></label>
<label>Situação<select name="status"><option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Ativo</option><option value="inactive" <?= $form['status'] === 'inactive' ? 'selected' : '' ?>>Inativo</option></select></label>
<div class="form-actions full"><a class="button ghost" href="<?= routerEscape(routerUrl('couriers.php')) ?>">Cancelar</a><button type="submit"><i class="fa-solid fa-floppy-disk"></i> Salvar entregador</button></div></form></section><?php endif; ?>
<?php if (!$showForm): ?><section class="panel table-wrap"><div class="section-title"><span><i class="fa-solid fa-list"></i></span><div><h2>Entregadores cadastrados</h2><p><?= count($couriers) ?> registro(s) nesta conta.</p></div></div><table><thead><tr><th>Nome</th><th>Celular</th><th>Veículo</th><th>Situação</th><th></th></tr></thead><tbody><?php if (!$couriers): ?><tr><td colspan="5">Nenhum entregador cadastrado.</td></tr><?php endif; ?><?php foreach ($couriers as $courier): ?><tr><td data-label="Nome"><strong><?= routerEscape($courier['name']) ?></strong></td><td data-label="Celular"><?= routerEscape($courier['phone'] ?: '—') ?></td><td data-label="Veículo"><?= routerEscape($vehicleLabels[$courier['vehicle_type']] ?? 'Outro') ?></td><td data-label="Situação"><span class="badge <?= $courier['status'] === 'active' ? 'ready' : '' ?>"><?= $courier['status'] === 'active' ? 'Ativo' : 'Inativo' ?></span></td><td><a class="button small ghost" href="<?= routerEscape(routerUrl('couriers.php?edit=' . (int) $courier['id'])) ?>">Editar</a></td></tr><?php endforeach; ?></tbody></table></section><?php endif; ?>
<?php routerPageEnd(); ?>

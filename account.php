<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';

$user = routerRequireAuth();
$accountId = (int) $user['account_id'];
$stmt = routerDb()->prepare('SELECT name, document, phone FROM accounts WHERE id=? LIMIT 1');
$stmt->execute([$accountId]);
$account = $stmt->fetch() ?: ['name'=>'', 'document'=>'', 'phone'=>''];
$stmt = routerDb()->prepare('SELECT postal_code, street, number, complement, district, city, state, latitude, longitude, coordinates_source FROM account_addresses WHERE account_id=? LIMIT 1');
$stmt->execute([$accountId]);
$address = $stmt->fetch() ?: ['postal_code'=>'', 'street'=>'', 'number'=>'', 'complement'=>'', 'district'=>'', 'city'=>'', 'state'=>'', 'latitude'=>'', 'longitude'=>'', 'coordinates_source'=>''];
$storedAddress = $address;
$profileErrors = [];
$passwordError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    routerVerifyCsrf();
    if (($_POST['action'] ?? '') === 'profile') {
        $account = ['name'=>trim((string)($_POST['name'] ?? '')), 'document'=>preg_replace('/\D+/', '', (string)($_POST['document'] ?? '')), 'phone'=>preg_replace('/\D+/', '', (string)($_POST['phone'] ?? ''))];
        $address = ['postal_code'=>preg_replace('/\D+/', '', (string)($_POST['postal_code'] ?? '')), 'street'=>trim((string)($_POST['street'] ?? '')), 'number'=>trim((string)($_POST['number'] ?? '')), 'complement'=>trim((string)($_POST['complement'] ?? '')), 'district'=>trim((string)($_POST['district'] ?? '')), 'city'=>trim((string)($_POST['city'] ?? '')), 'state'=>strtoupper(trim((string)($_POST['state'] ?? ''))), 'latitude'=>str_replace(',', '.', trim((string)($_POST['latitude'] ?? ''))), 'longitude'=>str_replace(',', '.', trim((string)($_POST['longitude'] ?? ''))), 'coordinates_source'=>(string)($_POST['coordinates_source'] ?? 'manual')];
        if (!in_array($address['coordinates_source'], ['manual', 'geocoded', 'google_maps_verified'], true)) $address['coordinates_source'] = 'manual';
        $addressChanged = false;
        foreach (['postal_code','street','number','complement','district','city','state'] as $field) if ((string)($storedAddress[$field] ?? '') !== (string)$address[$field]) { $addressChanged = true; break; }
        if ($addressChanged && ($_POST['coordinates_refreshed'] ?? '') !== '1') { $address['latitude'] = ''; $address['longitude'] = ''; $address['coordinates_source'] = ''; }
        if ($account['name'] === '' || mb_strlen($account['name']) > 160) $profileErrors[] = 'Informe o nome da empresa ou operação.';
        if ($account['document'] !== '' && !in_array(strlen($account['document']), [11, 14], true)) $profileErrors[] = 'O CPF ou CNPJ deve ter 11 ou 14 números.';
        if ($account['phone'] !== '' && !preg_match('/^\d{10,13}$/', $account['phone'])) $profileErrors[] = 'Informe um telefone válido, com DDD.';
        $hasAddress = implode('', $address) !== '';
        if ($hasAddress && ($address['street'] === '' || $address['number'] === '' || $address['city'] === '' || !preg_match('/^[A-Z]{2}$/', $address['state']))) $profileErrors[] = 'Para salvar o endereço, informe logradouro, número, cidade e UF.';
        if ($address['postal_code'] !== '' && !preg_match('/^\d{8}$/', $address['postal_code'])) $profileErrors[] = 'O CEP deve ter 8 números.';
        if (($address['latitude'] === '') !== ($address['longitude'] === '')) $profileErrors[] = 'Informe latitude e longitude juntas, ou deixe ambas vazias.';
        if ($address['latitude'] !== '' && (!is_numeric($address['latitude']) || (float)$address['latitude'] < -90 || (float)$address['latitude'] > 90 || !is_numeric($address['longitude']) || (float)$address['longitude'] < -180 || (float)$address['longitude'] > 180)) $profileErrors[] = 'Informe coordenadas geográficas válidas.';
        if (!$profileErrors) {
            $pdo = routerDb();
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE accounts SET name=?, document=?, phone=? WHERE id=?')->execute([$account['name'], $account['document'] ?: null, $account['phone'] ?: null, $accountId]);
                $pdo->prepare('INSERT INTO account_addresses(account_id, postal_code, street, number, complement, district, city, state, latitude, longitude, coordinates_source, coordinates_verified_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE postal_code=VALUES(postal_code), street=VALUES(street), number=VALUES(number), complement=VALUES(complement), district=VALUES(district), city=VALUES(city), state=VALUES(state), latitude=VALUES(latitude), longitude=VALUES(longitude), coordinates_source=VALUES(coordinates_source), coordinates_verified_at=CASE WHEN VALUES(latitude) IS NULL THEN NULL ELSE NOW() END')->execute([$accountId, $address['postal_code'] ?: null, $address['street'] ?: null, $address['number'] ?: null, $address['complement'] ?: null, $address['district'] ?: null, $address['city'] ?: null, $address['state'] ?: null, $address['latitude'] === '' ? null : (float)$address['latitude'], $address['longitude'] === '' ? null : (float)$address['longitude'], $address['latitude'] === '' ? null : $address['coordinates_source'], $address['latitude'] === '' ? null : date('Y-m-d H:i:s')]);
                $pdo->commit();
                header('Location: ' . routerUrl('account.php?profile_saved=1'));
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $profileErrors[] = 'Não foi possível salvar agora. Confirme se a migration do endereço foi importada.';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'password') {
        $current = (string) ($_POST['current_password'] ?? ''); $new = (string) ($_POST['new_password'] ?? ''); $confirm = (string) ($_POST['confirm_password'] ?? '');
        $stmt = routerDb()->prepare('SELECT password_hash FROM users WHERE id=?'); $stmt->execute([(int) $user['id']]);
        if (!password_verify($current, (string) $stmt->fetchColumn())) $passwordError = 'A senha atual está incorreta.';
        elseif (strlen($new) < 12) $passwordError = 'A nova senha precisa ter pelo menos 12 caracteres.';
        elseif ($new !== $confirm) $passwordError = 'A confirmação não corresponde à nova senha.';
        else { routerDb()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), (int) $user['id']]); session_regenerate_id(true); header('Location: ' . routerUrl('account.php?password_changed=1')); exit; }
    }
}

routerPageStart('Configurações', $user);
?>
<section class="page-heading"><div><p class="eyebrow">CONFIGURAÇÕES</p><h1>Dados da empresa</h1><p>Cadastre os dados da operação e o endereço padrão para iniciar as rotas.</p></div></section>
<?php if (isset($_GET['profile_saved'])): ?><div class="success">Dados da empresa atualizados.</div><?php endif; ?>
<?php if ($profileErrors): ?><div class="alert"><strong>Revise os dados:</strong><ul><?php foreach ($profileErrors as $error): ?><li><?= routerEscape($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="panel"><form id="company-profile-form" class="form-grid" method="post"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="action" value="profile"><input id="coordinates-refreshed" type="hidden" name="coordinates_refreshed" value="0"><input id="coordinates-source" type="hidden" name="coordinates_source" value="<?= routerEscape((string)($address['coordinates_source'] ?: 'manual')) ?>"><h2 class="form-section">Dados básicos</h2><label class="wide">Nome da empresa ou operação<input name="name" maxlength="160" required value="<?= routerEscape($account['name']) ?>"></label><label>CPF ou CNPJ <span>opcional</span><input name="document" inputmode="numeric" data-numeric maxlength="14" value="<?= routerEscape($account['document']) ?>"></label><label>Telefone <span>opcional</span><input name="phone" inputmode="numeric" data-numeric maxlength="13" placeholder="19999999999" value="<?= routerEscape($account['phone']) ?>"></label><h2 class="form-section">Endereço da empresa</h2><label>CEP <span>opcional</span><div class="input-action"><input id="company-postal-code" name="postal_code" inputmode="numeric" data-numeric maxlength="8" value="<?= routerEscape($address['postal_code']) ?>"><button id="lookup-company-cep" class="icon-button" type="button" title="Buscar CEP" aria-label="Buscar CEP"><i class="fa-solid fa-magnifying-glass"></i></button></div></label><label class="wide">Logradouro<input name="street" maxlength="180" value="<?= routerEscape($address['street']) ?>"></label><label>Número<input name="number" maxlength="30" value="<?= routerEscape($address['number']) ?>"></label><label>Complemento <span>opcional</span><input name="complement" maxlength="120" value="<?= routerEscape($address['complement']) ?>"></label><label>Bairro <span>opcional</span><input name="district" maxlength="120" value="<?= routerEscape($address['district']) ?>"></label><label>Cidade<input name="city" maxlength="120" value="<?= routerEscape($address['city']) ?>"></label><label>UF<input name="state" maxlength="2" value="<?= routerEscape($address['state']) ?>"></label><h2 class="form-section">Coordenadas da empresa</h2><p class="form-help full">Preenchidas automaticamente quando o endereço está completo. Rotas usam este ponto como início e retorno.</p><label>Latitude<input id="company-latitude" name="latitude" readonly value="<?= routerEscape((string)$address['latitude']) ?>"></label><label>Longitude<input id="company-longitude" name="longitude" readonly value="<?= routerEscape((string)$address['longitude']) ?>"></label><div class="form-actions full"><button id="geocode-company" class="button ghost" type="button"><i class="fa-solid fa-location-crosshairs"></i> Atualizar coordenadas</button><button type="submit"><i class="fa-solid fa-floppy-disk"></i> Salvar dados da empresa</button></div></form></section>
<section class="page-heading"><div><p class="eyebrow">SEGURANÇA</p><h2>Senha de acesso</h2><p>Use uma senha com pelo menos 12 caracteres.</p></div></section>
<?php if (isset($_GET['password_changed'])): ?><div class="success">Senha alterada com segurança.</div><?php endif; ?><?php if ($passwordError): ?><div class="alert"><?= routerEscape($passwordError) ?></div><?php endif; ?>
<section class="panel account-panel"><form method="post"><input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>"><input type="hidden" name="action" value="password"><label>Senha atual<input type="password" name="current_password" autocomplete="current-password" required></label><label>Nova senha<input type="password" name="new_password" minlength="12" autocomplete="new-password" required></label><label>Confirmar nova senha<input type="password" name="confirm_password" minlength="12" autocomplete="new-password" required></label><button type="submit">Alterar senha</button></form></section>
<script>const companyForm=document.getElementById('company-profile-form'),geocodeButton=document.getElementById('geocode-company');async function geocodeCompany(){const body=new URLSearchParams({csrf_token:companyForm.elements.csrf_token.value,postal_code:companyForm.elements.postal_code.value,street:companyForm.elements.street.value,number:companyForm.elements.number.value,district:companyForm.elements.district.value,city:companyForm.elements.city.value,state:companyForm.elements.state.value});geocodeButton.disabled=true;try{const response=await fetch('<?= routerEscape(routerUrl('api/v1/company_geocode.php')) ?>',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body}),json=await response.json();if(!json.ok)throw new Error(json.error?.message||'Não foi possível localizar.');document.getElementById('company-latitude').value=json.data.latitude;document.getElementById('company-longitude').value=json.data.longitude;document.getElementById('coordinates-refreshed').value='1';document.getElementById('coordinates-source').value='geocoded';routerToast('success','Coordenadas localizadas','O ponto da empresa foi atualizado automaticamente.');}catch(error){routerToast('warning','Coordenadas pendentes',error.message)}finally{geocodeButton.disabled=false}}document.getElementById('lookup-company-cep').addEventListener('click',async function(){const button=this,cep=document.getElementById('company-postal-code').value.replace(/\D/g,'');if(cep.length!==8)return Swal.fire({icon:'warning',title:'CEP incompleto',text:'Informe os 8 números do CEP.'});button.disabled=true;try{const response=await fetch('<?= routerEscape(routerUrl('api/v1/cep.php')) ?>?cep='+cep),json=await response.json();if(!json.ok)throw new Error(json.error?.message||'CEP não encontrado.');for(const key of ['street','city','state'])companyForm.elements[key].value=json.data[key]||'';const district=companyForm.elements.district;if(district&&!district.value.trim())district.value=json.data.district||'';if(companyForm.elements.number.value.trim())await geocodeCompany();routerToast('success','Endereço localizado','Agora informe o número.')}catch(error){Swal.fire({icon:'error',title:'Não foi possível consultar',text:error.message})}finally{button.disabled=false}});companyForm.elements.number.addEventListener('blur',()=>{if(companyForm.elements.street.value.trim()&&companyForm.elements.number.value.trim()&&companyForm.elements.city.value.trim()&&companyForm.elements.state.value.trim())geocodeCompany()});</script>
<?php routerPageEnd(); ?>

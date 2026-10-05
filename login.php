<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/view.php';

if (routerCurrentUser()) {
    header('Location: ' . routerUrl('dashboard.php'));
    exit;
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    routerVerifyCsrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    if (routerAttemptLogin($email, (string) ($_POST['password'] ?? ''))) {
        header('Location: ' . routerUrl('dashboard.php'));
        exit;
    }
    $error = routerLoginAttemptAllowed(strtolower($email))
        ? 'E-mail ou senha inválidos.'
        : 'Muitas tentativas. Aguarde 15 minutos e tente novamente.';
}

routerPageStart('Entrar');
?>
<section class="auth-card">
  <div class="auth-brand"><img class="logo-mark" src="<?= routerEscape(routerUrl('assets/images/track7-icon.png')) ?>" alt="Ícone Track7"><strong class="brand-wordmark">Track<span>7</span></strong></div>
  <p class="eyebrow">OPERAÇÃO LOGÍSTICA</p>
  <h1>Acesse suas rotas</h1>
  <p class="muted">Área independente para empresas e entregadores autônomos.</p>
  <?php if ($error): ?><div class="alert"><?= routerEscape($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="on">
    <input type="hidden" name="csrf_token" value="<?= routerEscape(routerCsrfToken()) ?>">
    <label>E-mail<input type="email" name="email" value="<?= routerEscape($email) ?>" required autocomplete="email"></label>
    <label>Senha<span class="password-field"><input id="router-login-password" type="password" name="password" required autocomplete="current-password"><button type="button" class="password-toggle" data-password-toggle="router-login-password" aria-label="Mostrar senha"><i class="fa-solid fa-eye"></i></button></span></label>
    <button type="submit">Entrar no Track7</button>
  </form>
</section>
<?php routerPageEnd(); ?>

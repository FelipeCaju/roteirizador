<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function routerEscape(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function routerSidebarLink(string $base, string $href, string $label, string $icon, string $current): string
{
    $hrefQuery = parse_url($href, PHP_URL_QUERY);
    $active = $hrefQuery !== null
        ? ($href === $current ? ' is-active' : '')
        : (basename(parse_url($href, PHP_URL_PATH) ?: '') === basename(parse_url($current, PHP_URL_PATH) ?: '') ? ' is-active' : '');
    return '<a class="sidebar-link'.$active.'" href="'.$base.'/'.routerEscape($href).'"><i class="fa-solid '.$icon.'"></i><span>'.routerEscape($label).'</span></a>';
}

function routerPageStart(string $title, ?array $user = null): void
{
    $fullTitle = routerEscape($title . ' · ' . ROUTER_APP_NAME);
    $base = routerEscape(routerBasePath());
    $appCssVersion = (string) (@filemtime(dirname(__DIR__) . '/assets/app.css') ?: 1);
    $componentsCssVersion = (string) (@filemtime(dirname(__DIR__) . '/assets/components.css') ?: 1);
    $sidebarCssVersion = (string) (@filemtime(dirname(__DIR__) . '/assets/sidebar.css') ?: 1);
    $trackIconVersion = (string) (@filemtime(dirname(__DIR__) . '/assets/images/track7-icon.png') ?: 1);
    echo <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{$fullTitle}</title>
  <link rel="icon" type="image/png" href="{$base}/assets/images/track7-icon.png?v={$trackIconVersion}">
  <link rel="manifest" href="{$base}/manifest.webmanifest">
  <meta name="theme-color" content="#f97316">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="{$base}/assets/app.css?v={$appCssVersion}">
  <link rel="stylesheet" href="{$base}/assets/components.css?v={$componentsCssVersion}">
  <link rel="stylesheet" href="{$base}/assets/sidebar.css?v={$sidebarCssVersion}">
  <link rel="stylesheet" href="{$base}/assets/track7-brand.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
HTML;
    if ($user) {
        $account = routerEscape($user['account_name']);
        $currentPath = basename(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: 'dashboard.php');
        $currentQuery = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?: '');
        $current = $currentPath . ($currentQuery === '' ? '' : '?' . $currentQuery);
        $dashboard = routerSidebarLink($base, 'dashboard.php', 'Dashboard', 'fa-table-cells-large', $current);
        if($user['role']==='platform_admin'){$groups='<p class="sidebar-group-title">GESTÃO</p>'.routerSidebarLink($base, 'admin_billing.php?tab=plans', 'Planos', 'fa-layer-group', $current).routerSidebarLink($base, 'admin_billing.php?tab=invites', 'Convites', 'fa-paper-plane', $current).routerSidebarLink($base, 'admin_billing.php?tab=clients', 'Clientes', 'fa-users', $current).routerSidebarLink($base, 'admin_api.php', 'API e integrações', 'fa-code', $current).routerSidebarLink($base, 'admin_billing.php?tab=evolution', 'WhatsApp', 'fa-whatsapp', $current);}
        elseif($user['account_type']==='integration'){$groups='<p class="sidebar-group-title">INTEGRAÇÃO</p>'.routerSidebarLink($base, 'api_clients.php', 'API e documentação', 'fa-code', $current).routerSidebarLink($base, 'billing_portal.php', 'Meu plano', 'fa-credit-card', $current);}
        else{$routes=routerSidebarLink($base, 'routes.php', 'Rotas', 'fa-route', $current);$deliveries=routerSidebarLink($base, 'deliveries.php', 'Entregas', 'fa-box', $current);$couriers=$user['role']==='courier'?'':routerSidebarLink($base, 'couriers.php', 'Entregadores', 'fa-motorcycle', $current);$reports=$user['role']==='courier'?'':routerSidebarLink($base, 'reports.php', 'Relatórios', 'fa-chart-column', $current);$notifications=$user['role']==='courier'?'':routerSidebarLink($base, 'notifications.php', 'Avisos', 'fa-bell', $current);$plan=$user['role']==='courier'?'':routerSidebarLink($base, 'billing_portal.php', 'Plano', 'fa-credit-card', $current);$courierClica=$user['role']==='courier'&&!empty($user['is_clicadelivery'])?routerSidebarLink($base, 'clicadelivery_courier.php', 'Tela do motoboy', 'fa-motorcycle', $current):'';$groups='<p class="sidebar-group-title">OPERAÇÃO</p>'.$routes.$deliveries.$couriers.$courierClica.$notifications.'<p class="sidebar-group-title">GESTÃO</p>'.$reports.$plan;}
        $clicaUrl = routerEscape(dirname(routerBasePath()) . '/pages/dashboard.php');
        $backToClica = !empty($user['is_clicadelivery']) ? '<a class="sidebar-link back-clica" href="'.$clicaUrl.'"><i class="fa-solid fa-arrow-left"></i><span>Voltar ao ClicaDelivery</span></a>' : '';
        $settingsActive = $current === 'account.php' ? ' is-active' : '';
        $settings = '<a class="sidebar-settings'.$settingsActive.'" href="'.$base.'/account.php"><i class="fa-solid fa-gear"></i><span>Configurações</span></a>';
        $version = routerEscape(appVersionLabel('router'));
        $versionTitle = routerEscape(appVersionTitle('router'));
        echo <<<HTML
<aside class="app-sidebar">
  <a class="sidebar-brand" href="{$base}/dashboard.php"><img class="sidebar-logo" src="{$base}/assets/images/track7-icon.png?v={$trackIconVersion}" alt="Ícone Route7"><span><strong class="brand-wordmark">Route<span>7</span></strong><small>{$account}</small></span></a>
  <nav class="sidebar-nav">{$dashboard}{$groups}</nav>
  <div class="sidebar-bottom">{$backToClica}{$settings}<a class="sidebar-logout" href="{$base}/logout.php"><i class="fa-solid fa-right-from-bracket"></i><span>Sair</span></a><small class="sidebar-version" title="{$versionTitle}">{$version}</small></div>
</aside>
<nav class="mobile-nav">{$dashboard}{$groups}</nav>
HTML;
    }
    $flash = $_SESSION['router_flash'] ?? null;
    unset($_SESSION['router_flash']);
    $flashHtml = is_array($flash) ? '<div hidden data-router-flash data-icon="'.routerEscape((string)($flash['icon']??'info')).'" data-title="'.routerEscape((string)($flash['title']??'')).'" data-text="'.routerEscape((string)($flash['text']??'')).'"></div>' : '';
    echo '<main class="shell">'.$flashHtml;
}

function routerPageEnd(): void
{
    $version = routerEscape(appVersionLabel('router'));
    $versionTitle = routerEscape(appVersionTitle('router'));
    $base = routerEscape(routerBasePath());
    echo '</main><div class="router-version-footer" title="'.$versionTitle.'">'.$version.'</div><script>window.routerToast=function(icon,title,text){if(window.Swal){Swal.fire({toast:true,position:window.innerWidth<600?"top":"top-end",icon:icon,title:title,text:text||"",showConfirmButton:false,timer:3600,timerProgressBar:true});}};var flash=document.querySelector("[data-router-flash]");if(flash){routerToast(flash.dataset.icon,flash.dataset.title,flash.dataset.text);}document.querySelectorAll("[data-numeric]").forEach(function(input){input.addEventListener("input",function(){this.value=this.value.replace(/\\D/g,"");});input.addEventListener("paste",function(){var self=this;setTimeout(function(){self.value=self.value.replace(/\\D/g,"");},0);});});document.querySelectorAll("[data-money]").forEach(function(input){input.addEventListener("input",function(){var digits=this.value.replace(/\\D/g,"");this.value=digits?(Number(digits)/100).toLocaleString("pt-BR",{minimumFractionDigits:2,maximumFractionDigits:2}):"";});});document.querySelectorAll("[data-password-toggle]").forEach(function(button){button.addEventListener("click",function(){var input=document.getElementById(this.dataset.passwordToggle);if(!input)return;var visible=input.type==="text";input.type=visible?"password":"text";this.setAttribute("aria-label",visible?"Mostrar senha":"Ocultar senha");this.querySelector("i").className=visible?"fa-solid fa-eye":"fa-solid fa-eye-slash";});});if("serviceWorker" in navigator){navigator.serviceWorker.register("'.$base.'/service-worker.js").catch(function(){});}</script></body></html>';
}

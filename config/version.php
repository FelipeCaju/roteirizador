<?php
declare(strict_types=1);

const ROUTER_VERSION = '1.25.11';
const ROUTER_BUILD = '20261208.12';

function appVersionLabel(string $product = 'router'): string
{
    return 'Versão ' . ROUTER_VERSION . ' · Build ' . ROUTER_BUILD;
}

function appVersionTitle(string $product = 'router'): string
{
    $commit = trim((string) getenv('APP_COMMIT_SHA'));
    return $commit === ''
        ? appVersionLabel($product)
        : appVersionLabel($product) . ' · Commit ' . substr($commit, 0, 8);
}

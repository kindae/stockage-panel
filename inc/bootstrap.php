<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$defaults = [
    'app_name'      => 'Yabiso Cloud Stockage',
    'base_url'      => '',
    'data_dir'      => APP_ROOT . '/data',
    'storage_dir'   => APP_ROOT . '/storage',
    'max_edit_size' => 2 * 1024 * 1024,
    'timezone'      => 'Africa/Kinshasa',
    // Base de données : SQLite par défaut (aucune configuration).
    // Pour MySQL / MariaDB : ['driver' => 'mysql', 'host' => 'localhost', 'port' => 3306, 'name' => '...', 'user' => '...', 'pass' => '...']
    'db'            => ['driver' => 'sqlite'],
];
$custom = is_file(APP_ROOT . '/config.php') ? (require APP_ROOT . '/config.php') : [];
$GLOBALS['CFG'] = array_merge($defaults, is_array($custom) ? $custom : []);

function cfg(string $k) { return $GLOBALS['CFG'][$k] ?? null; }
@date_default_timezone_set((string)cfg('timezone'));

foreach (['data_dir', 'storage_dir'] as $d) {
    $p = cfg($d);
    if (!is_dir($p)) { @mkdir($p, 0750, true); }
    if (!is_file($p . '/.htaccess')) {
        @file_put_contents($p . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file($p . '/index.html')) { @file_put_contents($p . '/index.html', ''); }
}

require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';

require __DIR__ . '/auth.php';
require __DIR__ . '/fs.php';
require __DIR__ . '/shares.php';
require __DIR__ . '/sites.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/filemanager.php';

$__script = basename($_SERVER['SCRIPT_NAME'] ?? '');
if (defined('YABISO_PUBLIC')) {
    // Sites hébergés (web.php) : aucune session, aucun accès au panneau.
    $_SESSION = [];
} elseif (sites_host_slug() !== null) {
    // Un sous-domaine de site ne doit jamais afficher le panneau : on sert le site.
    $_SESSION = [];
    [$__slug, $__path, $__prefix] = site_parse_request();
    site_handle((string)$__slug, $__path, $__prefix);
    exit;
} elseif (on_content_host()) {
    // Domaine réservé aux contenus (lecture directe) : pas de session, uniquement les liens de partage.
    if ($__script !== 's.php' || (empty($_GET['raw']) && empty($_GET['dl']))) {
        $main = (string)setting('main_host', '');
        if ($main !== '') {
            header('Location: https://' . $main . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
        } else {
            http_response_code(404);
            echo 'Domaine réservé aux contenus partagés.';
        }
        exit;
    }
    $_SESSION = [];
} else {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') { ini_set('session.cookie_secure', '1'); }
    session_name('YABISOSESS');
    session_set_cookie_params(['samesite' => 'Lax', 'path' => '/']);
    // Pas de session pour les lectures directes / téléchargements publics (plus rapide, pas de cookie).
    if (!($__script === 's.php' && (!empty($_GET['raw']) || !empty($_GET['dl']) || !empty($_GET['zip'])))) {
        session_start();
    }
}
if (!isset($_SESSION)) $_SESSION = [];

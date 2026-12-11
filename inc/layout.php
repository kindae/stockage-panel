<?php
require_once __DIR__ . '/icons.php';

/** URL d'un fichier de assets/ avec numéro de version (cache navigateur). */
function asset(string $path): string {
    $f = APP_ROOT . '/assets/' . $path;
    return url('assets/' . $path) . '?v=' . (is_file($f) ? filemtime($f) : '1');
}

/* ---------------------------- Types de fichiers ---------------------------- */

/** Famille d'un fichier (icône + couleur) : folder, image, video, audio, archive, android, apple, pdf, code, text, font, doc, file. */
function file_kind(string $ext, bool $dir = false): string {
    if ($dir) return 'folder';
    static $map = null;
    if ($map === null) {
        $map = [];
        $groups = [
            'image' => 'png jpg jpeg gif webp avif svg ico bmp heic tif tiff',
            'video' => 'mp4 mov webm mkv avi m4v 3gp',
            'audio' => 'mp3 wav ogg m4a aac flac opus',
            'archive' => 'zip rar 7z gz tar tgz bz2 xz',
            'android' => 'apk aab xapk',
            'apple' => 'ipa',
            'pdf' => 'pdf',
            'code' => 'json js mjs ts jsx tsx html htm css scss less xml yml yaml dart kt kts java swift php py rb go rs c h cpp sh bat gradle properties toml sql vue map webmanifest',
            'text' => 'txt md csv log ini env conf cfg plist',
            'font' => 'ttf otf woff woff2',
            'doc' => 'doc docx odt rtf xls xlsx ods ppt pptx odp',
        ];
        foreach ($groups as $k => $exts) foreach (explode(' ', $exts) as $x) $map[$x] = $k;
    }
    return $map[strtolower($ext)] ?? 'file';
}

function kind_icon(string $kind): string {
    return ['folder' => 'folder', 'image' => 'image', 'video' => 'film', 'audio' => 'music', 'archive' => 'archive',
        'android' => 'smartphone', 'apple' => 'smartphone', 'pdf' => 'file-text', 'code' => 'code', 'text' => 'file-text',
        'font' => 'type', 'doc' => 'file-text', 'site' => 'globe'][$kind] ?? 'file';
}

/** Vignette colorée d'un type de fichier. $size : '' | 'sm' | 'lg' | 'xl'. */
function ficon(string $ext, bool $dir = false, string $size = ''): string {
    $k = file_kind($ext, $dir);
    return '<span class="ficon k-' . $k . ($size !== '' ? ' ' . e($size) : '') . '">' . icon(kind_icon($k)) . '</span>';
}

/* ---------------------------- Petits composants ---------------------------- */

/** Pastille avec les initiales du membre. */
function avatar(array $u, string $size = ''): string {
    $name = trim((string)($u['display_name'] ?? $u['username'] ?? '?'));
    $words = preg_split('/\s+/u', $name) ?: [$name];
    $ini = mb_strtoupper(mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : mb_substr($words[0], 1, 1)));
    $hue = hexdec(substr(md5((string)($u['username'] ?? $name)), 0, 2)) * 360 / 255;
    return '<span class="avatar' . ($size !== '' ? ' ' . e($size) : '') . '" style="--h:' . (int)$hue . '" aria-hidden="true">' . e($ini) . '</span>';
}

/** Barre d'utilisation du stockage. */
function quota_bar(int $used, int $quota, bool $withText = true): string {
    $pct = $quota > 0 ? min(100, round($used / $quota * 100, 1)) : 100;
    $cls = $pct >= 90 ? 'danger' : ($pct >= 70 ? 'warn' : '');
    $html = '<div class="meter ' . $cls . '" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . (int)$pct . '"><span style="width:' . $pct . '%"></span></div>';
    if ($withText) $html .= '<div class="meter-text"><span>' . e(human_size($used)) . ' sur ' . e(human_size($quota)) . '</span><span>' . str_replace('.', ',', (string)$pct) . ' %</span></div>';
    return '<div class="quota">' . $html . '</div>';
}

/** Champ en lecture seule + bouton « Copier ». */
function copy_field(string $value, string $label = 'Copier', string $extraClass = ''): string {
    return '<div class="copy-field ' . e($extraClass) . '"><input readonly value="' . e($value) . '" aria-label="Adresse" onfocus="this.select()">'
        . '<button type="button" class="btn" data-copy="' . e($value) . '">' . icon('copy') . '<span>' . e($label) . '</span></button></div>';
}

/** État vide illustré. $actions : HTML de boutons. */
function empty_state(string $iconName, string $title, string $text = '', string $actions = ''): string {
    return '<div class="empty"><div class="empty-art">' . icon($iconName) . '</div><h3>' . e($title) . '</h3>'
        . ($text !== '' ? '<p>' . $text . '</p>' : '') . ($actions !== '' ? '<div class="empty-actions">' . $actions . '</div>' : '') . '</div>';
}

/** Badge d'état. $tone : '' | ok | warn | danger | info | brand */
function badge(string $label, string $tone = '', bool $dot = false): string {
    return '<span class="badge' . ($tone !== '' ? ' ' . e($tone) : '') . ($dot ? ' dot' : '') . '">' . e($label) . '</span>';
}

/* ---------------------------- Navigation ---------------------------- */

/** Liens de la barre latérale selon l'usage choisi par le membre. */
function nav_items(array $u): array {
    $mode = usage_mode($u);
    $items = [];
    if ($mode !== 'storage') $items[] = ['sites', 'sites.php', 'globe', 'Mes sites'];
    if ($mode !== 'sites') {
        $items[] = ['files', 'files.php', 'folder', 'Mes fichiers'];
        $items[] = ['shares', 'shares.php', 'link', 'Liens partagés'];
    }
    $items[] = ['trash', 'trash.php', 'trash', 'Corbeille'];
    if (is_staff($u)) $items[] = ['admin', 'admin.php', 'shield', 'Administration'];
    return $items;
}

/* ---------------------------- Mise en page ---------------------------- */

/**
 * En-tête de page.
 * $active : clé de navigation (sites, files, shares, trash, admin, account).
 * $opts   : layout => app | auth | public | focus (défaut : app si connecté, sinon public)
 *           css    => ['fichier.css', …] (dans assets/css/), js => ['fichier.js', …] (dans assets/js/)
 *           body_class => classes CSS supplémentaires sur <body>
 */
function page_header(string $title, string $active = '', array $opts = []): void {
    $u = current_user();
    $app = (string)cfg('app_name');
    $layout = $opts['layout'] ?? ($u ? 'app' : 'public');
    if ($layout === 'app' && !$u) $layout = 'public';
    $GLOBALS['__layout'] = $layout;
    if (!headers_sent()) {
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        header('X-Content-Type-Options: nosniff');
    }
    ?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="api" content="<?= e(url('api.php')) ?>">
<meta name="theme-color" content="#4f46e5">
<title><?= e($title) ?> · <?= e($app) ?></title>
<script>try{var t=localStorage.getItem('ys_theme');if(t==='dark'||t==='light')document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
<link rel="icon" href="<?= e(url('assets/logo.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
<?php foreach ($opts['css'] ?? [] as $c): ?><link rel="stylesheet" href="<?= e(asset('css/' . $c)) ?>">
<?php endforeach; ?>
<script defer src="<?= e(asset('js/core.js')) ?>"></script>
<?php foreach ($opts['js'] ?? [] as $j): ?><script defer src="<?= e(asset('js/' . $j)) ?>"></script>
<?php endforeach; ?>
</head>
<body class="layout-<?= e($layout) ?> <?= e($opts['body_class'] ?? '') ?>">
<?= icon_sprite() ?>
<a class="skip" href="#content">Aller au contenu</a>
<?php
    if ($layout === 'app') {
        $home = home_path($u);
        $used = user_usage($u); $quota = user_quota($u);
        ?>
<div class="shell">
  <aside class="sidebar" id="sidebar" aria-label="Navigation principale">
    <a class="brand" href="<?= e(url($home)) ?>"><img src="<?= e(url('assets/logo.svg')) ?>" alt="" width="34" height="34"><span><?= e($app) ?></span></a>
    <nav class="side-nav">
      <?php foreach (nav_items($u) as [$key, $href, $ic, $label]): ?>
      <a class="nav-item<?= $active === $key ? ' on' : '' ?>" href="<?= e(url($href)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
      <?php endforeach; ?>
    </nav>
    <div class="side-spacer"></div>
    <div class="side-usage" id="sideQuota" data-used="<?= (int)$used ?>" data-quota="<?= (int)$quota ?>">
      <div class="side-usage-head"><?= icon('hard-drive') ?><span>Stockage</span></div>
      <?= quota_bar($used, $quota) ?>
    </div>
    <div class="side-user">
      <a class="side-user-link<?= $active === 'account' ? ' on' : '' ?>" href="<?= e(url('account.php')) ?>" title="Mon compte">
        <?= avatar($u) ?><span class="side-user-text"><strong><?= e($u['display_name']) ?></strong><small>Mon compte</small></span>
      </a>
      <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button class="btn icon ghost" title="Se déconnecter" aria-label="Se déconnecter"><?= icon('log-out') ?></button></form>
    </div>
  </aside>
  <div class="sidebar-backdrop" data-sidebar-close></div>
  <div class="main">
    <header class="mobilebar">
      <button class="btn icon ghost" type="button" data-sidebar-open aria-label="Ouvrir le menu" aria-controls="sidebar"><?= icon('menu') ?></button>
      <a class="brand" href="<?= e(url($home)) ?>"><img src="<?= e(url('assets/logo.svg')) ?>" alt="" width="28" height="28"><span><?= e($app) ?></span></a>
      <a class="mobilebar-account" href="<?= e(url('account.php')) ?>" aria-label="Mon compte" title="Mon compte"><?= avatar($u, 'sm') ?></a>
    </header>
    <main class="content" id="content">
<?php
    } elseif ($layout === 'auth') {
        $sites = sites_enabled();
        ?>
<div class="auth">
  <section class="auth-aside" aria-hidden="true">
    <a class="brand light" href="<?= e(url('login.php')) ?>" tabindex="-1"><img src="<?= e(url('assets/logo.svg')) ?>" alt="" width="40" height="40"><span><?= e($app) ?></span></a>
    <div class="auth-pitch">
      <h2><?= $sites ? 'Stockez vos fichiers.<br>Publiez vos sites.' : 'Stockez et partagez<br>vos fichiers.' ?></h2>
      <p>Un espace simple et sûr pour les créateurs d’applications.</p>
      <ul class="auth-points">
        <?php if ($sites): ?><li><?= icon('globe') ?><span>Mettez en ligne un site HTML, CSS et JavaScript en quelques secondes</span></li><?php endif; ?>
        <li><?= icon('upload-cloud') ?><span>Envoyez vos fichiers et dossiers par simple glisser-déposer</span></li>
        <li><?= icon('link') ?><span>Partagez des liens directs pour vos applications et WebView</span></li>
      </ul>
    </div>
    <div class="auth-deco"></div>
  </section>
  <main class="auth-main" id="content">
    <div class="auth-card">
      <a class="brand auth-brand-mobile" href="<?= e(url('login.php')) ?>"><img src="<?= e(url('assets/logo.svg')) ?>" alt="" width="34" height="34"><span><?= e($app) ?></span></a>
<?php
    } else { // public | focus
        ?>
<header class="pubbar">
  <a class="brand" href="<?= e(url($u ? home_path($u) : 'login.php')) ?>"><img src="<?= e(url('assets/logo.svg')) ?>" alt="" width="30" height="30"><span><?= e($app) ?></span></a>
  <div class="pubbar-actions">
    <?php if ($u && $layout === 'focus'): ?>
      <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button class="btn ghost sm" title="Se déconnecter" aria-label="Se déconnecter"><?= icon('log-out') ?><span>Se déconnecter</span></button></form>
    <?php elseif ($u): ?>
      <a class="btn sm" href="<?= e(url(home_path($u))) ?>" title="Mon espace" aria-label="Mon espace"><?= icon('home') ?><span>Mon espace</span></a>
    <?php endif; ?>
  </div>
</header>
<main class="<?= $layout === 'focus' ? 'focus' : 'pub' ?>" id="content">
<?php
    }
    foreach (flash() as [$type, $msg]) {
        $ic = ['ok' => 'check-circle', 'error' => 'x-circle', 'warn' => 'alert', 'info' => 'info'][$type] ?? 'info';
        echo '<div class="alert ' . e($type) . '" role="status">' . icon($ic) . '<div>' . e($msg) . '</div></div>';
    }
}

function page_footer(): void {
    $layout = $GLOBALS['__layout'] ?? 'public';
    if ($layout === 'app') {
        echo "    </main>\n  </div>\n</div>\n";
    } elseif ($layout === 'auth') {
        echo "    </div>\n    <p class=\"auth-foot\">" . e(cfg('app_name')) . "</p>\n  </main>\n</div>\n";
    } else {
        echo "</main>\n<footer class=\"pubfoot\">" . e(cfg('app_name')) . "</footer>\n";
    }
    echo '<div class="toasts" id="toasts" aria-live="polite"></div>' . "\n</body>\n</html>";
}

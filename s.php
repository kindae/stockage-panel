<?php
require __DIR__ . '/inc/bootstrap.php';

$token = (string)($_GET['t'] ?? '');
$st = db()->prepare('SELECT s.*, u.folder, u.display_name, u.active FROM shares s JOIN users u ON u.id = s.user_id WHERE s.token = ?');
$st->execute([$token]);
$share = $st->fetch();

$dl  = !empty($_GET['dl']);
$raw = !empty($_GET['raw']);
$zip = !empty($_GET['zip']);

/** Page d'information (lien introuvable, expiré…) : carte centrée avec un état vide illustré. */
function share_message_page(string $icon, string $title, string $msg): void {
    page_header($title, '', ['layout' => 'public', 'css' => ['pages.css']]);
    echo '<div class="card sp-msg">' . empty_state($icon, $title, e($msg)) . '</div>';
    page_footer();
    exit;
}

function share_404(): void {
    http_response_code(404);
    if (!empty($_GET['raw']) || !empty($_GET['dl']) || on_content_host()) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        exit('404 - Fichier introuvable ou lien désactivé.');
    }
    share_message_page('link', 'Lien introuvable', 'Ce lien n’existe pas ou a été désactivé par son propriétaire.');
}
if (!$share || !$share['active']) share_404();

function share_error(int $code, string $title, string $msg): void {
    http_response_code($code);
    if (!empty($_GET['raw']) || !empty($_GET['dl']) || !empty($_GET['zip'])) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        exit($code . ' - ' . $msg);
    }
    if ($code === 401) $ic = 'lock';
    elseif (strpos($msg, 'expiré') !== false) $ic = 'clock';
    elseif (strpos($msg, 'téléchargements') !== false) $ic = 'download';
    elseif (strpos($msg, 'désactivé') !== false) $ic = 'pause';
    else $ic = 'link';
    share_message_page($ic, $title, $msg);
}

// Lien désactivé, expiré ou épuisé
if ($reason = share_block_reason($share)) share_error(410, 'Lien indisponible', $reason);

// Lien protégé par mot de passe
if (!share_unlocked($share)) {
    $pwErr = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (recent_actions('share_pw_fail') >= 10) {
            $pwErr = 'Trop de tentatives. Réessayez dans 15 minutes.';
        } elseif (password_verify((string)($_POST['share_password'] ?? ''), $share['password_hash'])) {
            share_set_unlock_cookie($share);
            header('Location: ' . ($_SERVER['REQUEST_URI'] ?? share_url($token)), true, 303);
            exit;
        } else {
            log_action('share_pw_fail', $token, null);
            $pwErr = 'Mot de passe incorrect.';
        }
    }
    $dest = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '';
    $wantsPage = $dest === 'document' || ($dest === '' && strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'text/html') !== false);
    if (($dl || $raw || $zip) && !$wantsPage) share_error(401, 'Lien protégé', 'Ce lien est protégé par un mot de passe (ajoutez la clé ?k=… fournie par le propriétaire).');
    http_response_code(401);
    page_header('Lien protégé', '', ['layout' => 'public', 'css' => ['pages.css']]);
    ?>
    <div class="card sp-lock">
      <div class="auth-icon"><?= icon('lock') ?></div>
      <h1>Contenu protégé</h1>
      <p class="muted"><strong><?= e($share['display_name']) ?></strong> a protégé ce contenu par un mot de passe.</p>
      <?php if ($pwErr): ?><div class="alert error" role="alert"><?= icon('x-circle') ?><div><?= e($pwErr) ?></div></div><?php endif; ?>
      <form method="post" class="form">
        <label>Mot de passe
          <span class="pw-field">
            <input type="password" id="sharePw" name="share_password" required autofocus autocomplete="off">
            <button type="button" class="btn icon ghost pw-toggle" data-reveal="sharePw" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
          </span>
        </label>
        <button class="btn primary block lg"><span>Accéder au contenu</span><?= icon('arrow-right') ?></button>
      </form>
    </div>
    <?php
    page_footer();
    exit;
}

try {
    $root = user_root($share);
    $base = abs_path($root, $share['path']);
    if (!file_exists($base)) share_404();
    $sub = clean_rel($_GET['p'] ?? '');
    if ($sub !== '' && !$share['is_dir']) share_404();
    $abs = $sub === '' ? $base : abs_path($root, ltrim($share['path'] . '/' . $sub, '/'));
    if (!file_exists($abs)) share_404();
} catch (RuntimeException $e) { share_404(); }

$name = $share['path'] === '' ? $share['folder'] : basename($share['path']);

// Contenu d'un site suspendu par l'administration : ni lecture directe ni téléchargement par un lien.
if (($dl || $raw) && site_blocked_containing((int)$share['user_id'], ltrim($share['path'] . '/' . $sub, '/'))) {
    share_error(403, 'Contenu suspendu', 'Ce contenu a été suspendu par l’administration.');
}

// Lecture directe d'un dossier : sert index.html s'il existe (site web / WebView).
if ($raw && is_dir($abs)) {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (setting('pretty_urls', '1') === '1' && substr($uri, -1) !== '/') {
        // Ajoute le "/" final pour que les chemins relatifs (css/js/images) fonctionnent.
        $qs = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        header('Location: ' . $uri . '/' . ($qs ? '?' . $qs : ''), true, 301);
        exit;
    }
    foreach (['index.html', 'index.htm'] as $idx) {
        if (is_file($abs . '/' . $idx)) { $abs .= '/' . $idx; break; }
    }
    if (is_dir($abs)) share_404();
}

if (is_file($abs) && ($dl || $raw)) {
    db()->prepare('UPDATE shares SET ' . ($dl ? 'downloads = downloads + 1' : 'views = views + 1') . ', last_access = ? WHERE id = ?')
        ->execute([db_time(), $share['id']]);
    send_file($abs, $dl ? 'download' : 'raw');
}
if (is_dir($abs) && $zip) {
    db()->prepare('UPDATE shares SET downloads = downloads + 1, last_access = ? WHERE id = ?')->execute([db_time(), $share['id']]);
    send_zip($abs, $sub === '' ? $name : basename($sub));
}
if ($dl || $raw) share_404();

/** Lien vers un élément du partage. Le partage est passé en paramètre (pas de « global » :
 *  le script peut être inclus depuis une fonction, par exemple par un routeur). */
function sub_link(array $share, string $token, string $sub, string $mode = ''): string {
    if ($mode === 'raw') return share_with_key($share, share_url($token, 'view', $sub, basename($sub)));
    if ($mode === 'dl' && $sub === '') return share_with_key($share, share_url($token, 'dl'));
    $q = 's.php?t=' . rawurlencode($token) . ($sub !== '' ? '&p=' . rawurlencode($sub) : '');
    if ($sub === '' && $mode === '') return share_url($token);
    if ($mode !== '') $q .= '&' . $mode . '=1';
    return $mode !== '' ? share_with_key($share, url($q)) : url($q);
}

/** Date lisible en français : « 6 décembre 2026 ». */
function share_date(int $ts): string {
    $m = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    return date('j', $ts) . ' ' . $m[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

page_header($name, '', ['layout' => 'public', 'css' => ['pages.css']]);
?>
<?php if (is_file($abs)):
    $size = filesize($abs);
    $mime = mime_of($abs);
    $fname = basename($abs);
    $direct = sub_link($share, $token, $sub, 'dl');
    $view = $sub === '' ? share_with_key($share, share_url($token, 'view', '', $fname)) : sub_link($share, $token, $sub, 'raw');
    $viewable = raw_viewable($mime);
?>
<div class="card sp-file">
  <?= ficon(strtolower(pathinfo($fname, PATHINFO_EXTENSION)), false, 'xl') ?>
  <h1><?= e($fname) ?></h1>
  <p class="sp-meta">
    <span><?= e(human_size($size)) ?></span><span class="dot" aria-hidden="true">·</span>
    <span>Partagé par <strong><?= e($share['display_name']) ?></strong></span><span class="dot" aria-hidden="true">·</span>
    <span><?= e(share_date(filemtime($abs))) ?></span>
  </p>
  <?php if (preg_match('#^image/(png|jpe?g|gif|webp|avif)#', $mime)): ?>
    <div class="sp-preview preview-stage"><img src="<?= e($view) ?>" alt="Aperçu de <?= e($fname) ?>"></div>
  <?php elseif (strpos($mime, 'video/') === 0): ?>
    <div class="sp-preview preview-stage"><video src="<?= e($view) ?>" controls preload="metadata"></video></div>
  <?php elseif (strpos($mime, 'audio/') === 0): ?>
    <div class="sp-preview preview-stage is-audio"><audio src="<?= e($view) ?>" controls preload="metadata"></audio></div>
  <?php endif; ?>
  <div class="sp-actions">
    <a class="btn primary lg" href="<?= e($direct) ?>"><?= icon('download') ?><span>Télécharger</span></a>
    <?php if ($viewable): ?><a class="btn lg" href="<?= e($view) ?>" target="_blank" rel="noopener"><?= icon('eye') ?><span>Afficher</span></a><?php endif; ?>
  </div>
  <div class="sp-links">
    <div class="sp-link">
      <div class="sp-link-label"><?= icon('download') ?><span>Lien de téléchargement direct</span></div>
      <small>Télécharge le fichier tout de suite, sans passer par cette page.</small>
      <?= copy_field($direct) ?>
    </div>
    <?php if ($viewable): ?>
    <div class="sp-link">
      <div class="sp-link-label"><?= icon('eye') ?><span>Lien d’affichage direct</span></div>
      <small>Affiche le fichier dans un navigateur, une WebView ou une application.</small>
      <?= copy_field($view) ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php else:
    $items = list_dir($abs);
    $crumbs = $sub === '' ? [] : explode('/', $sub);
    $hasIndex = is_file($abs . '/index.html') || is_file($abs . '/index.htm');
    $current = $sub === '' ? $name : basename($sub);
    $count = count($items);
?>
<div class="sp-head">
  <?= ficon('', true, 'lg') ?>
  <div class="sp-head-text">
    <h1><?= e($current) ?></h1>
    <p>Dossier partagé par <strong><?= e($share['display_name']) ?></strong> · <?= $count === 0 ? 'vide' : ($count === 1 ? '1 élément' : $count . ' éléments') ?></p>
  </div>
  <div class="sp-head-actions">
    <?php if ($hasIndex): $site = share_with_key($share, share_url($token, 'site', $sub)); ?>
      <a class="btn" href="<?= e($site) ?>" target="_blank" rel="noopener"><?= icon('globe') ?><span>Ouvrir le site</span></a>
    <?php endif; ?>
    <?php if (class_exists('ZipArchive') && $count > 0): ?>
      <a class="btn primary" href="<?= e(sub_link($share, $token, $sub, 'zip')) ?>"><?= icon('download') ?><span>Tout télécharger (ZIP)</span></a>
    <?php endif; ?>
  </div>
</div>
<?php if ($crumbs): ?>
<nav class="crumbs" aria-label="Emplacement">
  <a href="<?= e(sub_link($share, $token, '')) ?>"><?= icon('folder') ?><span><?= e($name) ?></span></a>
  <?php $acc = ''; foreach ($crumbs as $i => $c): $acc = ltrim($acc . '/' . $c, '/'); ?>
    <span class="sep" aria-hidden="true"><?= icon('chevron-right') ?></span>
    <?php if ($i === count($crumbs) - 1): ?><strong class="current" aria-current="page"><span><?= e($c) ?></span></strong>
    <?php else: ?><a href="<?= e(sub_link($share, $token, $acc)) ?>"><span><?= e($c) ?></span></a><?php endif; ?>
  <?php endforeach; ?>
</nav>
<?php endif; ?>
<div class="card flush sp-table">
  <?php if (!$items): ?>
    <?= empty_state('folder', 'Dossier vide', 'Ce dossier ne contient aucun fichier pour le moment.') ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Nom</th><th class="hide-sm">Taille</th><th class="hide-sm">Modifié</th><th><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): $p = ltrim($sub . '/' . $it['name'], '/'); ?>
      <tr>
        <td>
          <div class="cell-main">
            <?= ficon($it['ext'], $it['dir'], 'sm') ?>
            <div class="cell-text">
              <a href="<?= e(sub_link($share, $token, $p)) ?>"><?= e($it['name']) ?></a>
              <small class="only-sm"><?= $it['dir'] ? 'Dossier' : e(human_size($it['size'])) ?> · <?= date('d/m/Y', $it['mtime']) ?></small>
            </div>
          </div>
        </td>
        <td class="hide-sm muted"><?= $it['dir'] ? '—' : e(human_size($it['size'])) ?></td>
        <td class="hide-sm muted"><?= date('d/m/Y H:i', $it['mtime']) ?></td>
        <td class="acts">
          <?php if (!$it['dir']): $v = sub_link($share, $token, $p, 'raw'); ?>
            <?php if (raw_viewable(mime_of($abs . '/' . $it['name']))): ?><a class="btn sm icon ghost" href="<?= e($v) ?>" target="_blank" rel="noopener" title="Afficher" aria-label="Afficher <?= e($it['name']) ?>"><?= icon('eye') ?></a><?php endif; ?>
            <button type="button" class="btn sm icon ghost hide-xs" data-copy="<?= e($v) ?>" data-copy-msg="Lien d’affichage direct copié" title="Copier le lien d’affichage direct" aria-label="Copier le lien de <?= e($it['name']) ?>"><?= icon('link') ?></button>
            <a class="btn sm icon ghost" href="<?= e(sub_link($share, $token, $p, 'dl')) ?>" title="Télécharger" aria-label="Télécharger <?= e($it['name']) ?>"><?= icon('download') ?></a>
          <?php else: ?>
            <a class="btn sm icon ghost" href="<?= e(sub_link($share, $token, $p)) ?>" title="Ouvrir le dossier" aria-label="Ouvrir <?= e($it['name']) ?>"><?= icon('chevron-right') ?></a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php page_footer();

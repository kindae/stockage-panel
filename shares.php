<?php
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'toggle') {
        $st = db()->prepare('UPDATE shares SET disabled = 1 - disabled WHERE id = ? AND user_id = ?');
        $st->execute([$id, $me['id']]);
        if ($st->rowCount() < 1) {
            flash('Ce lien est introuvable.', 'error');
        } else {
            $q = db()->prepare('SELECT disabled FROM shares WHERE id = ? AND user_id = ?');
            $q->execute([$id, $me['id']]);
            flash((int)$q->fetchColumn() === 1 ? 'Lien désactivé : plus personne ne peut l’ouvrir.' : 'Lien réactivé.');
        }
    } elseif ($do === 'delete') {
        $st = db()->prepare('DELETE FROM shares WHERE id = ? AND user_id = ?');
        $st->execute([$id, $me['id']]);
        flash($st->rowCount() > 0 ? 'Lien supprimé.' : 'Ce lien est introuvable.', $st->rowCount() > 0 ? 'ok' : 'error');
    }
    redirect('shares.php');
}
$st = db()->prepare('SELECT * FROM shares WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$st->execute([$me['id']]);
$shares = $st->fetchAll();

/** Badges d'état d'un lien (sans émoji, icône cadenas pour le mot de passe). */
function shares_badges_html(array $s, bool $exists): string {
    $out = '';
    if (!$exists) $out .= badge('introuvable', 'danger');
    foreach (share_status_badges($s) as [$tone, $label]) {
        $locked = strpos($label, 'mot de passe') !== false;
        $label = trim((string)preg_replace('/[^\p{L}\p{N}\p{P}\p{Zs}]/u', '', $label));
        $out .= '<span class="badge' . ($tone !== '' ? ' ' . e($tone) : '') . '">' . ($locked ? icon('lock') : '') . e($label) . '</span>';
    }
    return $out;
}

/** Date UTC de la base → <time> (affichée en relatif par pages.js). */
function shares_time(?string $utc): string {
    if (!$utc) return '';
    $t = strtotime($utc . ' UTC');
    if (!$t) return '';
    return '<time datetime="' . e(gmdate('c', $t)) . '" data-rel="' . $t . '" title="' . e(date('d/m/Y H:i', $t)) . '">' . e(date('d/m/Y', $t)) . '</time>';
}

function shares_plural(int $n, string $one, string $many): string { return $n . ' ' . ($n > 1 ? $many : $one); }

page_header('Liens partagés', 'shares', ['css' => ['pages.css'], 'js' => ['pages.js']]);
?>
<div class="page-head">
  <div>
    <h1>Liens partagés</h1>
    <p class="sub">Les liens publics vers vos fichiers et dossiers. Pour en créer un, utilisez <strong>Partager</strong> dans Mes fichiers.</p>
  </div>
  <?php if ($shares): ?>
  <div class="page-actions">
    <a class="btn" href="<?= e(url('files.php')) ?>"><?= icon('folder') ?><span>Mes fichiers</span></a>
  </div>
  <?php endif; ?>
</div>

<?php if (!$shares): ?>
  <div class="card">
    <?= empty_state('link', 'Aucun lien pour l’instant',
        'Dans Mes fichiers, cliquez sur l’icône <strong>lien</strong> d’un fichier ou d’un dossier : vous obtenez une adresse à envoyer à qui vous voulez.',
        '<a class="btn primary" href="' . e(url('files.php')) . '">' . icon('folder') . '<span>Aller à mes fichiers</span></a>') ?>
  </div>
<?php else: ?>
<div class="card flush lk-card">
  <table class="table">
    <thead><tr><th>Élément partagé</th><th class="hide-sm">Activité</th><th><span class="sr-only">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($shares as $s):
        $abs = user_root($me) . '/' . $s['path'];
        $exists = file_exists($abs);
        $isDir = (bool)$s['is_dir'];
        $name = $s['path'] === '' ? $me['folder'] : basename($s['path']);
        $parent = dirname($s['path']);
        $where = ($parent === '.' || $parent === '') ? 'Mes fichiers' : 'Mes fichiers / ' . str_replace('/', ' / ', $parent);
        $link = share_url($s['token']);
        $direct = share_with_key($s, share_url($s['token'], 'dl'));
        $view = share_with_key($s, $isDir ? share_url($s['token'], 'site') : share_url($s['token'], 'view', '', basename($s['path'])));
        $dl = (int)$s['downloads']; $views = (int)$s['views'];
        $badges = shares_badges_html($s, $exists); ?>
      <tr class="<?= $s['disabled'] ? 'inactive' : '' ?>">
        <td>
          <div class="cell-main">
            <?= ficon(strtolower(pathinfo($s['path'], PATHINFO_EXTENSION)), $isDir) ?>
            <div class="cell-text">
              <strong><?= e($name) ?></strong>
              <small><?= e($where) ?></small>
              <?php if (!empty($s['note'])): ?><span class="lk-note"><?= icon('tag') ?><span><?= e($s['note']) ?></span></span><?php endif; ?>
              <small class="only-sm lk-mini" aria-label="<?= e(shares_plural($dl, 'téléchargement', 'téléchargements') . ', ' . shares_plural($views, 'affichage', 'affichages')) ?>"><span><?= icon('download') ?><?= $dl ?></span><span><?= icon('eye') ?><?= $views ?></span></small>
              <div class="lk-badges"><?= $badges ?></div>
            </div>
          </div>
        </td>
        <td class="hide-sm">
          <div class="lk-stats">
            <span><?= icon('download') ?><?= e(shares_plural($dl, 'téléchargement', 'téléchargements')) ?></span>
            <span><?= icon('eye') ?><?= e(shares_plural($views, 'affichage', 'affichages')) ?></span>
            <small><?= $s['last_access'] ? 'Dernier accès ' . shares_time($s['last_access']) : 'Jamais ouvert' ?> · créé le <?= e(fmt_dt($s['created_at'], 'd/m/Y')) ?></small>
          </div>
        </td>
        <td class="acts">
          <div class="lk-acts">
            <button type="button" class="btn sm lk-copy" data-copy="<?= e($link) ?>" data-copy-msg="Lien copié" title="Copier le lien de la page de téléchargement"><?= icon('copy') ?><span>Copier le lien</span></button>
            <details class="dropdown">
              <summary class="btn sm icon ghost" aria-label="Plus d’actions" title="Plus d’actions"><?= icon('more-v') ?></summary>
              <div class="dropdown-menu lk-menu">
                <button type="button" class="lk-copy-sm" data-copy="<?= e($link) ?>" data-copy-msg="Lien copié"><?= icon('copy') ?><span>Copier le lien</span></button>
                <?php if (!$isDir): ?>
                <button type="button" data-copy="<?= e($direct) ?>" data-copy-msg="Lien de téléchargement direct copié"><?= icon('download') ?><span>Copier le lien de téléchargement</span></button>
                <?php endif; ?>
                <button type="button" data-copy="<?= e($view) ?>" data-copy-msg="Lien copié"><?= icon($isDir ? 'globe' : 'eye') ?><span><?= $isDir ? 'Copier le lien de l’aperçu web' : 'Copier le lien d’affichage' ?></span></button>
                <a href="<?= e($link) ?>" target="_blank" rel="noopener"><?= icon('external') ?><span>Ouvrir la page</span></a>
                <hr>
                <form method="post">
                  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                  <button name="do" value="toggle"><?= $s['disabled'] ? icon('play') . '<span>Réactiver le lien</span>' : icon('pause') . '<span>Désactiver le lien</span>' ?></button>
                </form>
                <form method="post">
                  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                  <button name="do" value="delete" class="danger" data-confirm="Supprimer ce lien ? Les personnes qui l’ont reçu ne pourront plus l’ouvrir. Le fichier, lui, est conservé." data-confirm-ok="Supprimer le lien"><?= icon('trash') ?><span>Supprimer le lien</span></button>
                </form>
              </div>
            </details>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="muted small mt-2"><?= icon('info', 'sm') ?> Le <strong>lien de téléchargement</strong> (téléchargement direct) lance le téléchargement sans passer par la page ; le <strong>lien d’affichage</strong> (affichage direct) affiche le fichier dans le navigateur ou dans une application.</p>
<?php endif; ?>
<?php page_footer();

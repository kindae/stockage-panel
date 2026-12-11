<?php
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();
$owner = $me;
if (!empty($_GET['as']) && (int)$_GET['as'] !== (int)$me['id']) {
    if (!is_staff($me)) redirect('trash.php');
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([(int)$_GET['as']]);
    $owner = $st->fetch();
    if (!$owner || ($owner['role'] === 'admin' && !is_admin($me))) redirect('admin.php');
}
$asOther = (int)$owner['id'] !== (int)$me['id'];
$self = 'trash.php' . ($asOther ? '?as=' . (int)$owner['id'] : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $ids = array_map('intval', (array)($_POST['ids'] ?? []));
    $do = $_POST['do'] ?? '';
    if (!empty($_POST['restore_one'])) { $do = 'restore'; $ids = [(int)$_POST['restore_one']]; }
    try {
        if (in_array($do, ['restore', 'purge'], true) && !$ids) throw new RuntimeException('Sélectionnez au moins un élément.');
        switch ($do) {
        case 'restore':
            $done = [];
            foreach ($ids as $id) $done[] = trash_restore($owner, $id);
            foreach ($done as $p) log_action('restore', $owner['folder'] . '/' . $p);
            flash(count($done) === 1 ? '« ' . basename($done[0]) . ' » a été restauré (/' . $done[0] . ').' : count($done) . ' éléments restaurés à leur emplacement d’origine.');
            break;
        case 'purge':
            $n = 0;
            foreach ($ids as $id) if ($it = trash_item($owner, $id)) { trash_purge_item($owner, $it); $n++; }
            log_action('purge', $owner['folder'] . ' : ' . $n . ' élément(s)');
            flash($n === 1 ? '1 élément supprimé définitivement.' : $n . ' éléments supprimés définitivement.');
            break;
        case 'empty':
            $st = db()->prepare('SELECT * FROM trash WHERE user_id = ?');
            $st->execute([$owner['id']]);
            $n = 0;
            foreach ($st->fetchAll() as $it) { trash_purge_item($owner, $it); $n++; }
            log_action('empty_trash', $owner['folder'] . ' : ' . $n . ' élément(s)');
            flash('Corbeille vidée (' . ($n === 1 ? '1 élément' : $n . ' éléments') . ').');
            break;
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'error'); }
    redirect($self);
}

$st = db()->prepare('SELECT t.*, u.username AS deleted_by_name FROM trash t LEFT JOIN users u ON u.id = t.deleted_by WHERE t.user_id = ? ORDER BY t.deleted_at DESC');
$st->execute([$owner['id']]);
$items = $st->fetchAll();
$total = array_sum(array_column($items, 'size'));
$days = max(1, (int)setting('trash_days', '30'));
$n = count($items);

// Retour : fichiers du membre (modération), mes sites (usage « sites ») ou mes fichiers.
if ($asOther) { $backUrl = 'files.php?as=' . (int)$owner['id']; $backLabel = 'Retour à ses fichiers'; }
elseif (usage_mode($me) === 'sites') { $backUrl = 'sites.php'; $backLabel = 'Retour à mes sites'; }
else { $backUrl = 'files.php'; $backLabel = 'Retour aux fichiers'; }

/** Date UTC de la base → <time> (affichée en relatif par pages.js). */
function trash_time(string $utc): string {
    $t = strtotime($utc . ' UTC');
    if (!$t) return '';
    return '<time datetime="' . e(gmdate('c', $t)) . '" data-rel="' . $t . '" title="' . e(date('d/m/Y H:i', $t)) . '">' . e(date('d/m/Y H:i', $t)) . '</time>';
}

page_header($asOther ? 'Corbeille ' . de_nom($owner['display_name']) : 'Corbeille', $asOther ? 'admin' : 'trash', ['css' => ['pages.css'], 'js' => ['pages.js']]);
?>
<?php if ($asOther): ?>
  <div class="alert warn"><?= icon('shield') ?><div>Mode modération : vous consultez la corbeille <?= de_prefix($owner['display_name']) ?><strong><?= e($owner['display_name']) ?></strong> (<?= e($owner['username']) ?>). Vos actions sont enregistrées dans le journal.</div></div>
<?php endif; ?>
<div class="page-head trash-head">
  <div>
    <h1><?= $asOther ? 'Corbeille ' . e(de_nom($owner['display_name'])) : 'Corbeille' ?></h1>
    <p class="sub">
      <?php if ($n): ?><?= $n === 1 ? '1 élément' : $n . ' éléments' ?> · <?= e(human_size($total)) ?><?= setting('trash_counts_quota', '1') === '1' ? ', compté dans ' . ($asOther ? 'son' : 'votre') . ' espace' : '' ?>. <?php endif; ?>
      Les éléments sont supprimés définitivement après <?= $days ?> jours.
    </p>
  </div>
  <?php if ($items): ?>
  <div class="page-actions">
    <a class="btn" href="<?= e(url($backUrl)) ?>"><?= icon('arrow-left') ?><span><?= e($backLabel) ?></span></a>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="empty">
      <button class="btn danger" data-confirm="Vider la corbeille ? <?= $n === 1 ? 'L’élément sera supprimé' : 'Les ' . $n . ' éléments seront supprimés' ?> définitivement. Cette action est irréversible." data-confirm-ok="Vider la corbeille"><?= icon('trash') ?><span>Vider la corbeille</span></button>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php if (!trash_enabled()): ?><div class="alert warn"><?= icon('alert') ?><div>La corbeille est désactivée par l’administration : les nouvelles suppressions sont définitives.</div></div><?php endif; ?>

<?php if (!$items): ?>
  <div class="card">
    <?= empty_state('trash', 'La corbeille est vide',
        'Les fichiers et dossiers supprimés arrivent ici. Vous avez ' . $days . ' jours pour changer d’avis et les restaurer.',
        '<a class="btn" href="' . e(url($backUrl)) . '">' . icon('arrow-left') . '<span>' . e($backLabel) . '</span></a>') ?>
  </div>
<?php else: ?>
<form method="post" class="trash-form" id="trashForm">
  <?= csrf_field() ?>
  <div class="card flush trash-card">
    <div class="table-wrap"><table class="table">
      <thead><tr>
        <th class="chk"><input type="checkbox" data-checkall="#trashForm input[name='ids[]']" aria-label="Tout sélectionner"></th>
        <th>Nom</th><th class="hide-sm">Taille</th><th class="hide-sm">Supprimé</th><th class="hide-sm">Expiration</th><th><span class="sr-only">Actions</span></th>
      </tr></thead>
      <tbody>
      <?php foreach ($items as $it):
          $left = (int)ceil(($days * 86400 - (time() - strtotime($it['deleted_at'] . ' UTC'))) / 86400);
          $left = max(0, $left);
          $dir = dirname($it['original_path']);
          $where = ($dir === '.' || $dir === '') ? 'Mes fichiers' : 'Mes fichiers / ' . str_replace('/', ' / ', $dir);
          $by = $it['deleted_by_name'] && (int)$it['deleted_by'] !== (int)$owner['id'] ? $it['deleted_by_name'] : '';
          if ($left <= 0) $exp = badge('expire aujourd’hui', 'danger');
          elseif ($left === 1) $exp = badge('expire demain', 'warn');
          else $exp = badge('expire dans ' . $left . ' j', $left <= 3 ? 'warn' : ''); ?>
        <tr>
          <td class="chk"><input type="checkbox" name="ids[]" value="<?= (int)$it['id'] ?>" aria-label="Sélectionner <?= e($it['name']) ?>"></td>
          <td>
            <div class="cell-main">
              <?= ficon(strtolower(pathinfo($it['name'], PATHINFO_EXTENSION)), (bool)$it['is_dir']) ?>
              <div class="cell-text">
                <strong><?= e($it['name']) ?></strong>
                <small title="Emplacement d’origine">Dans <?= e($where) ?></small>
                <small class="only-sm"><?= $it['is_dir'] ? 'Dossier' : e(human_size($it['size'])) ?> · supprimé <?= trash_time($it['deleted_at']) ?></small>
                <span class="only-sm trash-exp-sm"><?= $exp ?></span>
              </div>
            </div>
          </td>
          <td class="hide-sm trash-size"><?= e(human_size($it['size'])) ?></td>
          <td class="hide-sm"><div class="trash-when"><?= trash_time($it['deleted_at']) ?><?php if ($by !== ''): ?><small>par <?= e($by) ?></small><?php endif; ?></div></td>
          <td class="hide-sm"><?= $exp ?></td>
          <td class="acts"><button class="btn sm soft" name="restore_one" value="<?= (int)$it['id'] ?>" title="Restaurer à son emplacement d’origine" aria-label="Restaurer <?= e($it['name']) ?>"><?= icon('restore') ?><span>Restaurer</span></button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <div class="fm-selbar" data-selbar="input[name='ids[]']" role="region" aria-label="Actions sur la sélection">
    <span class="count" data-selcount>Sélection</span>
    <button class="btn sm" name="do" value="restore"><?= icon('restore') ?><span>Restaurer</span></button>
    <button class="btn sm danger" name="do" value="purge" data-confirm="Supprimer définitivement les éléments sélectionnés ? Cette action est irréversible." data-confirm-ok="Supprimer définitivement"><?= icon('trash') ?><span>Supprimer définitivement</span></button>
    <button type="button" class="btn sm close" data-selclear aria-label="Annuler la sélection" title="Annuler la sélection"><?= icon('x') ?></button>
  </div>
</form>
<?php endif; ?>
<?php page_footer();

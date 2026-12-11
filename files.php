<?php
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();
// L'écran de bienvenue (choix de l'usage) ne concerne que l'espace personnel, pas la modération (?as=).
if (empty($_GET['as']) && needs_welcome($me)) redirect('welcome.php');

// Le personnel peut consulter l'espace d'un membre (modération) : files.php?as=ID
$owner = $me;
if (!empty($_GET['as']) && (int)$_GET['as'] !== (int)$me['id']) {
    if (!is_staff($me)) redirect('files.php');
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([(int)$_GET['as']]);
    $owner = $st->fetch();
    if (!$owner || ($owner['role'] === 'admin' && !is_admin($me))) { flash('Membre introuvable.', 'error'); redirect('admin.php#members'); }
}
$asOther = (int)$owner['id'] !== (int)$me['id'];

page_header($asOther ? 'Espace ' . de_nom($owner['display_name']) : 'Mes fichiers', $asOther ? 'admin' : 'files', ['js' => ['files.js']]);
?>
<?php if ($asOther): ?>
  <div class="alert warn"><?= icon('shield') ?><div class="grow">Mode modération : vous consultez l’espace <?= de_prefix($owner['display_name']) ?><strong><?= e($owner['display_name']) ?></strong> (<?= e($owner['username']) ?>). Vos actions sont enregistrées dans le journal.</div>
    <a class="btn sm" href="<?= e(url('admin.php#members')) ?>"><?= icon('arrow-left') ?><span>Retour</span></a></div>
<?php endif; ?>
<div class="page-head">
  <div>
    <h1><?= $asOther ? 'Espace ' . e(de_nom($owner['display_name'])) : 'Mes fichiers' ?></h1>
    <p class="sub"><?= $asOther ? 'Fichiers, liens et sites de ce membre.' : 'Envoyez, rangez et partagez vos fichiers. Glissez-déposez pour aller plus vite.' ?></p>
  </div>
</div>
<?php
file_manager([
    'owner' => $owner,
    'as'    => $asOther ? (int)$owner['id'] : null,
    'label' => $asOther ? $owner['display_name'] : 'Mes fichiers',
]);
page_footer();

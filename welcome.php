<?php
/**
 * Écran de bienvenue : le nouveau membre choisit comment il utilise son espace
 * (héberger des sites, stocker des fichiers, ou les deux). Modifiable ensuite dans « Mon compte ».
 */
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();

/** Relit le membre depuis la base (current_user() est mis en cache pour la requête). */
function welcome_reload(int $id): ?array {
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

$modes = ['sites', 'storage', 'both'];
$chosen = in_array((string)($me['usage_mode'] ?? ''), $modes, true);

// Hébergement de sites désactivé : seul le stockage existe, inutile de demander.
if (!sites_enabled()) {
    if (!$chosen) {
        db()->prepare('UPDATE users SET usage_mode = ? WHERE id = ?')->execute(['storage', $me['id']]);
        log_action('usage_mode', 'storage');
    }
    redirect('files.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $mode = (string)($_POST['mode'] ?? '');
    if (($_POST['do'] ?? '') !== 'mode' || !in_array($mode, $modes, true)) {
        flash('Choisissez l’une des trois possibilités.', 'error');
        redirect('welcome.php');
    }
    db()->prepare('UPDATE users SET usage_mode = ? WHERE id = ?')->execute([$mode, $me['id']]);
    log_action('usage_mode', $mode);
    redirect(home_path(welcome_reload((int)$me['id'])));
}

// Choix déjà fait : l'accueil n'est plus nécessaire (le choix se modifie dans « Mon compte »).
if ($chosen) redirect(home_path($me));

$first = preg_split('/\s+/u', trim((string)$me['display_name'])) ?: [];
$first = (string)($first[0] ?? '');
if ($first === '') $first = (string)$me['username'];

$options = [
    'sites'   => ['globe',  'Héberger un site web',            'Publiez un site HTML, CSS et JavaScript en quelques secondes.'],
    'storage' => ['folder', 'Stocker et partager des fichiers', 'Rangez vos fichiers, envoyez des liens de téléchargement.'],
    'both'    => ['layers', 'Les deux',                         'Toutes les fonctions, à tout moment.'],
];
page_header('Bienvenue', '', ['layout' => 'focus', 'css' => ['pages.css'], 'js' => ['pages.js']]);
?>
<div class="welcome">
  <div class="welcome-badge" aria-hidden="true"><?= icon('rocket') ?></div>
  <h1>Bienvenue, <?= e($first) ?> !</h1>
  <p class="lead">Que souhaitez-vous faire ?</p>
  <form method="post" data-welcome>
    <?= csrf_field() ?><input type="hidden" name="do" value="mode">
    <div class="choices big" role="radiogroup" aria-label="Votre usage">
      <?php foreach ($options as $value => [$ic, $title, $text]): ?>
      <label class="choice">
        <input type="radio" name="mode" value="<?= e($value) ?>" required>
        <span class="choice-body"><?= icon($ic) ?><strong><?= e($title) ?></strong><small><?= e($text) ?></small></span>
      </label>
      <?php endforeach; ?>
    </div>
    <div class="welcome-foot">
      <button class="btn primary lg" data-welcome-go><span>Continuer</span><?= icon('arrow-right') ?></button>
      <p class="welcome-note"><?= icon('info') ?><span>Vous pourrez changer d’avis à tout moment dans Mon compte.</span></p>
    </div>
  </form>
</div>
<?php page_footer();

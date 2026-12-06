<?php
require __DIR__ . '/inc/bootstrap.php';
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$st = db()->prepare('SELECT r.*, u.username, u.display_name FROM password_resets r JOIN users u ON u.id = r.user_id
                     WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > ? AND u.active = 1');
$st->execute([hash('sha256', $token), db_time()]);
$r = $token !== '' ? $st->fetch() : null;

$err = '';
if ($r && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $pw = (string)($_POST['password'] ?? '');
    if (strlen($pw) < 8) $err = 'Le mot de passe doit contenir au moins 8 caractères.';
    elseif ($pw !== ($_POST['password2'] ?? '')) $err = 'Les mots de passe ne correspondent pas.';
    else {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $r['user_id']]);
        db()->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')->execute([db_time(), $r['user_id']]);
        log_action('password_reset_email', $r['username'], (int)$r['user_id']);
        flash('Mot de passe modifié. Vous pouvez vous connecter.');
        redirect('login.php');
    }
}
page_header('Nouveau mot de passe', '', ['layout' => 'auth', 'css' => ['pages.css']]);
?>
<?php if (!$r): ?>
  <div class="auth-icon danger"><?= icon('clock') ?></div>
  <h1>Lien expiré</h1>
  <p class="lead">Ce lien de réinitialisation est invalide, a déjà servi ou a expiré (il est valable 1 heure).</p>
  <a class="btn primary block lg" href="<?= e(url('forgot.php')) ?>"><?= icon('refresh') ?><span>Faire une nouvelle demande</span></a>
  <div class="auth-links"><a href="<?= e(url('login.php')) ?>">Retour à la connexion</a></div>
<?php else: ?>
  <h1>Nouveau mot de passe</h1>
  <p class="lead">Choisissez un nouveau mot de passe pour votre compte.</p>
  <div class="auth-who"><?= avatar($r, 'sm') ?><div class="cell-text"><strong><?= e($r['display_name']) ?></strong><small>@<?= e($r['username']) ?></small></div></div>
  <?php if ($err): ?><div class="alert error" role="alert"><?= icon('x-circle') ?><div><?= e($err) ?></div></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
    <label>Nouveau mot de passe
      <span class="pw-field">
        <input type="password" id="resetPw" name="password" required minlength="8" autofocus autocomplete="new-password">
        <button type="button" class="btn icon ghost pw-toggle" data-reveal="resetPw" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
      </span>
      <small>Au moins 8 caractères.</small>
    </label>
    <label>Confirmer le mot de passe
      <span class="pw-field">
        <input type="password" id="resetPw2" name="password2" required minlength="8" autocomplete="new-password">
        <button type="button" class="btn icon ghost pw-toggle" data-reveal="resetPw2" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
      </span>
    </label>
    <button class="btn primary block lg"><?= icon('check') ?><span>Enregistrer le mot de passe</span></button>
  </form>
<?php endif; ?>
<?php page_footer();

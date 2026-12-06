<?php
require __DIR__ . '/inc/bootstrap.php';
if (!needs_setup()) redirect('login.php');

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = trim($_POST['username'] ?? '');
    $display  = trim($_POST['display_name'] ?? '') ?: $username;
    $email    = trim($_POST['email'] ?? '');
    $pass     = (string)($_POST['password'] ?? '');
    if (!valid_username($username)) $err = 'Identifiant : 3 à 32 caractères (lettres, chiffres, . _ -).';
    elseif (strlen($pass) < 8) $err = 'Le mot de passe doit contenir au moins 8 caractères.';
    elseif ($pass !== ($_POST['password2'] ?? '')) $err = 'Les mots de passe ne correspondent pas.';
    else {
        $id = create_user($username, $display, $email, $pass, 'admin');
        registration_code();
        if (!setting('default_quota')) set_setting('default_quota', (string)(200 * 1024 * 1024));
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        log_action('setup', 'Création du compte administrateur', $id);
        flash('Installation terminée. Bienvenue dans l’administration !');
        redirect('admin.php');
    }
}
page_header('Installation', '', ['layout' => 'auth', 'css' => ['pages.css']]);
?>
<div class="auth-icon"><?= icon('rocket') ?></div>
<h1>Installation</h1>
<p class="lead">Dernière étape : créez le compte <strong>administrateur principal</strong>. Cette page n’apparaît qu’une seule fois.</p>
<?php if ($err): ?><div class="alert error" role="alert"><?= icon('x-circle') ?><div><?= e($err) ?></div></div><?php endif; ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>Identifiant
    <input name="username" required pattern="[a-zA-Z0-9][a-zA-Z0-9_.\-]{2,31}" maxlength="32" autofocus value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username" autocapitalize="none" spellcheck="false">
    <small>3 à 32 caractères : lettres, chiffres, point, tiret ou tiret bas.</small>
  </label>
  <label><span>Votre nom <span class="opt">(facultatif)</span></span>
    <input name="display_name" maxlength="60" value="<?= e($_POST['display_name'] ?? '') ?>" autocomplete="name">
  </label>
  <label><span>E-mail <span class="opt">(facultatif)</span></span>
    <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email">
    <small>Pour pouvoir récupérer votre mot de passe en cas d’oubli.</small>
  </label>
  <label>Mot de passe
    <span class="pw-field">
      <input type="password" id="setupPw" name="password" required minlength="8" autocomplete="new-password">
      <button type="button" class="btn icon ghost pw-toggle" data-reveal="setupPw" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
    </span>
    <small>Au moins 8 caractères.</small>
  </label>
  <label>Confirmer le mot de passe
    <span class="pw-field">
      <input type="password" id="setupPw2" name="password2" required minlength="8" autocomplete="new-password">
      <button type="button" class="btn icon ghost pw-toggle" data-reveal="setupPw2" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
    </span>
  </label>
  <button class="btn primary block lg"><?= icon('shield') ?><span>Créer l’administrateur</span></button>
</form>
<?php page_footer();

<?php
require __DIR__ . '/inc/bootstrap.php';
if (needs_setup()) redirect('setup.php');
if ($cu = current_user()) redirect(home_path($cu));

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    if (login_throttled()) {
        $err = 'Trop de tentatives. Réessayez dans 15 minutes.';
    } else {
        $login = trim($_POST['username'] ?? '');
        $st = db()->prepare("SELECT * FROM users WHERE username = ? OR (email <> '' AND email = ?)");
        $st->execute([$login, $login]);
        $u = $st->fetch();
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            if (!$u['active']) {
                $err = 'Votre compte est suspendu. Contactez un administrateur.';
            } else {
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($_POST['password'], PASSWORD_DEFAULT), $u['id']]);
                }
                session_regenerate_id(true);
                $_SESSION['uid'] = (int)$u['id'];
                db()->prepare('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?')->execute([$u['id']]);
                log_action('login', '', (int)$u['id']);
                redirect(home_path($u));
            }
        } else {
            log_action('login_fail', $login, null);
            $err = 'Identifiant ou mot de passe incorrect.';
        }
    }
}
$open = setting('registration_open', '1') === '1';
page_header('Connexion', '', ['layout' => 'auth', 'css' => ['pages.css']]);
?>
<h1>Connexion</h1>
<p class="lead">Heureux de vous revoir ! Connectez-vous à votre espace.</p>
<?php if ($err): ?><div class="alert error" role="alert"><?= icon('x-circle') ?><div><?= e($err) ?></div></div><?php endif; ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>Identifiant ou e-mail
    <input name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username" autocapitalize="none" spellcheck="false">
  </label>
  <div class="field">
    <div class="label-row"><label for="loginPw">Mot de passe</label><a href="<?= e(url('forgot.php')) ?>">Mot de passe oublié ?</a></div>
    <span class="pw-field">
      <input type="password" id="loginPw" name="password" required autocomplete="current-password">
      <button type="button" class="btn icon ghost pw-toggle" data-reveal="loginPw" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
    </span>
  </div>
  <button class="btn primary block lg"><span>Se connecter</span><?= icon('arrow-right') ?></button>
</form>
<div class="auth-links">
  <?php if ($open): ?><span>Pas encore de compte ? <a href="<?= e(url('register.php')) ?>">Créer un compte</a></span><?php endif; ?>
</div>
<?php page_footer();

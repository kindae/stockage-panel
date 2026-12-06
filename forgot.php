<?php
require __DIR__ . '/inc/bootstrap.php';
if (needs_setup()) redirect('setup.php');
if ($cu = current_user()) redirect(home_path($cu));

$sent = false; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $login = trim((string)($_POST['login'] ?? ''));
    if (recent_actions('reset_request', 3600) >= 5) {
        $err = 'Trop de demandes. Réessayez dans une heure.';
    } elseif ($login === '') {
        $err = 'Indiquez votre identifiant ou votre e-mail.';
    } else {
        log_action('reset_request', $login, null);
        $st = db()->prepare('SELECT * FROM users WHERE (username = ? OR LOWER(email) = LOWER(?)) AND active = 1');
        $st->execute([$login, $login]);
        $u = $st->fetch();
        if ($u && !empty($u['email'])) {
            $token = random_token(32);
            db()->prepare('UPDATE password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL')->execute([db_time(), $u['id']]);
            db()->prepare('INSERT INTO password_resets(user_id, token_hash, expires_at) VALUES(?,?,?)')
                ->execute([$u['id'], hash('sha256', $token), db_time(3600)]);
            $link = url('reset.php?token=' . $token);
            send_mail($u['email'], 'Réinitialisation de votre mot de passe',
                "Bonjour " . $u['display_name'] . ",\n\n"
                . "Une demande de réinitialisation du mot de passe a été faite pour votre compte « " . $u['username'] . " » sur " . cfg('app_name') . ".\n\n"
                . "Pour choisir un nouveau mot de passe, ouvrez ce lien (valable 1 heure) :\n" . $link . "\n\n"
                . "Si vous n’êtes pas à l’origine de cette demande, ignorez simplement cet e-mail : votre mot de passe reste inchangé.\n");
        }
        // Même réponse dans tous les cas (on ne révèle pas si le compte existe).
        $sent = true;
    }
}
page_header('Mot de passe oublié', '', ['layout' => 'auth', 'css' => ['pages.css']]);
?>
<?php if ($sent): ?>
  <div class="auth-icon ok"><?= icon('mail') ?></div>
  <h1>Vérifiez vos e-mails</h1>
  <p class="lead">Si un compte avec une adresse e-mail correspond, un lien pour choisir un nouveau mot de passe vient de vous être envoyé. Il est valable 1 heure.</p>
  <div class="alert info"><?= icon('info') ?><div>Rien reçu ? Regardez dans les courriers indésirables. Sans e-mail enregistré sur votre compte, demandez à un administrateur de réinitialiser votre mot de passe.</div></div>
  <a class="btn primary block lg" href="<?= e(url('login.php')) ?>"><?= icon('arrow-left') ?><span>Retour à la connexion</span></a>
<?php else: ?>
  <h1>Mot de passe oublié ?</h1>
  <p class="lead">Pas de souci. Indiquez votre identifiant ou votre e-mail : nous vous enverrons un lien pour en choisir un nouveau.</p>
  <?php if ($err): ?><div class="alert error" role="alert"><?= icon('x-circle') ?><div><?= e($err) ?></div></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Identifiant ou e-mail
      <input name="login" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" value="<?= e($_POST['login'] ?? '') ?>">
    </label>
    <button class="btn primary block lg"><?= icon('send') ?><span>Envoyer le lien</span></button>
  </form>
  <div class="auth-links">
    <a href="<?= e(url('login.php')) ?>">Retour à la connexion</a>
  </div>
<?php endif; ?>
<?php page_footer();

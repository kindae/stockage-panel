<?php
require __DIR__ . '/inc/bootstrap.php';
if (needs_setup()) redirect('setup.php');
if ($cu = current_user()) redirect(home_path($cu));

$err = '';
$open = setting('registration_open', '1') === '1';
if ($open && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $code     = strtoupper(trim($_POST['code'] ?? ''));
    $username = trim($_POST['username'] ?? '');
    $display  = trim($_POST['display_name'] ?? '') ?: $username;
    $email    = trim($_POST['email'] ?? '');
    $pass     = (string)($_POST['password'] ?? '');
    $exists = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ? OR folder = ?');
    $exists->execute([$username, strtolower($username)]);

    $emailUsed = false;
    if ($email !== '') {
        $eu = db()->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(?)');
        $eu->execute([$email]);
        $emailUsed = $eu->fetchColumn() > 0;
    }
    // Code principal (affiché dans l'administration) ou code d'invitation
    $isMain = normalize_code($code) !== '' && hash_equals(normalize_code(registration_code()), normalize_code($code));
    $invite = $isMain ? null : find_invite($code);

    if (login_throttled()) $err = 'Trop de tentatives. Réessayez dans 15 minutes.';
    elseif (!$isMain && !$invite) {
        log_action('login_fail', 'code inscription invalide', null);
        $err = 'Code d’inscription invalide. Demandez un code valide à l’administrateur.';
    }
    elseif ($invite && ($p = invite_problem($invite))) $err = $p;
    elseif (!valid_username($username)) $err = 'Identifiant : 3 à 32 caractères (lettres, chiffres, . _ -), il servira de nom à votre dossier.';
    elseif ($exists->fetchColumn() > 0) $err = 'Cet identifiant est déjà utilisé.';
    elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Adresse e-mail invalide.';
    elseif ($emailUsed) $err = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
    elseif (strlen($pass) < 8) $err = 'Le mot de passe doit contenir au moins 8 caractères.';
    elseif ($pass !== ($_POST['password2'] ?? '')) $err = 'Les mots de passe ne correspondent pas.';
    elseif ($invite && !invite_consume((int)$invite['id'])) $err = 'Ce code d’invitation vient d’être épuisé.';
    else {
        $role = $invite && in_array($invite['role'], ['user', 'moderator'], true) ? $invite['role'] : 'user';
        $quota = $invite && $invite['quota_bytes'] !== null ? (int)$invite['quota_bytes'] : null;
        $id = create_user($username, mb_substr($display, 0, 60), $email, $pass, $role, $quota, $invite ? (int)$invite['id'] : null);
        // Code principal à usage unique : un nouveau code est généré automatiquement après chaque inscription.
        if ($isMain && setting('rotate_code', '1') === '1') set_setting('registration_code', random_code());
        log_action('register', $username . ($invite ? ' (code ' . $invite['code'] . ')' : ''), $id);
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        // current_user() est mis en cache (vide) pour cette requête : on relit le nouveau compte.
        $st = db()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$id]);
        $home = home_path($st->fetch() ?: null);
        // L'écran de bienvenue accueille déjà le membre ; sinon, un petit message.
        if ($home !== 'welcome.php') flash('Bienvenue ' . $display . ' ! Votre dossier personnel est prêt.');
        redirect($home);
    }
}
$code = (string)($_POST['code'] ?? ($_GET['code'] ?? ''));
page_header('Inscription', '', ['layout' => 'auth', 'css' => ['pages.css']]);
?>
<?php if (!$open): ?>
  <div class="auth-icon warn"><?= icon('lock') ?></div>
  <h1>Inscriptions fermées</h1>
  <p class="lead">Les nouvelles inscriptions sont suspendues pour le moment. Revenez plus tard ou contactez l’administrateur.</p>
  <a class="btn primary block lg" href="<?= e(url('login.php')) ?>"><?= icon('arrow-left') ?><span>Retour à la connexion</span></a>
<?php else: ?>
<h1>Créer un compte</h1>
<p class="lead">Il vous faut un <strong>code d’inscription</strong>, remis par l’administrateur.</p>
<?php if ($err): ?><div class="alert error" role="alert"><?= icon('x-circle') ?><div><?= e($err) ?></div></div><?php endif; ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>Code d’inscription
    <input name="code" class="code-input" required placeholder="XXXX-XXXX" value="<?= e($code) ?>" autocomplete="off" autocapitalize="characters" spellcheck="false"<?= $code === '' ? ' autofocus' : '' ?>>
  </label>
  <label>Identifiant
    <input name="username" required pattern="[a-zA-Z0-9][a-zA-Z0-9_.\-]{2,31}" maxlength="32" value="<?= e($_POST['username'] ?? '') ?>" autocomplete="username" autocapitalize="none" spellcheck="false"<?= $code !== '' ? ' autofocus' : '' ?>>
    <small>Deviendra le nom de votre dossier. 3 à 32 caractères : lettres, chiffres, point, tiret ou tiret bas.</small>
  </label>
  <label><span>Votre nom <span class="opt">(facultatif)</span></span>
    <input name="display_name" maxlength="60" value="<?= e($_POST['display_name'] ?? '') ?>" autocomplete="name" placeholder="Ex. : Marie Kabila ou Studio Lumière">
  </label>
  <label><span>E-mail <span class="opt">(facultatif)</span></span>
    <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email">
    <small>Pratique pour récupérer votre mot de passe en cas d’oubli.</small>
  </label>
  <label>Mot de passe
    <span class="pw-field">
      <input type="password" id="regPw" name="password" required minlength="8" autocomplete="new-password">
      <button type="button" class="btn icon ghost pw-toggle" data-reveal="regPw" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
    </span>
    <small>Au moins 8 caractères.</small>
  </label>
  <label>Confirmer le mot de passe
    <span class="pw-field">
      <input type="password" id="regPw2" name="password2" required minlength="8" autocomplete="new-password">
      <button type="button" class="btn icon ghost pw-toggle" data-reveal="regPw2" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
    </span>
  </label>
  <button class="btn primary block lg"><span>Créer mon compte</span><?= icon('arrow-right') ?></button>
</form>
<?php endif; ?>
<div class="auth-links">
  <?php if ($open): ?><span>Déjà inscrit ? <a href="<?= e(url('login.php')) ?>">Se connecter</a></span><?php endif; ?>
</div>
<?php page_footer();

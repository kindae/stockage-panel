<?php
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'profile') {
        $display = trim($_POST['display_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        if ($display === '') flash('Le nom affiché est obligatoire.', 'error');
        elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) flash('E-mail invalide.', 'error');
        elseif ($email !== '' && (function ($email, $id) { $q = db()->prepare('SELECT COUNT(*) FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?'); $q->execute([$email, $id]); return $q->fetchColumn() > 0; })($email, (int)$me['id'])) flash('Cette adresse e-mail est déjà utilisée par un autre compte.', 'error');
        else {
            db()->prepare('UPDATE users SET display_name = ?, email = ? WHERE id = ?')->execute([mb_substr($display, 0, 60), $email !== '' ? $email : null, $me['id']]);
            flash('Profil mis à jour.');
        }
    } elseif ($do === 'mode') {
        $modes = ['sites' => 'Héberger des sites web', 'storage' => 'Stocker et partager des fichiers', 'both' => 'Sites et fichiers'];
        $mode = (string)($_POST['mode'] ?? '');
        if (!sites_enabled()) flash('L’hébergement de sites est désactivé : votre espace sert au stockage.', 'info');
        elseif (!isset($modes[$mode])) flash('Choisissez l’une des trois possibilités.', 'error');
        else {
            db()->prepare('UPDATE users SET usage_mode = ? WHERE id = ?')->execute([$mode, $me['id']]);
            log_action('usage_mode', $mode);
            flash('C’est noté : ' . $modes[$mode] . '. Votre menu a été mis à jour.');
        }
    } elseif ($do === 'password') {
        $pw = (string)($_POST['password'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), $me['password_hash'])) flash('Mot de passe actuel incorrect.', 'error');
        elseif (strlen($pw) < 8) flash('Le nouveau mot de passe doit contenir au moins 8 caractères.', 'error');
        elseif ($pw !== ($_POST['password2'] ?? '')) flash('Les mots de passe ne correspondent pas.', 'error');
        else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $me['id']]);
            session_regenerate_id(true);
            log_action('password_change');
            flash('Mot de passe modifié.');
        }
    }
    // Retour en haut de la page : le message de confirmation (ou d'erreur) y est affiché.
    redirect('account.php');
}

$used = user_usage($me);
$quota = user_quota($me);
$roles = ['admin' => 'Administrateur', 'moderator' => 'Modérateur', 'user' => 'Membre'];
$mode = usage_mode($me);
$since = fmt_dt($me['created_at'], 'd/m/Y');
page_header('Mon compte', 'account', ['css' => ['pages.css']]);
?>
<div class="acct">
<div class="page-head">
  <div>
    <h1>Mon compte</h1>
    <p class="sub">Votre profil, l’utilisation de votre espace et vos préférences.</p>
  </div>
</div>

<section class="card" id="profile" aria-labelledby="profileTitle">
  <div class="acct-profile">
    <?= avatar($me, 'lg') ?>
    <div class="acct-id">
      <h2 id="profileTitle"><?= e($me['display_name']) ?></h2>
      <div class="acct-meta">
        <span><?= icon('user') ?><span class="mono">@<?= e($me['username']) ?></span></span>
        <span><?= icon('folder') ?><span>Dossier <span class="mono">/<?= e($me['folder']) ?></span></span></span>
        <?php if ($me['role'] !== 'user'): ?><span><?= icon('shield') ?><span><?= e($roles[$me['role']] ?? 'Membre') ?></span></span><?php endif; ?>
        <?php if ($since !== ''): ?><span class="hide-sm"><?= icon('calendar') ?><span>Membre depuis le <?= e($since) ?></span></span><?php endif; ?>
      </div>
    </div>
    <div class="acct-quota">
      <div class="acct-quota-label"><?= icon('hard-drive') ?><span>Stockage utilisé</span></div>
      <?= quota_bar($used, $quota) ?>
    </div>
  </div>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="do" value="profile">
    <div class="form-row">
      <label>Nom affiché<input name="display_name" required maxlength="60" value="<?= e($me['display_name']) ?>" autocomplete="name"></label>
      <label>E-mail<input type="email" name="email" value="<?= e($me['email']) ?>" autocomplete="email" placeholder="vous@exemple.com">
        <small>Sert à recevoir un lien si vous oubliez votre mot de passe.</small></label>
    </div>
    <div class="form-actions"><button class="btn primary"><?= icon('check') ?><span>Enregistrer</span></button></div>
  </form>
</section>

<?php if (sites_enabled()): ?>
<section class="card" id="usage" aria-labelledby="usageTitle">
  <div class="card-head"><h2 id="usageTitle"><?= icon('layers') ?>Utilisation de mon espace</h2></div>
  <p class="card-sub">Ce choix change seulement votre menu : vos fichiers et vos sites sont toujours conservés.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="do" value="mode">
    <div class="choices" role="radiogroup" aria-label="Utilisation de mon espace">
      <?php foreach ([
          'sites'   => ['globe',  'Héberger un site web',            'Publiez des sites HTML, CSS et JavaScript.'],
          'storage' => ['folder', 'Stocker et partager des fichiers', 'Rangez vos fichiers, envoyez des liens.'],
          'both'    => ['layers', 'Les deux',                         'Toutes les fonctions, à tout moment.'],
      ] as $value => [$ic, $title, $text]): ?>
      <label class="choice">
        <input type="radio" name="mode" value="<?= e($value) ?>" data-autosubmit<?= $mode === $value ? ' checked' : '' ?>>
        <span class="choice-body"><?= icon($ic) ?><strong><?= e($title) ?></strong><small><?= e($text) ?></small></span>
      </label>
      <?php endforeach; ?>
    </div>
    <noscript><div class="form-actions mt-2"><button class="btn primary"><?= icon('check') ?><span>Enregistrer</span></button></div></noscript>
  </form>
</section>
<?php endif; ?>

<section class="card" id="appearance" aria-labelledby="themeTitle">
  <div class="acct-row">
    <div class="acct-row-text">
      <div class="card-head"><h2 id="themeTitle"><?= icon('sun') ?>Apparence</h2></div>
      <p class="card-sub">Clair, sombre, ou automatique selon le réglage de votre appareil.</p>
    </div>
    <div class="segmented acct-theme" role="group" aria-label="Thème">
      <button type="button" data-theme-set="light" aria-pressed="false"><?= icon('sun') ?><span>Clair</span></button>
      <button type="button" data-theme-set="dark" aria-pressed="false"><?= icon('moon') ?><span>Sombre</span></button>
      <button type="button" data-theme-set="auto" aria-pressed="false"><?= icon('monitor') ?><span>Automatique</span></button>
    </div>
  </div>
</section>

<section class="card" id="password" aria-labelledby="pwTitle">
  <div class="card-head"><h2 id="pwTitle"><?= icon('key') ?>Mot de passe</h2></div>
  <p class="card-sub">Saisissez votre mot de passe actuel, puis le nouveau (au moins 8 caractères).</p>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="do" value="password">
    <input type="text" name="username" value="<?= e($me['username']) ?>" autocomplete="username" hidden>
    <div class="form-row acct-pw">
      <label>Mot de passe actuel
        <span class="pw-field">
          <input type="password" id="pwCurrent" name="current" required autocomplete="current-password">
          <button type="button" class="btn icon ghost pw-toggle" data-reveal="pwCurrent" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
        </span>
      </label>
      <label>Nouveau mot de passe
        <span class="pw-field">
          <input type="password" id="pwNew" name="password" required minlength="8" autocomplete="new-password">
          <button type="button" class="btn icon ghost pw-toggle" data-reveal="pwNew" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
        </span>
      </label>
      <label>Confirmer le nouveau
        <span class="pw-field">
          <input type="password" id="pwNew2" name="password2" required minlength="8" autocomplete="new-password">
          <button type="button" class="btn icon ghost pw-toggle" data-reveal="pwNew2" aria-label="Afficher le mot de passe" aria-pressed="false" title="Afficher / masquer"><?= icon('eye') ?></button>
        </span>
      </label>
    </div>
    <div class="form-actions"><button class="btn primary"><?= icon('check') ?><span>Changer le mot de passe</span></button></div>
  </form>
</section>
</div>
<?php page_footer();

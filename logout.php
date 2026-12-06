<?php
require __DIR__ . '/inc/bootstrap.php';

// La déconnexion se fait uniquement par un formulaire POST protégé (jeton CSRF) :
// un simple lien ou une image piégée ne peut pas déconnecter quelqu'un.
$u = current_user();
if (!$u) redirect('login.php'); // déjà déconnecté (ou session expirée) : rien à faire
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    page_header('Déconnexion', '', ['layout' => 'auth', 'css' => ['pages.css']]);
    ?>
    <div class="auth-icon"><?= icon('log-out') ?></div>
    <h1>Se déconnecter ?</h1>
    <p class="lead">Vous allez quitter votre espace sur cet appareil.</p>
    <div class="auth-who"><?= avatar($u, 'sm') ?><div class="cell-text"><strong><?= e($u['display_name']) ?></strong><small>@<?= e($u['username']) ?></small></div></div>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <button class="btn primary block lg"><?= icon('log-out') ?><span>Se déconnecter</span></button>
    </form>
    <div class="auth-links"><a href="<?= e(url(home_path($u))) ?>">Annuler et revenir à mon espace</a></div>
    <?php
    page_footer();
    exit;
}

check_csrf();
$_SESSION = [];
session_destroy();
// Nouvelle session vide, uniquement pour afficher le message sur la page de connexion.
session_start();
session_regenerate_id(true);
flash('Vous êtes déconnecté. À bientôt !', 'info');
header('Location: ' . url('login.php'));

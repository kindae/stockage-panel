<?php
/**
 * Mes sites : liste des sites hébergés du membre et création d'un nouveau site.
 *   sites.php              liste
 *   sites.php?new=1        formulaire de création
 *   sites.php?new=1&path=X formulaire avec « Publier un dossier existant » pré-sélectionné
 */
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();
$uid = (int)$me['id'];

/** Façons de démarrer un site proposées dans le formulaire. */
const SITES_STARTS = ['template:vitrine', 'template:vierge', 'zip', 'empty', 'existing'];

/** Dossiers de l'espace pouvant être publiés (hors racine, dossiers cachés, dossiers déjà publiés et contenu d'un site suspendu). */
function sites_publishable_folders(array $owner): array {
    $root = user_root($owner);
    $published = []; $blocked = [];
    foreach (sites_of((int)$owner['id']) as $s) {
        $published[$s['path']] = true;
        if ($s['blocked']) $blocked[] = (string)$s['path'];
    }
    $out = [];
    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        $it->setMaxDepth(5);
        foreach ($it as $f) {
            if (!$f->isDir() || $f->isLink()) continue;
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            if ($rel === '' || preg_match('#(^|/)\.#', $rel) || isset($published[$rel])) continue;
            foreach ($blocked as $bp) if (strpos($bp, $rel . '/') === 0 || strpos($rel, $bp . '/') === 0) continue 2;
            try { if (clean_rel($rel) !== $rel) continue; } catch (RuntimeException $e) { continue; }
            $out[] = $rel;
            if (count($out) >= 500) break;
        }
    } catch (UnexpectedValueException $e) { /* dossier illisible : liste partielle */ }
    sort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $out;
}

/** Message lisible pour une erreur d'envoi de fichier. */
function sites_upload_error(int $code): string {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return 'Archive trop volumineuse (limite : ' . human_size(max_upload_bytes()) . ').';
        case UPLOAD_ERR_PARTIAL:   return 'L’envoi de l’archive a été interrompu. Réessayez.';
        case UPLOAD_ERR_NO_FILE:   return 'Choisissez le fichier ZIP de votre site.';
        default:                   return 'L’archive n’a pas pu être reçue (erreur ' . $code . '). Réessayez.';
    }
}

/** Date UTC de la base → <time> que sites.js transforme en « il y a 2 heures ». */
function sites_time(?int $ts, string $fallbackFmt = 'd/m/Y'): string {
    if (!$ts) return '';
    return '<time datetime="' . e(gmdate('c', $ts)) . '" data-rel="' . $ts . '" title="' . e(date('d/m/Y H:i', $ts)) . '">' . e(date($fallbackFmt, $ts)) . '</time>';
}

/* =====================================================================
 * Création (POST)
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Envoi plus gros que post_max_size : PHP vide $_POST (et le jeton CSRF avec).
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Fichier trop volumineux pour le serveur (limite : ' . human_size(max_upload_bytes()) . ').', 'error');
        redirect('sites.php?new=1');
    }
    check_csrf();
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'create') {
        $title = trim((string)($_POST['title'] ?? ''));
        $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
        $start = (string)($_POST['start'] ?? '');
        $path = (string)($_POST['path'] ?? '');
        // Valeurs conservées en cas d'erreur
        $_SESSION['sites_new_form'] = ['title' => mb_substr($title, 0, 80), 'slug' => substr($slug, 0, 40), 'start' => $start, 'path' => $path];
        try {
            if (!in_array($start, SITES_STARTS, true)) throw new RuntimeException('Choisissez comment commencer votre site.');
            if ($slug === '' && $title !== '') $slug = site_suggest_slug($title);
            $skipped = 0;
            if ($start === 'zip') {
                $f = $_FILES['zip'] ?? null;
                $err = is_array($f) && isset($f['error']) && !is_array($f['error']) ? (int)$f['error'] : UPLOAD_ERR_NO_FILE;
                if ($err !== UPLOAD_ERR_OK) throw new RuntimeException(sites_upload_error($err));
                if (strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'zip') throw new RuntimeException('Le fichier envoyé n’est pas une archive .zip.');
                if (!is_uploaded_file((string)$f['tmp_name'])) throw new RuntimeException('L’archive n’a pas pu être reçue. Réessayez.');
                $site = site_create($me, $title, $slug, 'empty');
                try {
                    $res = zip_extract($me, (string)$f['tmp_name'], $site['path'], true);
                    $skipped = count($res['skipped'] ?? []);
                } catch (Throwable $ex) {
                    // Échec : on retire le site tout juste créé et son dossier (sans passer par la corbeille).
                    $dir = site_dir($site);
                    site_delete($site, false, $uid);
                    if ($dir !== null) rm_rf($dir);
                    throw $ex instanceof RuntimeException ? $ex : new RuntimeException('L’archive n’a pas pu être décompressée.');
                }
            } else {
                $site = site_create($me, $title, $slug, $start, $start === 'existing' ? $path : '');
            }
            unset($_SESSION['sites_new_form']);
            if ($start === 'empty') {
                flash('Votre site est créé ! Ajoutez maintenant vos fichiers pour le remplir.');
            } else {
                flash('Votre site est en ligne !' . ($skipped ? ' ' . $skipped . ' fichier(s) de l’archive ont été ignorés (noms invalides).' : ''));
            }
            redirect('site.php?id=' . (int)$site['id']);
        } catch (RuntimeException $ex) {
            flash($ex->getMessage(), 'error');
            redirect('sites.php?new=1');
        }
    }
    redirect('sites.php');
}

$enabled = sites_enabled();
$max = sites_max();
$sites = sites_of($uid);
$count = count($sites);
$full = $max > 0 && $count >= $max;

/* =====================================================================
 * Formulaire de création
 * ===================================================================== */
if (isset($_GET['new'])) {
    $form = $_SESSION['sites_new_form'] ?? null;
    unset($_SESSION['sites_new_form']);
    $folders = $enabled && !$full ? sites_publishable_folders($me) : [];
    $hasZip = class_exists('ZipArchive');

    $title = ''; $slug = ''; $start = 'template:vitrine'; $path = '';
    if (is_array($form)) {
        $title = (string)$form['title']; $slug = (string)$form['slug'];
        $start = (string)$form['start']; $path = (string)$form['path'];
    } elseif (isset($_GET['path']) && $_GET['path'] !== '') {
        try { $want = clean_rel((string)$_GET['path']); } catch (RuntimeException $ex) { $want = ''; }
        if ($want !== '') {
            foreach (sites_at_path($uid, $want) as $already) {
                flash('Ce dossier est déjà publié : voici son site.', 'info');
                redirect('site.php?id=' . (int)$already['id']);
            }
            if (in_array($want, $folders, true)) {
                $start = 'existing'; $path = $want;
                $title = mb_substr(basename($want), 0, 80);
                $slug = site_suggest_slug($title);
            }
        }
    }
    if (!in_array($start, SITES_STARTS, true) || ($start === 'zip' && !$hasZip) || ($start === 'existing' && !$folders)) $start = 'template:vitrine';

    // Préfixe / suffixe réels de l'adresse : « 127.0.0.1:8080/site/ » + slug, ou slug + « .yabiso.site »
    $ph = 'yslugy';
    $label = (string)preg_replace('#^https?://#', '', rtrim(site_url(['slug' => $ph]), '/'));
    [$pre, $post] = array_pad(explode($ph, $label, 2), 2, '');

    $tpls = site_templates();
    $choices = [];
    foreach ($tpls as $key => $t) $choices['template:' . $key] = [$t['icon'], $t['title'], $t['text']];
    if ($hasZip) $choices['zip'] = ['archive', 'Importer un ZIP', 'Envoyez l’archive de votre site : elle est décompressée automatiquement.'];
    $choices['empty'] = ['folder-plus', 'Dossier vide', 'J’enverrai mes fichiers ensuite.'];
    if ($folders) $choices['existing'] = ['folder', 'Publier un dossier existant', 'Mettez en ligne un dossier déjà présent dans votre espace.'];

    page_header('Nouveau site', 'sites', ['css' => ['sites.css'], 'js' => ['sites.js']]);
    ?>
<a class="back" href="<?= e(url('sites.php')) ?>"><?= icon('arrow-left', 'sm') ?><span>Mes sites</span></a>
<div class="page-head">
  <div>
    <h1>Nouveau site</h1>
    <p class="sub">Quelques secondes suffisent. Vous pourrez tout modifier ensuite.</p>
  </div>
</div>

<?php if (!$enabled): ?>
  <div class="alert warn"><?= icon('alert') ?><div>L’hébergement de sites est désactivé par l’administration.</div></div>
<?php elseif ($full): ?>
  <div class="alert warn"><?= icon('alert') ?><div>
    <strong>Vous avez atteint la limite de <?= (int)$max ?> sites.</strong> Supprimez un site pour en créer un nouveau.
    <div class="alert-actions"><a class="btn sm" href="<?= e(url('sites.php')) ?>"><?= icon('arrow-left') ?><span>Voir mes sites</span></a></div>
  </div></div>
<?php else: ?>
<form method="post" action="<?= e(url('sites.php')) ?>" enctype="multipart/form-data" class="card form site-new" id="newSite">
  <?= csrf_field() ?>
  <input type="hidden" name="do" value="create">

  <label>Nom du site
    <input id="title" name="title" value="<?= e($title) ?>" required maxlength="80" autocomplete="off" placeholder="Mon application" autofocus>
  </label>

  <div class="field">
    <label for="slug" class="field-label">Adresse</label>
    <div class="input-affix">
      <?php if ($pre !== ''): ?><span class="affix" title="<?= e($pre) ?>"><span dir="ltr"><?= e($pre) ?></span></span><?php endif; ?>
      <input id="slug" name="slug" value="<?= e($slug) ?>" maxlength="40" pattern="[a-z0-9\-]{3,40}" autocomplete="off" autocapitalize="none" spellcheck="false"
             placeholder="mon-site" data-slug-from="#title" data-slug-preview=".slug-preview" aria-describedby="slugHelp slugStatus">
      <?php if ($post !== ''): ?><span class="affix end"><?= e($post) ?></span><?php endif; ?>
    </div>
    <div class="slug-line">
      <span class="slug-final mono" id="slugHelp"><?= icon('globe', 'sm') ?><span class="ellipsis"><?= e($pre) ?><b class="slug-preview"><?= e($slug !== '' ? $slug : 'mon-site') ?></b><?= e($post) ?></span></span>
      <span class="slug-status" id="slugStatus" aria-live="polite"></span>
    </div>
    <small>Lettres minuscules, chiffres et tirets. Laissez vide pour la créer à partir du nom.</small>
  </div>

  <div class="field" role="radiogroup" aria-labelledby="startLabel">
    <span class="field-label" id="startLabel">Pour commencer</span>
    <div class="choices start-choices">
      <?php foreach ($choices as $value => [$cIcon, $cTitle, $cText]): ?>
      <label class="choice">
        <input type="radio" name="start" value="<?= e($value) ?>"<?= $start === $value ? ' checked' : '' ?>>
        <span class="choice-body"><?= icon($cIcon) ?><strong><?= e($cTitle) ?></strong><small><?= e($cText) ?></small></span>
      </label>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($hasZip): ?>
  <div class="start-extra" data-start-for="zip">
    <label>Archive ZIP de votre site
      <input type="file" name="zip" accept=".zip,application/zip" data-max="<?= (int)max_upload_bytes() ?>">
      <small>Le fichier <b>index.html</b> doit être à la racine de l’archive (ou dans un dossier unique). Taille maximale : <?= e(human_size(max_upload_bytes())) ?>.</small>
    </label>
  </div>
  <?php endif; ?>

  <?php if ($folders): ?>
  <div class="start-extra" data-start-for="existing">
    <label>Dossier à publier
      <select name="path">
        <option value="">Choisissez un dossier…</option>
        <?php foreach ($folders as $f): ?>
        <option value="<?= e($f) ?>"<?= $f === $path ? ' selected' : '' ?>><?= e(str_replace('/', ' / ', $f)) ?></option>
        <?php endforeach; ?>
      </select>
      <small>Le dossier reste à sa place : toute modification de ses fichiers est visible en ligne.</small>
    </label>
  </div>
  <?php endif; ?>

  <p class="site-note"><?= icon('info', 'sm') ?><span>Seuls les fichiers statiques sont pris en charge (HTML, CSS, JavaScript, images, polices…). Le PHP n’est jamais exécuté.</span></p>

  <div class="form-actions">
    <button class="btn grad lg" type="submit"><?= icon('rocket') ?><span>Créer le site</span></button>
    <a class="btn ghost lg" href="<?= e(url('sites.php')) ?>"><span>Annuler</span></a>
  </div>
</form>
<?php endif; ?>
<?php
    page_footer();
    exit;
}

/* =====================================================================
 * Liste
 * ===================================================================== */
page_header('Mes sites', 'sites', ['css' => ['sites.css'], 'js' => ['sites.js']]);
?>
<div class="page-head">
  <div>
    <h1>Mes sites</h1>
    <p class="sub">Publiez des sites HTML, CSS et JavaScript en quelques secondes.</p>
  </div>
  <?php if ($enabled && $sites): ?>
  <div class="page-actions">
    <?php if ($max > 0): ?><span class="sites-count<?= $full ? ' full' : '' ?>"><?= (int)$count ?> sur <?= (int)$max ?> sites</span><?php endif; ?>
    <?php if (!$full): ?>
    <a class="btn primary" href="<?= e(url('sites.php?new=1')) ?>"><?= icon('plus') ?><span>Nouveau site</span></a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if (!$enabled): ?>
  <div class="alert warn"><?= icon('alert') ?><div>L’hébergement de sites est désactivé par l’administration<?= $sites ? ' : vos sites ne sont plus visibles en ligne pour le moment.' : '.' ?></div></div>
<?php elseif ($full): ?>
  <div class="alert info"><?= icon('info') ?><div>Vous avez atteint la limite de <?= (int)$max ?> sites. Supprimez un site pour en créer un nouveau.</div></div>
<?php endif; ?>

<?php if (!$sites): ?>
  <?php if ($enabled): ?>
  <div class="card sites-welcome">
    <?= empty_state('globe', 'Créez votre premier site', 'Une page pour présenter votre application, un portfolio, une documentation… En ligne en quelques secondes, sans rien installer.') ?>
    <div class="steps">
      <div class="step"><strong>Choisissez un nom</strong>Votre site reçoit aussitôt sa propre adresse.</div>
      <div class="step"><strong>Ajoutez vos fichiers</strong>Partez d’un modèle prêt à l’emploi ou importez vos fichiers.</div>
      <div class="step"><strong>Partagez l’adresse</strong>Votre site est visible partout, sur ordinateur comme sur mobile.</div>
    </div>
    <div class="sites-welcome-cta">
      <a class="btn grad lg" href="<?= e(url('sites.php?new=1')) ?>"><?= icon('plus') ?><span>Créer mon premier site</span></a>
    </div>
  </div>
  <?php else: ?>
  <div class="card"><?= empty_state('globe', 'Aucun site', 'L’hébergement de sites n’est pas disponible pour le moment.') ?></div>
  <?php endif; ?>
<?php else: ?>
<div class="grid-3 site-grid">
  <?php foreach ($sites as $s):
      $st = site_stats($s);
      $url = site_url($s);
      $manage = url('site.php?id=' . (int)$s['id']);
      if (!$st['exists'])            { $state = badge('Dossier introuvable', 'danger'); $live = false; $why = ['alert', 'Dossier introuvable']; }
      elseif ($s['blocked'])         { $state = badge('Suspendu', 'danger');            $live = false; $why = ['lock', 'Suspendu par l’administration']; }
      elseif (!$s['active'])         { $state = badge('Hors ligne', 'warn');            $live = false; $why = ['pause', 'Site hors ligne']; }
      elseif (!$st['has_index'])     { $state = badge('Sans page d’accueil', 'warn');   $live = false; $why = ['file-plus', 'Pas encore de page d’accueil']; }
      else                           { $state = badge('En ligne', 'ok', true);          $live = $enabled; $why = ['globe', 'Aperçu indisponible']; }
      $visits = (int)$s['visits'];
  ?>
  <article class="card flush site-card<?= $live ? '' : ' is-off' ?>">
    <div class="site-thumb">
      <?php if ($live): ?>
        <iframe src="<?= e($url . '?yabiso_preview=1') ?>" loading="lazy" onload="this.classList.add('is-loaded')" sandbox="allow-scripts" tabindex="-1" aria-hidden="true" title="Aperçu <?= e(de_nom($s['title'])) ?>"></iframe>
      <?php else: ?>
        <div class="site-thumb-empty"><span><?= icon($why[0], 'lg') ?><small><?= e($why[1]) ?></small></span></div>
      <?php endif; ?>
    </div>
    <div class="site-card-body">
      <div class="site-card-top">
        <h2 class="site-card-title"><a href="<?= e($manage) ?>"><?= e($s['title']) ?></a></h2>
        <?= $state ?>
      </div>
      <div class="site-card-url mono" title="<?= e($url) ?>"><?= e(site_url_label($s)) ?></div>
      <div class="site-card-meta">
        <span><?= icon('activity', 'sm') ?><?= $visits ? number_format($visits, 0, ',', ' ') . ' visite' . ($visits > 1 ? 's' : '') : 'Aucune visite' ?></span>
        <?php if ($st['updated']): ?><span><?= icon('clock', 'sm') ?>Modifié <?= sites_time((int)$st['updated']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="site-card-foot">
      <a class="btn sm soft" href="<?= e($manage) ?>"><?= icon('settings') ?><span>Gérer</span></a>
      <a class="btn sm ghost" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= icon('external') ?><span>Ouvrir</span></a>
      <button type="button" class="btn sm ghost icon" data-copy="<?= e($url) ?>" data-copy-msg="Adresse copiée" title="Copier l’adresse" aria-label="Copier l’adresse <?= e(de_nom($s['title'])) ?>"><?= icon('copy') ?></button>
    </div>
  </article>
  <?php endforeach; ?>
  <?php if ($enabled && !$full): ?>
  <a class="site-card-new" href="<?= e(url('sites.php?new=1')) ?>">
    <span class="site-card-new-ic"><?= icon('plus', 'lg') ?></span>
    <strong>Nouveau site</strong>
    <small>À partir d’un modèle, d’un ZIP ou d’un dossier</small>
  </a>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php page_footer();

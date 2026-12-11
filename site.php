<?php
/**
 * Gestion d'un site hébergé : fichiers, aperçu, statistiques, réglages, suppression.
 *   site.php?id=N   (propriétaire uniquement)
 */
require __DIR__ . '/inc/bootstrap.php';
$me = require_login();
$uid = (int)$me['id'];

/** Site du membre connecté, ou retour à la liste. */
function site_of_me(int $id, int $uid): array {
    $site = $id > 0 ? site_get($id) : null;
    if (!$site || (int)$site['user_id'] !== $uid) {
        flash('Ce site est introuvable.', 'error');
        redirect('sites.php');
    }
    return $site;
}

/** Date UTC (base de données ou horodatage) → <time> que sites.js affiche en relatif. */
function site_time($when, string $fmt = 'd/m/Y'): string {
    $ts = is_int($when) ? $when : ($when ? strtotime($when . ' UTC') : false);
    if (!$ts) return '';
    return '<time datetime="' . e(gmdate('c', $ts)) . '" data-rel="' . (int)$ts . '" title="' . e(date('d/m/Y H:i', $ts)) . '">' . e(date($fmt, $ts)) . '</time>';
}

/** Page d'accueil simple et autonome, avec des liens vers les autres pages HTML du site. */
function site_starter_index(array $site, string $dir): string {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $pages = [];
    foreach (scandir($dir) ?: [] as $n) {
        if (!preg_match('/\.html?$/i', $n) || !is_file($dir . '/' . $n) || $n[0] === '.' || !valid_name($n)) continue;
        if (!in_array(strtolower($n), ['index.html', 'index.htm', '404.html'], true)) $pages[] = $n;
    }
    natcasesort($pages);
    $list = '';
    foreach (array_slice($pages, 0, 30) as $n) {
        $list .= '      <li><a href="' . $h(rawurlencode($n)) . '">' . $h(preg_replace('/\.html?$/i', '', $n)) . '</a></li>' . "\n";
    }
    $title = $h($site['title']);
    $nav = $list !== '' ? "    <ul>\n{$list}    </ul>\n" : '';
    return <<<HTML
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$title}</title>
  <style>
    :root { color-scheme: light dark; --bg: #f6f7fb; --card: #fff; --text: #171a2c; --muted: #646a84; --accent: #4f46e5; }
    @media (prefers-color-scheme: dark) { :root { --bg: #0d1020; --card: #161a33; --text: #eceefa; --muted: #9aa0bd; --accent: #8b84ff; } }
    * { box-sizing: border-box; }
    body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px;
           font: 17px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); }
    main { width: 100%; max-width: 560px; background: var(--card); border-radius: 20px; padding: 40px 32px;
           box-shadow: 0 12px 40px rgba(20, 24, 60, .08); text-align: center; }
    h1 { margin: 0 0 8px; font-size: 2rem; letter-spacing: -.02em; }
    p { margin: 0 0 16px; color: var(--muted); }
    ul { list-style: none; padding: 0; margin: 24px 0 0; display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }
    a { color: var(--accent); font-weight: 600; text-decoration: none; padding: 6px 14px; border-radius: 99px;
        background: color-mix(in srgb, var(--accent) 12%, transparent); display: inline-block; }
    a:hover { text-decoration: underline; }
  </style>
</head>
<body>
  <!-- Page d'accueil créée automatiquement : remplacez ce contenu par le vôtre. -->
  <main>
    <h1>{$title}</h1>
    <p>Bienvenue ! Ce site est en ligne.</p>
{$nav}  </main>
</body>
</html>

HTML;
}

/* =====================================================================
 * Actions (POST)
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $site = site_of_me((int)($_POST['id'] ?? 0), $uid);
    $self = 'site.php?id=' . (int)$site['id'];
    $do = (string)($_POST['do'] ?? '');
    try {
        // Site suspendu : seule l'administration peut le modifier, le remettre en ligne ou le supprimer.
        if ($site['blocked'] && in_array($do, ['settings', 'toggle', 'delete'], true)) {
            throw new RuntimeException('Site suspendu par l’administration : vous ne pouvez pas le modifier, le remettre en ligne ni le supprimer. Contactez l’administrateur.');
        }
        switch ($do) {
        case 'settings':
            $old = $site['slug'];
            $site = site_update($site, [
                'title'  => (string)($_POST['title'] ?? $site['title']),
                'slug'   => (string)($_POST['slug'] ?? $site['slug']),
                'spa'    => !empty($_POST['spa']),
                'active' => !empty($_POST['active']),
            ]);
            flash($site['slug'] !== $old
                ? 'Réglages enregistrés. Nouvelle adresse : ' . site_url_label($site)
                : 'Réglages enregistrés.');
            break;

        case 'toggle':
            $on = !empty($_POST['active']);
            site_update($site, ['title' => $site['title'], 'slug' => $site['slug'], 'spa' => (int)$site['spa'], 'active' => $on]);
            flash($on ? 'Votre site est de nouveau en ligne.' : 'Votre site est hors ligne.');
            break;

        case 'create_index':
            $owner = site_owner($site);
            $dir = site_dir($site);
            if ($dir === null) {
                $dir = abs_path(user_root($owner), $site['path']);
                if (file_exists($dir)) throw new RuntimeException('Le dossier du site est introuvable.');
                mkdir($dir, 0750, true);
            }
            if (is_file($dir . '/index.html') || is_file($dir . '/index.htm')) {
                flash('Votre site a déjà une page d’accueil.', 'info');
                break;
            }
            if (file_exists($dir . '/index.html')) throw new RuntimeException('Un dossier nommé « index.html » empêche la création de la page.');
            $html = site_starter_index($site, $dir);
            if (user_usage($owner) + strlen($html) > user_quota($owner)) throw new RuntimeException('Espace de stockage insuffisant.');
            if (file_put_contents($dir . '/index.html', $html, LOCK_EX) === false) throw new RuntimeException('Impossible de créer la page d’accueil.');
            @chmod($dir . '/index.html', 0640);
            log_action('edit', $owner['folder'] . '/' . $site['path'] . '/index.html');
            flash('Page d’accueil créée. Modifiez le fichier index.html pour la personnaliser.');
            break;

        case 'delete':
            $withFiles = !empty($_POST['with_files']);
            $path = $site['path'];
            // Ses fichiers ne peuvent pas partir à la corbeille s'ils contiennent un site suspendu (ou en font partie).
            if ($withFiles && ($b = site_blocked_overlap($uid, $path))) throw new RuntimeException(site_blocked_error($b, $path, 'supprimé'));
            // Sites publiés dans ses sous-dossiers : supprimés avec ses fichiers, seulement s'ils ont été montrés et confirmés.
            $nested = $withFiles ? sites_nested($site) : [];
            site_delete($site, $withFiles, $uid, explode(',', (string)($_POST['nested_ok'] ?? '')));
            flash(($withFiles
                ? 'Le site « ' . $site['title'] . ' » est supprimé' . (trash_enabled() ? ' et ses fichiers sont dans la corbeille.' : ', ainsi que ses fichiers.')
                : 'Le site « ' . $site['title'] . ' » est supprimé. Ses fichiers restent dans le dossier « ' . $path . ' ».')
                . ($nested ? ' ' . (count($nested) > 1 ? 'Les sites publiés dans son dossier ont aussi été supprimés : ' : 'Le site publié dans son dossier a aussi été supprimé : ') . sites_list_label($nested) . '.' : ''));
            redirect('sites.php');

        default:
            throw new RuntimeException('Action inconnue.');
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    }
    redirect($self);
}

/* =====================================================================
 * Affichage
 * ===================================================================== */
$site = site_of_me((int)($_GET['id'] ?? 0), $uid);
$st = site_stats($site);
$url = site_url($site);
$urlLabel = site_url_label($site);
$enabled = sites_enabled();
$id = (int)$site['id'];

// État : l'absence de page d'accueil est mise à jour en direct par sites.js (attributs data-when-*index).
$noIndex = $st['exists'] && !$st['has_index'];
if (!$st['exists'])         $state = badge('Dossier introuvable', 'danger');
elseif ($site['blocked'])   $state = badge('Suspendu', 'danger');
elseif (!$site['active'])   $state = badge('Hors ligne', 'warn');
elseif ($noIndex)           $state = '<span data-when-no-index>' . badge('Sans page d’accueil', 'warn') . '</span><span data-when-index hidden>' . badge('En ligne', 'ok', true) . '</span>';
else                        $state = badge('En ligne', 'ok', true);
$live = $enabled && $st['exists'] && !$site['blocked'] && $site['active'];

// Préfixe / suffixe réels de l'adresse
$ph = 'yslugy';
$addr = (string)preg_replace('#^https?://#', '', rtrim(site_url(['slug' => $ph]), '/'));
[$pre, $post] = array_pad(explode($ph, $addr, 2), 2, '');

$visits = (int)$site['visits'];
$sandboxed = site_sandboxed();
// Sites publiés dans un sous-dossier : ils disparaissent si les fichiers de ce site vont à la corbeille.
$nested = sites_nested($site);
$nestedLabel = sites_list_label($nested);
// Site suspendu dans son dossier (ou qui contient son dossier) : ses fichiers ne peuvent pas aller à la corbeille.
$blockedNear = $site['blocked'] ? null : site_blocked_overlap($uid, $site['path']);
$lock = $site['blocked'] ? ' disabled' : ''; // site suspendu : réglages verrouillés
$createIndex = '<form method="post" class="alert-actions">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="do" value="create_index">'
    . '<button class="btn sm primary">' . icon('file-plus') . '<span>Créer une page d’accueil</span></button></form>';

page_header($site['title'], 'sites', ['css' => ['sites.css'], 'js' => ['files.js', 'sites.js']]);
?>
<a class="back" href="<?= e(url('sites.php')) ?>"><?= icon('arrow-left', 'sm') ?><span>Mes sites</span></a>
<div class="page-head site-head">
  <div class="site-head-text">
    <h1 class="site-title"><span><?= e($site['title']) ?></span><?= $state ?></h1>
    <p class="sub"><a class="site-head-url mono" href="<?= e($url) ?>" target="_blank" rel="noopener"><span><?= e($urlLabel) ?></span><?= icon('external', 'sm') ?></a></p>
  </div>
  <div class="page-actions site-head-actions">
    <a class="btn primary" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= icon('external') ?><span>Ouvrir le site</span></a>
    <button type="button" class="btn" data-copy="<?= e($url) ?>" data-copy-msg="Adresse copiée" aria-label="Copier l’adresse"><?= icon('copy') ?><span>Copier<span class="hide-sm"> l’adresse</span></span></button>
    <details class="dropdown">
      <summary class="btn icon" aria-label="Plus d’actions" title="Plus d’actions"><?= icon('more') ?></summary>
      <div class="dropdown-menu">
        <a href="<?= e(url('download.php?path=' . rawurlencode($site['path']) . '&dl=1')) ?>"><?= icon('download') ?><span>Télécharger le site (ZIP)</span></a>
        <a href="#reglages"><?= icon('settings') ?><span>Réglages du site</span></a>
      </div>
    </details>
  </div>
</div>

<?php if (!$enabled): ?>
  <div class="alert warn"><?= icon('alert') ?><div>L’hébergement de sites est désactivé par l’administration : ce site n’est pas visible en ligne pour le moment.</div></div>
<?php endif; ?>

<?php if ($site['blocked']): ?>
  <div class="alert danger"><?= icon('lock') ?><div><strong>Suspendu par l’administration.</strong> Ce site n’est plus visible en ligne. Contactez l’administrateur pour en savoir plus.</div></div>
<?php elseif (!$site['active']): ?>
  <div class="alert warn"><?= icon('pause') ?><div>
    <strong>Votre site est hors ligne.</strong> Les visiteurs voient une page « momentanément indisponible ».
    <form method="post" class="alert-actions"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="toggle"><input type="hidden" name="active" value="1">
      <button class="btn sm primary"><?= icon('play') ?><span>Remettre en ligne</span></button></form>
  </div></div>
<?php endif; ?>

<?php if (!$st['exists']): ?>
  <div class="alert danger"><?= icon('alert') ?><div>
    <strong>Le dossier de ce site est introuvable.</strong> Il a peut-être été déplacé ou supprimé. Créez une page d’accueil pour repartir de zéro, ou supprimez ce site.
    <?= $createIndex ?>
  </div></div>
<?php elseif ($noIndex && $st['files'] > 0): /* dossier entièrement vide : l'état vide du gestionnaire de fichiers explique déjà quoi faire */ ?>
  <div class="alert warn" data-when-no-index><?= icon('file-plus') ?><div>
    <?php if ($st['index_php']): ?>
      <strong>Il faut un fichier index.html.</strong> Votre site contient un <code>index.php</code>, mais le PHP n’est jamais exécuté ici. Renommez votre page d’accueil en <code>index.html</code>, ou créez-en une.
    <?php else: ?>
      <strong>Votre site n’a pas encore de page d’accueil.</strong> Ajoutez un fichier <code>index.html</code>, ou créez-en une en un clic.
    <?php endif; ?>
    <?= $createIndex ?>
  </div></div>
<?php endif; ?>

<?php if ($st['server_files'] > 0): ?>
  <div class="alert info"><?= icon('code') ?><div>
    <?= (int)$st['server_files'] === 1
        ? '1 fichier de code serveur (PHP…) est présent : il ne sera jamais exécuté ni affiché.'
        : (int)$st['server_files'] . ' fichiers de code serveur (PHP…) sont présents : ils ne seront jamais exécutés ni affichés.' ?>
    Seuls les fichiers statiques sont publiés.
  </div></div>
<?php endif; ?>

<div class="site-layout">
  <div class="site-main">
    <section class="card site-files" aria-labelledby="filesTitle">
      <div class="card-head"><h2 id="filesTitle"><?= icon('folder') ?>Fichiers du site</h2></div>
      <p class="card-sub">Glissez-déposez vos fichiers ou un dossier entier. Pour mettre à jour le site, importez un ZIP : vous pourrez choisir de remplacer tout le site ou seulement les fichiers de même nom.</p>
      <?php if ($st['exists']): ?>
        <?php file_manager(['owner' => $me, 'base' => $site['path'], 'label' => $site['title'], 'site' => $site, 'hash' => false]); ?>
      <?php else: ?>
        <?= empty_state('folder', 'Dossier introuvable', 'Créez une page d’accueil pour recréer le dossier du site.') ?>
      <?php endif; ?>
    </section>

    <section class="card site-settings-card" id="reglages" aria-labelledby="settingsTitle">
      <div class="card-head"><h2 id="settingsTitle"><?= icon('settings') ?>Réglages</h2></div>
      <?php if ($site['blocked']): ?>
        <p class="card-sub"><?= icon('lock', 'sm') ?> Site suspendu par l’administration : ses réglages sont verrouillés.</p>
      <?php endif; ?>
      <form method="post" class="form site-settings">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="do" value="settings">
        <div class="stack">
          <label>Nom du site
            <input name="title" value="<?= e($site['title']) ?>" required maxlength="80" autocomplete="off"<?= $lock ?>>
          </label>
          <div class="field">
            <label for="siteSlug" class="field-label">Adresse</label>
            <div class="input-affix">
              <?php if ($pre !== ''): ?><span class="affix" title="<?= e($pre) ?>"><span dir="ltr"><?= e($pre) ?></span></span><?php endif; ?>
              <input id="siteSlug" name="slug" value="<?= e($site['slug']) ?>" required maxlength="40" pattern="[a-z0-9\-]{3,40}" autocomplete="off" autocapitalize="none" spellcheck="false" data-original="<?= e($site['slug']) ?>" data-site-id="<?= $id ?>" aria-describedby="siteSlugStatus slugWarn"<?= $lock ?>>
              <?php if ($post !== ''): ?><span class="affix end"><?= e($post) ?></span><?php endif; ?>
            </div>
            <span class="slug-status" id="siteSlugStatus" aria-live="polite"></span>
            <small class="slug-warn" id="slugWarn"><?= icon('info', 'sm') ?><span>Si vous changez l’adresse, l’ancienne cessera de fonctionner.</span></small>
          </div>
        </div>
        <div class="site-settings-grid">
          <label class="switch">
            <input type="checkbox" name="active" value="1"<?= $site['active'] ? ' checked' : '' ?><?= $lock ?>>
            <span class="track"></span>
            <span class="switch-text">En ligne<small>Hors ligne, les visiteurs voient une page « momentanément indisponible ».</small></span>
          </label>
          <label class="switch">
            <input type="checkbox" name="spa" value="1"<?= $site['spa'] ? ' checked' : '' ?><?= $lock ?>>
            <span class="track"></span>
            <span class="switch-text">Application monopage (SPA)<small>Les adresses inconnues affichent index.html — utile pour React, Vue, Angular…</small></span>
          </label>
        </div>
        <div class="form-actions">
          <button class="btn primary"<?= $lock ?>><?= icon('check') ?><span>Enregistrer</span></button>
        </div>
      </form>
    </section>
  </div>

  <div class="site-side">
    <section class="card site-preview-card" aria-labelledby="previewTitle">
      <div class="card-head">
        <h2 id="previewTitle"><?= icon('eye') ?>Aperçu</h2>
        <?php if ($live): ?><button type="button" class="btn sm ghost" data-preview-refresh<?= $noIndex ? ' data-when-index hidden' : '' ?>><?= icon('refresh') ?><span>Actualiser</span></button><?php endif; ?>
      </div>
      <div class="browser">
        <div class="browser-bar"><i></i><i></i><i></i><span><?= e($urlLabel) ?></span></div>
        <div class="site-thumb site-preview">
          <?php if ($live): ?>
            <?php if ($noIndex): ?>
              <div class="site-thumb-empty" data-when-no-index><span><?= icon('file-plus', 'lg') ?><small>Pas encore de page d’accueil</small></span></div>
              <iframe id="sitePreview" onload="this.classList.add('is-loaded')" data-src="<?= e($url . '?yabiso_preview=1') ?>" sandbox="allow-scripts allow-forms" tabindex="-1" title="Aperçu <?= e(de_nom($site['title'])) ?>" hidden></iframe>
            <?php else: ?>
              <iframe id="sitePreview" onload="this.classList.add('is-loaded')" src="<?= e($url . '?yabiso_preview=1') ?>" sandbox="allow-scripts allow-forms" tabindex="-1" title="Aperçu <?= e(de_nom($site['title'])) ?>"></iframe>
            <?php endif; ?>
            <a class="site-preview-open" href="<?= e($url) ?>" target="_blank" rel="noopener" aria-label="Ouvrir le site dans un nouvel onglet"></a>
          <?php else: ?>
            <div class="site-thumb-empty"><span><?= icon($site['blocked'] ? 'lock' : (!$site['active'] ? 'pause' : 'alert'), 'lg') ?><small><?= $site['blocked'] ? 'Site suspendu' : (!$site['active'] ? 'Site hors ligne' : 'Aperçu indisponible') ?></small></span></div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="card site-stats" aria-labelledby="statsTitle">
      <div class="card-head"><h2 id="statsTitle"><?= icon('bar-chart') ?>Statistiques</h2></div>
      <dl class="kv site-kv">
        <dt>Visites</dt><dd><?= number_format($visits, 0, ',', ' ') ?></dd>
        <dt>Dernière visite</dt><dd><?= $site['last_visit'] ? site_time($site['last_visit'], 'd/m/Y H:i') : '<span class="muted">Aucune</span>' ?></dd>
        <dt>Fichiers</dt><dd><?= number_format((int)$st['files'], 0, ',', ' ') ?></dd>
        <dt>Taille</dt><dd><?= e(human_size($st['size'])) ?></dd>
        <dt>Créé le</dt><dd><?= e(fmt_dt($site['created_at'], 'd/m/Y')) ?></dd>
      </dl>
    </section>

    <section class="card site-tips" aria-labelledby="tipsTitle">
      <div class="card-head"><h2 id="tipsTitle"><?= icon('book') ?>Bon à savoir</h2></div>
      <ul class="tips">
        <li><?= icon('file-text') ?><div><strong>Page d’erreur personnalisée</strong>
          <span>Ajoutez un fichier <code>404.html</code> : il s’affiche pour les pages introuvables.<?= $st['has_404'] ? ' ' . badge('Présente', 'ok') : '' ?></span></div></li>
        <li><?= icon('link') ?><div><strong>Adresses propres</strong>
          <span><code>/contact</code> affiche <code>contact.html</code>, sans l’extension.</span></div></li>
        <?php if ($sandboxed): ?>
        <li><?= icon('shield') ?><div><strong>Mode isolé</strong>
          <span>Par sécurité, les cookies, le <code>localStorage</code> et les service workers sont désactivés sur votre site. Pour les activer, demandez à l’administrateur de configurer un « domaine des sites » : votre site aura alors sa propre adresse.</span></div></li>
        <?php endif; ?>
        <li><?= icon('code') ?><div><strong>Uniquement du statique</strong>
          <span>HTML, CSS, JavaScript, images, polices… Le PHP n’est jamais exécuté.</span></div></li>
      </ul>
    </section>

    <section class="card danger-zone site-delete" aria-labelledby="deleteTitle">
      <div class="card-head"><h2 id="deleteTitle"><?= icon('trash') ?>Supprimer le site</h2></div>
      <?php if ($site['blocked']): ?>
      <p class="card-sub">Ce site est suspendu par l’administration : vous ne pouvez pas le supprimer. Contactez l’administrateur.</p>
      <?php else: ?>
      <p class="card-sub">Son adresse cessera immédiatement de fonctionner.</p>
      <?php if ($blockedNear): ?>
        <div class="alert warn"><?= icon('lock') ?><div>
          Son dossier <?= strpos($blockedNear['path'], $site['path'] . '/') === 0 ? 'contient le site' : 'fait partie du site' ?> « <?= e($blockedNear['title']) ?> », suspendu par l’administration : ses fichiers ne peuvent pas être supprimés.
        </div></div>
      <?php elseif ($nested): ?>
        <div class="alert warn"><?= icon('alert') ?><div>
          <?= count($nested) > 1 ? 'Son dossier contient aussi ' . count($nested) . ' autres sites' : 'Son dossier contient aussi un autre site' ?> : <?= e($nestedLabel) ?>.
          Si vous supprimez aussi ses fichiers, <?= count($nested) > 1 ? 'ces sites seront supprimés' : 'ce site sera supprimé' ?> avec eux.
        </div></div>
      <?php endif; ?>
      <form method="post" class="stack sm">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="do" value="delete">
        <input type="hidden" name="nested_ok" value="<?= e(implode(',', array_map(fn($s) => (int)$s['id'], $nested))) ?>">
        <label class="check"><input type="checkbox" name="with_files" value="1"<?= $nested || $blockedNear ? '' : ' checked' ?><?= $blockedNear ? ' disabled' : '' ?>>
          <span><?= trash_enabled() ? 'Mettre aussi ses fichiers à la corbeille' : 'Supprimer aussi ses fichiers (définitivement)' ?></span></label>
        <div><button class="btn danger" data-confirm="Supprimer le site « <?= e($site['title']) ?> » ? Son adresse cessera immédiatement de fonctionner."
          data-confirm-files="<?= trash_enabled() ? 'Ses fichiers seront mis à la corbeille.' : 'Ses fichiers seront supprimés définitivement.' ?><?= $nested ? ' ' . e((count($nested) > 1 ? 'Les sites publiés dans son dossier seront aussi supprimés : ' : 'Le site publié dans son dossier sera aussi supprimé : ') . $nestedLabel . '.') : '' ?>"
          data-confirm-keep="Ses fichiers resteront dans votre espace (dossier « <?= e($site['path']) ?> »)." data-confirm-title="Supprimer ce site ?" data-confirm-ok="Supprimer le site"><?= icon('trash') ?><span>Supprimer le site</span></button></div>
      </form>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php page_footer();

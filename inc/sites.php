<?php
/* =====================================================================
 * Hébergement de sites statiques : HTML, CSS, JavaScript, images…
 * Aucun code serveur n'est exécuté (PHP & co. sont refusés).
 *
 * Un site = un dossier de l'espace du membre + une adresse (slug) :
 *   https://bd.yabiso.cloud/site/mon-site/           (par défaut)
 *   https://files.yabiso.cloud/site/mon-site/        (si « domaine des contenus » réglé)
 *   https://mon-site.yabiso.site/                     (si « domaine des sites » réglé)
 *   https://bd.yabiso.cloud/web.php/mon-site/        (sans réécriture d'URL)
 *
 * Sécurité : sur le domaine du panneau ET sur le domaine des contenus, tous les sites partagent
 * la même origine. Ils y sont donc toujours servis en mode isolé (CSP sandbox : origine opaque,
 * ni cookies, ni localStorage, ni service worker). Seul le « domaine des sites » (une origine
 * par site) les sert sans restriction.
 * ===================================================================== */

const SITE_RESERVED = ['www', 'admin', 'api', 'app', 'assets', 'bd', 'cdn', 'cpanel', 'dev', 'docs', 'files',
    'ftp', 'help', 'login', 'mail', 'panel', 'register', 'site', 'sites', 'smtp', 'static', 'status', 'support',
    'test', 'web', 'webmail', 'yabiso'];

/** Extensions de code serveur : jamais exécutées ni servies (le service n'héberge que du statique). */
const SITE_SERVER_EXT = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'phar', 'pht', 'cgi',
    'pl', 'asp', 'aspx', 'jsp', 'py', 'rb', 'sh'];

function sites_enabled(): bool { return setting('sites_enabled', '1') === '1'; }

/** Nombre maximum de sites par membre (0 = illimité). */
function sites_max(): int { return max(0, (int)setting('sites_max', '10')); }

/** Domaine des sites en sous-domaines (facultatif), ex. « yabiso.site » → mon-site.yabiso.site */
function sites_domain(): string {
    $h = strtolower(trim((string)setting('sites_domain', '')));
    return (string)preg_replace('#^https?://|^\*\.|/.*$#', '', $h);
}

/** Réglages : les sites seront-ils affichés en mode isolé (sandbox), faute de « domaine des sites » ? */
function site_sandboxed(): bool { return sites_domain() === ''; }

/**
 * La requête en cours doit-elle être isolée (sandbox) ? Oui, sauf sur le sous-domaine propre au site :
 * sur le domaine du panneau comme sur le domaine des contenus, tous les sites partagent une même origine.
 */
function site_request_isolated(): bool { return sites_host_slug() === null; }

/**
 * Script de service worker demandé hors d'un sous-domaine de site ? (en-tête « Service-Worker: script »)
 * Sur une adresse partagée par plusieurs sites, un service worker pourrait intercepter les autres sites : refusé.
 */
function service_worker_refused(): bool {
    return isset($_SERVER['HTTP_SERVICE_WORKER']) && sites_host_slug() === null;
}

/** Mode d'utilisation choisi par le membre : storage | sites | both. */
function usage_mode(?array $u): string {
    if (!sites_enabled()) return 'storage';
    $m = (string)($u['usage_mode'] ?? '');
    return in_array($m, ['storage', 'sites', 'both'], true) ? $m : 'both';
}

/** Le membre doit-il encore choisir son usage (écran de bienvenue) ? */
function needs_welcome(?array $u): bool {
    return $u && sites_enabled() && !in_array((string)($u['usage_mode'] ?? ''), ['storage', 'sites', 'both'], true);
}

/** Page d'accueil d'un membre connecté. */
function home_path(?array $u): string {
    if (!$u) return 'login.php';
    if (needs_welcome($u)) return 'welcome.php';
    return usage_mode($u) === 'sites' ? 'sites.php' : 'files.php';
}

/* ---------------------------- Adresses ---------------------------- */

/** « Mon Portfolio Été » → « mon-portfolio-ete » */
function slugify(string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = strtr($s, ['à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae', 'ç' => 'c',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe', 'ù' => 'u', 'ú' => 'u',
        'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss']);
    $s = (string)preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string)preg_replace('/-+/', '-', $s), '-');
    return rtrim(substr($s, 0, 40), '-');
}

/** Adresse valide : 3 à 40 caractères, lettres minuscules, chiffres et tirets (pas au début/à la fin, pas de « -- »). */
function valid_slug(string $s): bool {
    return (bool)preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/', $s)
        && strpos($s, '--') === false
        && !in_array($s, SITE_RESERVED, true);
}

function slug_problem(string $s): ?string {
    if (in_array($s, SITE_RESERVED, true)) return 'Cette adresse est réservée, choisissez-en une autre.';
    if (!valid_slug($s)) return 'Adresse invalide : 3 à 40 caractères, lettres minuscules sans accent, chiffres et tirets.';
    return null;
}

function site_slug_available(string $slug, ?int $exceptId = null): bool {
    $st = db()->prepare('SELECT id FROM sites WHERE slug = ?');
    $st->execute([$slug]);
    $id = $st->fetchColumn();
    return $id === false || ($exceptId !== null && (int)$id === $exceptId);
}

/** Propose une adresse libre à partir d'un nom : « portfolio », « portfolio-2 »… */
function site_suggest_slug(string $title): string {
    $base = slugify($title);
    if (strlen($base) < 3) $base = trim('site-' . $base, '-');
    if (strlen($base) < 3 || in_array($base, SITE_RESERVED, true)) $base = 'mon-' . ($base !== '' ? $base : 'site');
    $base = rtrim(substr($base, 0, 36), '-');
    if (!valid_slug($base)) $base = 'mon-site';
    $slug = $base;
    for ($i = 2; !site_slug_available($slug); $i++) $slug = $base . '-' . $i;
    return $slug;
}

/** Encode un chemin relatif pour une URL (chaque segment). */
function url_path(string $p): string { return implode('/', array_map('rawurlencode', explode('/', $p))); }

/** Adresse publique d'un site (ou d'un fichier du site). */
function site_url(array $site, string $path = ''): string {
    $path = ltrim($path, '/');
    $enc = $path === '' ? '' : url_path($path);
    $dom = sites_domain();
    if ($dom !== '') return 'https://' . $site['slug'] . '.' . $dom . '/' . $enc;
    if (setting('pretty_urls', '1') === '1') return content_url('site/' . $site['slug'] . '/' . $enc);
    return content_url('web.php/' . $site['slug'] . '/' . $enc);
}

/** Adresse affichée sans « https:// » (plus lisible). */
function site_url_label(array $site): string { return (string)preg_replace('#^https?://#', '', rtrim(site_url($site), '/')); }

/* ---------------------------- Lecture ---------------------------- */

const SITE_SELECT = 'SELECT s.*, u.folder, u.username, u.display_name, u.active AS owner_active FROM sites s JOIN users u ON u.id = s.user_id';

function site_get(int $id): ?array {
    $st = db()->prepare(SITE_SELECT . ' WHERE s.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function site_by_slug(string $slug): ?array {
    $st = db()->prepare(SITE_SELECT . ' WHERE s.slug = ?');
    $st->execute([strtolower($slug)]);
    return $st->fetch() ?: null;
}

/** Sites d'un membre (plus récents d'abord). */
function sites_of(int $uid): array {
    $st = db()->prepare(SITE_SELECT . ' WHERE s.user_id = ? ORDER BY s.created_at DESC, s.id DESC');
    $st->execute([$uid]);
    return $st->fetchAll();
}

/** Tous les sites (administration). */
function sites_all(): array {
    return db()->query(SITE_SELECT . ' ORDER BY s.created_at DESC, s.id DESC')->fetchAll();
}

function site_count(int $uid): int {
    $st = db()->prepare('SELECT COUNT(*) FROM sites WHERE user_id = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

/** Carte chemin → site pour un membre (badges « Site » dans le gestionnaire de fichiers). */
function sites_by_path(int $uid): array {
    $out = [];
    foreach (sites_of($uid) as $s) $out[$s['path']] = $s;
    return $out;
}

/** Le propriétaire d'un site sous forme de tableau « utilisateur » minimal (pour user_root…). */
function site_owner(array $site): array {
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$site['user_id']]);
    return $st->fetch() ?: ['id' => $site['user_id'], 'folder' => $site['folder']];
}

/** Dossier absolu du site (ou null s'il a disparu). */
function site_dir(array $site): ?string {
    try {
        $abs = abs_path(user_root(['folder' => $site['folder']]), $site['path']);
    } catch (RuntimeException $e) { return null; }
    return is_dir($abs) ? $abs : null;
}

/** État du contenu : taille, nombre de fichiers, page d'accueil, fichiers PHP ignorés… */
function site_stats(array $site): array {
    $dir = site_dir($site);
    $out = ['exists' => $dir !== null, 'size' => 0, 'files' => 0, 'has_index' => false, 'server_files' => 0,
            'has_404' => false, 'index_php' => false, 'updated' => null];
    if (!$dir) return $out;
    $out['has_index'] = is_file($dir . '/index.html') || is_file($dir . '/index.htm');
    $out['index_php'] = !$out['has_index'] && is_file($dir . '/index.php');
    $out['has_404'] = is_file($dir . '/404.html');
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $out['files']++;
        $out['size'] += $f->getSize();
        $out['updated'] = max((int)$out['updated'], $f->getMTime());
        if (in_array(strtolower($f->getExtension()), SITE_SERVER_EXT, true)) $out['server_files']++;
    }
    return $out;
}

/* ---------------------------- Modèles ---------------------------- */

/** Modèles de départ proposés à la création d'un site (dossier templates/sites/<clé>/). */
function site_templates(): array {
    return [
        'vitrine' => ['title' => 'Page de présentation', 'text' => 'Une belle page pour présenter votre application, avec page de confidentialité.', 'icon' => 'smartphone'],
        'vierge'  => ['title' => 'Page simple', 'text' => 'Un fichier index.html, une feuille de style et un script, prêts à modifier.', 'icon' => 'file-text'],
    ];
}

/** Copie un modèle dans un dossier en remplaçant {{TITLE}}, {{YEAR}}, {{AUTHOR}}, {{URL}}. */
function site_install_template(string $dir, string $tpl, array $vars): void {
    $src = APP_ROOT . '/templates/sites/' . $tpl;
    if (!isset(site_templates()[$tpl]) || !is_dir($src)) throw new RuntimeException('Modèle introuvable.');
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    $rep = [];
    foreach ($vars as $k => $v) $rep['{{' . $k . '}}'] = htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen($src) + 1);
        $dst = $dir . '/' . str_replace('\\', '/', $rel);
        if ($f->isDir()) { if (!is_dir($dst)) mkdir($dst, 0750, true); continue; }
        if (file_exists($dst)) continue; // ne jamais écraser un fichier existant
        $ext = strtolower($f->getExtension());
        if (in_array($ext, ['html', 'htm', 'css', 'js', 'json', 'txt', 'md', 'xml', 'svg', 'webmanifest'], true)) {
            file_put_contents($dst, strtr((string)file_get_contents($f->getPathname()), $rep));
        } else {
            copy($f->getPathname(), $dst);
        }
        @chmod($dst, 0640);
    }
}

/* ---------------------------- Écriture ---------------------------- */

/**
 * Crée un site.
 * $start : 'template:<clé>' (modèle), 'empty' (dossier vide), 'existing' (publier le dossier $path existant).
 * Retourne le site créé.
 */
function site_create(array $owner, string $title, string $slug, string $start = 'empty', string $path = ''): array {
    if (!sites_enabled()) throw new RuntimeException('L’hébergement de sites est désactivé par l’administration.');
    $title = site_clean_title($title);
    if ($title === '' || mb_strlen($title) > 80) throw new RuntimeException('Donnez un nom à votre site (80 caractères maximum).');
    $slug = strtolower(trim($slug));
    if ($p = slug_problem($slug)) throw new RuntimeException($p);
    if (!site_slug_available($slug)) throw new RuntimeException('L’adresse « ' . $slug . ' » est déjà prise. Essayez-en une autre.');
    $max = sites_max();
    if ($max > 0 && site_count((int)$owner['id']) >= $max) {
        throw new RuntimeException('Vous avez atteint le nombre maximum de sites (' . $max . '). Supprimez-en un pour en créer un nouveau.');
    }
    $root = user_root($owner);
    if ($start === 'existing') {
        $path = clean_rel($path);
        if ($path === '') throw new RuntimeException('Choisissez un dossier (pas la racine de votre espace).');
        $abs = abs_path($root, $path);
        if (!is_dir($abs)) throw new RuntimeException('Ce dossier n’existe pas.');
        if ($b = site_blocked_overlap((int)$owner['id'], $path)) throw new RuntimeException(site_blocked_error($b, $path, 'publié'));
        if (sites_at_path((int)$owner['id'], $path)) throw new RuntimeException('Ce dossier est déjà publié comme site.');
    } else {
        // Dossier des nouveaux sites : « Sites », ou « Sites 2 », « Sites 3 »… si « Sites » fait partie
        // d'un site suspendu par l'administration (rien ne peut plus y être publié).
        $parentRel = 'Sites';
        for ($i = 2; $i <= 50 && site_blocked_containing((int)$owner['id'], $parentRel); $i++) $parentRel = 'Sites ' . $i;
        $parent = abs_path($root, $parentRel);
        if (file_exists($parent) && !is_dir($parent)) throw new RuntimeException('Un fichier nommé « ' . $parentRel . ' » empêche la création du dossier des sites.');
        $name = is_dir($parent) ? unique_name($parent, $slug) : $slug;
        $path = $parentRel . '/' . $name;
        if ($b = site_blocked_overlap((int)$owner['id'], $path)) throw new RuntimeException(site_blocked_error($b, $path, 'publié'));
        if (!is_dir($parent)) mkdir($parent, 0750, true);
        $abs = $parent . '/' . $name;
        mkdir($abs, 0750, true);
        if (strpos($start, 'template:') === 0) {
            $tpl = substr($start, 9);
            if (user_usage($owner) + dir_size(APP_ROOT . '/templates/sites/' . basename($tpl)) > user_quota($owner)) {
                @rmdir($abs);
                throw new RuntimeException('Espace de stockage insuffisant pour créer le site.');
            }
            try {
                site_install_template($abs, $tpl, ['TITLE' => $title, 'YEAR' => date('Y'),
                    'AUTHOR' => $owner['display_name'] ?? $owner['username'] ?? '', 'URL' => '']);
            } catch (RuntimeException $e) { rm_rf($abs); throw $e; }
        }
    }
    db()->prepare('INSERT INTO sites(user_id, slug, title, path) VALUES(?,?,?,?)')
        ->execute([$owner['id'], $slug, $title, $path]);
    $site = site_get((int)db()->lastInsertId());
    log_action('site_create', $slug . ' → /' . $owner['folder'] . '/' . $path);
    return $site;
}

/** Nom de site saisi : espaces normalisés ; refuse un texte qui n'est pas de l'UTF-8 valide. */
function site_clean_title(string $title): string {
    if (!mb_check_encoding($title, 'UTF-8')) throw new RuntimeException('Nom du site invalide (caractères non reconnus).');
    return trim((string)preg_replace('/\s+/u', ' ', $title));
}

/** Sites d'un membre suspendus par l'administration. */
function sites_blocked_of(int $uid): array {
    $st = db()->prepare('SELECT * FROM sites WHERE user_id = ? AND blocked = 1 ORDER BY id');
    $st->execute([$uid]);
    return $st->fetchAll();
}

/**
 * Site suspendu de ce membre lié au dossier $rel : le dossier du site lui-même, un dossier qui le
 * contient ou un élément qui en fait partie. Sert à empêcher de republier, déplacer ou supprimer
 * le contenu d'un site suspendu (la suspension porte sur le contenu, pas seulement sur l'adresse).
 */
function site_blocked_overlap(int $uid, string $rel): ?array {
    foreach (sites_blocked_of($uid) as $s) {
        $p = (string)$s['path'];
        if ($rel === '' || $p === $rel || strpos($p, $rel . '/') === 0 || strpos($rel, $p . '/') === 0) return $s;
    }
    return null;
}

/**
 * Site suspendu dont relève $rel (fichier ou dossier) : le site publié le plus proche qui le contient
 * (ou qui est $rel), s'il est suspendu. Ce contenu n'est alors servi nulle part, ni par un site publié
 * sur un dossier parent, ni par un lien de partage.
 * Un site publié dans le dossier d'un site suspendu garde son propre état : suspendre un site ne coupe
 * pas les autres sites qu'il contient (l'administration les suspend un par un si besoin).
 */
function site_blocked_containing(int $uid, string $rel): ?array {
    $st = db()->prepare('SELECT * FROM sites WHERE user_id = ?');
    $st->execute([$uid]);
    $near = null;
    foreach ($st->fetchAll() as $s) {
        $p = (string)$s['path'];
        if ($p !== $rel && strpos($rel, $p . '/') !== 0) continue;
        $d = strlen($p) - ($near === null ? -1 : strlen((string)$near['path']));
        if ($d > 0 || ($d === 0 && $s['blocked'])) $near = $s;
    }
    return $near !== null && $near['blocked'] ? $near : null;
}

/**
 * Contenu suspendu accessible depuis $rel : $rel relève d'un site suspendu (voir site_blocked_containing)
 * ou c'est un dossier qui contient un site suspendu. Sert à refuser un nouveau lien de partage.
 */
function site_blocked_reach(int $uid, string $rel): ?array {
    if ($b = site_blocked_containing($uid, $rel)) return $b;
    foreach (sites_blocked_of($uid) as $s) {
        if ($rel === '' || strpos((string)$s['path'], $rel . '/') === 0) return $s;
    }
    return null;
}

/** Message expliquant pourquoi $rel ne peut pas être $done (« supprimé », « déplacé »…) : site suspendu. */
function site_blocked_error(array $blocked, string $rel, string $done): string {
    $p = (string)$blocked['path'];
    if ($p === $rel) $who = 'Son dossier';
    elseif ($rel === '' || strpos($p, $rel . '/') === 0) $who = 'Le dossier « ' . ($rel === '' ? '/' : basename($rel)) . ' », qui le contient,';
    else $who = '« ' . basename($rel) . ' », qui en fait partie,';
    return 'Site suspendu par l’administration : « ' . $blocked['title'] . ' ». ' . $who . ' ne peut pas être ' . $done . '. Contactez l’administrateur.';
}

/** Sites publiés exactement sur ce dossier. */
function sites_at_path(int $uid, string $path): array {
    $st = db()->prepare('SELECT * FROM sites WHERE user_id = ? AND path = ?');
    $st->execute([$uid, $path]);
    return $st->fetchAll();
}

/** Met à jour le nom, l'adresse, le mode application et l'état en ligne d'un site. */
function site_update(array $site, array $data): array {
    $title = site_clean_title((string)($data['title'] ?? $site['title']));
    if ($title === '' || mb_strlen($title) > 80) throw new RuntimeException('Nom du site invalide (1 à 80 caractères).');
    $slug = strtolower(trim((string)($data['slug'] ?? $site['slug'])));
    if ($slug !== $site['slug']) {
        if ($p = slug_problem($slug)) throw new RuntimeException($p);
        if (!site_slug_available($slug, (int)$site['id'])) throw new RuntimeException('L’adresse « ' . $slug . ' » est déjà prise.');
    }
    $spa = !empty($data['spa']) ? 1 : 0;
    $active = array_key_exists('active', $data) ? (!empty($data['active']) ? 1 : 0) : (int)$site['active'];
    db()->prepare('UPDATE sites SET title = ?, slug = ?, spa = ?, active = ? WHERE id = ?')
        ->execute([$title, $slug, $spa, $active, $site['id']]);
    log_action('site_update', $site['slug'] . ($slug !== $site['slug'] ? ' → ' . $slug : ''));
    return site_get((int)$site['id']);
}

/** Autres sites du même membre publiés dans un sous-dossier de ce site (supprimés avec ses fichiers). */
function sites_nested(array $site): array {
    return array_values(array_filter(sites_under((int)$site['user_id'], (string)$site['path']),
        fn($s) => (int)$s['id'] !== (int)$site['id']));
}

/** « « Démo » (demo), « Blog » (blog) » : liste lisible de sites. */
function sites_list_label(array $sites): string {
    return implode(', ', array_map(fn($s) => '« ' . $s['title'] . ' » (' . $s['slug'] . ')', $sites));
}

/**
 * Supprime un site ; ses fichiers vont à la corbeille si $withFiles.
 * Les sites publiés dans ses sous-dossiers disparaissent avec ses fichiers : ils doivent avoir été
 * montrés et confirmés ($nestedOk = leurs identifiants), sinon la suppression est refusée.
 */
function site_delete(array $site, bool $withFiles, ?int $by = null, array $nestedOk = []): void {
    $owner = site_owner($site);
    if ($withFiles && site_dir($site)) {
        $nested = sites_nested($site);
        $okIds = array_map('intval', $nestedOk);
        $missing = array_filter($nested, fn($s) => !in_array((int)$s['id'], $okIds, true));
        if ($missing) {
            throw new RuntimeException('Le dossier de ce site contient ' . (count($nested) > 1 ? 'd’autres sites publiés : ' : 'un autre site publié : ')
                . sites_list_label($nested) . '. Rechargez la page pour confirmer aussi ' . (count($nested) > 1 ? 'leur' : 'sa') . ' suppression.');
        }
        trash_put($owner, $site['path'], $by);
        shares_deleted((int)$owner['id'], $site['path']);
        sites_deleted((int)$owner['id'], $site['path']); // inclut ce site et les sites imbriqués
    }
    db()->prepare('DELETE FROM sites WHERE id = ?')->execute([$site['id']]);
    log_action('site_delete', $site['slug'] . ($withFiles ? ' (avec fichiers)' : ''));
}

/** Suspension par l'administration. */
function site_set_blocked(int $id, bool $blocked): void {
    db()->prepare('UPDATE sites SET blocked = ? WHERE id = ?')->execute([$blocked ? 1 : 0, $id]);
}

/** Le dossier d'un ou plusieurs sites a été renommé / déplacé. */
function sites_moved(int $uid, string $old, string $new): void {
    $st = db()->prepare('SELECT id, path FROM sites WHERE user_id = ?');
    $st->execute([$uid]);
    $up = db()->prepare('UPDATE sites SET path = ? WHERE id = ?');
    foreach ($st->fetchAll() as $r) {
        if ($r['path'] !== $old && strpos($r['path'], $old . '/') !== 0) continue;
        $up->execute([$new . substr($r['path'], strlen($old)), $r['id']]);
    }
}

/** Le dossier d'un ou plusieurs sites a été supprimé : les sites concernés disparaissent. */
function sites_deleted(int $uid, string $rel, ?string $root = null): void {
    $st = db()->prepare('SELECT id, path, slug FROM sites WHERE user_id = ?');
    $st->execute([$uid]);
    $del = db()->prepare('DELETE FROM sites WHERE id = ?');
    foreach ($st->fetchAll() as $r) {
        if ($rel !== '' && $r['path'] !== $rel && strpos($r['path'], $rel . '/') !== 0) continue;
        if ($root !== null && is_dir($root . '/' . $r['path'])) continue; // $root : seulement si le dossier n'existe plus
        $del->execute([$r['id']]);
    }
}

/** Sites touchés par la suppression de $rel (pour avertir avant). */
function sites_under(int $uid, string $rel): array {
    return array_values(array_filter(sites_of($uid), fn($s) => $rel === '' || $s['path'] === $rel || strpos($s['path'], $rel . '/') === 0));
}

/* =====================================================================
 * Service public des sites (web.php)
 * ===================================================================== */

/** Si la requête arrive sur « slug.domaine-des-sites », renvoie le slug. */
function sites_host_slug(): ?string {
    $dom = sites_domain();
    if ($dom === '') return null;
    $host = strtolower((string)preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    $dom = (string)preg_replace('/:\d+$/', '', $dom);
    $suffix = '.' . $dom;
    if (strlen($host) <= strlen($suffix) || substr($host, -strlen($suffix)) !== $suffix) return null;
    $label = substr($host, 0, -strlen($suffix));
    return strpos($label, '.') === false ? $label : null;
}

/**
 * Analyse la requête : [slug, chemin demandé (décodé), préfixe d'URL du site].
 * Gère /site/SLUG/…, web.php/SLUG/… et SLUG.domaine/…
 */
function site_parse_request(): array {
    $uriPath = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if (($slug = sites_host_slug()) !== null) {
        return [$slug, ltrim($uriPath, '/'), '/'];
    }
    $pi = (string)($_SERVER['PATH_INFO'] ?? '');
    if ($pi !== '' && empty($_GET['n'])) {
        $parts = explode('/', ltrim($pi, '/'), 2);
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '/web.php');
        return [$parts[0], $parts[1] ?? null, $script . '/' . $parts[0] . '/'];
    }
    $slug = (string)($_GET['n'] ?? '');
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $prefix = $dir . '/site/' . $slug;
    if ($slug !== '' && strpos($uriPath, $prefix) === 0) {
        $rest = substr($uriPath, strlen($prefix));
        return [$slug, $rest === '' ? null : ltrim($rest, '/'), $prefix . '/'];
    }
    return [$slug, isset($_GET['p']) ? (string)$_GET['p'] : null, $prefix . '/'];
}

/** Petite page HTML autonome (erreurs, site hors ligne…), sans dépendre du panneau. */
function site_page(int $status, string $title, string $message, string $extra = ''): void {
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $m = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . $t . '</title><style>'
        . ':root{color-scheme:light dark}body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f5f6fa;color:#1b1f33;padding:24px;box-sizing:border-box}'
        . '@media (prefers-color-scheme:dark){body{background:#0b0d17;color:#e9ebf7}.c{background:#141830!important;border-color:#262b4a!important}p{color:#a3a9c4!important}small{color:#8b91ae!important}}'
        . '.c{max-width:460px;text-align:center;background:#fff;border:1px solid #e5e8f0;border-radius:20px;padding:40px 32px;box-shadow:0 10px 40px rgba(20,24,60,.08)}'
        . '.n{font-size:56px;font-weight:800;letter-spacing:-.04em;background:linear-gradient(135deg,#2563eb,#7c3aed);-webkit-background-clip:text;background-clip:text;color:transparent;line-height:1;margin-bottom:12px}'
        . 'h1{font-size:22px;margin:0 0 8px}p{margin:0;color:#5b6178}small{display:block;margin-top:18px;color:#646a84;font-size:13px}</style></head><body>'
        . '<div class="c"><div class="n">' . $status . '</div><h1>' . $t . '</h1><p>' . $m . '</p>' . $extra . '</div></body></html>';
    exit;
}

/** Envoie un fichier d'un site (statut 200 ou 404 pour 404.html). */
function site_send(array $site, string $abs, int $status = 200): void {
    // Pas de service worker sur une adresse partagée par plusieurs sites (il pourrait détourner les autres).
    if (service_worker_refused()) site_page(404, 'Page introuvable', 'Cette page n’existe pas ou a été déplacée.');
    $mime = mime_of($abs);
    $size = (int)filesize($abs);
    $mtime = (int)filemtime($abs);
    while (ob_get_level()) ob_end_clean();
    $textual = (bool)preg_match('#^text/|json|xml|javascript|svg#', $mime);
    header('Content-Type: ' . $mime . ($textual ? '; charset=utf-8' : ''));
    header('X-Content-Type-Options: nosniff');
    header('Access-Control-Allow-Origin: *');
    header('Accept-Ranges: bytes');
    if (site_request_isolated()) {
        // Adresse partagée par tous les sites (domaine du panneau ou des contenus) : contenu isolé,
        // à l'origine opaque (ni session du panneau, ni cookies / localStorage communs aux autres sites).
        header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox allow-modals allow-downloads allow-presentation');
    }
    if ($status !== 200) {
        http_response_code($status);
        header('Cache-Control: no-store');
        header('Content-Length: ' . $size);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') readfile($abs);
        exit;
    }
    $etag = '"' . dechex($mtime) . '-' . dechex($size) . '"';
    header('Cache-Control: public, no-cache');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    // Statistiques : une visite = une page HTML affichée, y compris quand le navigateur
    // réaffiche sa copie en cache après revalidation (réponse 304 ci-dessous).
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $prefetch = stripos(($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch') !== false;
    // Les aperçus affichés dans le panneau (vignettes, page du site) ne comptent pas comme des visites.
    $preview = isset($_GET['yabiso_preview'])
        || (strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')) === 'iframe'
            && preg_match('#/sites?\.php(\?|$)#', (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH) . '?'));
    if ($method === 'GET' && !$prefetch && !$preview && strpos($mime, 'text/html') === 0 && empty($_SERVER['HTTP_RANGE'])) {
        try {
            db()->prepare('UPDATE sites SET visits = visits + 1, last_visit = ? WHERE id = ?')->execute([db_time(), $site['id']]);
        } catch (PDOException $e) { /* statistiques facultatives */ }
    }
    $inm = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    $ims = (string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '');
    if (($inm !== '' && $inm === $etag) || ($inm === '' && $ims !== '' && strtotime($ims) >= $mtime)) {
        http_response_code(304);
        exit;
    }
    output_file($abs, $size);
}

/** Page « ce fichier n'est pas pris en charge » pour PHP & co. */
function site_server_code_page(string $name): void {
    $hint = strtolower($name) === 'index.php'
        ? 'renommez votre page d’accueil en <b>index.html</b>.'
        : 'le code serveur (PHP, Python, CGI…) n’est pas exécuté ici ; utilisez des pages <b>.html</b> et du JavaScript.';
    site_page(403, 'Code serveur non pris en charge',
        'Le fichier « ' . $name . ' » ne peut pas être exécuté : cet hébergement accepte uniquement les sites statiques (HTML, CSS, JavaScript, images…).',
        '<small>Propriétaire du site : ' . $hint . '</small>');
}

/** Traite une requête vers un site. */
function site_handle(string $slug, ?string $rel, string $prefix): void {
    $slug = strtolower($slug);
    $notFound = fn() => site_page(404, 'Page introuvable', 'Cette page n’existe pas ou a été déplacée.');
    if (!sites_enabled() || !preg_match('/^[a-z0-9-]{1,63}$/', $slug)) $notFound();
    $site = site_by_slug($slug);
    if (!$site || !$site['owner_active']) site_page(404, 'Site introuvable', 'Aucun site n’est publié à cette adresse.');
    if ($site['blocked']) site_page(403, 'Site suspendu', 'Ce site a été suspendu par l’administration.');
    if (!$site['active']) {
        header('Retry-After: 3600');
        site_page(503, 'Site momentanément hors ligne', 'Le propriétaire a mis ce site hors ligne. Revenez un peu plus tard.');
    }
    $base = site_dir($site);
    if ($base === null) site_page(404, 'Site vide', 'Ce site n’a pas encore de contenu.');

    // /site/SLUG (sans « / » final) → /site/SLUG/ pour que les chemins relatifs fonctionnent.
    if ($rel === null) {
        $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
        $qs = (string)preg_replace('/(^|&)(n|p)=[^&]*/', '', $qs);
        header('Location: ' . $prefix . (trim($qs, '&') !== '' ? '?' . trim($qs, '&') : ''), true, 301);
        exit;
    }
    $trailing = $rel === '' || substr($rel, -1) === '/';
    $segs = [];
    foreach (explode('/', str_replace('\\', '/', $rel)) as $i => $seg) {
        if ($seg === '' || $seg === '.') continue;
        // Fichiers cachés (.env, .git…) jamais servis, sauf /.well-known/ (App Links, Universal Links…)
        $hiddenOk = $seg === '.well-known' && !$segs;
        if (!valid_name($seg) || ($seg[0] === '.' && !$hiddenOk)) $notFound();
        $segs[] = $seg;
    }
    $relPath = implode('/', $segs);
    try {
        $abs = abs_path(user_root(['folder' => $site['folder']]), ltrim($site['path'] . '/' . $relPath, '/'));
    } catch (RuntimeException $e) { $notFound(); }

    $ownerRoot = user_root(['folder' => $site['folder']]);
    $serve = function (string $file, int $status = 200) use ($site, $ownerRoot) {
        if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), SITE_SERVER_EXT, true)) site_server_code_page(basename($file));
        // Fichier d'un site suspendu publié dans un sous-dossier de ce site : jamais servi par ce site parent.
        // (Ce site suspendu est refusé plus haut ; un site suspendu qui CONTIENT ce site ne le coupe pas.)
        if (site_blocked_containing((int)$site['user_id'], ltrim(substr($file, strlen($ownerRoot)), '/'))) {
            site_page(403, 'Contenu suspendu', 'Ce contenu a été suspendu par l’administration.');
        }
        site_send($site, $file, $status);
    };

    if (is_dir($abs)) {
        if (!$trailing) {
            $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
            $qs = trim((string)preg_replace('/(^|&)(n|p)=[^&]*/', '', $qs), '&');
            header('Location: ' . $prefix . url_path($relPath) . '/' . ($qs !== '' ? '?' . $qs : ''), true, 301);
            exit;
        }
        foreach (['index.html', 'index.htm'] as $idx) if (is_file($abs . '/' . $idx)) $serve($abs . '/' . $idx);
        if (is_file($abs . '/index.php')) site_server_code_page('index.php');
    } elseif (is_file($abs)) {
        $serve($abs);
    } else {
        $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
        // Adresses propres : /contact → contact.html
        if ($ext === '' && $relPath !== '' && is_file($abs . '.html')) $serve($abs . '.html');
        // Application monopage : toute page inconnue → index.html
        if ($site['spa'] && ($ext === '' || $ext === 'html' || $ext === 'htm') && is_file($base . '/index.html')) $serve($base . '/index.html');
    }
    if (is_file($base . '/404.html')) $serve($base . '/404.html', 404);
    if ($relPath === '') {
        site_page(404, 'Page d’accueil manquante', 'Ce site ne contient pas encore de fichier index.html.',
            '<small>Propriétaire du site : ajoutez un fichier <b>index.html</b> à la racine du site.</small>');
    }
    $notFound();
}

<?php
/** Racine de stockage d'un utilisateur. */
function user_root(array $u): string {
    $dir = cfg('storage_dir') . '/' . $u['folder'];
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    return $dir;
}

function valid_name(string $name): bool {
    if ($name === '' || $name === '.' || $name === '..') return false;
    if (!mb_check_encoding($name, 'UTF-8')) return false;
    if (mb_strlen($name) > 180) return false;
    if (preg_match('#[/\\\\\x00-\x1F<>:"|?*]#u', $name)) return false;
    if ($name[0] === '.' && (preg_match('/^\.ht/i', $name) || is_zip_temp($name))) return false; // .htaccess…, temporaires de l'extraction ZIP
    if (rtrim($name, ' .') !== $name) return false;
    return true;
}

/** Normalise un chemin relatif ("a/b/c"), lance une exception si invalide. */
function clean_rel(?string $rel): string {
    $rel = str_replace('\\', '/', (string)$rel);
    $parts = [];
    foreach (explode('/', $rel) as $seg) {
        if ($seg === '' || $seg === '.') continue;
        if (!valid_name($seg)) throw new RuntimeException('Chemin invalide.');
        $parts[] = $seg;
    }
    return implode('/', $parts);
}

/** Chemin absolu sécurisé à l'intérieur de la racine. */
function abs_path(string $root, string $rel): string {
    $rel = clean_rel($rel);
    $path = $root . ($rel === '' ? '' : '/' . $rel);
    // Vérifie qu'aucun lien symbolique ne sort de la racine
    $realRoot = realpath($root);
    $check = $path;
    while (!file_exists($check) && $check !== $root) $check = dirname($check);
    $real = realpath($check);
    if ($real === false || ($real !== $realRoot && strpos($real, $realRoot . DIRECTORY_SEPARATOR) !== 0)) {
        throw new RuntimeException('Accès refusé.');
    }
    return $path;
}

function dir_size(string $dir): int {
    if (!is_dir($dir)) return is_file($dir) ? (int)filesize($dir) : 0;
    $size = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $size += $f->getSize();
    return $size;
}

function dir_count(string $dir): array {
    $files = 0; $dirs = 0;
    if (!is_dir($dir)) return [0, 0];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) { $f->isDir() ? $dirs++ : $files++; }
    return [$files, $dirs];
}

function user_usage(array $u): int {
    $used = dir_size(user_root($u));
    if (setting('trash_counts_quota', '1') === '1') $used += trash_size($u);
    return $used;
}

function rm_rf(string $path): void {
    if (is_link($path) || is_file($path)) { unlink($path); return; }
    if (!is_dir($path)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
    rmdir($path);
}

function list_dir(string $abs): array {
    $items = [];
    foreach (new DirectoryIterator($abs) as $f) {
        if ($f->isDot()) continue;
        $name = $f->getFilename();
        if (preg_match('/^\.ht/i', $name) || is_zip_temp($name)) continue;
        $isDir = $f->isDir();
        $items[] = [
            'name'  => $name,
            'dir'   => $isDir,
            'size'  => $isDir ? null : $f->getSize(),
            'mtime' => $f->getMTime(),
            'ext'   => $isDir ? '' : strtolower($f->getExtension()),
        ];
    }
    usort($items, fn($a, $b) => [$b['dir'], mb_strtolower($a['name'])] <=> [$a['dir'], mb_strtolower($b['name'])]);
    return $items;
}

function unique_name(string $dir, string $name): string {
    if (!file_exists($dir . '/' . $name)) return $name;
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    $base = $ext !== '' ? substr($name, 0, -strlen($ext) - 1) : $name;
    for ($i = 1; ; $i++) {
        $cand = $base . ' (' . $i . ')' . ($ext !== '' ? '.' . $ext : '');
        if (!file_exists($dir . '/' . $cand)) return $cand;
    }
}

function is_text_ext(string $ext): bool {
    return in_array($ext, ['txt','md','json','xml','yml','yaml','csv','tsv','html','htm','css','scss','less','js','mjs','ts','jsx','tsx','map','svg','webmanifest',
        'php','py','java','kt','kts','swift','dart','gradle','properties','ini','env','sh','bat','sql','log','plist','conf','cfg','toml','vue',
        'c','h','cpp','m','rb','go','rs','gitignore'], true);
}

function mime_of(string $path): string {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $map = [
        'apk' => 'application/vnd.android.package-archive', 'aab' => 'application/octet-stream', 'ipa' => 'application/octet-stream',
        'html' => 'text/html', 'htm' => 'text/html', 'xhtml' => 'application/xhtml+xml',
        'css' => 'text/css', 'js' => 'text/javascript', 'mjs' => 'text/javascript', 'map' => 'application/json',
        'json' => 'application/json', 'webmanifest' => 'application/manifest+json', 'xml' => 'application/xml',
        'txt' => 'text/plain', 'md' => 'text/plain', 'csv' => 'text/csv', 'yml' => 'text/plain', 'yaml' => 'text/plain',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4',
        'pdf' => 'application/pdf', 'wasm' => 'application/wasm',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
    ];
    if (isset($map[$ext])) return $map[$ext];
    if (function_exists('mime_content_type')) { $m = @mime_content_type($path); if ($m) return $m; }
    return 'application/octet-stream';
}

/** Types sûrs à afficher dans le navigateur (le reste est forcé en téléchargement). */
function inline_safe(string $mime): bool {
    return (bool)preg_match('#^(image/(png|jpe?g|gif|webp|avif|bmp|x-icon)|video/|audio/|application/pdf|text/plain)#', $mime);
}

/** Types affichables en "lecture directe" (le reste est téléchargé). */
function raw_viewable(string $mime): bool {
    return (bool)preg_match('#^(text/|image/|video/|audio/|font/|application/(json|manifest\+json|xml|xhtml\+xml|pdf|wasm))#', $mime);
}

/** Contenu pouvant exécuter du script s'il est ouvert comme page (HTML, SVG, XML…). */
function is_active_content(string $mime): bool {
    return (bool)preg_match('#^(text/(html|xml|xsl)|image/svg\+xml|application/(xhtml\+xml|xml|xslt\+xml|[a-z0-9.-]+\+xml))#i', $mime);
}

/**
 * Envoie un fichier avec support des requêtes partielles (Range).
 * $mode : true|'download' = téléchargement forcé ; false|'inline' = affichage des types sûrs ;
 *         'raw' = lecture directe (JSON, HTML, images…) pour navigateur / WebView / application.
 */
function send_file(string $path, $mode, ?string $name = null): void {
    if ($mode === true) $mode = 'download';
    if ($mode === false) $mode = 'inline';
    if (!is_file($path)) { http_response_code(404); exit('Fichier introuvable.'); }
    $name = $name ?? basename($path);
    $size = filesize($path);
    $mime = mime_of($path);
    $mtime = filemtime($path);
    while (ob_get_level()) ob_end_clean();
    header('X-Content-Type-Options: nosniff');

    if ($mode === 'raw') {
        // Jamais de service worker depuis une lecture directe : l'adresse est partagée par tous les liens
        // (et tous les sites) du domaine, un service worker pourrait les intercepter.
        if (service_worker_refused()) { http_response_code(404); exit('Fichier introuvable.'); }
        $inline = raw_viewable($mime);
        $ctype = $mime . (preg_match('#^text/|json|xml|javascript#', $mime) ? '; charset=utf-8' : '');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Expose-Headers: Content-Length, Content-Range, ETag');
        header('Cache-Control: public, max-age=60');
        // HTML/SVG sur le domaine du panneau : isolé (sandbox) pour protéger les sessions.
        if (is_active_content($mime) && !on_content_host()) {
            header('Content-Security-Policy: sandbox allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox allow-modals allow-downloads allow-presentation');
        }
        $etag = '"' . dechex($mtime) . '-' . dechex($size) . '"';
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    } else {
        $inline = $mode === 'inline' && inline_safe($mime);
        // Le lecteur PDF des navigateurs ne s'affiche pas dans un document « sandbox » : pas de CSP pour un PDF affiché.
        if (!($inline && $mime === 'application/pdf')) {
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
        }
        $risky = (bool)preg_match('#^(text/|image/svg|application/(xhtml|javascript|xml))#', $mime);
        $ctype = $inline ? $mime : ($risky ? 'application/octet-stream' : $mime);
        $etag = '"' . dechex($mtime) . '-' . dechex($size) . ($inline ? 'i' : 'd') . '"';
        header('Cache-Control: private, no-cache');
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    }
    header('Content-Type: ' . $ctype);
    $disp = $inline ? 'inline' : 'attachment';
    $ascii = preg_replace('/[^\x20-\x7E]|["\\\\]/', '_', $name);
    header("Content-Disposition: $disp; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($name));
    header('Accept-Ranges: bytes');
    output_file($path, (int)$size);
}

/** Envoie le contenu d'un fichier (requêtes partielles Range, HEAD) puis termine. */
function output_file(string $path, int $size): void {
    $start = 0; $end = $size - 1;
    if ($size > 0 && isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); }
        else { $start = (int)$m[1]; if ($m[2] !== '') $end = min((int)$m[2], $size - 1); }
        if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . max(0, $end - $start + 1));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD' || $size === 0) exit;
    $fp = fopen($path, 'rb');
    fseek($fp, $start);
    $left = $end - $start + 1;
    if (function_exists('set_time_limit')) @set_time_limit(0); // fonction parfois désactivée par l'hébergeur
    while ($left > 0 && !feof($fp)) {
        $chunk = fread($fp, (int)min(1024 * 256, $left));
        echo $chunk; flush();
        $left -= strlen($chunk);
    }
    fclose($fp);
    exit;
}

/** Membre propriétaire d'un chemin absolu de l'espace de stockage : [identifiant, chemin relatif], ou null. */
function storage_owner_of(string $abs): ?array {
    $store = realpath(cfg('storage_dir'));
    $real = realpath($abs);
    if ($store === false || $real === false) return null;
    $store = rtrim(str_replace('\\', '/', $store), '/');
    $real = str_replace('\\', '/', $real);
    if (strpos($real, $store . '/') !== 0) return null;
    $parts = explode('/', substr($real, strlen($store) + 1), 2);
    $st = db()->prepare('SELECT id FROM users WHERE folder = ?');
    $st->execute([$parts[0]]);
    $id = $st->fetchColumn();
    return $id === false ? null : [(int)$id, $parts[1] ?? ''];
}

/**
 * Envoie un dossier compressé en ZIP.
 * Sauf $withBlocked (téléchargement par le propriétaire ou le personnel, connectés), le contenu des
 * sites suspendus par l'administration n'est jamais inclus : un lien de partage public ne le diffuse pas.
 */
function send_zip(string $dir, string $name, bool $withBlocked = false): void {
    if (!class_exists('ZipArchive')) { http_response_code(500); exit('ZIP non disponible sur ce serveur.'); }
    $skip = []; // dossiers de sites suspendus, relatifs à $dir
    if (!$withBlocked && ($own = storage_owner_of($dir))) {
        [$uid, $rel] = $own;
        if (site_blocked_containing($uid, $rel)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            exit('403 - Ce contenu a été suspendu par l’administration.');
        }
        foreach (sites_blocked_of($uid) as $b) {
            $p = (string)$b['path'];
            if ($rel === '') $skip[] = $p;
            elseif (strpos($p, $rel . '/') === 0) $skip[] = substr($p, strlen($rel) + 1);
        }
    }
    if (function_exists('set_time_limit')) @set_time_limit(0); // fonction parfois désactivée par l'hébergeur
    $tmp = tempnam(sys_get_temp_dir(), 'yzip');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $base = strlen(rtrim($dir, '/')) + 1;
    $inner = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
    // Un dossier écarté n'est pas parcouru (ni lui, ni son contenu) : sites suspendus, restes d'un import ZIP interrompu.
    $inner = new RecursiveCallbackFilterIterator($inner, fn($f) => !is_zip_temp($f->getFilename())
        && !($skip && in_array(str_replace('\\', '/', substr($f->getPathname(), $base)), $skip, true)));
    $it = new RecursiveIteratorIterator($inner, RecursiveIteratorIterator::SELF_FIRST);
    $zip->addEmptyDir($name);
    foreach ($it as $f) {
        $local = $name . '/' . substr($f->getPathname(), $base);
        $f->isDir() ? $zip->addEmptyDir($local) : $zip->addFile($f->getPathname(), $local);
    }
    $zip->close();
    register_shutdown_function(fn() => @unlink($tmp));
    send_file($tmp, true, $name . '.zip');
}

/** Met à jour les liens partagés après renommage / déplacement. */
function shares_moved(int $uid, string $old, string $new): void {
    $st = db()->prepare('SELECT id, path FROM shares WHERE user_id = ?');
    $st->execute([$uid]);
    $up = db()->prepare('UPDATE shares SET path = ? WHERE id = ?');
    foreach ($st->fetchAll() as $r) {
        if ($r['path'] !== $old && strpos($r['path'], $old . '/') !== 0) continue;
        $up->execute([$new . substr($r['path'], strlen($old)), $r['id']]);
    }
}

/** Supprime les liens de $rel et de son contenu ; avec $root, seulement ceux dont le chemin n'existe plus. */
function shares_deleted(int $uid, string $rel, ?string $root = null): void {
    $st = db()->prepare('SELECT id, path FROM shares WHERE user_id = ?');
    $st->execute([$uid]);
    $del = db()->prepare('DELETE FROM shares WHERE id = ?');
    foreach ($st->fetchAll() as $r) {
        if ($r['path'] !== $rel && strpos($r['path'], $rel . '/') !== 0) continue;
        if ($root !== null && file_exists($root . '/' . $r['path'])) continue;
        $del->execute([$r['id']]);
    }
}

/* ===================== Corbeille ===================== */

function trash_enabled(): bool { return setting('trash_enabled', '1') === '1'; }

function trash_dir(array $u): string {
    $d = cfg('storage_dir') . '/.trash/' . $u['folder'];
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}

function trash_size(array $u): int {
    $st = db()->prepare('SELECT COALESCE(SUM(size), 0) FROM trash WHERE user_id = ?');
    $st->execute([$u['id']]);
    return (int)$st->fetchColumn();
}

/** Déplace un élément vers la corbeille (ou le supprime si la corbeille est désactivée). */
function trash_put(array $owner, string $rel, ?int $by = null): void {
    $abs = abs_path(user_root($owner), $rel);
    if (!file_exists($abs)) return;
    if (!trash_enabled()) { rm_rf($abs); return; }
    $stored = bin2hex(random_bytes(12));
    $size = dir_size($abs);
    $isDir = is_dir($abs) ? 1 : 0;
    if (!@rename($abs, trash_dir($owner) . '/' . $stored)) throw new RuntimeException('Impossible de déplacer vers la corbeille.');
    db()->prepare('INSERT INTO trash(user_id, original_path, name, is_dir, size, stored_name, deleted_by) VALUES(?,?,?,?,?,?,?)')
        ->execute([$owner['id'], $rel, basename($rel), $isDir, $size, $stored, $by]);
}

function trash_item(array $owner, int $id): ?array {
    $st = db()->prepare('SELECT * FROM trash WHERE id = ? AND user_id = ?');
    $st->execute([$id, $owner['id']]);
    return $st->fetch() ?: null;
}

/** Restaure un élément à son emplacement d'origine (renomme en cas de conflit). Retourne le chemin final. */
function trash_restore(array $owner, int $id): string {
    $it = trash_item($owner, $id);
    if (!$it) throw new RuntimeException('Élément introuvable dans la corbeille.');
    $src = trash_dir($owner) . '/' . $it['stored_name'];
    if (!file_exists($src)) {
        db()->prepare('DELETE FROM trash WHERE id = ?')->execute([$id]);
        throw new RuntimeException('Le contenu de cet élément a disparu du disque.');
    }
    if (setting('trash_counts_quota', '1') !== '1' && user_usage($owner) + (int)$it['size'] > user_quota($owner)) {
        throw new RuntimeException('Espace insuffisant pour restaurer « ' . $it['name'] . ' ».');
    }
    $root = user_root($owner);
    $parent = dirname($it['original_path']) === '.' ? '' : dirname($it['original_path']);
    $parentAbs = abs_path($root, $parent);
    if (!is_dir($parentAbs)) mkdir($parentAbs, 0750, true);
    $name = unique_name($parentAbs, $it['name']);
    rename($src, $parentAbs . '/' . $name);
    db()->prepare('DELETE FROM trash WHERE id = ?')->execute([$id]);
    return ltrim($parent . '/' . $name, '/');
}

function trash_purge_item(array $owner, array $it): void {
    rm_rf(trash_dir($owner) . '/' . $it['stored_name']);
    db()->prepare('DELETE FROM trash WHERE id = ?')->execute([$it['id']]);
}

/** Supprime définitivement les éléments plus anciens que le délai réglé (tous les membres). */
function trash_autopurge(): int {
    $days = max(1, (int)setting('trash_days', '30'));
    $st = db()->prepare('SELECT t.*, u.folder FROM trash t JOIN users u ON u.id = t.user_id WHERE t.deleted_at < ?');
    $st->execute([db_time(-$days * 86400)]);
    $n = 0;
    foreach ($st->fetchAll() as $it) { trash_purge_item(['folder' => $it['folder'], 'id' => $it['user_id']], $it); $n++; }
    return $n;
}

/* ===================== Copie ===================== */

function copy_rec(string $src, string $dst): void {
    if (is_dir($src)) {
        mkdir($dst, 0750, true);
        foreach (new FilesystemIterator($src) as $f) copy_rec($f->getPathname(), $dst . '/' . $f->getFilename());
    } else {
        if (!copy($src, $dst)) throw new RuntimeException('Copie impossible : ' . basename($src));
    }
}

/** Nom de copie : "photo (copie).png", "photo (copie 2).png"… */
function copy_name(string $dir, string $name): string {
    if (!file_exists($dir . '/' . $name)) return $name;
    $ext = pathinfo($name, PATHINFO_EXTENSION);
    $isFile = is_file($dir . '/' . $name) && $ext !== '';
    $base = $isFile ? substr($name, 0, -strlen($ext) - 1) : $name;
    for ($i = 1; ; $i++) {
        $cand = $base . ' (copie' . ($i > 1 ? ' ' . $i : '') . ')' . ($isFile ? '.' . $ext : '');
        if (!file_exists($dir . '/' . $cand)) return $cand;
    }
}

/* ===================== Recherche ===================== */

function search_files(string $root, string $q, int $limit = 200): array {
    $q = mb_strtolower(trim($q));
    $out = [];
    if ($q === '') return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $name = $f->getFilename();
        if (preg_match('/^\.ht/i', $name) || is_zip_temp($name)) continue;
        if (mb_strpos(mb_strtolower($name), $q) === false) continue;
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        $isDir = $f->isDir();
        $out[] = ['name' => $name, 'path' => $rel, 'dir' => $isDir, 'size' => $isDir ? null : $f->getSize(),
                  'mtime' => $f->getMTime(), 'ext' => $isDir ? '' : strtolower($f->getExtension())];
        if (count($out) >= $limit) break;
    }
    return $out;
}

/* ===================== Extraction ZIP ===================== */

/** Nom d'un élément temporaire de l'extraction : dossier « .yzip-… » ou archive en cours d'import « .yzip-in-….zip ». */
function zip_temp_name(bool $archive = false): string {
    return '.yzip-' . ($archive ? 'in-' : '') . bin2hex(random_bytes(6)) . ($archive ? '.zip' : '');
}

function is_zip_temp(string $name): bool {
    return (bool)preg_match('/^\.yzip-(in-[0-9a-f]{12}\.zip|[0-9a-f]{12})$/', $name);
}

/**
 * Supprime les éléments temporaires d'extraction laissés dans $dirAbs par un import interrompu
 * (processus arrêté par l'hébergeur) : seulement ceux de plus de 6 heures, pour ne pas gêner un import en cours.
 */
function zip_temp_cleanup(string $dirAbs, string $except = ''): void {
    foreach (is_dir($dirAbs) ? (scandir($dirAbs) ?: []) : [] as $n) {
        if (!is_zip_temp($n)) continue;
        $p = $dirAbs . '/' . $n;
        if ($p === $except || is_link($p) || @filemtime($p) > time() - 6 * 3600) continue;
        try { rm_rf($p); } catch (Throwable $e) {}
    }
}

/**
 * Extrait une archive ZIP dans un dossier de l'espace du membre, sans jamais en sortir.
 * - noms invalides, fichiers .htaccess, __MACOSX…, entrées en conflit (« a » fichier et « a/b.txt ») ignorés ;
 * - $strip : retire le dossier racine unique (« mon-site/index.html » → « index.html ») ;
 * - les fichiers existants sont remplacés (mise à jour d'un site) ;
 * - quota vérifié avant ; chaque fichier est d'abord décompressé dans un dossier temporaire et contrôlé
 *   (taille réelle et CRC) : une archive piégée ou endommagée ne modifie rien ;
 * - $ignoreBytes : octets à ne pas compter dans l'espace utilisé (l'archive elle-même, quand elle
 *   vient d'être envoyée dans l'espace et sera supprimée après l'extraction) ;
 * - $wipe : « Tout remplacer », éléments de la destination (chemins depuis la racine de l'espace) à
 *   effacer avant d'extraire. Ils ne sont effacés ($onWipe, sinon corbeille) qu'APRÈS le contrôle du
 *   quota et la décompression complète : si l'archive ne tient pas ou est endommagée, rien n'est touché.
 * Retourne ['files' => n, 'dirs' => n, 'bytes' => n, 'skipped' => [noms…]].
 */
function zip_extract(array $owner, string $zipAbs, string $destRel, bool $strip = true, int $ignoreBytes = 0, array $wipe = [], ?callable $onWipe = null): array {
    if (!class_exists('ZipArchive')) throw new RuntimeException('L’extraction des fichiers ZIP n’est pas disponible sur ce serveur (extension « zip » de PHP).');
    $zip = new ZipArchive();
    if ($zip->open($zipAbs) !== true) throw new RuntimeException('Archive ZIP illisible ou endommagée.');
    try {
        $n = $zip->numFiles;
        if ($n > 5000) throw new RuntimeException('Archive trop grande : 5 000 fichiers au maximum.');
        $entries = []; $skipped = [];
        for ($i = 0; $i < $n; $i++) {
            $st = $zip->statIndex($i);
            if (!$st) continue;
            $raw = str_replace('\\', '/', (string)$st['name']);
            $isDir = substr($raw, -1) === '/';
            $parts = array_values(array_filter(explode('/', $raw), fn($p) => $p !== '' && $p !== '.'));
            if (!$parts || $parts[0] === '__MACOSX' || in_array(end($parts), ['.DS_Store', 'Thumbs.db', 'desktop.ini'], true)) continue;
            $ok = true;
            foreach ($parts as $p) if (!valid_name($p)) { $ok = false; break; }
            if (!$ok) { $skipped[] = $raw; continue; }
            $entries[] = ['i' => $i, 'parts' => $parts, 'dir' => $isDir, 'size' => (int)$st['size'], 'crc' => isset($st['crc']) ? (int)$st['crc'] : null];
        }
        // Dossier racine unique → contenu remonté d'un niveau
        if ($strip && $entries) {
            $first = $entries[0]['parts'][0];
            $single = true;
            foreach ($entries as $e) {
                if ($e['parts'][0] !== $first || (!$e['dir'] && count($e['parts']) === 1)) { $single = false; break; }
            }
            if ($single) {
                $tmp = [];
                foreach ($entries as $e) { array_shift($e['parts']); if ($e['parts']) $tmp[] = $e; }
                $entries = $tmp;
            }
        }
        $root = user_root($owner);
        $destRel = clean_rel($destRel);
        $destAbs = abs_path($root, $destRel);
        if (file_exists($destAbs) && !is_dir($destAbs)) throw new RuntimeException('La destination n’est pas un dossier.');
        // Une seule écriture par fichier cible : si l'archive contient plusieurs entrées du même nom, seule
        // la dernière compte. Sans getStreamIndex() (PHP < 8.2), getStream(nom) lit la PREMIÈRE entrée de ce
        // nom : c'est alors elle qui est gardée (sinon taille et CRC ne correspondraient pas).
        $byIndex = method_exists($zip, 'getStreamIndex');
        $dirEntries = []; $fileEntries = [];
        foreach ($entries as $e) {
            if ($e['dir']) { $dirEntries[] = $e; continue; }
            $k = implode('/', $e['parts']);
            if (!$byIndex && isset($fileEntries[$k])) continue;
            $fileEntries[$k] = $e;
        }
        // Éléments à effacer (« Tout remplacer ») : sous la destination, sans doublon ni imbrication.
        $wipeList = []; $wipeBytes = 0;
        $inWipe = function (string $rel) use (&$wipeList): bool {
            foreach ($wipeList as $w) if ($rel === $w || strpos($rel, $w . '/') === 0) return true;
            return false;
        };
        $cands = array_values(array_unique(array_map(fn($w) => clean_rel((string)$w), $wipe)));
        usort($cands, fn($a, $b) => strlen($a) <=> strlen($b));
        foreach ($cands as $w) {
            if ($w === '' || $w === $destRel || ($destRel !== '' && strpos($w, $destRel . '/') !== 0)) {
                throw new RuntimeException('Seul le contenu du dossier de destination peut être remplacé.');
            }
            if ($inWipe($w)) continue;
            $wa = abs_path($root, $w);
            if (!file_exists($wa)) continue;
            $wipeList[] = $w;
            $wipeBytes += dir_size($wa);
        }
        // Quota : taille décompressée annoncée, moins les fichiers remplacés (chaque cible comptée une fois ;
        // un fichier effacé par « Tout remplacer » n'est pas « remplacé » : il part à la corbeille).
        $need = 0; $needUpdate = 0; // $needUpdate : ce qu'il faudrait avec « Mettre à jour » (sans rien effacer)
        foreach ($fileEntries as $rel => $e) {
            $t = $destAbs . '/' . $rel;
            $old = is_file($t) ? (int)filesize($t) : 0;
            $need += $e['size'] - ($inWipe(ltrim($destRel . '/' . $rel, '/')) ? 0 : $old);
            $needUpdate += $e['size'] - $old;
        }
        // Les éléments effacés libèrent de la place sauf s'ils vont dans une corbeille comptée dans l'espace.
        $trashCounts = trash_enabled() && setting('trash_counts_quota', '1') === '1';
        $freed = $trashCounts ? 0 : $wipeBytes;
        $free = user_quota($owner) - (user_usage($owner) - max(0, $ignoreBytes) - $freed);
        if ($need > $free) {
            // « Tout remplacer » : conseils proposés seulement s'ils suffiraient à faire tenir l'archive.
            $tips = [];
            if ($wipeList && $trashCounts && $wipeBytes > 0) {
                if ($needUpdate <= $free) $tips[] = 'choisissez plutôt « Mettre à jour »';
                if ($need <= $free + trash_size($owner)) $tips[] = 'videz d’abord la corbeille';
            }
            throw new RuntimeException('Espace insuffisant : l’archive décompressée fait ' . human_size(max(0, $need)) . ', il reste ' . human_size(max(0, $free)) . '.'
                . ($wipeList ? ' Rien n’a été modifié.' : '')
                . ($tips ? ' Les anciens fichiers iraient dans la corbeille, qui compte dans votre espace : ' . implode(', ou ', $tips) . '.' : ''));
        }
        // 1) Décompression dans un dossier temporaire, avec contrôle de chaque fichier (taille et CRC) :
        //    une archive endommagée ne modifie rien, même avec « Tout remplacer ».
        $made = !is_dir($destAbs);
        if ($made) mkdir($destAbs, 0750, true);
        zip_temp_cleanup($destAbs, $zipAbs); // restes d'un import interrompu
        $stage = $destAbs . '/' . zip_temp_name();
        mkdir($stage, 0700);
        // Erreur fatale (délai, mémoire) : le finally ne s'exécute pas, mais les fonctions d'arrêt si.
        register_shutdown_function(function () use ($stage) { if (is_dir($stage)) rm_rf($stage); });
        $files = 0; $dirs = 0; $bytes = 0; $ok = false;
        try {
            foreach ($fileEntries as $rel => $e) {
                $rel = (string)$rel;
                $sp = $stage . '/' . $rel;
                // Conflit fichier/dossier dans l'archive (« a » et « a/b.txt ») : l'entrée en conflit est ignorée.
                $pd = dirname($sp);
                if (is_dir($sp) || (!is_dir($pd) && !@mkdir($pd, 0700, true))) {
                    $skipped[] = $rel; unset($fileEntries[$rel]); continue;
                }
                $in = $byIndex ? $zip->getStreamIndex($e['i']) : $zip->getStream((string)$zip->getNameIndex($e['i']));
                $copied = false;
                if ($in) {
                    $out = fopen($sp, 'wb');
                    // Erreur de lecture (CRC, flux tronqué) : gérée juste après, sans avertissement PHP.
                    $copied = $out ? @stream_copy_to_stream($in, $out, $e['size'] + 1) : false;
                    @fclose($in); if ($out) fclose($out);
                }
                if ($copied === false || $copied !== $e['size']
                    || ($e['crc'] !== null && hash_file('crc32b', $sp) !== sprintf('%08x', $e['crc'] & 0xffffffff))) {
                    throw new RuntimeException('Archive endommagée : « ' . $rel . ' » est illisible. Rien n’a été modifié.');
                }
            }
            if ($wipeList && !$fileEntries) {
                throw new RuntimeException('L’archive ne contient aucun fichier à importer. Rien n’a été modifié.');
            }
            // 2) L'archive est saine et tient dans l'espace : l'ancien contenu peut partir.
            foreach ($wipeList as $w) {
                if ($onWipe) $onWipe($w); else trash_put($owner, $w);
            }
            // 3) Mise en place des dossiers puis des fichiers (simples déplacements).
            foreach ($dirEntries as $e) {
                $rel = implode('/', $e['parts']);
                $target = $destAbs . '/' . $rel;
                if (is_dir($target)) continue;
                if (file_exists($target)) { $skipped[] = $rel; continue; }
                abs_path($root, ltrim($destRel . '/' . $rel, '/')); // aucun lien symbolique ne doit faire sortir de l'espace
                if (!@mkdir($target, 0750, true)) { $skipped[] = $rel; continue; } // un fichier occupe le chemin
                $dirs++;
            }
            foreach ($fileEntries as $rel => $e) {
                $rel = (string)$rel;
                $target = $destAbs . '/' . $rel;
                $parent = dirname($target);
                if (!is_dir($parent)) {
                    if (file_exists($parent)) { $skipped[] = $rel; continue; }
                    abs_path($root, ltrim($destRel . '/' . dirname($rel), '/'));
                    if (!@mkdir($parent, 0750, true)) { $skipped[] = $rel; continue; }
                }
                if (is_dir($target)) { $skipped[] = $rel; continue; }
                abs_path($root, ltrim($destRel . '/' . $rel, '/')); // aucun lien symbolique ne doit faire sortir de l'espace
                if (!rename($stage . '/' . $rel, $target)) { $skipped[] = $rel; continue; }
                @chmod($target, 0640);
                $files++; $bytes += $e['size'];
            }
            $ok = true;
        } finally {
            rm_rf($stage);
            if (!$ok && $made && is_dir($destAbs) && count(scandir($destAbs)) <= 2) @rmdir($destAbs);
        }
        return ['files' => $files, 'dirs' => $dirs, 'bytes' => $bytes, 'skipped' => array_slice($skipped, 0, 50)];
    } finally {
        $zip->close();
    }
}

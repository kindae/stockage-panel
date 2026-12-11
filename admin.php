<?php
require __DIR__ . '/inc/bootstrap.php';
$me = require_staff();

/** Le modérateur ne gère que les membres simples ; l'admin gère tout le monde sauf lui-même pour rôle/suppression. */
function can_manage(array $me, array $target): bool {
    if ($me['role'] === 'admin') return true;
    return $target['role'] === 'user';
}
function find_user(int $id): ?array {
    $st = db()->prepare('SELECT * FROM users WHERE id = ?'); $st->execute([$id]); return $st->fetch() ?: null;
}

/** Domaine saisi par l'administrateur, sans « https:// », « *. », chemin ni point final. */
function admin_clean_host(string $h): string {
    $h = strtolower(trim($h));
    $h = (string)preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $h);
    $h = (string)preg_replace('#[/?\#].*$#', '', $h);
    $h = (string)preg_replace('#^(\*\.)+#', '', $h);
    return rtrim($h, '.');
}
function admin_host_only(string $h): string { return (string)preg_replace('/:\d+$/', '', strtolower(trim($h))); }

/** Libellé français, icône et famille (couleur) d'une action du journal. Action inconnue : nom brut. */
function admin_log_meta(string $action): array {
    static $map = [
        'login' => ['Connexion', 'key', 'auth'],
        'logout' => ['Déconnexion', 'log-out', 'auth'],
        'login_fail' => ['Échec de connexion', 'alert', 'danger'],
        'register' => ['Inscription', 'user-plus', 'ok'],
        'setup' => ['Installation', 'rocket', 'ok'],
        'usage' => ['Choix de l’usage', 'layers', 'auth'],
        'usage_mode' => ['Choix de l’usage', 'layers', 'auth'],
        'password_change' => ['Changement de mot de passe', 'lock', 'auth'],
        'password_reset' => ['Mot de passe réinitialisé', 'lock', 'admin'],
        'password_reset_email' => ['Mot de passe réinitialisé par e-mail', 'lock', 'auth'],
        'reset_request' => ['Demande de nouveau mot de passe', 'mail', 'auth'],
        'upload' => ['Envoi de fichier', 'upload', 'file'],
        'mkdir' => ['Création d’un dossier', 'folder-plus', 'file'],
        'rename' => ['Renommage', 'edit', 'file'],
        'move' => ['Déplacement', 'move', 'file'],
        'copy' => ['Copie', 'copy', 'file'],
        'edit' => ['Modification d’un fichier', 'edit', 'file'],
        'unzip' => ['Extraction d’une archive', 'archive', 'file'],
        'extract' => ['Extraction d’une archive', 'archive', 'file'],
        'zip' => ['Création d’une archive', 'archive', 'file'],
        'trash' => ['Mise à la corbeille', 'trash', 'file'],
        'restore' => ['Restauration', 'restore', 'file'],
        'delete' => ['Suppression définitive', 'trash', 'danger'],
        'purge' => ['Suppression définitive', 'trash', 'danger'],
        'empty_trash' => ['Corbeille vidée', 'trash', 'danger'],
        'share' => ['Création d’un lien de partage', 'link', 'share'],
        'share_options' => ['Réglages d’un lien de partage', 'link', 'share'],
        'unshare' => ['Suppression d’un lien de partage', 'link', 'share'],
        'share_pw_fail' => ['Mot de passe de lien incorrect', 'lock', 'danger'],
        'site_create' => ['Création d’un site', 'globe', 'site'],
        'site_update' => ['Modification d’un site', 'globe', 'site'],
        'site_delete' => ['Suppression d’un site', 'globe', 'danger'],
        'site_block' => ['Suspension d’un site', 'pause', 'admin'],
        'site_unblock' => ['Rétablissement d’un site', 'play', 'admin'],
        'code' => ['Nouveau code d’inscription', 'key', 'admin'],
        'invite_create' => ['Création d’un code d’invitation', 'tag', 'admin'],
        'invite_toggle' => ['Code d’invitation activé ou désactivé', 'tag', 'admin'],
        'invite_delete' => ['Suppression d’un code d’invitation', 'tag', 'admin'],
        'settings' => ['Paramètres modifiés', 'settings', 'admin'],
        'quota' => ['Quota modifié', 'hard-drive', 'admin'],
        'toggle' => ['Compte suspendu ou réactivé', 'power', 'admin'],
        'role' => ['Rôle modifié', 'shield', 'admin'],
        'create_user' => ['Création d’un compte', 'user-plus', 'admin'],
        'delete_user' => ['Suppression d’un compte', 'user', 'danger'],
    ];
    return $map[$action] ?? [$action, 'activity', ''];
}

/** Horodatage UTC de la base → timestamp. */
function admin_ts(?string $utc): int { return $utc ? (int)strtotime($utc . ' UTC') : 0; }

/** « à l’instant », « il y a 5 min », « hier à 14:05 », « 3 déc. à 10:00 »… */
function admin_when(int $t): string {
    if ($t <= 0) return '';
    $d = time() - $t;
    if ($d < 60) return 'à l’instant';
    if ($d < 3600) return 'il y a ' . intdiv($d, 60) . ' min';
    if ($d < 6 * 3600) return 'il y a ' . intdiv($d, 3600) . ' h';
    $months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    if (date('Y-m-d', $t) === date('Y-m-d')) return 'aujourd’hui à ' . date('H:i', $t);
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'hier à ' . date('H:i', $t);
    $s = (int)date('j', $t) . ' ' . $months[(int)date('n', $t) - 1];
    return date('Y', $t) === date('Y') ? $s . ' à ' . date('H:i', $t) : $s . ' ' . date('Y', $t);
}

/** « Aujourd’hui », « Hier », « Mardi 3 décembre »… */
function admin_day(int $t): string {
    if (date('Y-m-d', $t) === date('Y-m-d')) return 'Aujourd’hui';
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'Hier';
    $days = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
    $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $s = $days[(int)date('w', $t)] . ' ' . (int)date('j', $t) . ' ' . $months[(int)date('n', $t) - 1];
    return date('Y', $t) === date('Y') ? $s : $s . ' ' . date('Y', $t);
}

/** Badge de l'usage choisi par le membre (colonne users.usage_mode). */
function admin_usage_badge(?string $mode): string {
    switch ((string)$mode) {
        case 'sites': return badge('Sites', 'brand');
        case 'storage': return badge('Stockage', 'info');
        case 'both': return badge('Les deux', 'ok');
        default: return badge('Non choisi');
    }
}

/** Ligne du journal (vue d'ensemble et onglet Journal). */
function admin_log_row(array $l, bool $relative): string {
    [$label, $ic, $tone] = admin_log_meta((string)$l['action']);
    $t = admin_ts($l['created_at']);
    $who = $l['username'] !== null
        ? avatar(['username' => $l['username'], 'display_name' => $l['display_name'] ?: $l['username']], 'sm')
        : '<span class="adm-anon" aria-hidden="true">' . icon('user') . '</span>';
    $name = $l['username'] !== null ? ($l['display_name'] ?: $l['username'])
        : ($l['user_id'] !== null ? 'Compte supprimé' : (in_array($l['action'], ['login_fail', 'share_pw_fail', 'reset_request'], true) ? 'Visiteur' : 'Système'));
    $detail = trim((string)$l['detail']);
    // Choix de l'usage : valeur interne (sites, storage, both) → libellé français
    if (in_array($l['action'], ['usage_mode', 'usage'], true)) {
        $detail = ['sites' => 'Héberger des sites', 'storage' => 'Stocker des fichiers', 'both' => 'Les deux'][$detail] ?? $detail;
    }
    $title = fmt_dt($l['created_at'], 'd/m/Y à H:i') . ($l['ip'] ? ' · IP ' . $l['ip'] : '');
    $search = mb_strtolower($name . ' ' . ($l['username'] !== null ? $l['username'] . ' @' . $l['username'] : '') . ' ' . $label . ' ' . $l['action'] . ' ' . $detail);
    return '<li class="adm-log" data-search="' . e($search) . '">' . $who
        . '<div class="adm-log-body"><div class="adm-log-line"><strong>' . e($name) . '</strong>'
        . '<span class="adm-act' . ($tone !== '' ? ' t-' . e($tone) : '') . '">' . icon($ic) . '<span>' . e($label) . '</span></span></div>'
        . ($detail !== '' ? '<small class="adm-log-detail">' . e($detail) . '</small>' : '')
        . '</div><time class="adm-log-time" datetime="' . e(gmdate('c', $t)) . '" title="' . e($title) . '">'
        . e($relative ? admin_when($t) : date('H:i', $t)) . '</time></li>';
}

/* =====================================================================
 * Actions
 * ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $do = (string)($_POST['do'] ?? '');
    $tab = (string)($_POST['tab'] ?? '');
    try {
        switch ($do) {
        case 'new_code':
            $c = trim((string)($_POST['custom_code'] ?? ''));
            if ($c !== '') {
                if (!preg_match('/^[A-Za-z0-9-]{4,32}$/', $c)) throw new RuntimeException('Code personnalisé : 4 à 32 caractères (lettres, chiffres, tiret).');
                set_setting('registration_code', strtoupper($c));
            } else {
                set_setting('registration_code', random_code());
            }
            log_action('code', 'Nouveau code d’inscription');
            flash('Nouveau code d’inscription généré.');
            break;

        case 'reg_options':
            set_setting('registration_open', !empty($_POST['registration_open']) ? '1' : '0');
            set_setting('rotate_code', !empty($_POST['rotate_code']) ? '1' : '0');
            flash('Options d’inscription enregistrées.');
            break;

        case 'settings': {
            if (!is_admin($me)) throw new RuntimeException('Réservé à l’administrateur.');
            // 1. Vérifications (rien n'est enregistré si une valeur est invalide)
            $q = parse_size_mb((string)($_POST['default_quota'] ?? ''));
            if ($q === null || $q < 1024 * 1024) throw new RuntimeException('Quota par défaut invalide (ex. 200, 500M, 1G).');
            $panel = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
            $ch = strtolower(trim((string)($_POST['content_host'] ?? '')));
            $ch = (string)preg_replace('#^https?://|/.*$#', '', $ch);
            if ($ch !== '' && !preg_match('/^[a-z0-9.-]+(:\d+)?$/', $ch)) throw new RuntimeException('Domaine des contenus invalide (ex. files.yabiso.cloud).');
            if ($ch !== '' && $ch === $panel) throw new RuntimeException('Le domaine des contenus doit être différent du domaine du panneau.');
            $mf = trim((string)($_POST['mail_from'] ?? ''));
            if ($mf !== '' && !filter_var($mf, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse d’expédition des e-mails invalide.');

            $smax = trim((string)($_POST['sites_max'] ?? ''));
            if ($smax === '') $smax = '0';
            if (!ctype_digit($smax) || (int)$smax > 100000) throw new RuntimeException('Nombre maximum de sites invalide (0 = illimité).');
            $sd = admin_clean_host((string)($_POST['sites_domain'] ?? ''));
            if ($sd !== '') {
                $sdHost = admin_host_only($sd);
                if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?::\d{1,5})?$/', $sd)
                    || preg_match('/^[0-9.]+$/', $sdHost)) {
                    throw new RuntimeException('Domaine des sites invalide : indiquez seulement le domaine, par exemple yabiso.site.');
                }
                $panelHost = admin_host_only($panel);
                $chHost = admin_host_only($ch);
                if ($sdHost === $panelHost) throw new RuntimeException('Le domaine des sites doit être différent du domaine du panneau.');
                if ($ch !== '' && $sdHost === $chHost) throw new RuntimeException('Le domaine des sites doit être différent du domaine des contenus.');
                if ($panelHost !== '' && str_ends_with($panelHost, '.' . $sdHost)) {
                    throw new RuntimeException('Le panneau (' . $panelHost . ') est lui-même une adresse de « ' . $sdHost . ' » : il deviendrait inaccessible. Choisissez un autre domaine pour les sites.');
                }
                if ($ch !== '' && str_ends_with($chHost, '.' . $sdHost)) {
                    throw new RuntimeException('Le domaine des contenus (' . $chHost . ') est une adresse de « ' . $sdHost . ' » : choisissez un autre domaine pour les sites.');
                }
            }
            // 2. Enregistrement
            set_setting('default_quota', (string)$q);
            set_setting('pretty_urls', !empty($_POST['pretty_urls']) ? '1' : '0');
            set_setting('content_host', $ch);
            set_setting('main_host', $panel);
            set_setting('trash_enabled', !empty($_POST['trash_enabled']) ? '1' : '0');
            set_setting('trash_days', (string)max(1, min(3650, (int)($_POST['trash_days'] ?? 30))));
            set_setting('trash_counts_quota', !empty($_POST['trash_counts_quota']) ? '1' : '0');
            set_setting('mail_from', $mf);
            set_setting('sites_enabled', !empty($_POST['sites_enabled']) ? '1' : '0');
            set_setting('sites_max', (string)(int)$smax);
            set_setting('sites_domain', $sd);
            log_action('settings', 'Quota par défaut : ' . human_size($q));
            flash('Paramètres enregistrés. Quota par défaut : ' . human_size($q) . '.');
            break;
        }

        case 'quota': {
            $u = find_user((int)($_POST['id'] ?? 0));
            if (!$u || !can_manage($me, $u)) throw new RuntimeException('Action non autorisée.');
            $raw = trim((string)($_POST['quota'] ?? ''));
            $q = $raw === '' ? null : parse_size_mb($raw);
            if ($raw !== '' && $q === null) throw new RuntimeException('Quota invalide (ex. 200, 500M, 2G ou vide = défaut).');
            db()->prepare('UPDATE users SET quota_bytes = ? WHERE id = ?')->execute([$q, $u['id']]);
            log_action('quota', $u['username'] . ' : ' . ($q === null ? 'défaut' : human_size($q)));
            flash('Quota ' . de_nom($u['username']) . ' : ' . ($q === null ? 'par défaut (' . human_size(default_quota()) . ')' : human_size($q)) . '.');
            break;
        }

        case 'toggle': {
            $u = find_user((int)($_POST['id'] ?? 0));
            if (!$u || !can_manage($me, $u) || $u['id'] == $me['id']) throw new RuntimeException('Action non autorisée.');
            db()->prepare('UPDATE users SET active = 1 - active WHERE id = ?')->execute([$u['id']]);
            log_action('toggle', $u['username']);
            flash($u['active'] ? 'Compte ' . $u['username'] . ' suspendu.' : 'Compte ' . $u['username'] . ' réactivé.');
            break;
        }

        case 'role': {
            if (!is_admin($me)) throw new RuntimeException('Réservé à l’administrateur.');
            $u = find_user((int)($_POST['id'] ?? 0));
            $role = (string)($_POST['role'] ?? '');
            if (!$u || $u['id'] == $me['id'] || !in_array($role, ['user', 'moderator', 'admin'], true)) throw new RuntimeException('Action non autorisée.');
            db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $u['id']]);
            log_action('role', $u['username'] . ' → ' . $role);
            flash('Rôle ' . de_nom($u['username']) . ' : ' . ['user' => 'membre', 'moderator' => 'modérateur', 'admin' => 'administrateur'][$role] . '.');
            break;
        }

        case 'password': {
            $u = find_user((int)($_POST['id'] ?? 0));
            if (!$u || !can_manage($me, $u)) throw new RuntimeException('Action non autorisée.');
            $pw = (string)($_POST['password'] ?? '');
            if (strlen($pw) < 8) throw new RuntimeException('Mot de passe : 8 caractères minimum.');
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            log_action('password_reset', $u['username']);
            flash('Mot de passe ' . de_nom($u['username']) . ' réinitialisé.');
            break;
        }

        case 'delete': {
            $u = find_user((int)($_POST['id'] ?? 0));
            if (!$u || !can_manage($me, $u) || $u['id'] == $me['id']) throw new RuntimeException('Action non autorisée.');
            if (($_POST['confirm'] ?? '') !== $u['username']) throw new RuntimeException('Confirmation incorrecte : tapez exactement l’identifiant.');
            rm_rf(cfg('storage_dir') . '/' . $u['folder']);
            rm_rf(cfg('storage_dir') . '/.trash/' . $u['folder']);
            db()->prepare('DELETE FROM sites WHERE user_id = ?')->execute([$u['id']]);
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$u['id']]);
            log_action('delete_user', $u['username']);
            flash('Membre ' . $u['username'] . ' et ses fichiers supprimés.');
            break;
        }

        case 'invite_create': {
            $code = trim((string)($_POST['code'] ?? ''));
            if ($code === '') $code = random_code();
            if (!preg_match('/^[A-Za-z0-9-]{4,32}$/', $code)) throw new RuntimeException('Code : 4 à 32 caractères (lettres, chiffres, tiret).');
            $code = strtoupper($code);
            if (find_invite($code) || hash_equals(normalize_code(registration_code()), normalize_code($code))) throw new RuntimeException('Ce code existe déjà.');
            $max = trim((string)($_POST['max_uses'] ?? ''));
            if ($max !== '' && (!ctype_digit($max) || (int)$max < 1)) throw new RuntimeException('Nombre d’utilisations invalide.');
            $days = trim((string)($_POST['days'] ?? ''));
            if ($days !== '' && (!ctype_digit($days) || (int)$days < 1)) throw new RuntimeException('Durée de validité invalide.');
            $qraw = trim((string)($_POST['quota'] ?? ''));
            $quota = $qraw === '' ? null : parse_size_mb($qraw);
            if ($qraw !== '' && $quota === null) throw new RuntimeException('Quota invalide (ex. 500, 1G).');
            $role = ($_POST['role'] ?? 'user') === 'moderator' && is_admin($me) ? 'moderator' : 'user';
            db()->prepare('INSERT INTO invite_codes(code, note, max_uses, expires_at, quota_bytes, role, created_by) VALUES(?,?,?,?,?,?,?)')
                ->execute([$code, mb_substr(trim((string)($_POST['note'] ?? '')), 0, 120) ?: null, $max === '' ? null : (int)$max,
                           $days === '' ? null : db_time((int)$days * 86400), $quota, $role, $me['id']]);
            log_action('invite_create', $code);
            flash('Code d’invitation ' . $code . ' créé.');
            break;
        }

        case 'invite_toggle': case 'invite_delete': {
            $st = db()->prepare('SELECT * FROM invite_codes WHERE id = ?'); $st->execute([(int)($_POST['id'] ?? 0)]);
            $c = $st->fetch();
            if (!$c) throw new RuntimeException('Code introuvable.');
            if ($c['role'] !== 'user' && !is_admin($me)) throw new RuntimeException('Action non autorisée.');
            if ($do === 'invite_delete') {
                db()->prepare('DELETE FROM invite_codes WHERE id = ?')->execute([$c['id']]);
                log_action('invite_delete', $c['code']);
                flash('Code ' . $c['code'] . ' supprimé.');
            } else {
                db()->prepare('UPDATE invite_codes SET active = 1 - active WHERE id = ?')->execute([$c['id']]);
                log_action('invite_toggle', $c['code']);
                flash('Code ' . $c['code'] . ($c['active'] ? ' désactivé.' : ' réactivé.'));
            }
            break;
        }

        case 'create': {
            $username = trim((string)($_POST['username'] ?? ''));
            $role = is_admin($me) ? (string)($_POST['role'] ?? 'user') : 'user';
            if (!in_array($role, ['user', 'moderator', 'admin'], true)) $role = 'user';
            $pw = (string)($_POST['password'] ?? '');
            $email = trim((string)($_POST['email'] ?? ''));
            if (!valid_username($username)) throw new RuntimeException('Identifiant invalide (3 à 32 caractères : lettres, chiffres, . _ -).');
            $ex = db()->prepare('SELECT COUNT(*) FROM users WHERE username = ? OR folder = ?'); $ex->execute([$username, strtolower($username)]);
            if ($ex->fetchColumn()) throw new RuntimeException('Identifiant déjà utilisé.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse e-mail invalide.');
            if (strlen($pw) < 8) throw new RuntimeException('Mot de passe : 8 caractères minimum.');
            create_user($username, mb_substr(trim((string)($_POST['display_name'] ?? '')) ?: $username, 0, 60), $email, $pw, $role);
            log_action('create_user', $username . ' (' . $role . ')');
            flash('Compte ' . $username . ' créé.');
            break;
        }

        case 'site_block': case 'site_delete': {
            $site = site_get((int)($_POST['id'] ?? 0));
            if (!$site) throw new RuntimeException('Site introuvable.');
            $owner = find_user((int)$site['user_id']);
            if (!$owner || !can_manage($me, $owner)) throw new RuntimeException('Action non autorisée.');
            if ($do === 'site_delete') {
                $trash = trash_enabled();
                $nested = sites_nested($site);
                // Les sites publiés dans son dossier ne sont supprimés que s'ils figuraient dans la confirmation.
                site_delete($site, true, (int)$me['id'], explode(',', (string)($_POST['nested_ok'] ?? '')));
                flash('Site « ' . $site['title'] . ' » supprimé. ' . ($trash
                    ? 'Ses fichiers sont dans la corbeille ' . de_nom($owner['username']) . '.'
                    : 'Ses fichiers ont été supprimés.')
                    . ($nested ? ' ' . (count($nested) > 1 ? 'Sites publiés dans son dossier, supprimés aussi : ' : 'Site publié dans son dossier, supprimé aussi : ') . sites_list_label($nested) . '.' : ''));
            } else {
                $block = isset($_POST['block']) ? $_POST['block'] === '1' : !$site['blocked'];
                site_set_blocked((int)$site['id'], $block);
                log_action($block ? 'site_block' : 'site_unblock', $site['slug'] . ' (' . $owner['username'] . ')');
                flash($block ? 'Site « ' . $site['title'] . ' » suspendu : il n’est plus accessible.' : 'Site « ' . $site['title'] . ' » rétabli.');
            }
            break;
        }
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
        if ($do === 'create') {
            // Le formulaire est rouvert avec les valeurs saisies (sauf le mot de passe).
            $_SESSION['admin_create'] = array_map(fn($v) => is_string($v) ? mb_substr(trim($v), 0, 120) : '', array_intersect_key($_POST, array_flip(['username', 'display_name', 'email', 'role'])));
            $tab = 'create';
        }
    }
    redirect('admin.php' . ($tab !== '' ? '#' . preg_replace('/[^a-z]/', '', $tab) : ''));
}

/* =====================================================================
 * Données
 * ===================================================================== */
$isAdmin = is_admin($me);
$users = db()->query("SELECT * FROM users ORDER BY role = 'admin' DESC, role = 'moderator' DESC, created_at DESC")->fetchAll();
$totalUsed = 0;
$usersById = [];
foreach ($users as &$u) {
    $u['used'] = dir_size(cfg('storage_dir') . '/' . $u['folder']);
    $u['quota'] = user_quota($u);
    $totalUsed += $u['used'];
    $usersById[(int)$u['id']] = $u;
}
unset($u);
$suspended = count(array_filter($users, fn($u) => !$u['active']));
$siteCounts = [];
foreach (db()->query('SELECT user_id, COUNT(*) AS n FROM sites GROUP BY user_id')->fetchAll() as $r) $siteCounts[(int)$r['user_id']] = (int)$r['n'];
$sites = sites_all();
$top = $sites;
usort($top, fn($a, $b) => [(int)$b['visits'], $b['created_at']] <=> [(int)$a['visits'], $a['created_at']]);
$top = array_slice($top, 0, 5);
$shareCount = (int)db()->query('SELECT COUNT(*) FROM shares')->fetchColumn();
$logs = db()->query('SELECT l.*, u.username, u.display_name FROM logs l LEFT JOIN users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 120')->fetchAll();
$roles = ['admin' => 'Administrateur', 'moderator' => 'Modérateur', 'user' => 'Membre'];
$code = registration_code();
$invites = db()->query('SELECT i.*, u.username AS creator FROM invite_codes i LEFT JOIN users u ON u.id = i.created_by ORDER BY i.id DESC')->fetchAll();
$inviteNames = array_column($invites, 'code', 'id');
trash_autopurge();
$regUrl = url('register.php');
$disk = @disk_free_space(cfg('storage_dir'));
$regOpen = setting('registration_open', '1') === '1';
$sitesOn = sites_enabled();
$appName = (string)cfg('app_name');
$purpose = $sitesOn ? 'stocker vos fichiers et publier vos sites' : 'stocker et partager vos fichiers';
$inviteMsg = function (string $link, string $c) use ($appName, $purpose): string {
    return 'Bonjour ! Voici votre accès à ' . $appName . ' pour ' . $purpose . ".\n\n"
        . '1. Ouvrez : ' . $link . "\n2. Votre code d’inscription : " . $c . "\n3. Choisissez votre identifiant et votre mot de passe.";
};
$createOld = $_SESSION['admin_create'] ?? [];
unset($_SESSION['admin_create']);
$plural = fn(int $n, string $one, string $many) => $n . ' ' . ($n > 1 ? $many : $one);

page_header('Administration', 'admin', ['css' => ['admin.css'], 'js' => ['admin.js']]);
?>
<div class="page-head">
  <div>
    <h1>Administration</h1>
    <p class="sub">Membres, inscriptions, sites et réglages de la plateforme.</p>
  </div>
</div>

<div class="adm" data-tabs>
  <nav class="tabs adm-tabs" aria-label="Sections de l’administration">
    <a class="tab" href="#overview" data-tab="overview"><?= icon('bar-chart') ?><span>Vue d’ensemble</span></a>
    <a class="tab" href="#signup" data-tab="signup"><?= icon('key') ?><span>Inscriptions</span></a>
    <a class="tab" href="#members" data-tab="members"><?= icon('users') ?><span>Membres</span><span class="count"><?= count($users) ?></span></a>
    <a class="tab" href="#sites" data-tab="sites"><?= icon('globe') ?><span>Sites</span><span class="count"><?= count($sites) ?></span></a>
    <a class="tab" href="#settings" data-tab="settings"><?= icon('settings') ?><span>Paramètres</span></a>
    <a class="tab" href="#logs" data-tab="logs"><?= icon('activity') ?><span>Journal</span></a>
  </nav>

  <?php /* ============================ Vue d'ensemble ============================ */ ?>
  <section data-panel="overview" aria-label="Vue d’ensemble">
    <?php if (!$regOpen): ?>
      <div class="alert warn"><?= icon('alert') ?><div>Les inscriptions sont fermées : personne ne peut créer de compte, même avec un code. <a href="#signup" data-tab-link="signup">Modifier</a></div></div>
    <?php endif; ?>
    <?php if (!$sitesOn): ?>
      <div class="alert info"><?= icon('info') ?><div>L’hébergement de sites est désactivé : les membres utilisent uniquement le stockage.<?php if ($isAdmin): ?> <a href="#settings" data-tab-link="settings">Paramètres</a><?php endif; ?></div></div>
    <?php elseif ($isAdmin && site_sandboxed()): ?>
      <div class="alert info"><?= icon('info') ?><div>Les sites s’affichent en <strong>mode isolé</strong> : leurs scripts fonctionnent, mais sans cookies ni stockage local. Pour un fonctionnement complet, indiquez un domaine des sites. <a href="#settings" data-tab-link="settings">Configurer</a></div></div>
    <?php endif; ?>

    <div class="stats adm-stats">
      <a class="stat" href="#members" data-tab-link="members"><span class="stat-icon"><?= icon('users') ?></span><div><b><?= count($users) ?></b><span><?= count($users) > 1 ? 'comptes' : 'compte' ?><?= $suspended ? ' · ' . $suspended . ' suspendu' . ($suspended > 1 ? 's' : '') : '' ?></span></div></a>
      <div class="stat"><span class="stat-icon"><?= icon('hard-drive') ?></span><div><b><?= e(human_size($totalUsed)) ?></b><span>stockage utilisé</span></div></div>
      <a class="stat" href="#sites" data-tab-link="sites"><span class="stat-icon"><?= icon('globe') ?></span><div><b><?= count($sites) ?></b><span><?= count($sites) > 1 ? 'sites publiés' : 'site publié' ?></span></div></a>
      <div class="stat"><span class="stat-icon"><?= icon('link') ?></span><div><b><?= $shareCount ?></b><span><?= $shareCount > 1 ? 'liens partagés' : 'lien partagé' ?></span></div></div>
      <div class="stat"><span class="stat-icon"><?= icon('package') ?></span><div><b><?= e(human_size(default_quota())) ?></b><span>quota par défaut</span></div></div>
      <?php if ($disk): ?><div class="stat"><span class="stat-icon"><?= icon('cloud') ?></span><div><b><?= e(human_size($disk)) ?></b><span>libres sur le serveur</span></div></div><?php endif; ?>
    </div>

    <div class="grid-2">
      <div class="card">
        <div class="card-head"><h2><?= icon('star') ?>Sites les plus visités</h2>
          <?php if ($sites): ?><a class="btn sm ghost" href="#sites" data-tab-link="sites"><span>Tous les sites</span><?= icon('arrow-right') ?></a><?php endif; ?></div>
        <?php if ($top): ?>
        <ol class="adm-list adm-rank">
          <?php foreach ($top as $s): ?>
          <li>
            <div class="cell-main">
              <span class="ficon k-site sm"><?= icon('globe') ?></span>
              <div class="cell-text"><strong><?= e($s['title']) ?></strong>
                <small><a href="<?= e(site_url($s)) ?>" target="_blank" rel="noopener"><?= e(site_url_label($s)) ?></a></small></div>
            </div>
            <span class="adm-num"><b><?= (int)$s['visits'] ?></b> <?= (int)$s['visits'] > 1 ? 'visites' : 'visite' ?></span>
          </li>
          <?php endforeach; ?>
        </ol>
        <?php else: ?>
          <p class="adm-none"><?= icon('globe') ?><span>Aucun site publié pour l’instant.</span></p>
        <?php endif; ?>
      </div>

      <div class="card">
        <div class="card-head"><h2><?= icon('activity') ?>Activité récente</h2>
          <?php if ($logs): ?><a class="btn sm ghost" href="#logs" data-tab-link="logs"><span>Tout le journal</span><?= icon('arrow-right') ?></a><?php endif; ?></div>
        <?php if ($logs): ?>
        <ul class="adm-list adm-logs compact">
          <?php foreach (array_slice($logs, 0, 8) as $l) echo admin_log_row($l, true); ?>
        </ul>
        <?php else: ?>
          <p class="adm-none"><?= icon('activity') ?><span>Aucune activité pour l’instant.</span></p>
        <?php endif; ?>
      </div>
    </div>

    <h2 class="section-title mt-3"><?= icon('zap') ?>Raccourcis</h2>
    <div class="adm-shortcuts">
      <a class="adm-shortcut" href="#create" data-open-create><span class="stat-icon"><?= icon('user-plus') ?></span><span><strong>Créer un compte</strong><small>Sans code d’inscription</small></span></a>
      <button type="button" class="adm-shortcut" data-copy="<?= e($inviteMsg($regUrl, $code)) ?>" data-copy-msg="Message d’invitation copié"><span class="stat-icon"><?= icon('send') ?></span><span><strong>Inviter quelqu’un</strong><small>Message prêt à envoyer</small></span></button>
      <a class="adm-shortcut" href="#signup" data-tab-link="signup"><span class="stat-icon"><?= icon('tag') ?></span><span><strong>Invitations</strong><small>Codes avec quota et durée</small></span></a>
      <a class="adm-shortcut" href="#settings" data-tab-link="settings"><span class="stat-icon"><?= icon('settings') ?></span><span><strong>Paramètres</strong><small>Quotas, sites, domaines</small></span></a>
    </div>
  </section>

  <?php /* ============================ Inscriptions ============================ */ ?>
  <section data-panel="signup" aria-label="Inscriptions">
    <div class="grid-2">
      <div class="card">
        <div class="card-head"><h2><?= icon('key') ?>Code d’inscription</h2><?= $regOpen ? badge('Inscriptions ouvertes', 'ok', true) : badge('Inscriptions fermées', 'danger', true) ?></div>
        <p class="card-sub">Donnez ce code à la personne qui doit s’inscrire. Il n’est visible que par l’administration.</p>
        <div class="codebox">
          <span class="code" id="mainCode"><?= e($code) ?></span>
          <button type="button" class="btn" data-copy="<?= e($code) ?>" data-copy-msg="Code copié"><?= icon('copy') ?><span>Copier</span></button>
        </div>
        <div class="field mt-2"><span>Lien d’inscription</span><?= copy_field($regUrl, 'Copier') ?></div>
        <button type="button" class="btn sm soft mt-1" data-copy="<?= e($inviteMsg($regUrl, $code)) ?>" data-copy-msg="Message d’invitation copié"><?= icon('send') ?><span>Copier un message d’invitation</span></button>
        <hr>
        <form method="post" class="adm-inline">
          <?= csrf_field() ?><input type="hidden" name="do" value="new_code"><input type="hidden" name="tab" value="signup">
          <label class="grow"><span class="sr-only">Code personnalisé</span><input name="custom_code" class="mono" placeholder="Code personnalisé" maxlength="32" pattern="[A-Za-z0-9\-]{4,32}" title="4 à 32 caractères : lettres, chiffres, tiret" autocomplete="off"></label>
          <button class="btn"><?= icon('refresh') ?><span>Changer le code</span></button>
        </form>
        <small class="hint">Laissez vide pour obtenir un code aléatoire. L’ancien code ne fonctionnera plus.</small>
      </div>

      <div class="card">
        <div class="card-head"><h2><?= icon('settings') ?>Options</h2></div>
        <form method="post" class="stack">
          <?= csrf_field() ?><input type="hidden" name="do" value="reg_options"><input type="hidden" name="tab" value="signup">
          <label class="switch"><input type="checkbox" name="registration_open" value="1" data-autosubmit <?= $regOpen ? 'checked' : '' ?>><span class="track"></span>
            <span class="switch-text">Inscriptions ouvertes<small>Sinon, personne ne peut créer de compte, même avec un code.</small></span></label>
          <label class="switch"><input type="checkbox" name="rotate_code" value="1" data-autosubmit <?= setting('rotate_code', '1') === '1' ? 'checked' : '' ?>><span class="track"></span>
            <span class="switch-text">Code à usage unique<small>Un nouveau code est créé après chaque inscription avec le code principal.</small></span></label>
          <noscript><div><button class="btn sm"><?= icon('check') ?><span>Enregistrer</span></button></div></noscript>
        </form>
      </div>
    </div>

    <div class="card mt-2">
      <div class="card-head"><h2><?= icon('tag') ?>Codes d’invitation</h2></div>
      <p class="card-sub">Des codes réutilisables : nombre d’inscriptions, durée de validité, quota et rôle attribués automatiquement.</p>
      <form method="post" class="adm-invite-form<?= $isAdmin ? '' : ' no-role' ?>">
        <?= csrf_field() ?><input type="hidden" name="do" value="invite_create"><input type="hidden" name="tab" value="signup">
        <label class="adm-wide">Pour qui ?<input name="note" maxlength="120" placeholder="ex. Studio Kin Apps"></label>
        <label>Utilisations<input name="max_uses" type="number" min="1" inputmode="numeric" placeholder="Illimitées"></label>
        <label>Valable (jours)<input name="days" type="number" min="1" inputmode="numeric" placeholder="Toujours"></label>
        <label>Quota<input name="quota" placeholder="Par défaut" title="En Mo (ex. 500) ou 1G"></label>
        <label class="adm-wide"><span>Code <span class="adm-opt">facultatif</span></span><input name="code" class="mono" maxlength="32" placeholder="Créé automatiquement" autocomplete="off" pattern="[A-Za-z0-9\-]{4,32}" title="4 à 32 caractères : lettres, chiffres, tiret"></label>
        <?php if ($isAdmin): ?>
        <label>Rôle<select name="role"><option value="user">Membre</option><option value="moderator">Modérateur</option></select></label>
        <?php endif; ?>
        <button class="btn primary"><?= icon('plus') ?><span>Créer le code</span></button>
      </form>

    <?php if ($invites): ?>
    <div class="adm-bleed">
      <div class="table-wrap"><table class="table adm-table adm-invites">
        <thead><tr><th>Code</th><th>Utilisations</th><th>Expire le</th><th>Quota et rôle</th><th>État</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($invites as $c): [$cls, $lab] = invite_status($c);
            $link = url('register.php?code=' . rawurlencode($c['code']));
            $canInv = $c['role'] === 'user' || $isAdmin; ?>
          <tr class="<?= $c['active'] ? '' : 'inactive' ?>">
            <td><div class="cell-text adm-cell"><strong class="mono"><?= e($c['code']) ?></strong>
              <small><?= $c['note'] !== null && $c['note'] !== '' ? e($c['note']) . ' · ' : '' ?>par <?= e($c['creator'] ?? '—') ?>, le <?= e(fmt_dt($c['created_at'], 'd/m/Y')) ?></small></div></td>
            <td class="nowrap"><b><?= (int)$c['uses'] ?></b> <span class="muted">/ <?= $c['max_uses'] === null ? '∞' : (int)$c['max_uses'] ?></span></td>
            <td class="nowrap"<?= $c['expires_at'] ? ' title="' . e(fmt_dt($c['expires_at'], 'd/m/Y à H:i')) . '"' : '' ?>><?= $c['expires_at'] ? e(fmt_dt($c['expires_at'], 'd/m/Y')) : '<span class="muted">Jamais</span>' ?></td>
            <td><div class="adm-cell"><span class="nowrap"><?= $c['quota_bytes'] === null ? 'Quota par défaut' : e(human_size($c['quota_bytes'])) ?></span><small><?= $c['role'] === 'moderator' ? 'Modérateur' : 'Membre' ?></small></div></td>
            <td><?= badge(mb_strtoupper(mb_substr($lab, 0, 1)) . mb_substr($lab, 1), $cls, $cls === 'ok') ?></td>
            <td class="acts">
              <button type="button" class="btn sm icon" data-copy="<?= e($link) ?>" data-copy-msg="Lien d’inscription copié" title="Copier le lien d’inscription (code déjà rempli)" aria-label="Copier le lien d’inscription du code <?= e($c['code']) ?>"><?= icon('link') ?></button>
              <button type="button" class="btn sm icon" data-copy="<?= e($inviteMsg($link, $c['code'])) ?>" data-copy-msg="Message d’invitation copié" title="Copier un message prêt à envoyer (WhatsApp, e-mail…)" aria-label="Copier le message d’invitation du code <?= e($c['code']) ?>"><?= icon('send') ?></button>
              <?php if ($canInv): ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="tab" value="signup">
                <button class="btn sm icon" name="do" value="invite_toggle" title="<?= $c['active'] ? 'Désactiver' : 'Réactiver' ?>" aria-label="<?= $c['active'] ? 'Désactiver' : 'Réactiver' ?> le code <?= e($c['code']) ?>"><?= icon($c['active'] ? 'pause' : 'play') ?></button>
                <button class="btn sm icon danger" name="do" value="invite_delete" data-confirm-title="Supprimer ce code ?" data-confirm="Supprimer le code <?= e($c['code']) ?> ? Les comptes déjà créés ne sont pas touchés." aria-label="Supprimer le code <?= e($c['code']) ?>" title="Supprimer"><?= icon('trash') ?></button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>
    <?php else: ?>
      <p class="adm-none adm-bleed-note"><?= icon('tag') ?><span>Aucun code d’invitation pour l’instant.</span></p>
    <?php endif; ?>
    </div>
  </section>

  <?php /* ============================ Membres ============================ */ ?>
  <section data-panel="members" aria-label="Membres">
    <div class="adm-toolbar" data-filter="#membersBody" data-filter-empty="#membersNone">
      <div class="input-icon adm-search"><?= icon('search') ?><input type="search" data-filter-q placeholder="Rechercher un membre…" aria-label="Rechercher un membre (nom, identifiant, e-mail)"></div>
      <select data-filter-attr="tags" aria-label="Filtrer par rôle">
        <option value="">Tous les comptes</option><option value="admin">Administrateurs</option><option value="moderator">Modérateurs</option>
        <option value="user">Membres</option><option value="inactive">Suspendus</option>
      </select>
      <span class="adm-spacer"></span>
      <a class="btn primary" href="#create" data-open-create><?= icon('user-plus') ?><span>Créer un compte</span></a>
    </div>

    <div class="card flush">
      <div class="table-wrap"><table class="table adm-table adm-members">
        <thead><tr><th>Membre</th><th>Rôle</th><th>Usage</th><th class="num">Sites</th><th>Stockage</th><th>Quota</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody id="membersBody">
        <?php foreach ($users as $u):
            $manage = can_manage($me, $u); $self = $u['id'] == $me['id']; $uid = (int)$u['id'];
            $nSites = $siteCounts[$uid] ?? 0;
            $info = 'Inscrit le ' . fmt_dt($u['created_at'], 'd/m/Y')
                . (!empty($u['invite_code_id']) && isset($inviteNames[$u['invite_code_id']]) ? ' avec le code ' . $inviteNames[$u['invite_code_id']] : '')
                . ($u['last_login'] ? ' · dernière connexion ' . admin_when(admin_ts($u['last_login'])) : ' · jamais connecté'); ?>
          <tr class="<?= $u['active'] ? '' : 'inactive' ?>" data-tags="<?= e($u['role'] . ($u['active'] ? '' : ' inactive')) ?>"
              data-search="<?= e(mb_strtolower($u['display_name'] . ' ' . $u['username'] . ' @' . $u['username'] . ' ' . ($u['email'] ?? ''))) ?>">
            <td>
              <div class="cell-main" title="<?= e($info) ?>">
                <?= avatar($u) ?>
                <div class="cell-text">
                  <strong><?= e($u['display_name']) ?> <?= $self ? badge('Vous', 'brand') : '' ?><?= $u['active'] ? '' : badge('Suspendu', 'danger') ?></strong>
                  <small>@<?= e($u['username']) ?><?= $u['email'] ? ' · ' . e($u['email']) : '' ?></small>
                </div>
              </div>
            </td>
            <td>
              <?php if ($isAdmin && !$self): ?>
                <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="role"><input type="hidden" name="id" value="<?= $uid ?>"><input type="hidden" name="tab" value="members">
                  <select name="role" class="adm-select" data-autosubmit aria-label="Rôle <?= e(de_nom($u['username'])) ?>">
                    <?php foreach ($roles as $k => $v): ?><option value="<?= e($k) ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
                  </select>
                  <noscript><button class="btn sm">OK</button></noscript>
                </form>
              <?php else: ?><span class="role <?= e($u['role']) ?>"><?= e($roles[$u['role']] ?? $u['role']) ?></span><?php endif; ?>
            </td>
            <td><?= admin_usage_badge($u['usage_mode']) ?></td>
            <td class="num"><?php if ($nSites): ?><a href="#sites" class="adm-count" data-sites-of="<?= e($u['username']) ?>" title="Voir les sites <?= e(de_nom($u['username'])) ?>"><?= $nSites ?></a><?php else: ?><span class="muted">0</span><?php endif; ?></td>
            <td class="adm-usage"><?= quota_bar($u['used'], $u['quota']) ?></td>
            <td>
              <?php if ($manage): ?>
              <form method="post" class="adm-quota"><?= csrf_field() ?><input type="hidden" name="do" value="quota"><input type="hidden" name="id" value="<?= $uid ?>"><input type="hidden" name="tab" value="members">
                <input name="quota" value="<?= $u['quota_bytes'] !== null ? e(round($u['quota_bytes'] / 1048576)) : '' ?>" placeholder="Défaut" data-autosubmit inputmode="decimal"
                  aria-label="Quota <?= e(de_nom($u['username'])) ?> en Mo (vide = quota par défaut)" title="En Mo, ou 500M, 2G. Vide = quota par défaut (<?= e(human_size(default_quota())) ?>). Enregistré dès que vous validez.">
              </form>
              <?php else: ?><span class="small"><?= e(human_size($u['quota'])) ?></span><?php endif; ?>
            </td>
            <td class="acts">
              <?php if ($manage || $self): ?>
                <a class="btn sm" href="<?= e(url('files.php' . ($self ? '' : '?as=' . $uid))) ?>" title="Fichiers <?= e(de_nom($u['username'])) ?>"><?= icon('folder') ?><span>Fichiers</span></a>
              <?php endif; ?>
              <?php if ($manage || $self): ?>
                <details class="dropdown adm-more">
                  <summary class="btn sm icon" aria-label="Plus d’actions pour <?= e($u['username']) ?>" title="Plus d’actions"><?= icon('more') ?></summary>
                  <div class="dropdown-menu forms">
                    <div class="adm-menu-items">
                      <a href="<?= e(url('trash.php' . ($self ? '' : '?as=' . $uid))) ?>"><?= icon('trash') ?><span><?= $self ? 'Voir ma corbeille' : 'Voir sa corbeille' ?></span></a>
                      <?php if ($manage && !$self): ?>
                      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= $uid ?>"><input type="hidden" name="tab" value="members">
                        <?php if ($u['active']): ?>
                          <button data-confirm-title="Suspendre ce compte ?" data-confirm="Suspendre le compte <?= e(de_nom($u['display_name'])) ?> ? Il ne pourra plus se connecter et ses sites ne seront plus accessibles." data-confirm-ok="Suspendre"><?= icon('pause') ?><span>Suspendre le compte</span></button>
                        <?php else: ?>
                          <button><?= icon('play') ?><span>Réactiver le compte</span></button>
                        <?php endif; ?>
                      </form>
                      <?php endif; ?>
                    </div>
                    <?php if ($manage && !$self): ?>
                    <hr>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= $uid ?>"><input type="hidden" name="tab" value="members">
                      <label>Nouveau mot de passe<input name="password" type="text" minlength="8" required autocomplete="new-password" spellcheck="false" placeholder="8 caractères minimum"></label>
                      <button class="btn sm"><?= icon('lock') ?><span>Réinitialiser le mot de passe</span></button>
                    </form>
                    <hr>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= $uid ?>"><input type="hidden" name="tab" value="members">
                      <label>Supprimer le compte<small class="hint">Ses fichiers<?= $nSites ? ', ses ' . $plural($nSites, 'site', 'sites') : '' ?> et sa corbeille seront effacés. Tapez « <?= e($u['username']) ?> » pour confirmer.</small>
                        <input name="confirm" required autocomplete="off" spellcheck="false" data-must-be="<?= e($u['username']) ?>" aria-label="Tapez <?= e($u['username']) ?> pour confirmer"></label>
                      <button class="btn sm danger solid"><?= icon('trash') ?><span>Supprimer définitivement</span></button>
                    </form>
                    <?php endif; ?>
                  </div>
                </details>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="adm-none adm-filter-none" id="membersNone" hidden><?= icon('search') ?><span>Aucun compte ne correspond à votre recherche.</span></p>
    </div>

    <section class="card mt-2 adm-create" id="create" aria-labelledby="createTitle">
      <div class="card-head"><h2 id="createTitle"><?= icon('user-plus') ?>Créer un compte</h2></div>
      <p class="card-sub">Pour ajouter un membre sans code d’inscription. Communiquez-lui ensuite son identifiant et son mot de passe.</p>
      <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="do" value="create"><input type="hidden" name="tab" value="members">
        <div class="adm-form-grid">
          <label>Identifiant<input name="username" required minlength="3" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_.\-]{2,31}" autocomplete="off" spellcheck="false" value="<?= e($createOld['username'] ?? '') ?>"><small>Lettres, chiffres, . _ - (nom de son dossier).</small></label>
          <label>Nom affiché<input name="display_name" maxlength="60" value="<?= e($createOld['display_name'] ?? '') ?>" placeholder="Facultatif"></label>
          <label>E-mail<input type="email" name="email" value="<?= e($createOld['email'] ?? '') ?>" placeholder="Facultatif"><small>Utile pour « Mot de passe oublié ».</small></label>
          <label>Mot de passe<input name="password" type="text" required minlength="8" autocomplete="new-password" spellcheck="false"><small>8 caractères minimum.</small></label>
          <?php if ($isAdmin): ?>
          <label>Rôle<select name="role"><?php foreach ($roles as $k => $v): ?><option value="<?= e($k) ?>" <?= ($createOld['role'] ?? 'user') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
          <?php endif; ?>
        </div>
        <div class="form-actions"><button class="btn primary"><?= icon('user-plus') ?><span>Créer le compte</span></button></div>
      </form>
    </section>
  </section>

  <?php /* ============================ Sites ============================ */ ?>
  <section data-panel="sites" aria-label="Sites">
    <?php if (!$sitesOn): ?>
      <div class="alert warn"><?= icon('alert') ?><div>L’hébergement de sites est désactivé : aucun site n’est accessible au public.<?php if ($isAdmin): ?> <a href="#settings" data-tab-link="settings">Paramètres</a><?php endif; ?></div></div>
    <?php endif; ?>
    <?php if ($sites): ?>
    <div class="adm-toolbar" data-filter="#sitesBody" data-filter-empty="#sitesNone">
      <div class="input-icon adm-search"><?= icon('search') ?><input type="search" id="sitesSearch" data-filter-q placeholder="Rechercher un site ou un membre…" aria-label="Rechercher un site (nom, adresse, propriétaire)"></div>
      <select data-filter-attr="tags" aria-label="Filtrer par état">
        <option value="">Tous les états</option><option value="online">En ligne</option><option value="offline">Hors ligne</option><option value="blocked">Suspendus</option>
      </select>
    </div>
    <div class="card flush">
      <div class="table-wrap"><table class="table adm-table adm-sites">
        <thead><tr><th>Site</th><th>Propriétaire</th><th>État</th><th class="num">Visites</th><th>Créé le</th><th><span class="sr-only">Actions</span></th></tr></thead>
        <tbody id="sitesBody">
        <?php foreach ($sites as $s):
            $owner = $usersById[(int)$s['user_id']] ?? null;
            $canSite = $owner && can_manage($me, $owner);
            if ($s['blocked']) { $state = badge('Suspendu', 'danger', true); $tag = 'blocked'; }
            elseif (!$s['owner_active']) { $state = badge('Compte suspendu', 'warn', true); $tag = 'offline'; }
            elseif (!$s['active']) { $state = badge('Hors ligne', '', true); $tag = 'offline'; }
            else { $state = badge('En ligne', 'ok', true); $tag = 'online'; }
            $surl = site_url($s); ?>
          <tr class="<?= $s['blocked'] ? 'adm-blocked' : '' ?>" data-tags="<?= e($tag) ?>"
              data-search="<?= e(mb_strtolower($s['title'] . ' ' . $s['slug'] . ' ' . site_url_label($s) . ' ' . $s['display_name'] . ' ' . $s['username'] . ' @' . $s['username'])) ?>">
            <td>
              <div class="cell-main">
                <span class="ficon k-site"><?= icon('globe') ?></span>
                <div class="cell-text"><strong><?= e($s['title']) ?></strong>
                  <small><a href="<?= e($surl) ?>" target="_blank" rel="noopener" class="adm-url"><?= e(site_url_label($s)) ?><?= icon('external', 'sm') ?></a></small></div>
              </div>
            </td>
            <td>
              <div class="cell-main">
                <?= avatar(['username' => $s['username'], 'display_name' => $s['display_name']], 'sm') ?>
                <div class="cell-text"><strong class="adm-owner"><?= e($s['display_name']) ?></strong><small>@<?= e($s['username']) ?></small></div>
              </div>
            </td>
            <td><?= $state ?></td>
            <td class="num" title="<?= $s['last_visit'] ? e('Dernière visite ' . admin_when(admin_ts($s['last_visit']))) : 'Aucune visite' ?>"><?= (int)$s['visits'] ?></td>
            <td class="nowrap"><?= e(fmt_dt($s['created_at'], 'd/m/Y')) ?></td>
            <td class="acts">
              <a class="btn sm icon" href="<?= e($surl) ?>" target="_blank" rel="noopener" title="Ouvrir le site" aria-label="Ouvrir le site <?= e($s['title']) ?>"><?= icon('external') ?></a>
              <?php if ($canSite):
                // Sites du même membre publiés dans un sous-dossier : supprimés avec ses fichiers (listés dans la
                // confirmation de suppression) ; une suspension ne les touche pas (précisé dans sa confirmation).
                $nested = array_values(array_filter($sites, fn($o) => (int)$o['user_id'] === (int)$s['user_id'] && (int)$o['id'] !== (int)$s['id']
                    && ($o['path'] === $s['path'] || strpos($o['path'], $s['path'] . '/') === 0)));
                $free = array_values(array_filter($nested, fn($o) => !$o['blocked'])); ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="site_block"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="tab" value="sites">
                <?php if ($s['blocked']): ?>
                  <input type="hidden" name="block" value="0">
                  <button class="btn sm icon" title="Rétablir le site" aria-label="Rétablir le site <?= e($s['title']) ?>"><?= icon('play') ?></button>
                <?php else: ?>
                  <input type="hidden" name="block" value="1">
                  <button class="btn sm icon" title="Suspendre le site" aria-label="Suspendre le site <?= e($s['title']) ?>" data-confirm-title="Suspendre ce site ?" data-confirm="Suspendre le site « <?= e($s['title']) ?> » ? Il ne sera plus accessible au public et son propriétaire ne pourra pas le remettre en ligne.<?= $free ? ' ' . e(count($free) > 1
                    ? 'Les sites publiés dans son dossier ne sont pas suspendus avec lui : ' . sites_list_label($free) . ' (suspendez-les séparément si besoin).'
                    : 'Le site publié dans son dossier n’est pas suspendu avec lui : ' . sites_list_label($free) . ' (suspendez-le séparément si besoin).') : '' ?>" data-confirm-ok="Suspendre"><?= icon('pause') ?></button>
                <?php endif; ?>
              </form>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="site_delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="tab" value="sites">
                <input type="hidden" name="nested_ok" value="<?= e(implode(',', array_map(fn($o) => (int)$o['id'], $nested))) ?>">
                <button class="btn sm icon danger" aria-label="Supprimer le site <?= e($s['title']) ?>" title="Supprimer" data-confirm-title="Supprimer ce site ?"
                  data-confirm="Supprimer le site « <?= e($s['title']) ?> » ? <?= trash_enabled() ? 'Ses fichiers iront dans la corbeille ' . e(de_nom($s['username'])) . '.' : 'Ses fichiers seront supprimés définitivement.' ?><?= $nested ? ' ' . e((count($nested) > 1 ? 'Attention : les sites publiés dans son dossier seront aussi supprimés : ' : 'Attention : le site publié dans son dossier sera aussi supprimé : ') . sites_list_label($nested) . '.') : '' ?>"><?= icon('trash') ?></button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="adm-none adm-filter-none" id="sitesNone" hidden><?= icon('search') ?><span>Aucun site ne correspond à votre recherche.</span></p>
    </div>
    <?php else: ?>
      <div class="card"><?= empty_state('globe', 'Aucun site pour l’instant', $sitesOn ? 'Les sites publiés par les membres apparaîtront ici, avec leur adresse et leur nombre de visites.' : 'Activez l’hébergement de sites dans les paramètres pour permettre aux membres de publier.') ?></div>
    <?php endif; ?>
  </section>

  <?php /* ============================ Paramètres ============================ */ ?>
  <section data-panel="settings" aria-label="Paramètres">
    <?php $ro = $isAdmin ? '' : ' disabled';
      $exampleFallback = setting('pretty_urls', '1') === '1' ? content_url('site/mon-site/') : content_url('web.php/mon-site/'); ?>
    <?php if (!$isAdmin): ?>
      <div class="alert info"><?= icon('lock') ?><div>Lecture seule : seul l’administrateur peut modifier les paramètres globaux.</div></div>
    <?php endif; ?>
    <form method="post" class="form adm-settings">
      <?= csrf_field() ?><input type="hidden" name="do" value="settings"><input type="hidden" name="tab" value="settings">

      <fieldset class="adm-fs">
        <legend><?= icon('hard-drive') ?>Stockage</legend>
        <label>Quota par défaut de chaque membre
          <input name="default_quota" value="<?= e(round(default_quota() / 1048576)) ?>" placeholder="200" required<?= $ro ?>>
          <small>En Mo (ex. 200) ou avec une unité : 500M, 1G, 2.5G. Vous pouvez aussi fixer un quota par membre.</small>
        </label>
        <p class="adm-note"><?= icon('info') ?><span>Taille maximale d’un fichier envoyé : <strong><?= e(human_size(max_upload_bytes())) ?></strong>. Elle se règle dans <code>.user.ini</code> ou dans cPanel › Sélecteur PHP.</span></p>
      </fieldset>

      <fieldset class="adm-fs">
        <legend><?= icon('globe') ?>Hébergement de sites</legend>
        <label class="switch"><input type="checkbox" name="sites_enabled" value="1" <?= $sitesOn ? 'checked' : '' ?><?= $ro ?>><span class="track"></span>
          <span class="switch-text">Permettre aux membres de publier des sites<small>Sites statiques uniquement : HTML, CSS, JavaScript, images. Le PHP n’est jamais exécuté.</small></span></label>
        <label>Nombre maximum de sites par membre
          <input type="number" name="sites_max" min="0" max="100000" inputmode="numeric" value="<?= sites_max() ?>" class="adm-short"<?= $ro ?>>
          <small>0 = illimité.</small>
        </label>
        <label><span>Domaine des sites <span class="adm-opt">facultatif</span></span>
          <input name="sites_domain" id="sitesDomain" value="<?= e(sites_domain()) ?>" placeholder="ex. yabiso.site" autocomplete="off" spellcheck="false" data-example="#siteExample"<?= $ro ?>>
          <small>Chaque site aura sa propre adresse, par exemple <span class="mono">mon-site.yabiso.site</span>. Laissez vide pour utiliser les adresses du panneau.</small>
        </label>
        <div class="adm-example"><span>Adresse d’un site :</span><code id="siteExample" data-fallback="<?= e($exampleFallback) ?>"><?= e(site_url(['slug' => 'mon-site'])) ?></code></div>
        <details class="adm-howto">
          <summary><?= icon('help') ?><span>Comment configurer un domaine des sites ?</span></summary>
          <ol>
            <li>Dans cPanel ou hPanel, créez un <strong>sous-domaine générique</strong> <code>*.votre-domaine</code> dont la racine est le dossier <strong>sites-host</strong> de l’application<?php if ($isAdmin): ?> (<code class="break"><?= e(APP_ROOT . '/sites-host') ?></code>)<?php endif; ?>.</li>
            <li>Activez un <strong>certificat SSL générique</strong> (wildcard) pour <code>*.votre-domaine</code>.</li>
            <li>Indiquez <code>votre-domaine</code> ci-dessus, sans <code>https://</code> ni <code>*.</code></li>
          </ol>
          <p>Utilisez de préférence un domaine <strong>différent de celui du panneau</strong> (par exemple <span class="mono">yabiso.site</span> pour un panneau sur <span class="mono">yabiso.cloud</span>) : les sites des membres restent ainsi totalement séparés des comptes.</p>
        </details>
        <?php if (site_sandboxed()): ?>
          <p class="adm-note"><?= icon('shield') ?><span>Sans domaine des sites, les sites s’affichent en <strong>mode isolé</strong> : leurs scripts fonctionnent, mais sans cookies, stockage local (<code>localStorage</code>) ni service worker. Seul un domaine des sites, qui donne à chaque site sa propre adresse, les permet en toute sécurité.</span></p>
        <?php endif; ?>
      </fieldset>

      <fieldset class="adm-fs">
        <legend><?= icon('link') ?>Liens et domaines</legend>
        <label class="switch"><input type="checkbox" name="pretty_urls" value="1" <?= setting('pretty_urls', '1') === '1' ? 'checked' : '' ?><?= $ro ?>><span class="track"></span>
          <span class="switch-text">Liens courts<small>Adresses du type <span class="mono"><?= e(url('s/…')) ?></span> et <span class="mono">…/site/mon-site/</span>. Nécessite la réécriture d’URL (.htaccess).</small></span></label>
        <label><span>Domaine des contenus <span class="adm-opt">facultatif</span></span>
          <input name="content_host" value="<?= e(content_host()) ?>" placeholder="ex. files.yabiso.cloud" autocomplete="off" spellcheck="false"<?= $ro ?>>
          <small>Un second sous-domaine qui pointe vers <strong>le même dossier</strong> que ce panneau. Les liens de lecture directe et les sites l’utilisent : ainsi, leurs pages n’ont jamais accès aux comptes du panneau.
          Tous les membres partagent ce domaine : les sites y restent en mode isolé (sans cookies, stockage local ni service worker). Pour les permettre, configurez plutôt un <strong>domaine des sites</strong> ci-dessus.</small>
        </label>
      </fieldset>

      <fieldset class="adm-fs">
        <legend><?= icon('trash') ?>Corbeille</legend>
        <label class="switch"><input type="checkbox" name="trash_enabled" value="1" <?= trash_enabled() ? 'checked' : '' ?><?= $ro ?>><span class="track"></span>
          <span class="switch-text">Activer la corbeille<small>Sinon, les suppressions sont définitives.</small></span></label>
        <label>Suppression définitive après
          <span class="adm-unit"><input type="number" name="trash_days" min="1" max="3650" inputmode="numeric" value="<?= (int)setting('trash_days', '30') ?>" aria-label="Nombre de jours"<?= $ro ?>><span>jours</span></span>
        </label>
        <label class="switch"><input type="checkbox" name="trash_counts_quota" value="1" <?= setting('trash_counts_quota', '1') === '1' ? 'checked' : '' ?><?= $ro ?>><span class="track"></span>
          <span class="switch-text">La corbeille compte dans le quota du membre<small>Recommandé : évite qu’un membre dépasse son espace en supprimant puis en renvoyant des fichiers.</small></span></label>
      </fieldset>

      <fieldset class="adm-fs">
        <legend><?= icon('mail') ?>E-mails</legend>
        <label>Adresse d’expédition
          <input type="email" name="mail_from" value="<?= e(setting('mail_from', '')) ?>" placeholder="ex. no-reply@yabiso.cloud"<?= $ro ?>>
          <small>Utilisée pour « Mot de passe oublié ». Créez cette adresse dans hPanel › E-mails pour une meilleure délivrabilité.</small>
        </label>
      </fieldset>

      <?php if ($isAdmin): ?>
      <div class="adm-savebar">
        <span class="muted small">Les changements s’appliquent à tous les membres.</span>
        <button class="btn primary"><?= icon('check') ?><span>Enregistrer les paramètres</span></button>
      </div>
      <?php endif; ?>
    </form>
  </section>

  <?php /* ============================ Journal ============================ */ ?>
  <section data-panel="logs" aria-label="Journal">
    <?php if ($logs): ?>
    <div class="adm-toolbar" data-filter="#logsList" data-filter-empty="#logsNone" data-filter-limit="40" data-filter-more="#logsMore">
      <div class="input-icon adm-search"><?= icon('search') ?><input type="search" data-filter-q placeholder="Rechercher dans le journal…" aria-label="Rechercher dans le journal"></div>
      <span class="adm-spacer"></span>
      <span class="muted small"><?= count($logs) > 1 ? count($logs) . ' dernières actions' : '1 action' ?></span>
    </div>
    <div class="card adm-journal" id="logsList">
      <?php $day = null;
      foreach ($logs as $l):
          $d = admin_day(admin_ts($l['created_at']));
          if ($d !== $day): if ($day !== null) echo '</ul>'; $day = $d; ?>
        <h3 class="adm-day" data-day><?= e($d) ?></h3>
        <ul class="adm-list adm-logs">
          <?php endif; echo admin_log_row($l, false);
      endforeach; ?>
        </ul>
      <p class="adm-none adm-filter-none" id="logsNone" hidden><?= icon('search') ?><span>Aucune action ne correspond à votre recherche.</span></p>
      <div class="adm-more-row" id="logsMore" hidden><button type="button" class="btn soft sm"><?= icon('chevron-down') ?><span>Afficher plus</span></button></div>
    </div>
    <?php else: ?>
      <div class="card"><?= empty_state('activity', 'Aucune activité', 'Les connexions, envois de fichiers et créations de sites apparaîtront ici.') ?></div>
    <?php endif; ?>
  </section>
</div>
<?php page_footer();

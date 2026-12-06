<?php
/**
 * Gestionnaire de fichiers réutilisable (Mes fichiers, page d'un site, modération).
 *
 *   file_manager([
 *     'owner' => $membre,          // obligatoire : membre dont on affiche l'espace
 *     'as'    => null|int,         // id du membre en mode modération (personnel uniquement)
 *     'base'  => '',               // dossier racine affiché ('' = tout l'espace) ; impossible de remonter au-dessus
 *     'label' => 'Mes fichiers',   // nom de la racine dans le fil d'Ariane
 *     'site'  => null|array,       // site lié : liens « Voir sur le site », import ZIP, conseils
 *     'hash'  => true|false,       // mémorise le dossier courant dans l'adresse (#/…) ; défaut : base === ''
 *   ]);
 *
 * La page doit charger le script : page_header('…', '…', ['js' => ['files.js']]).
 * Événement émis après chaque affichage : 'fm:change' (detail : { path, items, used, quota }).
 */
function file_manager(array $o): void {
    $owner = $o['owner'];
    $as = !empty($o['as']) ? (int)$o['as'] : null;
    $base = clean_rel($o['base'] ?? '');
    $site = $o['site'] ?? null;
    $attrs = [
        'data-fm'        => '',
        'data-api'       => url('api.php'),
        'data-dl'        => url('download.php'),
        'data-as'        => $as ? (string)$as : '',
        'data-base'      => $base,
        'data-label'     => (string)($o['label'] ?? ($base === '' ? 'Mes fichiers' : basename($base))),
        'data-hash'      => ($o['hash'] ?? ($base === '')) ? '1' : '0',
        'data-sites'     => (sites_enabled() && !$as) ? '1' : '0',
        'data-sites-url' => url('sites.php'),
        'data-site-page' => url('site.php'),
        'data-trash-url' => url('trash.php' . ($as ? '?as=' . $as : '')),
        'data-site-url'  => $site ? site_url($site) : '',
        'data-site-id'   => $site ? (string)(int)$site['id'] : '',
        'data-zip'       => class_exists('ZipArchive') ? '1' : '0',
        'data-trash'     => trash_enabled() ? '1' : '0',
    ];
    echo '<div class="fm"';
    foreach ($attrs as $k => $v) echo ' ' . $k . '="' . e($v) . '"';
    echo '>';
    echo '<div class="fm-panel" aria-busy="true">';
    for ($i = 0; $i < 5; $i++) {
        echo '<div class="fm-row"><span></span><div class="fm-name"><span class="skeleton" style="width:38px;height:38px;border-radius:10px"></span>'
           . '<span class="skeleton" style="height:12px;width:' . (40 + ($i * 13) % 35) . '%"></span></div><span></span><span></span><span></span></div>';
    }
    echo '</div><noscript><div class="alert warn">Activez JavaScript pour gérer vos fichiers.</div></noscript></div>';
}

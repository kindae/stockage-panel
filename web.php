<?php
/**
 * Service public des sites hébergés (HTML, CSS, JavaScript, images…).
 * Aucun code serveur des membres n'est jamais exécuté : les fichiers sont lus et envoyés tels quels.
 *   /site/SLUG/chemin        (réécriture .htaccess)
 *   /web.php/SLUG/chemin     (sans réécriture d'URL)
 *   https://SLUG.domaine/    (sous-domaines : voir sites-host/)
 */
if (!defined('YABISO_PUBLIC')) define('YABISO_PUBLIC', true);
require __DIR__ . '/inc/bootstrap.php';

[$slug, $path, $prefix] = site_parse_request();
site_handle((string)$slug, $path, $prefix);

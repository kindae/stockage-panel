<?php
/**
 * Racine web des sites en sous-domaines (facultatif).
 * Créez un sous-domaine générique (ex. *.yabiso.site) dont la racine est CE dossier,
 * puis indiquez « yabiso.site » dans Administration › Paramètres › Domaine des sites.
 */
define('YABISO_PUBLIC', true);
define('YABISO_SITE_HOST', true);
require dirname(__DIR__) . '/web.php';

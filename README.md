# Yabiso Cloud Stockage

Espace privé pour **stocker vos fichiers** et **héberger vos sites web** (HTML, CSS, JavaScript),
à installer sur **bd.yabiso.cloud**. PHP 8 avec **SQLite** (aucune configuration) ou
**MySQL / MariaDB** (fichier `database/yabiso.sql` à importer dans phpMyAdmin).

## Deux usages, au choix

À la première connexion, chaque membre choisit comment il veut utiliser son espace
(modifiable à tout moment dans **Mon compte**) :

| Choix | Ce que le membre voit |
|---|---|
| **Héberger des sites** | « Mes sites » en premier : créer un site en 1 minute, l’adresse prête à partager. |
| **Stocker des fichiers** | « Mes fichiers » : envoyer, ranger, partager par lien. |
| **Les deux** | Tout, avec les sites et les fichiers côte à côte. |

L’interface a été entièrement repensée : design clair et sombre (automatique ou au choix),
navigation latérale simple, adaptée au téléphone, sans emoji ni dépendance externe
(aucun CDN, aucun outil de compilation).

## Hébergement de sites (HTML, CSS, JavaScript — jamais de PHP)

- **Créer un site** en trois clics : un nom, une adresse (`mon-site`), un point de départ :
  - un **modèle** prêt à modifier (« Vitrine » ou « Page vierge ») ;
  - un **site vide** à remplir ;
  - un **dossier existant** de « Mes fichiers » (menu ⋯ › *Publier comme site*).
- Adresse du site : `https://bd.yabiso.cloud/site/mon-site/` — ou, si un domaine des sites
  est configuré, `https://mon-site.votre-domaine/` (voir plus bas).
- **Mettre à jour** : importer un **ZIP** (le dossier racine de l’archive est retiré
  automatiquement), glisser-déposer des fichiers ou un dossier, ou modifier les pages
  directement dans l’éditeur intégré (Ctrl+S). Les fichiers du même nom sont remplacés, les
  autres sont conservés ; à l’import d’un ZIP à la racine d’un site, vous pouvez aussi choisir
  de remplacer tout le site.
- **Adresses propres** : `/contact` affiche `contact.html`, `/blog/` affiche `blog/index.html`.
- **Page 404 personnalisée** : ajoutez un fichier `404.html` à la racine du site.
- **Application monopage** (React, Vue, Svelte…) : option qui renvoie `index.html` pour toutes
  les adresses inconnues.
- **Mettre hors ligne / en ligne** en un clic, changer l’adresse, compteur de visites.
- Cache navigateur avec revalidation (ETag) : les visiteurs voient toujours la dernière version.
- **Sécurité** : le code serveur (`.php`, `.phtml`, `.cgi`, `.py`, `.sh`…) n’est **jamais
  exécuté** ni servi (page 403 explicative) ; les fichiers cachés (`.env`, `.git`…) ne sont
  jamais servis ; sauf sur un « domaine des sites » (une adresse par site, voir plus bas),
  les sites sont servis en **mode isolé** (`CSP sandbox`) : ils ne peuvent ni lire la session
  des membres, ni lire ou modifier les données des autres sites (cookies, `localStorage`,
  service workers désactivés).
- L’administration fixe le nombre maximum de sites par membre, peut désactiver la
  fonctionnalité et **suspendre** un site (contenu abusif). Le propriétaire d’un site suspendu
  ne peut plus le modifier, le supprimer ni le republier, ni déplacer, copier, supprimer ou
  partager ses fichiers : seule l’administration peut le rétablir ou le supprimer. Son contenu
  n’est plus diffusé nulle part (ni par un site publié sur un dossier parent, ni par un lien de
  partage, ZIP compris). Les autres sites publiés dans son dossier ne sont pas suspendus avec lui.

## Fonctionnalités

**Membres**
- Inscription uniquement avec un **code d’inscription** fourni par l’administration.
- Chaque membre a son **propre dossier** (au nom de son identifiant) et ne voit que lui.
- Envoi de fichiers et de **dossiers entiers** (boutons ou glisser-déposer n’importe où sur la
  page), file d’envoi avec progression, nouvelle tentative et annulation. Si un fichier existe
  déjà : **Remplacer** ou **Garder les deux**.
- **Importer un ZIP** (extrait sur place) ou **Extraire ici** une archive déjà envoyée.
- Créer des dossiers et des fichiers, **renommer** (F2), **déplacer** (glisser un élément sur un
  dossier ou dans le fil d’Ariane), **copier**, **supprimer** (touche Suppr), sélection multiple
  (Ctrl/Maj + clic, Ctrl+A), menu contextuel (clic droit).
- **Aperçu** des images, vidéos, sons, PDF, SVG et fichiers texte, avec ← / → pour passer au
  fichier suivant ; affichage en **liste** ou en **grille** avec vignettes.
- **Modifier en ligne** les fichiers texte (html, css, js, json, xml, yaml, txt, md, dart, kt…) — Ctrl+S pour enregistrer.
- **🔗 Lien** sur chaque fichier/dossier :
  - page de téléchargement : `https://bd.yabiso.cloud/s/JETON`
  - téléchargement direct : `https://bd.yabiso.cloud/s/JETON/dl`
  - **lecture directe** (affichage dans le navigateur, une WebView, `fetch()`…) :
    `https://bd.yabiso.cloud/s/JETON/v/config.json` — JSON, HTML, CSS, JS, images, SVG, PDF,
    vidéo, audio, polices… avec le bon `Content-Type`, CORS ouvert (`Access-Control-Allow-Origin: *`),
    cache court + ETag.
  - **site d’un dossier** (WebView) : `https://bd.yabiso.cloud/s/JETON/f/` ouvre `index.html`,
    et les chemins relatifs (`css/app.css`, `img/logo.png`) fonctionnent.
  - fichier d’un dossier partagé : `https://bd.yabiso.cloud/s/JETON/f/chemin/fichier.json`
  - dossier partagé téléchargeable en ZIP.
- Les liens suivent les fichiers renommés/déplacés ; page « Mes liens » pour les désactiver.
- **Options de chaque lien** : date d’expiration, mot de passe, nombre maximum de
  téléchargements, note privée, désactivation temporaire, compteurs (téléchargements / lectures).
  Un lien protégé donne aussi une **clé** (`?k=…`) pour l’utiliser dans une application sans
  saisir le mot de passe.
- **Corbeille** : les suppressions sont restaurables pendant 30 jours (réglable), puis
  effacées automatiquement.
- **Copier / dupliquer** fichiers et dossiers, **recherche** dans tout son espace,
  **tri** par nom, taille ou date.
- **Mot de passe oublié** : lien de réinitialisation envoyé par e-mail (valable 1 heure).
- Quota (200 Mo par défaut) avec barre d’utilisation.

**Administration** (`/admin.php`) — administrateur et modérateurs
- Code d’inscription principal visible seulement ici ; **changé automatiquement après chaque
  inscription** (option), régénérable ou personnalisable ; inscriptions ouvrables/fermables.
- **Codes d’invitation supplémentaires** : nombre d’inscriptions limité, date d’expiration,
  quota et rôle attribués automatiquement, lien d’inscription prérempli et message
  d’invitation prêt à copier (WhatsApp, e-mail).
- Recherche et filtre des membres ; corbeille de chaque membre accessible à l’administration.
- Quota par défaut modifiable (admin) + **quota personnalisé par membre** (vide = défaut).
- Suspendre/réactiver, réinitialiser le mot de passe, supprimer un membre, parcourir ses fichiers.
- Création manuelle de comptes, journal d’activité.
- Rôles : **Administrateur** (tout), **Modérateur** (gère uniquement les membres simples,
  voit le code, ne change pas les paramètres globaux ni les rôles).

## Installation (cPanel / hébergement mutualisé)

1. Dans cPanel › **Sous-domaines**, créez `bd.yabiso.cloud` (racine, ex. `public_html/bd`).
2. Envoyez tout le contenu de ce dépôt dans ce dossier (Gestionnaire de fichiers ou Git).
3. Activez le **SSL** (cPanel › SSL/TLS Status › AutoSSL) pour le sous-domaine.
4. Vérifiez PHP ≥ 8.0 avec les extensions `pdo_sqlite`, `fileinfo`, `zip` (Sélecteur PHP).
5. Base de données : par défaut **SQLite**, rien à faire (le fichier est créé dans `data/`).
   Pour **MySQL / MariaDB**, voir la section ci-dessous.
6. Ouvrez `https://bd.yabiso.cloud` : la page **Installation** crée le compte administrateur.
7. Dans Administration, copiez le **code d’inscription** et envoyez-le avec le lien
   `https://bd.yabiso.cloud/register.php` à la personne à inscrire.

### Utiliser MySQL / MariaDB (Hostinger)
1. hPanel › **Bases de données › Gestion** : créez une base, un utilisateur et un mot de passe.
2. **phpMyAdmin** › sélectionnez la base › **Importer** › choisissez `database/yabiso.sql`.
3. Copiez `config.sample.php` en `config.php` et remplissez :
   ```php
   'db' => ['driver' => 'mysql', 'host' => 'localhost', 'port' => 3306,
            'name' => 'u123456789_yabiso', 'user' => 'u123456789_yabiso', 'pass' => '…'],
   ```
4. Ouvrez le site : la page **Installation** crée le compte administrateur.

Les mises à jour du schéma sont **automatiques** (SQLite comme MySQL) : les tables et colonnes
manquantes sont ajoutées sans perte de données. Le schéma est défini dans `inc/schema.php` ;
après une modification, régénérez les fichiers SQL avec `php bin/export-sql.php`.

> Passer d’une installation SQLite existante à MySQL ne transfère pas automatiquement les
> comptes : faites-le sur une installation neuve, ou demandez un script de migration.

### E-mails
« Mot de passe oublié » utilise la fonction `mail()` de l’hébergeur. Créez une adresse
(ex. `no-reply@yabiso.cloud`) dans hPanel › E-mails et indiquez-la dans Administration ›
Paramètres pour une meilleure délivrabilité.

### Taille maximale des fichiers
La limite par fichier dépend de PHP (`upload_max_filesize` / `post_max_size`). Le fichier
`.user.ini` la fixe à 256 Mo ; si l’hébergeur l’ignore, modifiez-la dans cPanel ›
**Sélecteur PHP › Options** (ou MultiPHP INI Editor). La limite actuelle est affichée dans
l’administration.

### Sécurité
- `data/` (base SQLite) et `storage/` (fichiers) sont bloqués par `.htaccess` ; les fichiers
  ne sont servis que via PHP, après contrôle d’accès. Pour plus de sûreté, placez-les hors de
  la racine web : copiez `config.sample.php` en `config.php` et changez `data_dir` / `storage_dir`.
- Sur **Nginx** (pas de `.htaccess`), ajoutez :
  ```nginx
  location ~ ^/(data|storage|inc|database|bin|docs|templates)/ { deny all; }
  location ~ ^/site/([a-z0-9-]+)/?$ { rewrite ^/site/([a-z0-9-]+)/?$ /web.php?n=$1 last; }
  location ~ ^/site/([a-z0-9-]+)/(.+)$ { rewrite ^/site/([a-z0-9-]+)/(.+)$ /web.php?n=$1&p=$2 last; }
  location ~ ^/s/([A-Za-z0-9_-]+)/dl/?$ { rewrite ^/s/([^/]+)/dl/?$ /s.php?t=$1&dl=1 last; }
  location ~ ^/s/([A-Za-z0-9_-]+)/v(/.*)?$ { rewrite ^/s/([^/]+)/v(/.*)?$ /s.php?t=$1&raw=1 last; }
  location ~ ^/s/([A-Za-z0-9_-]+)/f/?$ { rewrite ^/s/([^/]+)/f/?$ /s.php?t=$1&raw=1 last; }
  location ~ ^/s/([A-Za-z0-9_-]+)/f/(.+)$ { rewrite ^/s/([^/]+)/f/(.+)$ /s.php?t=$1&p=$2&raw=1 last; }
  location ~ ^/s/([A-Za-z0-9_-]+)/?$ { rewrite ^/s/([^/]+)/?$ /s.php?t=$1 last; }
  ```
  Sans réécriture d’URL, décochez « Liens courts » dans l’administration : les sites utilisent
  alors `https://bd.yabiso.cloud/web.php/mon-site/`.
- Mots de passe hachés (bcrypt), protection CSRF, limitation des tentatives de connexion,
  protection contre la traversée de chemins.

### Pages HTML partagées et WebView
Un fichier HTML d’un membre affiché sur `bd.yabiso.cloud` pourrait, s’il était malveillant,
voler la session d’un administrateur. Par défaut, le HTML/SVG est donc servi en **mode isolé**
(`CSP sandbox`) : les scripts, formulaires et CDN fonctionnent, mais pas les cookies ni le
`localStorage`.

Vous pouvez créer un **2ᵉ sous-domaine** (ex. `files.yabiso.cloud`) dont la racine est **le même
dossier** que `bd.yabiso.cloud`, activer le SSL, puis l’indiquer dans Administration › Paramètres ›
« Domaine des contenus ». Les liens de lecture et les sites utiliseront ce domaine (sans session,
sans accès au panneau) : les pages HTML partagées par lien y sont servies sans mode isolé (utile
pour une WebView). Attention : tous les membres partagent ce domaine, donc une même origine.
Les **sites** y restent en mode isolé, aucun service worker n’y est accepté, et une page partagée
ne doit pas y conserver de données sensibles (cookies, `localStorage`) : une autre page du même
domaine pourrait les lire.

**Seul le « domaine des sites »** (une adresse par site, section suivante) permet aux sites
d’utiliser cookies, `localStorage` et service workers en toute sécurité.

### Sites en sous-domaines (facultatif)
Par défaut, les sites sont servis sur `https://bd.yabiso.cloud/site/mon-site/`. Pour des adresses
du type `https://mon-site.yabiso.site/` :

1. Faites pointer un **domaine générique** vers l’hébergement (enregistrement DNS
   `*.yabiso.site` → l’adresse IP du serveur).
2. Dans cPanel › **Sous-domaines**, créez le sous-domaine `*` de ce domaine avec pour racine le
   dossier **`sites-host/`** de ce dépôt (ex. `public_html/bd/sites-host`). Activez le SSL
   (certificat générique, ou AutoSSL si l’hébergeur le permet).
3. Dans Administration › Paramètres, indiquez `yabiso.site` dans **Domaine des sites**.

Sur ce domaine, chaque site a sa propre origine : il ne partage rien avec le panneau ni avec
les autres sites. Les sites y sont donc servis sans restriction (cookies, `localStorage`,
service workers, formulaires) et en toute sécurité. C’est la seule configuration qui le permet :
sur le domaine du panneau ou le domaine des contenus, les sites restent en mode isolé.

### Sauvegarde
Sauvegardez les dossiers `data/` et `storage/` (la corbeille est dans `storage/.trash/`),
ainsi que la base MySQL si vous l’utilisez (phpMyAdmin › Exporter).

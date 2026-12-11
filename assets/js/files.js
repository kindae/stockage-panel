/* =====================================================================
   Yabiso — gestionnaire de fichiers
   Monté automatiquement sur chaque <div data-fm> (voir inc/filemanager.php).
   Utilisé par « Mes fichiers », la page d'un site et la modération.
   ===================================================================== */
(() => {
  'use strict';
  if (!window.Y) return;
  const { $, $$, esc, human, fmtDate, fmtRel, ic, ficon, kindOf, toast, modal, menu } = Y;

  const IMG = /^(png|jpe?g|gif|webp|avif|bmp|ico)$/;
  const SERVER_CODE = /\.(php\d?|phtml|phar|cgi|pl|asp|aspx|jsp|py|rb|sh)$/i;
  const JUNK = /^(\.DS_Store|Thumbs\.db|desktop\.ini)$/i;
  const TEXT_EXT = new Set(('txt md json xml yml yaml csv tsv html htm css scss less js mjs ts jsx tsx map svg webmanifest php py java kt kts ' +
    'swift dart gradle properties ini env sh bat sql log plist conf cfg toml vue c h cpp m rb go rs gitignore').split(' '));
  const collator = new Intl.Collator('fr', { numeric: true, sensitivity: 'base' });
  const fine = matchMedia('(pointer:fine)').matches;

  const encPath = p => String(p).split('/').map(encodeURIComponent).join('/');
  const join = (a, b) => (a && b ? a + '/' + b : a || b || '');
  const dirname = p => { const i = p.lastIndexOf('/'); return i < 0 ? '' : p.slice(0, i); };
  const basename = p => p.slice(p.lastIndexOf('/') + 1);
  const extOf = n => { const i = n.lastIndexOf('.'); return i > 0 ? n.slice(i + 1).toLowerCase() : ''; };
  const plural = (n, one, many) => n + ' ' + (n > 1 ? many : one);
  const ls = (k, v) => { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch { return null; } };
  const debounce = (fn, ms) => { let t; const f = (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; f.cancel = () => clearTimeout(t); return f; };
  const emptyHtml = (icon, title, text, actions = '') => `<div class="empty"><div class="empty-art">${ic(icon)}</div><h3>${esc(title)}</h3>` +
    (text ? `<p>${text}</p>` : '') + (actions ? `<div class="empty-actions">${actions}</div>` : '') + '</div>';
  const siteIcon = (size = '') => `<span class="ficon k-site${size ? ' ' + size : ''}">${ic('globe')}</span>`;

  function mount(root) {
    const D = root.dataset;
    const AS = D.as || '';
    const BASE = (D.base || '').replace(/^\/+|\/+$/g, '');
    const cfg = {
      api: D.api, dl: D.dl, label: D.label || 'Mes fichiers', hash: D.hash === '1', sites: D.sites === '1',
      sitesUrl: D.sitesUrl || 'sites.php', sitePage: D.sitePage || 'site.php', trashUrl: D.trashUrl || 'trash.php',
      siteId: D.siteId || '', zip: D.zip === '1', trash: D.trash === '1',
    };
    const siteMode = !!cfg.siteId;
    const sortSaved = (ls('ys_sort') || 'name:asc').split(':');
    const st = {
      cwd: BASE, items: [], here: null, sel: new Set(), last: -1, view: ls('ys_view') === 'grid' ? 'grid' : 'list',
      sort: { key: ['name', 'size', 'mtime'].includes(sortSaved[0]) ? sortSaved[0] : 'name', dir: sortSaved[1] === 'desc' ? 'desc' : 'asc' },
      q: '', results: null, error: null, flash: new Set(), used: 0, quota: 0, maxUpload: 0, token: 0, stoken: 0, loaded: false,
      shown: [], target: null, pendingFlash: null,
    };
    const baseTitle = document.title;
    let internalDrag = null;

    /* ---------- utilitaires liés à ce gestionnaire ---------- */
    const api = (action, data = {}, opts = {}) => Y.api(action, data, { ...opts, as: AS, url: cfg.api });
    const inBase = p => !BASE || p === BASE || p.startsWith(BASE + '/');
    const clamp = p => { p = String(p || '').replace(/^\/+|\/+$/g, ''); return inBase(p) ? p : BASE; };
    const relLabel = p => (BASE ? p.slice(BASE.length + 1) : p);
    const dlUrl = (p, dl) => cfg.dl + '?path=' + encodeURIComponent(p) + (dl ? '&dl=1' : '') + (AS ? '&as=' + encodeURIComponent(AS) : '');
    const sitePageUrl = id => cfg.sitePage + '?id=' + encodeURIComponent(id);
    const visible = () => st.results || sorted(st.items);
    const findItem = p => (st.results || st.items).find(x => x.path === p);
    const editable = it => !it.dir && (it.editable || (TEXT_EXT.has(it.ext) && it.size <= 2 * 1024 * 1024));
    /** Lien public d'un fichier ou dossier quand il fait partie d'un site publié. */
    function siteLink(it) {
      if (it.dir && it.site) return it.site.url;
      const h = st.here;
      if (!h) return '';
      if (h.path !== '' && it.path !== h.path && !it.path.startsWith(h.path + '/')) return '';
      let rel = h.path === '' ? it.path : it.path.slice(h.path.length + 1);
      // Les fichiers cachés (.env…) et le code serveur (PHP…) ne sont jamais servis par un site.
      if (rel.split('/').some(seg => seg.startsWith('.')) || (!it.dir && SERVER_CODE.test(rel))) return '';
      if (/(^|\/)index\.html?$/i.test(rel)) rel = rel.replace(/index\.html?$/i, '');
      return h.url + encPath(rel).replace(/^\/$/, '');
    }

    function sorted(items) {
      const { key, dir } = st.sort, m = dir === 'desc' ? -1 : 1;
      return [...items].sort((a, b) => {
        if (a.dir !== b.dir) return a.dir ? -1 : 1;
        let r = 0;
        if (key === 'size') r = (a.size || 0) - (b.size || 0);
        else if (key === 'mtime') r = a.mtime - b.mtime;
        if (!r) r = collator.compare(a.name, b.name);
        return r * m;
      });
    }

    /* ---------- squelette ---------- */
    root.innerHTML = `
      <div class="fm-toolbar">
        <button type="button" class="btn primary" data-act="new" aria-haspopup="menu">${ic('plus')}<span>Nouveau</span></button>
        <button type="button" class="btn soft" data-act="upload">${ic('upload')}<span>Envoyer</span></button>
        ${siteMode && cfg.zip ? `<button type="button" class="btn soft hide-sm" data-act="zip">${ic('package')}<span>Importer un ZIP</span></button>` : ''}
        <label class="input-icon fm-search">${ic('search')}<input type="search" data-search enterkeyhint="search"
          placeholder="Rechercher…" aria-label="${siteMode ? 'Rechercher dans le site' : 'Rechercher un fichier'}" title="Raccourci : /"></label>
        <span class="spacer"></span>
        <button type="button" class="btn ghost icon" data-act="share-cwd" title="Partager ce dossier" aria-label="Partager ce dossier">${ic('link')}</button>
        <div class="segmented icons" role="group" aria-label="Affichage">
          <button type="button" data-view="list" title="Liste" aria-label="Affichage en liste">${ic('list')}</button>
          <button type="button" data-view="grid" title="Grille" aria-label="Affichage en grille">${ic('grid')}</button>
        </div>
      </div>
      <nav class="crumbs" aria-label="Emplacement" data-crumbs></nav>
      <div data-banner></div>
      <div class="fm-panel" data-fmpanel aria-busy="true">${root.querySelector('.fm-panel')?.innerHTML || ''}</div>
      <div class="fm-status" data-status></div>
      <div class="fm-selbar" data-selbar hidden role="toolbar" aria-label="Sélection">
        <span class="count" data-selcount></span>
        <a class="btn sm" data-seldl hidden>${ic('download')}<span>Télécharger</span></a>
        <button type="button" class="btn sm" data-act="sel-move">${ic('move')}<span>Déplacer</span></button>
        <button type="button" class="btn sm" data-act="sel-copy">${ic('copy')}<span>Copier</span></button>
        <button type="button" class="btn sm danger" data-act="sel-delete">${ic('trash')}<span>Supprimer</span></button>
        <button type="button" class="btn sm icon" data-act="sel-clear" title="Annuler la sélection" aria-label="Annuler la sélection">${ic('x')}</button>
      </div>
      <input type="file" multiple hidden data-in="files">
      <input type="file" multiple hidden webkitdirectory data-in="dir">
      <input type="file" hidden accept=".zip,application/zip,application/x-zip-compressed" data-in="zip">`;
    const panel = $('[data-fmpanel]', root), crumbs = $('[data-crumbs]', root), banner = $('[data-banner]', root);
    const status = $('[data-status]', root), selbar = $('[data-selbar]', root), search = $('[data-search]', root);
    const inFiles = $('[data-in=files]', root), inDir = $('[data-in=dir]', root), inZip = $('[data-in=zip]', root);

    const overlay = document.createElement('div');
    overlay.className = 'fm-drop';
    overlay.innerHTML = `<div class="fm-drop-box">${ic('upload-cloud')}<span data-droptext></span><small>Les dossiers sont envoyés avec tout leur contenu.</small></div>`;
    document.body.appendChild(overlay);

    /* ---------- chargement ---------- */
    async function load(path = st.cwd, { quiet = false, flash = null, changed = false } = {}) {
      path = clamp(path);
      st.target = path; // dossier demandé (« Réessayer » le recharge même si le chargement échoue)
      const token = ++st.token;
      if (!quiet) panel.setAttribute('aria-busy', 'true');
      try {
        const j = await api('list', { path }, { method: 'GET' });
        if (token !== st.token) return;
        const moved = j.path !== st.cwd;
        st.cwd = j.path;
        st.items = j.items.map(it => ({ ...it, path: join(j.path, it.name) }));
        st.here = j.here || null;
        st.used = j.used; st.quota = j.quota; st.maxUpload = j.max_upload || 0; st.error = null; st.loaded = true;
        if (moved) { st.sel.clear(); st.last = -1; }
        else { const keep = new Set(st.items.map(x => x.path)); [...st.sel].forEach(p => keep.has(p) || st.sel.delete(p)); }
        // « Afficher l'emplacement » : l'élément à mettre en évidence est mémorisé avant la navigation.
        if (!flash && st.pendingFlash && dirname(st.pendingFlash) === st.cwd) flash = st.pendingFlash;
        st.pendingFlash = null;
        st.flash = new Set(flash ? [].concat(flash) : []);
        if (!AS) Y.setQuota(j.used, j.quota);
        if (cfg.hash) {
          const h = '#/' + encPath(st.cwd);
          if (decodeURIComponent(location.hash) !== decodeURIComponent(h)) history.replaceState(null, '', h);
          document.title = st.cwd ? basename(st.cwd) + ' · ' + baseTitle : baseTitle;
        }
        render();
        if (st.flash.size) { $('.fm-flash', panel)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); st.flash.clear(); }
        root.dispatchEvent(new CustomEvent('fm:change', { bubbles: true, detail: { path: st.cwd, items: st.items, used: j.used, quota: j.quota, here: st.here, changed } }));
      } catch (e) {
        if (token !== st.token) return;
        st.error = e.message; st.results = null;
        render();
      } finally {
        if (token === st.token) panel.removeAttribute('aria-busy');
      }
    }
    /** Recharge après une modification (envoi, enregistrement, suppression…) : fm:change aura detail.changed = true. */
    const reload = opts => load(st.cwd, { quiet: true, changed: true, ...opts });

    function navigate(path) {
      path = clamp(path);
      if (st.results) { st.results = null; st.q = ''; search.value = ''; }
      if (cfg.hash) {
        const h = '#/' + encPath(path);
        if (decodeURIComponent(location.hash) === decodeURIComponent(h)) load(path);
        else location.hash = h; // → hashchange → load()
      } else load(path);
    }
    const fromHash = () => {
      const h = location.hash;
      if (!h.startsWith('#/')) return BASE;
      try { return clamp(decodeURIComponent(h.slice(2))); } catch { return BASE; }
    };
    if (cfg.hash) addEventListener('hashchange', () => {
      if (!location.hash.startsWith('#/') && location.hash !== '') return;
      const p = fromHash();
      if (p !== st.cwd || st.results || st.error) { if (st.results) { st.results = null; search.value = ''; } load(p); }
    });

    /* ---------- affichage ---------- */
    function render() {
      // Le focus clavier est sur une ligne : on le remet au même endroit après l'affichage (la liste est reconstruite).
      const ae = document.activeElement;
      let keep = null;
      if (ae && panel.contains(ae)) {
        const ctl = ['data-more', 'data-open', 'data-share', 'data-sel'].find(a => ae.hasAttribute(a));
        const row = ae.closest('[data-i]');
        if (ctl && row) keep = { ctl, path: st.shown[+row.dataset.i]?.path, i: +row.dataset.i };
        else if (ae.matches('[data-sort], [data-all]')) keep = { sel: ae.dataset.sort ? `[data-sort="${ae.dataset.sort}"]` : '[data-all]' };
      }
      renderCrumbs(); renderBanner(); renderPanel(); renderStatus(); renderSel();
      $$('[data-view]', root).forEach(b => b.setAttribute('aria-pressed', String(b.dataset.view === st.view)));
      $('[data-act=share-cwd]', root).hidden = !!st.results || !!st.error || (siteMode && st.cwd === BASE);
      if (keep && keep.sel) $(keep.sel, panel)?.focus({ preventScroll: true });
      else if (keep) {
        const items = visible();
        let i = items.findIndex(x => x.path === keep.path);
        if (i < 0) i = Math.min(keep.i, items.length - 1);
        const el = i >= 0 ? $(`[data-i="${i}"] [${keep.ctl}]`, panel) : null;
        if (el) el.focus({ preventScroll: true });
      }
    }

    function renderCrumbs() {
      const parts = st.cwd && st.cwd !== BASE && !st.results ? relLabel(st.cwd).split('/') : [];
      const href = p => (cfg.hash ? '#/' + encPath(p) : '#');
      let html = `<a href="${href(BASE)}" data-nav="${esc(BASE)}">${ic(siteMode ? 'globe' : 'home')}<span>${esc(cfg.label)}</span></a>`;
      let acc = BASE;
      parts.forEach((name, i) => {
        acc = join(acc, name);
        html += `<span class="sep">${ic('chevron-right')}</span>`;
        html += i === parts.length - 1 && !st.results
          ? `<span class="crumb current" aria-current="page"><span>${esc(name)}</span></span>`
          : `<a href="${href(acc)}" data-nav="${esc(acc)}"><span>${esc(name)}</span></a>`;
      });
      if (st.results) html += `<span class="sep">${ic('chevron-right')}</span><span class="crumb current">${ic('search')}<span>Recherche « ${esc(st.q)} »</span></span>`;
      crumbs.innerHTML = html;
    }

    function renderBanner() {
      let html = '';
      const h = st.here;
      if (!st.results && !st.error && st.loaded) {
        if (h && !siteMode) {
          const isRoot = h.path === st.cwd;
          html += `<div class="fm-sitebar">${siteIcon('sm')}<div class="grow"><strong>${isRoot ? 'Ce dossier est publié comme site' : 'Ce dossier fait partie d’un site publié'}</strong>
            <span class="muted">« ${esc(h.title)} »${h.online ? '' : ' · hors ligne'}</span><span class="fm-sitebar-url"><br><a href="${esc(h.url)}" target="_blank" rel="noopener" class="mono small">${esc(h.url.replace(/^https?:\/\//, '').replace(/\/$/, ''))}</a></span></div>
            <a class="btn sm soft" href="${esc(h.url)}" target="_blank" rel="noopener">${ic('external')}<span>Voir le site</span></a>
            ${AS ? '' : `<a class="btn sm ghost hide-sm" href="${esc(sitePageUrl(h.id))}">${ic('settings')}<span>Gérer</span></a>`}</div>`;
        }
        // Sur la page du site, le bandeau de site.php ([data-when-no-index], mis à jour par sites.js) suffit.
        const pageBanner = siteMode && document.querySelector('.alert[data-when-no-index]');
        if (h && h.path === st.cwd && st.items.length && !pageBanner && !st.items.some(x => !x.dir && /^index\.html?$/i.test(x.name))) {
          html += `<div class="alert warn">${ic('alert')}<div class="grow">Il manque la page d’accueil <code>index.html</code> : c’est elle qui s’affiche quand on ouvre le site.</div>
            ${createIndexBtn('btn sm')}</div>`;
        }
      }
      banner.innerHTML = html;
    }

    /** Bouton « page d'accueil » : sur la page d'un site, même action que le bouton de site.php (page de départ). */
    const createIndexBtn = cls => siteMode && !AS
      ? `<button type="button" class="${cls}" data-act="site-index">${ic('file-plus')}<span>Créer une page d’accueil</span></button>`
      : `<button type="button" class="${cls}" data-act="create-index">${ic('file-plus')}<span>Créer index.html</span></button>`;

    function art(it, big) {
      if (!it.dir && IMG.test(it.ext) && it.size > 0 && it.size < 12 * 1024 * 1024) {
        return `<img ${big ? '' : 'class="fm-thumb"'} src="${esc(dlUrl(it.path))}" alt="" loading="lazy" decoding="async" data-thumb="${esc(it.ext)}">`;
      }
      if (it.dir && it.site) return siteIcon(big ? 'lg' : '');
      return ficon(it.ext, it.dir, big ? 'lg' : '');
    }
    function badges(it) {
      let b = '';
      // En modération (?as=), la page du site est réservée à son propriétaire : simple pastille, sans lien.
      if (it.site) b += AS
        ? `<span class="badge ${it.site.online ? 'ok' : 'warn'} dot" title="Site « ${esc(it.site.title)} »">${it.site.online ? 'Site en ligne' : 'Site hors ligne'}</span>`
        : `<a class="badge ${it.site.online ? 'ok' : 'warn'} dot" href="${esc(sitePageUrl(it.site.id))}" title="Site « ${esc(it.site.title)} »">${it.site.online ? 'Site en ligne' : 'Site hors ligne'}</a>`;
      if (it.shared) b += `<span class="badge brand" title="Un lien de partage existe">${ic('link')}<span class="hide-sm">Partagé</span></span>`;
      return b ? `<span class="badges">${b}</span>` : '';
    }
    const kindLabel = it => (it.dir ? (it.site ? 'Site web' : 'Dossier') : human(it.size));
    function subline(it) {
      if (st.results) {
        const d = dirname(it.path);
        return `<small>${ic('folder', 'sm')} ${esc(d && d !== BASE ? relLabel(d) : cfg.label)}</small>`;
      }
      return `<small class="fm-meta-sm">${esc(kindLabel(it))} · ${esc(fmtRel(it.mtime))}</small>`;
    }
    function quickActs(it) {
      const share = `<button type="button" class="btn icon sm ghost hide-xs" data-share title="Partager" aria-label="Partager ${esc(it.name)}">${ic('link')}</button>`;
      const dl = !it.dir || cfg.zip
        ? `<a class="btn icon sm ghost hide-xs" href="${esc(dlUrl(it.path, true))}" title="${it.dir ? 'Télécharger (ZIP)' : 'Télécharger'}" aria-label="Télécharger ${esc(it.name)}">${ic('download')}</a>` : '';
      return share + dl;
    }

    function rowHtml(it, i) {
      const sel = st.sel.has(it.path);
      return `<div class="fm-row${sel ? ' sel' : ''}${it.dir ? ' is-dir' : ''}${st.flash?.has(it.path) ? ' fm-flash' : ''}" data-i="${i}"${fine ? ' draggable="true"' : ''}>
        <label class="fm-check"><input type="checkbox" data-sel ${sel ? 'checked' : ''} aria-label="Sélectionner ${esc(it.name)}"></label>
        <div class="fm-name">${art(it)}<div class="fm-label"><button type="button" class="fm-open" data-open title="${esc(it.name)}">${esc(it.name)}</button>${subline(it)}</div>${badges(it)}</div>
        <span class="fm-size">${it.dir ? '<span class="muted">—</span>' : esc(human(it.size))}</span>
        <span class="fm-date" title="${esc(fmtDate(it.mtime))}">${esc(fmtRel(it.mtime))}</span>
        <div class="fm-acts">${quickActs(it)}<button type="button" class="btn icon sm ghost" data-more title="Plus d’actions" aria-label="Plus d’actions pour ${esc(it.name)}">${ic('more')}</button></div>
      </div>`;
    }
    function tileHtml(it, i) {
      const sel = st.sel.has(it.path);
      return `<div class="fm-tile${sel ? ' sel' : ''}${it.dir ? ' is-dir' : ''}${st.flash?.has(it.path) ? ' fm-flash' : ''}" data-i="${i}"${fine ? ' draggable="true"' : ''}>
        <label class="fm-check"><input type="checkbox" data-sel ${sel ? 'checked' : ''} aria-label="Sélectionner ${esc(it.name)}"></label>
        <button type="button" class="btn icon sm ghost fm-more" data-more title="Plus d’actions" aria-label="Plus d’actions pour ${esc(it.name)}">${ic('more')}</button>
        <div class="fm-tile-art">${art(it, true)}</div>
        <div class="fm-tile-body"><button type="button" class="fm-tile-name fm-open" data-open title="${esc(it.name)}">${esc(it.name)}</button>
          <div class="fm-tile-meta">${it.site ? `<span class="badge ${it.site.online ? 'ok' : 'warn'} dot">${it.site.online ? 'En ligne' : 'Hors ligne'}</span>` : esc(kindLabel(it))}
          ${it.shared ? `<span title="Partagé">${ic('link', 'sm')}</span>` : ''}<span>· ${esc(fmtRel(it.mtime))}</span></div></div>
      </div>`;
    }

    function renderPanel() {
      if (st.error) {
        panel.innerHTML = emptyHtml('alert', 'Impossible d’afficher ce dossier', esc(st.error),
          `<button type="button" class="btn primary" data-act="retry">${ic('refresh')}<span>Réessayer</span></button>` +
          (st.cwd !== BASE ? `<button type="button" class="btn soft" data-nav="${esc(BASE)}">${ic(siteMode ? 'globe' : 'home')}<span>Revenir à « ${esc(cfg.label)} »</span></button>` : ''));
        return;
      }
      const items = visible();
      st.shown = items; // liste affichée (sert à retrouver l'élément qui avait le focus au prochain affichage)
      if (!items.length) {
        if (st.results) {
          panel.innerHTML = emptyHtml('search', 'Aucun résultat', `Aucun fichier ni dossier ne correspond à « ${esc(st.q)} ».`,
            `<button type="button" class="btn soft" data-act="clear-search">${ic('x')}<span>Effacer la recherche</span></button>`);
        } else if (siteMode && st.cwd === BASE) {
          panel.innerHTML = emptyHtml('rocket', 'Votre site est vide',
            'Importez le ZIP de votre site, envoyez vos fichiers (HTML, CSS, JavaScript, images…) ou créez une première page.<br><span class="small">Astuce : glissez-déposez des fichiers ou un dossier directement ici.</span>',
            (cfg.zip ? `<button type="button" class="btn primary" data-act="zip">${ic('package')}<span>Importer un ZIP</span></button>` : '') +
            `<button type="button" class="btn soft" data-act="upload">${ic('upload')}<span>Envoyer des fichiers</span></button>` +
            createIndexBtn('btn ghost'));
        } else {
          const top = st.cwd === BASE;
          panel.innerHTML = emptyHtml(top ? 'upload-cloud' : 'folder', top ? 'Votre espace est vide' : 'Ce dossier est vide',
            'Glissez-déposez des fichiers ou des dossiers ici, ou utilisez le bouton ci-dessous.',
            `<button type="button" class="btn primary" data-act="upload">${ic('upload')}<span>Envoyer des fichiers</span></button>` +
            `<button type="button" class="btn soft" data-act="mkdir">${ic('folder-plus')}<span>Nouveau dossier</span></button>`);
        }
        return;
      }
      if (st.view === 'grid') {
        panel.innerHTML = `<div class="fm-grid">${items.map(tileHtml).join('')}</div>`;
        return;
      }
      const all = items.length > 0 && items.every(x => st.sel.has(x.path));
      const sortBtn = (key, label) => `<button type="button" data-sort="${key}"${st.sort.key === key && !st.results ? ` data-dir="${st.sort.dir}"` : ''}>${label}</button>`;
      panel.innerHTML = `<div class="fm-list">
        <div class="fm-row head"><label class="fm-check"><input type="checkbox" data-all ${all ? 'checked' : ''} aria-label="Tout sélectionner"></label>
          <span>${sortBtn('name', 'Nom')}</span><span class="fm-size">${sortBtn('size', 'Taille')}</span><span class="fm-date">${sortBtn('mtime', 'Modifié')}</span><span></span></div>
        ${items.map(rowHtml).join('')}</div>`;
    }

    function renderStatus() {
      if (st.error || !st.loaded) { status.innerHTML = ''; return; }
      const items = visible();
      if (st.results) { status.textContent = items.length >= 200 ? '200 premiers résultats' : plural(items.length, 'résultat', 'résultats'); return; }
      const nd = items.filter(x => x.dir).length, nf = items.length - nd;
      const total = items.reduce((s, x) => s + (x.size || 0), 0);
      const parts = [];
      if (nd) parts.push(plural(nd, 'dossier', 'dossiers'));
      if (nf) parts.push(plural(nf, 'fichier', 'fichiers') + ' · ' + human(total));
      status.innerHTML = parts.length ? esc(parts.join(', ')) + (fine ? ` <span class="hide-sm muted">— Astuce : glissez des fichiers depuis votre ordinateur pour les envoyer.</span>` : '') : '';
    }

    function renderSel() {
      const n = st.sel.size;
      selbar.hidden = n === 0;
      if (!n) return;
      $('[data-selcount]', selbar).textContent = n === 1 ? '1 élément sélectionné' : n + ' éléments sélectionnés';
      const dl = $('[data-seldl]', selbar);
      const one = n === 1 ? findItem([...st.sel][0]) : null;
      dl.hidden = !(one && (!one.dir || cfg.zip));
      if (!dl.hidden) dl.href = dlUrl(one.path, true);
    }
    function refreshSel() {
      const items = visible();
      $$('[data-i]', panel).forEach(el => {
        const it = items[+el.dataset.i]; if (!it) return;
        const on = st.sel.has(it.path);
        el.classList.toggle('sel', on);
        const c = $('[data-sel]', el); if (c) c.checked = on;
      });
      const all = $('[data-all]', panel);
      if (all) { all.checked = items.length > 0 && items.every(x => st.sel.has(x.path)); all.indeterminate = !all.checked && st.sel.size > 0; }
      renderSel();
    }
    function selectClick(i, e) {
      const items = visible(), it = items[i];
      if (e.shiftKey && st.last >= 0) {
        const [a, b] = [Math.min(st.last, i), Math.max(st.last, i)];
        if (!(e.ctrlKey || e.metaKey)) st.sel.clear();
        for (let k = a; k <= b; k++) st.sel.add(items[k].path);
      } else if (e.ctrlKey || e.metaKey || (st.sel.size && !fine)) {
        st.sel.has(it.path) ? st.sel.delete(it.path) : st.sel.add(it.path);
        st.last = i;
      } else {
        const only = st.sel.size === 1 && st.sel.has(it.path);
        st.sel.clear(); if (!only) st.sel.add(it.path);
        st.last = i;
      }
      refreshSel();
    }
    const itemOf = el => { const r = el && el.closest('[data-i]'); return r && panel.contains(r) ? visible()[+r.dataset.i] : null; };

    /* ---------- ouverture ---------- */
    function open(it) {
      if (it.dir) navigate(it.path);
      else preview(it);
    }

    /* ---------- événements ---------- */
    root.addEventListener('click', async e => {
      const t = e.target;
      const nav = t.closest('[data-nav]');
      if (nav) { e.preventDefault(); navigate(nav.dataset.nav); return; }
      const act = t.closest('[data-act]');
      if (act) { e.preventDefault(); runAct(act.dataset.act, act); return; }
      const v = t.closest('[data-view]');
      if (v) { st.view = v.dataset.view; ls('ys_view', st.view); render(); return; }
      const so = t.closest('[data-sort]');
      if (so) {
        if (st.results) return;
        const key = so.dataset.sort;
        st.sort = { key, dir: st.sort.key === key && st.sort.dir === 'asc' ? 'desc' : (st.sort.key === key ? 'asc' : (key === 'name' ? 'asc' : 'desc')) };
        ls('ys_sort', st.sort.key + ':' + st.sort.dir); st.last = -1; render(); return;
      }
      if (t.closest('.fm-check')) return; // géré par « change »
      const it = itemOf(t);
      if (!it) return;
      if (t.closest('[data-more]')) { e.preventDefault(); itemMenu(it, t.closest('[data-more]')); return; }
      if (t.closest('[data-share]')) { e.preventDefault(); share(it); return; }
      if (t.closest('a')) return; // téléchargement, badge de site…
      const idx = +t.closest('[data-i]').dataset.i;
      // Écran tactile en mode sélection : toucher la ligne (nom compris) coche ou décoche, sans ouvrir.
      if (!fine && st.sel.size && !(e.ctrlKey || e.metaKey || e.shiftKey)) { selectClick(idx, e); return; }
      if (t.closest('[data-open]') && !(e.ctrlKey || e.metaKey || e.shiftKey)) { open(it); return; }
      const isTile = !!t.closest('.fm-tile');
      if (e.ctrlKey || e.metaKey || e.shiftKey || (st.sel.size && (!fine || isTile))) { selectClick(idx, e); return; }
      if (!fine || isTile) { open(it); return; }
      selectClick(idx, e);
    });
    root.addEventListener('dblclick', e => {
      if (e.target.closest('.fm-check, [data-more], a, button')) return;
      const it = itemOf(e.target); if (it) { window.getSelection()?.removeAllRanges(); open(it); }
    });
    root.addEventListener('change', e => {
      const t = e.target;
      if (t.matches('[data-all]')) {
        const items = visible();
        if (t.checked) items.forEach(x => st.sel.add(x.path)); else st.sel.clear();
        refreshSel(); return;
      }
      if (t.matches('[data-sel]')) {
        const r = t.closest('[data-i]');
        const it = itemOf(r); if (!it) return;
        if (e.shiftKey) return;
        t.checked ? st.sel.add(it.path) : st.sel.delete(it.path);
        st.last = +r.dataset.i; refreshSel(); return;
      }
      if (t === inFiles) { const f = [...t.files].map(file => ({ file, rel: '' })); t.value = ''; upload(f, st.cwd); return; }
      if (t === inDir) { const f = [...t.files].map(file => ({ file, rel: file.webkitRelativePath || '' })); t.value = ''; upload(f, st.cwd); return; }
      if (t === inZip) { const f = t.files[0]; t.value = ''; if (f) importZip(f); }
    });
    // Maj+clic sur une case : sélection d'une plage
    root.addEventListener('click', e => {
      const c = e.target.closest('[data-sel]');
      if (c && e.shiftKey && st.last >= 0) { e.preventDefault(); selectClick(+c.closest('[data-i]').dataset.i, { shiftKey: true, ctrlKey: true }); }
    }, true);
    root.addEventListener('contextmenu', e => {
      const it = itemOf(e.target);
      if (!it || e.target.closest('input, textarea')) return;
      e.preventDefault();
      const a = document.createElement('span');
      a.style.cssText = `position:fixed;left:${e.clientX}px;top:${e.clientY}px;width:1px;height:1px`;
      document.body.appendChild(a);
      if (st.sel.size > 1 && st.sel.has(it.path)) selMenu(a).finally(() => a.remove());
      else {
        if (!st.sel.has(it.path)) { st.sel = new Set([it.path]); st.last = visible().indexOf(it); refreshSel(); }
        itemMenu(it, a, 'left').finally(() => a.remove());
      }
    });
    root.addEventListener('error', e => {
      const img = e.target;
      if (img.tagName === 'IMG' && img.dataset.thumb !== undefined) {
        const s = document.createElement('span'); s.innerHTML = ficon(img.dataset.thumb, false, img.classList.contains('fm-thumb') ? '' : 'lg');
        img.replaceWith(s.firstChild);
      }
    }, true);

    const searchSoon = debounce(runSearch, 320);
    search.addEventListener('input', searchSoon);
    search.addEventListener('keydown', e => {
      if (e.key === 'Escape' && search.value) { e.preventDefault(); e.stopPropagation(); searchSoon.cancel(); clearSearch(); }
      if (e.key === 'Enter') { e.preventDefault(); searchSoon.cancel(); runSearch(); }
    });
    async function runSearch() {
      const q = search.value.trim();
      if (q.length < 2) { if (st.results) clearSearch(); return; }
      const token = ++st.stoken;
      try {
        const j = await api('search', { q }, { method: 'GET' });
        if (token !== st.stoken || search.value.trim() !== q) return;
        st.q = q;
        st.results = j.results.filter(r => inBase(r.path) && r.path !== BASE);
        st.sel.clear(); st.last = -1; render();
      } catch (err) { toast(err.message, 'error'); }
    }
    /** Quitte la recherche. Le dossier est rechargé (sauf refresh=false quand l'appelant recharge lui-même) :
     *  les actions faites sur les résultats (suppression, renommage…) ne sont pas encore dans st.items. */
    function clearSearch(refresh = true) {
      const had = !!st.results;
      search.value = ''; st.results = null; st.q = ''; st.stoken++; st.sel.clear(); render();
      if (had && refresh) load(st.cwd, { quiet: true });
    }

    document.addEventListener('keydown', e => {
      if (!root.isConnected || !root.offsetParent || document.querySelector('dialog[open], .menu-pop')) return;
      const t = e.target;
      if (t.closest('input:not([type=checkbox]), textarea, select, [contenteditable]')) return;
      // Cases à cocher hors du gestionnaire (réglages du site…) : leurs touches ne concernent pas les fichiers.
      if (t.matches('input[type=checkbox]') && !root.contains(t)) return;
      const sel = [...st.sel];
      if ((e.key === 'Delete' || (e.key === 'Backspace' && e.metaKey)) && sel.length) { e.preventDefault(); remove(sel); }
      else if (e.key === 'F2' && sel.length === 1) { e.preventDefault(); const it = findItem(sel[0]); if (it) rename(it); }
      else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'a' && visible().length) { e.preventDefault(); visible().forEach(x => st.sel.add(x.path)); refreshSel(); }
      else if (e.key === 'Escape' && sel.length) { st.sel.clear(); refreshSel(); }
      else if (e.key === '/' && !e.ctrlKey && !e.metaKey) { e.preventDefault(); search.focus(); search.select(); }
      else if ((e.key === ' ' || e.key === 'Enter') && sel.length === 1 && !t.closest('input, button, a, label, summary, select, textarea, [contenteditable], [tabindex]:not([tabindex="-1"])')) {
        const it = findItem(sel[0]); if (it) { e.preventDefault(); open(it); }
      }
    });

    /* ---------- actions de la barre d'outils ---------- */
    async function runAct(a, el) {
      switch (a) {
        case 'new': return newMenu(el);
        case 'upload': return inFiles.click();
        case 'upload-dir': return inDir.click();
        case 'zip': return inZip.click();
        case 'mkdir': return mkdir();
        case 'create-index': return createFile('index.html');
        case 'site-index': { // même formulaire que site.php (do=create_index) : page de départ avec les liens du site
          const f = document.createElement('form');
          f.method = 'post'; f.action = sitePageUrl(cfg.siteId); f.hidden = true;
          [['csrf', Y.csrf], ['id', cfg.siteId], ['do', 'create_index']].forEach(([n, v]) => {
            const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i);
          });
          document.body.appendChild(f); el.classList.add('loading'); f.submit(); return;
        }
        case 'share-cwd': return share({ path: st.cwd, name: st.cwd ? basename(st.cwd) : cfg.label, dir: true });
        case 'retry': return load(st.target ?? st.cwd);
        case 'clear-search': return clearSearch();
        case 'sel-move': return pickFolder([...st.sel], false);
        case 'sel-copy': return pickFolder([...st.sel], true);
        case 'sel-delete': return remove([...st.sel]);
        case 'sel-clear': st.sel.clear(); return refreshSel();
      }
    }
    async function newMenu(anchor) {
      const web = siteMode || !!st.here;
      const v = await menu(anchor, [
        { label: 'Dossier', icon: 'folder-plus', value: 'mkdir' },
        web ? { label: 'Page HTML', icon: 'code', value: 'html' } : null,
        { label: web ? 'Autre fichier (CSS, JS, texte…)' : 'Fichier texte', icon: 'file-plus', value: 'file' },
        { sep: true },
        { label: 'Envoyer des fichiers', icon: 'upload', value: 'upload' },
        { label: 'Envoyer un dossier', icon: 'upload-cloud', value: 'upload-dir' },
        cfg.zip ? { label: 'Importer un ZIP (extrait ici)', icon: 'package', value: 'zip' } : null,
      ], { align: 'left' });
      if (v === 'html') createFile(st.items.some(x => /^index\.html?$/i.test(x.name)) ? 'page.html' : 'index.html');
      else if (v === 'file') createFile(web ? 'style.css' : 'notes.txt');
      else if (v) runAct(v);
    }

    async function mkdir() {
      const name = await Y.prompt({ title: 'Nouveau dossier', label: 'Nom du dossier', value: 'Nouveau dossier', okLabel: 'Créer', icon: 'folder-plus' });
      if (!name) return;
      try {
        const j = await api('mkdir', { path: st.cwd, name });
        toast('Dossier « ' + name + ' » créé');
        if (st.results) clearSearch(false);
        reload({ flash: j.path });
      } catch (e) { toast(e.message, 'error'); }
    }

    function template(name) {
      const ext = extOf(name);
      if (ext !== 'html' && ext !== 'htm') return '';
      const title = (st.here && st.here.path === st.cwd && /^index\./i.test(name) ? st.here.title : name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' '))
        .replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
      const css = st.items.some(x => !x.dir && x.name === 'style.css') ? '\n  <link rel="stylesheet" href="style.css">' : '';
      const js = st.items.some(x => !x.dir && (x.name === 'script.js' || x.name === 'app.js'))
        ? `\n  <script src="${st.items.some(x => x.name === 'script.js') ? 'script.js' : 'app.js'}" defer></script>` : '';
      return `<!DOCTYPE html>\n<html lang="fr">\n<head>\n  <meta charset="utf-8">\n  <meta name="viewport" content="width=device-width, initial-scale=1">\n  <title>${title}</title>${css}${js}\n</head>\n<body>\n  <h1>${title}</h1>\n  <p>Bienvenue ! Modifiez cette page pour commencer.</p>\n</body>\n</html>\n`;
    }
    async function createFile(suggest) {
      const name = await Y.prompt({
        title: 'Nouveau fichier', label: 'Nom du fichier', value: suggest, okLabel: 'Créer', selectBase: true, icon: 'file-plus',
        hint: siteMode || st.here ? 'Exemples : <code>index.html</code>, <code>contact.html</code>, <code>style.css</code>, <code>script.js</code>' : '',
      });
      if (!name) return;
      if (/[\\/]/.test(name) || name === '.' || name === '..') { toast('Nom de fichier invalide : les caractères / et \\ ne sont pas autorisés.', 'error'); return; }
      if (st.items.some(x => x.name.toLowerCase() === name.toLowerCase())) { toast('Un élément porte déjà ce nom ici.', 'error'); return; }
      const path = join(st.cwd, name);
      try {
        await api('save', { path, content: template(name), create: 1 });
        if (st.results) clearSearch(false);
        await reload({ flash: path });
        const it = findItem(path);
        if (it && editable(it)) openEditor(it);
      } catch (e) { toast(e.message, 'error'); }
    }

    /* ---------- menus ---------- */
    function itemMenu(it, anchor, align = 'right') {
      const link = siteLink(it);
      const items = [
        { label: it.dir ? 'Ouvrir' : 'Aperçu', icon: it.dir ? 'folder' : 'eye', value: 'open' },
        editable(it) ? { label: 'Modifier', icon: 'edit', value: 'edit' } : null,
        link ? { label: it.dir ? 'Ouvrir le site' : 'Voir sur le site', icon: 'external', href: link, target: '_blank' } : null,
        st.results ? { label: 'Afficher l’emplacement', icon: 'folder', value: 'reveal' } : null,
        { sep: true },
        !it.dir || cfg.zip ? { label: it.dir ? 'Télécharger (ZIP)' : 'Télécharger', icon: 'download', href: dlUrl(it.path, true) } : null,
        { label: it.shared ? 'Lien de partage' : 'Partager', icon: 'link', value: 'share' },
        it.dir && cfg.sites && !it.site && !st.here ? { label: 'Publier comme site', icon: 'globe', value: 'publish' } : null,
        it.site && !AS ? { label: 'Gérer le site', icon: 'settings', href: sitePageUrl(it.site.id) } : null,
        !it.dir && it.ext === 'zip' && cfg.zip ? { label: 'Extraire ici', icon: 'package', value: 'unzip' } : null,
        { sep: true },
        { label: 'Renommer', icon: 'type', value: 'rename' },
        { label: 'Déplacer…', icon: 'move', value: 'move' },
        { label: 'Copier…', icon: 'copy', value: 'copy' },
        { sep: true },
        { label: 'Supprimer', icon: 'trash', value: 'delete', danger: true },
      ];
      return menu(anchor, items, { align }).then(v => {
        switch (v) {
          case 'open': return open(it);
          case 'edit': return openEditor(it);
          case 'reveal': st.pendingFlash = it.path; return navigate(dirname(it.path));
          case 'share': return share(it);
          case 'publish': location.href = cfg.sitesUrl + '?new=1&path=' + encodeURIComponent(it.path); return;
          case 'unzip': return unzip(it);
          case 'rename': return rename(it);
          case 'move': return pickFolder([it.path], false);
          case 'copy': return pickFolder([it.path], true);
          case 'delete': return remove([it.path]);
        }
      });
    }
    function selMenu(anchor) {
      return menu(anchor, [
        { title: st.sel.size + ' éléments' },
        { label: 'Déplacer…', icon: 'move', value: 'sel-move' },
        { label: 'Copier…', icon: 'copy', value: 'sel-copy' },
        { sep: true },
        { label: 'Supprimer', icon: 'trash', value: 'sel-delete', danger: true },
      ], { align: 'left' }).then(v => v && runAct(v));
    }

    /* ---------- renommer / supprimer / déplacer ---------- */
    async function rename(it) {
      const name = await Y.prompt({
        title: it.dir ? 'Renommer le dossier' : 'Renommer le fichier', label: 'Nouveau nom', value: it.name, selectBase: !it.dir,
        okLabel: 'Renommer', icon: 'type', hint: it.site ? 'L’adresse du site ne change pas.' : '',
      });
      if (!name || name === it.name) return;
      try {
        const j = await api('rename', { path: it.path, name });
        toast('Renommé en « ' + name + ' »');
        if (st.results) { st.results = st.results.map(x => (x.path === it.path ? { ...x, name, path: j.path || join(dirname(it.path), name) } : x)); render(); }
        else reload({ flash: j.path || join(dirname(it.path), name) });
      } catch (e) { toast(e.message, 'error'); }
    }

    async function remove(paths) {
      if (!paths.length) return;
      const its = paths.map(p => findItem(p) || { path: p, name: basename(p), dir: false });
      const nSites = its.reduce((n, it) => n + (it.sites || 0), 0);
      const one = its.length === 1 ? its[0] : null;
      const title = one ? `Supprimer « ${one.name} » ?` : `Supprimer ${its.length} éléments ?`;
      let body = `<p class="text-2">${cfg.trash
        ? (one ? 'L’élément sera placé dans la corbeille : vous pourrez le restaurer.' : 'Les éléments seront placés dans la corbeille : vous pourrez les restaurer.')
        : 'Cette action est <strong>définitive</strong>.'}</p>`;
      if (!one) body += `<ul class="fm-dellist">${its.slice(0, 6).map(it => `<li>${ficon(it.ext, it.dir, 'sm')}<span>${esc(it.name)}</span></li>`).join('')}${its.length > 6 ? `<li class="muted">… et ${its.length - 6} autre(s)</li>` : ''}</ul>`;
      if (nSites) body += `<div class="alert danger">${ic('globe')}<div>${nSites > 1 ? `${nSites} sites publiés depuis ces dossiers seront supprimés` : 'Le site publié depuis ce dossier sera supprimé'} et ne seront plus accessibles en ligne.</div></div>`;
      const r = await modal({
        title, size: 'sm', iconHtml: `<span class="ficon k-pdf">${ic('trash')}</span>`, body,
        actions: [{ label: 'Annuler', cancel: true, variant: 'ghost' }, { label: cfg.trash ? 'Mettre à la corbeille' : 'Supprimer définitivement', value: 'ok', variant: 'danger solid' }],
      });
      if (r !== 'ok') return;
      try {
        await api('delete', { paths });
        toast(one ? `« ${one.name} » ${cfg.trash ? 'est dans la corbeille' : 'a été supprimé'}` : `${its.length} éléments ${cfg.trash ? 'mis à la corbeille' : 'supprimés'}`, 'ok',
          cfg.trash ? { action: { label: 'Voir la corbeille', fn: () => (location.href = cfg.trashUrl) } } : {});
        paths.forEach(p => st.sel.delete(p));
        if (st.results) { st.results = st.results.filter(x => !paths.some(p => x.path === p || x.path.startsWith(p + '/'))); render(); api('usage', {}, { method: 'GET' }).then(j => AS || Y.setQuota(j.used, j.quota)).catch(() => {}); }
        else reload();
      } catch (e) { toast(e.message, 'error'); }
    }

    async function pickFolder(paths, copy) {
      if (!paths.length) return;
      let dirs;
      try { dirs = (await api('tree', {}, { method: 'GET' })).dirs; } catch (e) { toast(e.message, 'error'); return; }
      dirs = dirs.filter(p => inBase(p) && !paths.some(src => p === src || p.startsWith(src + '/')));
      const parents = new Set(paths.map(dirname));
      const already = p => !copy && parents.size === 1 && parents.has(p);
      const depth = p => (p === BASE ? 0 : relLabel(p).split('/').length);
      let chosen = null;
      const n = paths.length;
      const what = n === 1 ? `« ${esc(basename(paths[0]))} »` : `${n} éléments`;
      const list = dirs.map(p => `<button type="button" class="fp-item" data-p="${esc(p)}" style="--d:${depth(p)}" title="${esc(p === BASE ? cfg.label : relLabel(p))}" ${already(p) ? 'disabled' : ''}>
          ${p === BASE ? ic(siteMode ? 'globe' : 'home') : ic('folder')}<span class="fp-name">${esc(p === BASE ? cfg.label : basename(p))}</span>
          <span class="fp-path">${esc(p === BASE ? '' : relLabel(p))}</span>${p === st.cwd ? '<small>ici</small>' : ''}</button>`).join('');
      const r = await modal({
        title: (copy ? 'Copier ' : 'Déplacer ') + (n === 1 ? '« ' + basename(paths[0]) + ' »' : n + ' éléments'),
        icon: copy ? 'copy' : 'move',
        body: `<p class="text-2 small">Choisissez le dossier de destination pour ${what}.</p>
          <label class="input-icon fp-filter">${ic('search')}<input type="search" placeholder="Filtrer les dossiers…" aria-label="Filtrer les dossiers" data-fpq></label>
          <div class="folder-pick" role="listbox" aria-label="Dossiers">${list || '<p class="muted small">Aucun autre dossier.</p>'}</div>`,
        actions: [{ label: 'Annuler', cancel: true, variant: 'ghost' }, { label: copy ? 'Copier ici' : 'Déplacer ici', value: 'ok', variant: 'primary', icon: copy ? 'copy' : 'move' }],
        onOpen: d => {
          const box = $('.folder-pick', d), q = $('[data-fpq]', d);
          const pick = b => { $$('.fp-item', box).forEach(x => x.setAttribute('aria-selected', String(x === b))); chosen = b.dataset.p; };
          box.addEventListener('click', e => { const b = e.target.closest('.fp-item'); if (b && !b.disabled) pick(b); });
          box.addEventListener('dblclick', e => { const b = e.target.closest('.fp-item'); if (b && !b.disabled) { pick(b); $('.modal-foot button[type=submit]', d).click(); } });
          q.addEventListener('input', () => {
            const v = q.value.trim().toLowerCase();
            box.classList.toggle('filtered', !!v);
            $$('.fp-item', box).forEach(b => (b.hidden = !!v && !b.title.toLowerCase().includes(v)));
          });
          const first = $(`.fp-item[data-p="${CSS.escape(st.cwd)}"]:not([disabled])`, box) || null;
          if (first) pick(first);
          q.focus();
        },
        onSubmit: async () => {
          if (chosen === null) { toast('Choisissez un dossier de destination.', 'error'); return false; }
          await api(copy ? 'copy' : 'move', { paths, dest: chosen });
        },
      });
      if (r !== 'ok') return;
      const dest = chosen === BASE ? cfg.label : basename(chosen);
      toast(`${n === 1 ? '« ' + basename(paths[0]) + ' »' : n + ' éléments'} ${copy ? (n === 1 ? 'copié' : 'copiés') : (n === 1 ? 'déplacé' : 'déplacés')} dans « ${dest} »`, 'ok',
        { action: { label: 'Ouvrir', fn: () => navigate(chosen) } });
      st.sel.clear();
      if (st.results) runSearch(); else reload();
    }

    async function moveTo(paths, dest) {
      paths = paths.filter(p => dirname(p) !== dest && dest !== p && !dest.startsWith(p + '/'));
      if (!paths.length) return;
      try {
        await api('move', { paths, dest });
        toast(`${paths.length === 1 ? '« ' + basename(paths[0]) + ' » déplacé' : paths.length + ' éléments déplacés'} dans « ${dest === BASE ? cfg.label : basename(dest)} »`);
        paths.forEach(p => st.sel.delete(p));
        if (st.results) runSearch(); else reload();
      } catch (e) { toast(e.message, 'error'); }
    }

    async function unzip(it) {
      const t = toast('Extraction de « ' + it.name + ' »…', 'info', { duration: 60000 });
      try {
        const j = await api('unzip', { path: it.path });
        t.remove();
        toast(`${plural(j.files, 'fichier extrait', 'fichiers extraits')} dans « ${basename(j.dest)} »`, 'ok', { action: { label: 'Ouvrir', fn: () => navigate(j.dest) } });
        reload({ flash: j.dest });
      } catch (e) { t.remove(); toast(e.message, 'error'); }
    }

    /* ---------- partage ---------- */
    async function share(it) {
      let j;
      try { j = await api('share', { path: it.path }); } catch (e) { toast(e.message, 'error'); return; }
      const path = it.path, isDir = !!(it.dir || j.is_dir);
      let mode = 'url';
      const hints = {
        url: isDir ? 'Une page simple qui liste les fichiers du dossier, avec un bouton pour tout télécharger en ZIP.' : 'Une page simple avec le nom du fichier et un bouton « Télécharger ».',
        direct: 'Le téléchargement démarre immédiatement (idéal pour un APK, un ZIP…).',
        view: 'Le fichier s’affiche directement dans le navigateur (image, PDF, texte, JSON…).',
      };
      const field = (val, attr = 'data-link') => `<div class="copy-field"><input readonly value="${esc(val)}" ${attr} aria-label="Lien" onclick="this.select()">
          <button type="button" class="btn soft" data-copylink>${ic('copy')}<span>Copier</span></button>
          <a class="btn icon ghost" href="${esc(val)}" target="_blank" rel="noopener" title="Ouvrir dans un nouvel onglet" aria-label="Ouvrir">${ic('external')}</a></div>`;
      const render = () => {
        const o = j.options;
        const linkFor = m => (m === 'direct' ? j.direct : m === 'view' ? j.view : j.url);
        let h = '';
        if (j.blocked) h += `<div class="alert warn">${ic('alert')}<div>${esc(j.blocked)}</div></div>`;
        if (!isDir && (j.direct || j.view)) {
          h += `<div class="segmented share-modes" role="tablist" aria-label="Type de lien">
            <button type="button" data-mode="url" aria-pressed="${mode === 'url'}">${ic('file-text', 'hide-sm')}<span>Page</span></button>
            ${j.direct ? `<button type="button" data-mode="direct" aria-pressed="${mode === 'direct'}">${ic('download', 'hide-sm')}<span>Téléchargement<span class="hide-sm"> direct</span></span></button>` : ''}
            ${j.view ? `<button type="button" data-mode="view" aria-pressed="${mode === 'view'}">${ic('eye', 'hide-sm')}<span>Affichage<span class="hide-sm"> direct</span></span></button>` : ''}</div>`;
        }
        h += field(linkFor(mode));
        h += `<p class="hint share-hint">${esc(hints[mode])}${o.has_password && mode === 'url' ? ' Le mot de passe sera demandé.' : ''}${j.key && mode !== 'url' ? ' Ce lien contient la clé : pas besoin du mot de passe.' : ''}</p>`;
        if (isDir && j.site) {
          h += `<div class="share-block"><div class="share-label">${ic('globe')}<span>Aperçu web du dossier (ouvre <code>index.html</code>)</span></div>${field(j.site, 'data-sitelink')}
            ${cfg.sites && !st.here && !AS ? `<p class="hint">Pour une vraie adresse de site, simple à retenir, utilisez plutôt <a href="${esc(cfg.sitesUrl + '?new=1&path=' + encodeURIComponent(path))}">Publier comme site</a>.</p>` : ''}</div>`;
        }
        const stats = [`${ic('download', 'sm')} ${plural(o.downloads, 'téléchargement', 'téléchargements')}`, `${ic('eye', 'sm')} ${plural(o.views, 'affichage', 'affichages')}`];
        if (o.has_password) stats.push(`${ic('lock', 'sm')} Protégé`);
        if (o.expires_at) stats.push(`${ic('clock', 'sm')} Expire le ${esc(new Date(o.expires_at).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }))}`);
        if (o.max_downloads !== '') stats.push(`Limite : ${o.max_downloads}`);
        if (o.disabled) stats.push(`<span class="badge warn">Désactivé</span>`);
        h += `<div class="share-stats">${stats.map(s => `<span>${s}</span>`).join('')}</div>`;
        h += `<details class="share-opts"${o.has_password || o.expires_at || o.max_downloads !== '' || o.disabled || o.note ? ' open' : ''}>
          <summary>${ic('settings')}<span>Options : expiration, mot de passe, limite…</span></summary>
          <div class="share-grid">
            <label class="field">Expire le<span class="row nowrap"><input type="datetime-local" data-o="expires_at" value="${esc(o.expires_at)}">
              <button type="button" class="btn sm ghost" data-plus7 title="Dans 7 jours">+7 j</button></span></label>
            <label class="field">Téléchargements max<input inputmode="numeric" data-o="max_downloads" value="${esc(o.max_downloads)}" placeholder="Illimité" autocomplete="off"></label>
            <label class="field">${o.has_password ? 'Nouveau mot de passe' : 'Mot de passe'}<input type="text" data-o="password" placeholder="${o.has_password ? 'Inchangé' : 'Aucun'}" autocomplete="off"></label>
            <label class="field">Note privée<input data-o="note" value="${esc(o.note)}" maxlength="200" placeholder="Ex. : envoyé au client"></label>
          </div>
          <div class="share-checks">
            ${o.has_password ? '<label class="check"><input type="checkbox" data-o="remove_password"> Retirer le mot de passe</label>' : ''}
            ${o.max_downloads !== '' ? '<label class="check"><input type="checkbox" data-o="reset_counter"> Remettre le compteur à zéro</label>' : ''}
            <label class="check"><input type="checkbox" data-o="disabled" ${o.disabled ? 'checked' : ''}> Désactiver temporairement le lien</label>
          </div>
          ${isDir ? `<p class="hint">Pour les développeurs — adresse de base des fichiers : <code class="selectable">${esc(j.files_base)}</code>${j.key ? ` (ajoutez <code>?k=${esc(j.key)}</code>)` : ''}</p>` : ''}
          <button type="button" class="btn soft sm" data-saveopts>${ic('check')}<span>Enregistrer les options</span></button>
        </details>`;
        return h;
      };
      // edits : nombre de modifications des options ; permet de savoir si l'on a tapé pendant un enregistrement.
      let box = null, dirty = false, saving = null, edits = 0;
      /** Valeurs actuelles des champs d'options. */
      const optVals = () => {
        const o = {};
        $$('[data-o]', box).forEach(i => (o[i.dataset.o] = i.type === 'checkbox' ? i.checked : i.value));
        return o;
      };
      /** Enregistre les options saisies (lève une erreur en cas d'échec). */
      const saveOpts = () => {
        // Déjà en cours : on attend sa fin, puis on enregistre ce qui a été saisi entre-temps.
        if (saving) return saving.catch(() => {}).then(() => (dirty ? saveOpts() : undefined));
        const v = k => $(`[data-o=${k}]`, box), sv = $('[data-saveopts]', box);
        const sent = optVals(), n = edits;
        sv?.classList.add('loading');
        saving = api('share_options', {
          path, note: v('note').value, expires_at: v('expires_at').value, max_downloads: v('max_downloads').value.trim(), password: v('password').value,
          remove_password: v('remove_password')?.checked ? 1 : 0, reset_counter: v('reset_counter')?.checked ? 1 : 0, disabled: v('disabled').checked ? 1 : 0,
        }).then(res => {
          j = res;
          // Ce qui a été modifié pendant l'enregistrement reste dans les champs (et reste à enregistrer) ;
          // le reste reprend les valeurs du serveur.
          const now = optVals(), later = {};
          if (edits !== n) Object.keys(now).forEach(k => { if (now[k] !== sent[k]) later[k] = now[k]; });
          dirty = Object.keys(later).length > 0;
          rerender(later);
          toast('Options du lien enregistrées');
        }).finally(() => { saving = null; sv?.classList.remove('loading'); });
        return saving;
      };
      /** Réaffiche le contenu ; keep : valeurs à remettre dans les champs (par défaut toutes : changement d'onglet). */
      const rerender = (keep = optVals()) => {
        const open = $('.share-opts', box)?.open;
        const focused = box.contains(document.activeElement) ? document.activeElement.dataset.o : null;
        box.innerHTML = render();
        if (open) $('.share-opts', box).open = true;
        $$('[data-o]', box).forEach(i => { if (i.dataset.o in keep) i[i.type === 'checkbox' ? 'checked' : 'value'] = keep[i.dataset.o]; });
        if (focused) $(`[data-o=${focused}]`, box)?.focus();
      };
      const r = await modal({
        title: 'Partager « ' + (it.name || basename(path) || cfg.label) + ' »', iconHtml: `<span class="ficon k-site">${ic('link')}</span>`,
        body: `<div data-sharebody>${render()}</div>`,
        // « Supprimer le lien » n'est pas un bouton d'envoi : Entrée dans un champ ne peut pas le déclencher.
        actions: [{ label: 'Supprimer le lien', value: 'unshare', variant: 'ghost danger', icon: 'trash', cancel: true }, { label: 'Terminé', value: 'ok', variant: 'primary' }],
        onOpen: d => {
          box = $('[data-sharebody]', d);
          const mark = e => { if (e.target.closest('[data-o]')) { dirty = true; edits++; } };
          box.addEventListener('input', mark);
          box.addEventListener('change', mark);
          // Entrée dans un champ des options : enregistre les options (la fenêtre reste ouverte).
          box.addEventListener('keydown', e => {
            if (e.key !== 'Enter' || !e.target.matches('input[data-o]:not([type=checkbox])')) return;
            e.preventDefault();
            saveOpts().catch(err => toast(err.message, 'error'));
          });
          box.addEventListener('click', async e => {
            const m = e.target.closest('[data-mode]');
            if (m) { mode = m.dataset.mode; rerender(); return; }
            const c = e.target.closest('[data-copylink]');
            if (c) { Y.copy(c.parentElement.querySelector('input').value, 'Lien copié'); return; }
            if (e.target.closest('[data-plus7]')) {
              const dt = new Date(Date.now() + 7 * 864e5); dt.setMinutes(dt.getMinutes() - dt.getTimezoneOffset());
              $('[data-o=expires_at]', box).value = dt.toISOString().slice(0, 16); dirty = true; edits++; return;
            }
            if (e.target.closest('[data-saveopts]')) saveOpts().catch(err => toast(err.message, 'error'));
          });
          setTimeout(() => { const i = $('[data-link]', box); i?.focus(); i?.select(); }, 30);
        },
        // « Terminé » : attend l'enregistrement en cours, puis enregistre ce qui a été saisi depuis.
        // Si l'enregistrement en cours échoue (erreur déjà affichée), la fenêtre reste ouverte.
        onSubmit: async v => {
          if (v !== 'ok') return;
          if (saving) { try { await saving; } catch { return false; } }
          if (dirty) await saveOpts();
        },
      });
      let removed = false;
      if (r === 'unshare') {
        if (await Y.confirm({ title: 'Supprimer le lien ?', message: 'Le lien ne fonctionnera plus pour personne. Le fichier, lui, n’est pas supprimé.', okLabel: 'Supprimer le lien', danger: true, icon: 'link' })) {
          try { await api('unshare', { path }); removed = true; toast('Lien supprimé'); } catch (e) { toast(e.message, 'error'); }
        }
      }
      if (st.results) { const x = st.results.find(y => y.path === path); if (x) { x.shared = !removed; render(); } }
      else reload({ changed: false });
    }

    /* ---------- aperçu ---------- */
    function preview(it) {
      const files = visible().filter(x => !x.dir);
      let idx = Math.max(0, files.findIndex(x => x.path === it.path));
      let blobUrl = null;
      const d = document.createElement('dialog');
      d.className = 'modal xl fm-preview';
      document.body.appendChild(d);
      const show = () => {
        if (blobUrl) { URL.revokeObjectURL(blobUrl); blobUrl = null; }
        // Le contenu est reconstruit : on rendra ensuite le focus au bouton équivalent (sinon ←/→ ne marchent plus).
        const ae = document.activeElement;
        const had = ae && d.contains(ae) ? ['data-prev', 'data-next', 'data-close', 'data-pshare', 'data-pedit'].find(a => ae.hasAttribute(a)) : null;
        const f = files[idx], link = siteLink(f), k = kindOf(f.ext, false);
        d.innerHTML = `<div class="modal-head">${ficon(f.ext, false)}<h2 title="${esc(f.name)}">${esc(f.name)}</h2>
            ${files.length > 1 ? `<span class="muted small hide-sm">${idx + 1} / ${files.length}</span>
            <button type="button" class="btn icon ghost sm" data-prev aria-label="Fichier précédent" title="Précédent (←)">${ic('chevron-left')}</button>
            <button type="button" class="btn icon ghost sm" data-next aria-label="Fichier suivant" title="Suivant (→)">${ic('chevron-right')}</button>` : ''}
            <button type="button" class="btn icon ghost sm modal-x" data-close aria-label="Fermer">${ic('x')}</button></div>
          <div class="modal-body"><div class="preview-stage" data-stage><span class="spinner"></span></div>
            <div class="preview-meta"><span>${esc(human(f.size))}</span><span>Modifié ${esc(fmtDate(f.mtime))}</span>${f.ext ? `<span>${esc(f.ext.toUpperCase())}</span>` : ''}${dirname(f.path) !== st.cwd ? `<span>${ic('folder', 'sm')} ${esc(relLabel(dirname(f.path)) || cfg.label)}</span>` : ''}</div></div>
          <div class="modal-foot">${link ? `<a class="btn soft" href="${esc(link)}" target="_blank" rel="noopener">${ic('external')}<span>Voir sur le site</span></a>` : ''}
            <span class="spacer"></span>
            <button type="button" class="btn ghost" data-pshare>${ic('link')}<span class="hide-sm">Partager</span></button>
            ${editable(f) ? `<button type="button" class="btn ghost" data-pedit>${ic('edit')}<span>Modifier</span></button>` : ''}
            <a class="btn primary" href="${esc(dlUrl(f.path, true))}">${ic('download')}<span>Télécharger</span></a></div>`;
        if (d.open) ($(had ? `[${had}]` : '[data-close]', d) || $('[data-close]', d))?.focus();
        const stage = $('[data-stage]', d), src = dlUrl(f.path);
        const none = msg => { stage.innerHTML = `<div class="preview-none">${ficon(f.ext, false, 'xl')}<p>${msg}</p></div>`; };
        if (k === 'image' && f.ext !== 'svg') stage.innerHTML = `<img src="${esc(src)}" alt="${esc(f.name)}">`;
        else if (k === 'video') stage.innerHTML = `<video src="${esc(src)}" controls playsinline preload="metadata"></video>`;
        else if (k === 'audio') stage.innerHTML = `<div class="preview-audio">${ficon(f.ext, false, 'xl')}<audio src="${esc(src)}" controls preload="metadata"></audio></div>`;
        else if (k === 'pdf') stage.innerHTML = `<iframe src="${esc(src)}" title="${esc(f.name)}"></iframe>`;
        else if (f.ext === 'svg' || (TEXT_EXT.has(f.ext) && f.size <= 2 * 1024 * 1024) || f.editable) {
          const cur = idx;
          api('read', { path: f.path }, { method: 'GET' }).then(r => {
            if (cur !== idx || !d.open) return;
            if (f.ext === 'svg') {
              blobUrl = URL.createObjectURL(new Blob([r.content], { type: 'image/svg+xml' }));
              stage.innerHTML = `<img src="${blobUrl}" alt="${esc(f.name)}" class="preview-svg">`;
              return;
            }
            const txt = r.content.length > 200000 ? r.content.slice(0, 200000) + '\n\n[…] Aperçu tronqué — ouvrez l’éditeur ou téléchargez le fichier.' : r.content;
            stage.classList.add('is-text');
            stage.innerHTML = txt.trim() === '' ? `<p class="muted">Ce fichier est vide.</p>` : `<pre class="preview-text">${esc(txt)}</pre>`;
          }).catch(e => { if (cur === idx) none(esc(e.message)); });
        } else none('Pas d’aperçu pour ce type de fichier.<br><span class="small muted">Téléchargez-le pour l’ouvrir avec l’application adaptée.</span>');
      };
      const go = n => { if (files.length < 2) return; idx = (idx + n + files.length) % files.length; show(); };
      let downOnBackdrop = false;
      d.addEventListener('pointerdown', e => { downOnBackdrop = e.target === d; });
      d.addEventListener('click', e => {
        if ((e.target === d && downOnBackdrop) || e.target.closest('[data-close]')) return d.close();
        if (e.target.closest('[data-prev]')) return go(-1);
        if (e.target.closest('[data-next]')) return go(1);
        if (e.target.closest('[data-pedit]')) { const f = files[idx]; d.close(); return openEditor(f); }
        if (e.target.closest('[data-pshare]')) { const f = files[idx]; d.close(); return share(f); }
      });
      d.addEventListener('keydown', e => {
        if (e.target.closest('input, textarea, video, audio')) return;
        if (e.key === 'ArrowRight') { e.preventDefault(); go(1); }
        if (e.key === 'ArrowLeft') { e.preventDefault(); go(-1); }
      });
      d.addEventListener('close', () => { if (blobUrl) URL.revokeObjectURL(blobUrl); setTimeout(() => d.remove(), 50); });
      d.showModal();
      show();
      $('[data-close]', d)?.focus();
    }

    /* ---------- éditeur de texte ---------- */
    async function openEditor(it) {
      let j;
      try { j = await api('read', { path: it.path }, { method: 'GET' }); } catch (e) { toast(e.message, 'error'); return; }
      const link = siteLink(it);
      // La zone de texte travaille en fins de ligne LF : un fichier Windows (CRLF) est comparé et réenregistré en CRLF.
      const crlf = /\r\n/.test(j.content);
      let saved = j.content.replace(/\r\n?/g, '\n'), closing = false, saving = false;
      const d = document.createElement('dialog');
      d.className = 'modal xl fm-editor';
      d.innerHTML = `<div class="modal-head">${ficon(it.ext, false)}<h2 title="${esc(it.path)}">${esc(it.name)}</h2>
          <span class="badge warn" data-dirty hidden>Non enregistré</span>
          <button type="button" class="btn icon ghost sm modal-x" data-close aria-label="Fermer">${ic('x')}</button></div>
        <div class="modal-body"><textarea class="editor-area" spellcheck="false" autocapitalize="off" autocomplete="off" aria-label="Contenu de ${esc(it.name)}"></textarea>
          <div class="editor-status"><span data-pos>Ligne 1, colonne 1</span><span data-len></span><span class="hide-sm"><kbd>Ctrl</kbd> + <kbd>S</kbd> pour enregistrer</span></div></div>
        <div class="modal-foot">${link ? `<a class="btn soft" href="${esc(link)}" target="_blank" rel="noopener">${ic('external')}<span>Voir sur le site</span></a>` : ''}
          <span class="spacer"></span>
          <button type="button" class="btn ghost" data-close>Fermer</button>
          <button type="button" class="btn primary" data-save>${ic('check')}<span>Enregistrer</span></button></div>`;
      document.body.appendChild(d);
      const ta = $('textarea', d), dirtyEl = $('[data-dirty]', d), save = $('[data-save]', d);
      ta.value = saved;
      const dirty = () => ta.value !== saved;
      const upd = () => {
        dirtyEl.hidden = !dirty();
        const before = ta.value.slice(0, ta.selectionStart), line = before.split('\n').length, col = before.length - before.lastIndexOf('\n');
        $('[data-pos]', d).textContent = `Ligne ${line}, colonne ${col}`;
        $('[data-len]', d).textContent = human(new Blob([ta.value]).size);
      };
      const doSave = async () => {
        if (saving) return; // Ctrl+S répété pendant l'envoi
        saving = true; save.classList.add('loading');
        // Le contenu envoyé est mémorisé : ce qui est tapé pendant l'envoi reste « Non enregistré ».
        const content = ta.value;
        try {
          await api('save', { path: it.path, content: crlf ? content.replace(/\n/g, '\r\n') : content });
          saved = content; upd(); toast('« ' + it.name + ' » enregistré');
          if (st.results) runSearch(); else reload();
        } catch (e) { toast(e.message, 'error'); }
        saving = false; save.classList.remove('loading');
      };
      const tryClose = async () => {
        if (closing) return;
        if (dirty()) {
          closing = true;
          const ok = await Y.confirm({ title: 'Fermer sans enregistrer ?', message: 'Vos modifications seront perdues.', okLabel: 'Fermer sans enregistrer', danger: true, icon: 'alert' });
          closing = false;
          if (!ok) { ta.focus(); return; }
        }
        d.close();
      };
      ta.addEventListener('input', upd);
      ta.addEventListener('keyup', upd);
      ta.addEventListener('click', upd);
      ta.addEventListener('keydown', e => {
        if (e.key === 'Tab' && !e.ctrlKey && !e.altKey && !e.metaKey) {
          e.preventDefault();
          const s = ta.selectionStart, en = ta.selectionEnd;
          if (e.shiftKey) {
            const ls0 = ta.value.lastIndexOf('\n', s - 1) + 1;
            if (ta.value.slice(ls0, ls0 + 2) === '  ') { ta.setRangeText('', ls0, ls0 + 2, 'preserve'); }
          } else ta.setRangeText('  ', s, en, 'end');
          upd();
        }
      });
      d.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); doSave(); }
      });
      d.addEventListener('cancel', e => { e.preventDefault(); tryClose(); });
      d.addEventListener('click', e => {
        if (e.target.closest('[data-close]')) tryClose();
        else if (e.target.closest('[data-save]')) doSave();
      });
      d.addEventListener('close', () => setTimeout(() => d.remove(), 50));
      d.showModal();
      ta.focus(); ta.setSelectionRange(0, 0); ta.scrollTop = 0; upd();
    }

    /* ---------- envois ---------- */
    const up = { q: [], running: 0, el: null, hideT: 0, batch: null };
    const uploading = () => up.q.some(x => x.state === 'wait' || x.state === 'run');

    async function upload(entries, dest) {
      entries = entries.filter(e => e.file && !JUNK.test(e.file.name));
      if (!entries.length) return;
      entries = stripSiteFolder(entries, dest);
      entries = await resolveConflicts(entries, dest);
      if (!entries) return;
      const total = entries.reduce((s, e) => s + e.file.size, 0);
      if (st.quota && st.used + total > st.quota) {
        toast(`Pas assez d’espace : ${human(Math.max(0, st.quota - st.used))} disponibles, envoi de ${human(total)}. Certains fichiers seront refusés.`, 'error');
      }
      if ((siteMode || st.here) && entries.some(e => SERVER_CODE.test(e.file.name))) {
        toast('Les fichiers PHP (et autres scripts serveur) ne sont jamais exécutés : les sites hébergés ici sont statiques (HTML, CSS, JavaScript).', 'info', { duration: 9000 });
      }
      entries.forEach(e => enqueue({ file: e.file, rel: e.rel || '', dest, mode: e.mode || '' }));
      pump();
      if (!uploading()) finished();
    }

    /** À la racine d'un site sans page d'accueil, un dossier envoyé qui contient index.html (« mon-site/… »)
     *  est le site lui-même : son contenu va directement à la racine, comme pour un ZIP. */
    function stripSiteFolder(entries, dest) {
      const siteRoot = st.here && st.here.path === dest && dest === st.cwd && !st.results;
      if (!siteRoot || !entries.every(e => e.rel && e.rel.includes('/'))) return entries;
      const top = entries[0].rel.split('/')[0];
      if (!entries.every(e => e.rel.startsWith(top + '/'))) return entries;
      if (!entries.some(e => /^[^/]+\/index\.html?$/i.test(e.rel))) return entries;
      if (st.items.some(x => !x.dir && /^index\.html?$/i.test(x.name))) return entries;
      toast(`Le contenu du dossier « ${top} » est envoyé à la racine du site.`, 'info');
      return entries.map(e => { const rest = e.rel.slice(top.length + 1); return { ...e, rel: rest.includes('/') ? rest : '' }; });
    }

    async function resolveConflicts(entries, dest) {
      if (dest !== st.cwd || st.results) return entries;
      const have = new Map(st.items.map(x => [x.name.toLowerCase(), x]));
      const fileC = entries.filter(e => !e.rel && have.get(e.file.name.toLowerCase()) && !have.get(e.file.name.toLowerCase()).dir);
      const tops = [...new Set(entries.filter(e => e.rel).map(e => e.rel.split('/')[0]))].filter(t => have.get(t.toLowerCase())?.dir);
      if (!fileC.length && !tops.length) return entries;
      const names = [...fileC.map(e => e.file.name), ...tops];
      const r = await modal({
        title: names.length === 1 ? 'Cet élément existe déjà' : 'Ces éléments existent déjà', size: 'sm', icon: 'copy',
        body: `<ul class="fm-dellist">${names.slice(0, 5).map(n => `<li>${ficon(extOf(n), tops.includes(n), 'sm')}<span>${esc(n)}</span></li>`).join('')}${names.length > 5 ? `<li class="muted">… et ${names.length - 5} autre(s)</li>` : ''}</ul>
          <p class="text-2">${tops.length ? 'Remplacer met à jour les fichiers du même nom (le reste est conservé).' : 'Voulez-vous remplacer les anciennes versions ?'}</p>`,
        actions: [{ label: 'Annuler', cancel: true, variant: 'ghost' }, { label: 'Garder les deux', value: 'keep', variant: 'soft' }, { label: 'Remplacer', value: 'replace', variant: 'primary' }],
      });
      if (!r) return null;
      if (r === 'replace') return entries.map(e => ({ ...e, mode: 'replace' }));
      const ren = {};
      tops.forEach(t => {
        let i = 1, cand;
        do { cand = `${t} (${i++})`; } while (have.has(cand.toLowerCase()));
        ren[t] = cand;
      });
      return entries.map(e => {
        if (!e.rel) return e;
        const [t, ...rest] = e.rel.split('/');
        return ren[t] ? { ...e, rel: [ren[t], ...rest].join('/') } : e;
      });
    }

    function upPanel() {
      if (up.el && up.el.isConnected) return up.el;
      const el = document.createElement('div');
      el.className = 'uploads';
      el.setAttribute('role', 'status');
      el.innerHTML = `<div class="uploads-head">${ic('upload-cloud')}<div class="grow"><div data-uptitle>Envoi…</div><div class="meter sm"><span></span></div></div>
        <button type="button" class="btn icon ghost sm" data-upcollapse aria-label="Réduire" title="Réduire">${ic('chevron-down')}</button>
        <button type="button" class="btn icon ghost sm" data-upclose aria-label="Fermer" title="Fermer">${ic('x')}</button></div>
        <div class="uploads-list"></div>`;
      el.addEventListener('click', async e => {
        if (e.target.closest('[data-upcollapse]')) { el.classList.toggle('collapsed'); return; }
        if (e.target.closest('[data-upclose]')) {
          if (uploading()) {
            if (!(await Y.confirm({ title: 'Arrêter les envois ?', message: 'Les fichiers pas encore envoyés seront annulés.', okLabel: 'Arrêter', danger: true, icon: 'x' }))) return;
            up.q.forEach(x => { if (x.state === 'wait') { x.state = 'fail'; x.error = 'Annulé'; } if (x.state === 'run') x.xhr?.abort(); });
          }
          // Fichiers déjà envoyés mais pas encore affichés : la liste est rechargée.
          const anyDone = up.q.some(x => x.state === 'done' && !x.reported);
          el.remove(); up.q = [];
          if (anyDone) { if (st.results) runSearch(); else reload(); }
          return;
        }
        const retry = e.target.closest('[data-retry]');
        if (retry) { const x = up.q.find(y => y.id === +retry.dataset.retry); if (x) { x.state = 'wait'; x.error = ''; x.loaded = 0; x.reported = false; clearTimeout(up.hideT); paint(x); pump(); } }
      });
      document.body.appendChild(el);
      up.el = el;
      return el;
    }
    let upId = 0;
    function enqueue(x) {
      x.id = ++upId; x.state = 'wait'; x.loaded = 0;
      up.q.push(x);
      const el = document.createElement('div');
      el.className = 'up-item';
      const shown = x.rel || x.file.name;
      el.innerHTML = `${ficon(extOf(x.file.name), false, 'sm')}<span class="up-name" title="${esc(shown)}">${esc(shown)}</span><span class="up-st"></span><span class="up-bar"><span></span></span>`;
      x.el = el;
      $('.uploads-list', upPanel()).appendChild(el);
      if (st.maxUpload && x.file.size > st.maxUpload) { x.state = 'fail'; x.error = `Trop volumineux (maximum ${human(st.maxUpload)})`; }
      clearTimeout(up.hideT);
      paint(x);
    }
    function paint(x) {
      const stEl = $('.up-st', x.el), bar = $('.up-bar span', x.el);
      x.el.classList.toggle('done', x.state === 'done');
      x.el.classList.toggle('fail', x.state === 'fail');
      if (x.state === 'wait') stEl.textContent = 'En attente';
      else if (x.state === 'run') { const p = x.file.size ? Math.round(x.loaded / x.file.size * 100) : 100; stEl.textContent = x.extracting ? 'Extraction…' : p + ' %'; bar.style.width = (x.extracting ? 100 : p) + '%'; }
      else if (x.state === 'done') { stEl.textContent = x.note || 'Envoyé'; bar.style.width = '100%'; }
      else stEl.innerHTML = (bar.style.width = '100%', '') + esc(x.error || 'Échec') + (x.error === 'Annulé' || /volumineux|insuffisant|endommagée|aucun fichier|suspendu|trop grande/i.test(x.error || '') ? '' : ` · <button type="button" class="linklike" data-retry="${x.id}">Réessayer</button>`);
      paintHead();
    }
    function paintHead() {
      if (!up.el) return;
      const all = up.q, done = all.filter(x => x.state === 'done').length, fail = all.filter(x => x.state === 'fail').length;
      const tot = all.reduce((s, x) => s + x.file.size, 0) || 1;
      const sent = all.reduce((s, x) => s + (x.state === 'done' || x.state === 'fail' ? x.file.size : x.loaded), 0);
      const busy = uploading();
      $('[data-uptitle]', up.el).textContent = busy ? `Envoi en cours… ${done + fail + 1 > all.length ? all.length : done + fail + 1} / ${all.length}`
        : fail ? `${done} envoyé${done > 1 ? 's' : ''}, ${fail} en échec` : `${plural(done, 'fichier envoyé', 'fichiers envoyés')}`;
      const m = $('.meter', up.el);
      m.className = 'meter sm' + (fail && !busy ? ' danger' : '');
      $('span', m).style.width = (busy ? sent / tot * 100 : 100).toFixed(1) + '%';
    }
    function pump() {
      while (up.running < 2) {
        const x = up.q.find(y => y.state === 'wait');
        if (!x) break;
        up.running++; x.state = 'run'; paint(x);
        send(x).then(async ok => {
          if (ok && x.zip) {
            x.extracting = true; paint(x);
            try {
              // « Tout remplacer » : rien n'est effacé ici. Le serveur ne met l'ancien contenu (wipe) à la corbeille
              // qu'après avoir ouvert l'archive et vérifié le quota : un ZIP endommagé ne vide pas le site.
              const o = { path: x.result.path, dest: x.dest, strip: x.strip ? 1 : 0, delete: 1 };
              if (x.wipe && x.wipe.length) o.wipe = x.wipe.filter(p => p !== x.result.path);
              const j = await api('unzip', o);
              x.note = plural(j.files, 'fichier extrait', 'fichiers extraits') + (j.skipped && j.skipped.length ? ` (${j.skipped.length} ignoré${j.skipped.length > 1 ? 's' : ''})` : '');
              x.unzipped = j;
            } catch (e) { ok = false; x.error = e.message; }
            x.extracting = false;
          }
          x.state = ok ? 'done' : 'fail'; up.running--; paint(x);
          pump();
          if (!uploading()) finished();
        });
      }
      paintHead();
    }
    function send(x) {
      return new Promise(resolve => {
        const fd = new FormData();
        fd.append('csrf', Y.csrf); fd.append('path', x.dest);
        if (x.rel) fd.append('relpath', x.rel);
        if (x.mode) fd.append('mode', x.mode);
        fd.append('file', x.file, x.file.name);
        const r = new XMLHttpRequest(); x.xhr = r;
        r.open('POST', cfg.api + '?action=upload' + (AS ? '&as=' + encodeURIComponent(AS) : ''));
        r.setRequestHeader('X-CSRF-Token', Y.csrf);
        r.setRequestHeader('Accept', 'application/json');
        let lastPaint = 0;
        r.upload.onprogress = e => {
          if (!e.lengthComputable) return;
          x.loaded = Math.min(x.file.size, e.loaded / e.total * x.file.size);
          const now = performance.now(); if (now - lastPaint > 120) { lastPaint = now; paint(x); }
        };
        r.onload = () => {
          let j = null; try { j = JSON.parse(r.responseText); } catch {}
          if (j && j.ok) { x.result = j; x.loaded = x.file.size; resolve(true); return; }
          x.error = (j && j.error) || (r.status === 413 ? 'Fichier trop volumineux pour le serveur.' : 'Erreur du serveur (' + r.status + ').');
          if (r.status === 401) { toast('Session expirée. Reconnectez-vous.', 'error'); }
          resolve(false);
        };
        r.onerror = () => { x.error = 'Connexion interrompue.'; resolve(false); };
        r.onabort = () => { x.error = 'Annulé'; resolve(false); };
        r.send(fd);
      });
    }

    function finished() {
      const fresh = up.q.filter(x => !x.reported && (x.state === 'done' || x.state === 'fail'));
      fresh.forEach(x => (x.reported = true));
      const done = fresh.filter(x => x.state === 'done'), fail = fresh.filter(x => x.state === 'fail' && x.error !== 'Annulé');
      const zips = done.filter(x => x.unzipped);
      if (done.length) {
        if (zips.length && done.length === zips.length) {
          const files = zips.reduce((s, x) => s + x.unzipped.files, 0);
          toast(zips.length === 1 ? `ZIP importé : ${plural(files, 'fichier', 'fichiers')}` : `${zips.length} ZIP importés`);
        } else if (!fail.length) {
          // « Garder les deux » : le serveur a pu renommer le fichier (« photo (1).jpg »).
          const got = done[0].result?.name || done[0].file.name;
          toast(done.length > 1 ? `${done.length} fichiers envoyés`
            : got !== done[0].file.name ? `« ${done[0].file.name} » envoyé sous le nom « ${got} »` : `« ${got} » envoyé`);
        }
        const sel = done.filter(x => x.dest === st.cwd && !x.rel && !x.zip && x.result).map(x => x.result.path);
        const tops = [...new Set(done.filter(x => x.dest === st.cwd && x.rel).map(x => join(st.cwd, x.rel.split('/')[0])))];
        if (st.results) runSearch(); else reload({ flash: [...sel, ...tops].length ? [...sel, ...tops] : null });
      } else if (fail.some(x => x.zip && x.result)) {
        // ZIP bien reçu mais extraction refusée ou interrompue : la liste est rechargée pour refléter le disque.
        if (st.results) runSearch(); else reload();
      }
      if (fail.length) toast(fail.length === 1 ? `« ${fail[0].file.name} » n’a pas pu être ${fail[0].zip ? 'importé' : 'envoyé'} : ${fail[0].error}` : `${fail.length} fichiers n’ont pas pu être envoyés.`, 'error');
      else {
        clearTimeout(up.hideT);
        up.hideT = setTimeout(() => { if (!uploading() && up.el) { up.el.remove(); up.q = []; } }, 4000);
      }
    }

    /**
     * Contrôle rapide d'une archive avant l'envoi : null si elle semble utilisable, sinon le problème.
     * Une archive se termine par un bloc « PK\x05\x06 » (22 octets, plus un commentaire de 64 Ko au plus) :
     * absent = archive tronquée (téléchargement interrompu). Il donne le nombre d'entrées et la position de
     * la liste des fichiers (répertoire central), lue pour vérifier qu'il y a au moins un fichier importable.
     * En cas de doute (ZIP64, données en tête…), rien n'est bloqué : le serveur fait le contrôle complet.
     */
    async function zipProblem(file) {
      const t = new Uint8Array(await file.slice(Math.max(0, file.size - 65557)).arrayBuffer());
      let e = -1;
      for (let i = t.length - 22; i >= 0; i--) {
        if (t[i] === 0x50 && t[i + 1] === 0x4b && t[i + 2] === 5 && t[i + 3] === 6) { e = i; break; }
      }
      if (e < 0) return 'Cette archive ZIP est incomplète ou endommagée (téléchargement interrompu ?). Téléchargez-la ou créez-la à nouveau.';
      const ev = new DataView(t.buffer, e);
      const count = ev.getUint16(10, true), size = ev.getUint32(12, true), off = ev.getUint32(16, true);
      if (count === 0) return 'Cette archive ZIP est vide.';
      if (count === 0xFFFF || off + size > file.size || size > 16e6) return null;
      // Mêmes règles que le serveur (zip_extract) : dossiers, __MACOSX, .DS_Store, .htaccess… sont ignorés.
      const cd = new Uint8Array(await file.slice(off, off + size).arrayBuffer()), v = new DataView(cd.buffer), dec = new TextDecoder('latin1');
      let p = 0, seen = 0;
      while (p + 46 <= cd.length && v.getUint32(p, true) === 0x02014b50) {
        const nl = v.getUint16(p + 28, true), name = dec.decode(cd.subarray(p + 46, p + 46 + nl)).replace(/\\/g, '/');
        const parts = name.split('/').filter(s => s && s !== '.');
        if (!name.endsWith('/') && parts.length && parts[0] !== '__MACOSX' && !['.DS_Store', 'Thumbs.db', 'desktop.ini'].includes(parts[parts.length - 1])
          && !parts.some(s => /^\.ht/i.test(s))) return null;
        p += 46 + nl + v.getUint16(p + 30, true) + v.getUint16(p + 32, true); seen++;
      }
      return seen === count ? 'Cette archive ZIP ne contient aucun fichier à importer (seulement des dossiers ou des fichiers système).' : null;
    }

    async function importZip(file) {
      if (!/\.zip$/i.test(file.name)) { toast('Choisissez un fichier .zip', 'error'); return; }
      const bad = await zipProblem(file);
      if (bad) { toast(bad + ' Rien n’a été importé.', 'error'); return; }
      const siteRoot = (siteMode && st.cwd === BASE) || (st.here && st.here.path === st.cwd);
      const strip = siteMode || siteRoot;
      const dest = st.cwd;
      let wipe = null;
      if (siteRoot && !st.results && st.items.length) {
        // Le site contient déjà des fichiers : mettre à jour (fusion) ou tout remplacer.
        // Sites publiés dans ses sous-dossiers : « Tout remplacer » les supprime, sauf si le ZIP recrée leur dossier.
        const nSites = st.items.reduce((n, x) => n + (x.sites || 0), 0);
        const r = await modal({
          title: 'Importer « ' + file.name + ' »', icon: 'package',
          body: `<p class="text-2">Votre site contient déjà des fichiers. Que voulez-vous faire ?</p>
            <ul class="text-2 small">
              <li><strong>Mettre à jour</strong> : les fichiers du ZIP remplacent ceux qui portent le même nom ; les autres fichiers du site sont conservés.</li>
              <li><strong>Tout remplacer</strong> : le contenu actuel du site est remplacé par celui du ZIP. L’ancien contenu est ${cfg.trash ? 'mis à la corbeille (vous pourrez le restaurer)' : '<strong>supprimé définitivement</strong>'}. Si le ZIP est illisible ou trop gros, rien n’est modifié.</li>
            </ul>${nSites ? `<div class="alert danger">${ic('globe')}<div>Avec « Tout remplacer », ${nSites > 1 ? `les ${nSites} sites publiés dans ses sous-dossiers seront supprimés` : 'le site publié dans un de ses sous-dossiers sera supprimé'} et ne ${nSites > 1 ? 'seront' : 'sera'} plus en ligne, sauf si le ZIP contient de nouveau ${nSites > 1 ? 'leur dossier' : 'son dossier'}.${cfg.trash ? ` Restaurer l’ancien contenu depuis la corbeille ne ${nSites > 1 ? 'les' : 'le'} republie pas.` : ''}</div></div>` : ''}`,
          actions: [{ label: 'Annuler', cancel: true, variant: 'ghost' },
            { label: 'Tout remplacer', value: 'replace', variant: cfg.trash ? 'soft' : 'danger' },
            { label: 'Mettre à jour', value: 'update', variant: 'primary', icon: 'package', autofocus: true }],
        });
        if (!r) return;
        if (r === 'replace') {
          // Vérifie que c'est bien une archive ZIP (en-tête « PK\x03\x04 ») avant d'envoyer quoi que ce soit.
          const sig = new Uint8Array(await file.slice(0, 4).arrayBuffer());
          if (!(sig[0] === 0x50 && sig[1] === 0x4b && sig[2] === 3 && sig[3] === 4)) { toast('Ce fichier n’est pas une archive ZIP valide. Le site n’a pas été modifié.', 'error'); return; }
          wipe = st.items.map(x => x.path);
        }
      }
      enqueue({ file, rel: '', dest, mode: '', zip: true, strip, wipe });
      pump();
      if (!uploading()) finished();
    }

    addEventListener('beforeunload', e => { if (uploading()) { e.preventDefault(); e.returnValue = ''; } });

    /* ---------- glisser-déposer ---------- */
    let depth = 0;
    const hasFiles = e => !internalDrag && [...(e.dataTransfer?.types || [])].includes('Files');
    const active = () => root.isConnected && root.offsetParent !== null && !document.querySelector('dialog[open]');
    addEventListener('dragenter', e => {
      if (!hasFiles(e) || !active()) return;
      e.preventDefault(); depth++;
      $('[data-droptext]', overlay).textContent = `Déposez pour envoyer dans « ${st.cwd === BASE ? cfg.label : basename(st.cwd)} »`;
      overlay.classList.add('on');
    });
    // Toujours empêcher le navigateur d'ouvrir un fichier lâché à côté (ce qui quitterait la page).
    addEventListener('dragover', e => { if (hasFiles(e)) { e.preventDefault(); e.dataTransfer.dropEffect = active() ? 'copy' : 'none'; } });
    addEventListener('dragleave', e => { if (!hasFiles(e)) return; depth = Math.max(0, depth - 1); if (!depth) overlay.classList.remove('on'); });
    addEventListener('drop', async e => {
      if (!hasFiles(e)) return;
      e.preventDefault(); depth = 0; overlay.classList.remove('on');
      if (!active()) return;
      const entries = await readDrop(e.dataTransfer);
      if (entries.length === 1 && !entries[0].rel && /\.zip$/i.test(entries[0].file.name) && (siteMode || (st.here && st.here.path === st.cwd)) && cfg.zip) {
        const r = await modal({ title: 'Importer ce ZIP ?', size: 'sm', icon: 'package',
          body: `<p class="text-2">Voulez-vous extraire « ${esc(entries[0].file.name)} » ici (pour mettre à jour le site), ou simplement envoyer le fichier ZIP ?</p>`,
          actions: [{ label: 'Envoyer le ZIP', value: 'raw', variant: 'ghost' }, { label: 'Extraire ici', value: 'zip', variant: 'primary', icon: 'package' }] });
        if (r === 'zip') return importZip(entries[0].file);
        if (!r) return;
      }
      upload(entries, st.cwd);
    });
    async function readDrop(dt) {
      const out = [];
      const ents = [...(dt.items || [])].filter(i => i.kind === 'file').map(i => (i.webkitGetAsEntry ? i.webkitGetAsEntry() : null));
      if (ents.length && ents.every(Boolean)) {
        for (const en of ents) await walk(en, '', out);
      } else [...dt.files].forEach(file => out.push({ file, rel: '' }));
      return out;
    }
    async function walk(entry, prefix, out) {
      try {
        if (entry.isFile) {
          const file = await new Promise((res, rej) => entry.file(res, rej));
          out.push({ file, rel: prefix ? prefix + '/' + file.name : '' });
        } else if (entry.isDirectory) {
          const reader = entry.createReader(), p = prefix ? prefix + '/' + entry.name : entry.name;
          let batch;
          do {
            batch = await new Promise((res, rej) => reader.readEntries(res, rej));
            for (const c of batch) await walk(c, p, out);
          } while (batch.length);
        }
      } catch { /* élément illisible : ignoré */ }
    }

    // Déplacement interne : glisser des éléments sur un dossier ou dans le fil d'Ariane
    const dropTarget = el => {
      const nav = el.closest('[data-nav]');
      if (nav && crumbs.contains(nav)) return { el: nav, path: nav.dataset.nav };
      const it = itemOf(el);
      if (it && it.dir) return { el: el.closest('[data-i]'), path: it.path };
      return null;
    };
    const canDropOn = (paths, p) => !paths.some(src => p === src || p.startsWith(src + '/')) && !paths.every(src => dirname(src) === p);
    const okTarget = p => !!internalDrag && canDropOn(internalDrag, p);
    root.addEventListener('dragstart', e => {
      const it = itemOf(e.target);
      if (!it) return;
      internalDrag = st.sel.has(it.path) ? [...st.sel] : [it.path];
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', internalDrag.map(basename).join('\n'));
      crumbs.classList.add('drop-target');
    });
    root.addEventListener('dragend', () => {
      internalDrag = null; crumbs.classList.remove('drop-target');
      $$('.drop-over, .over', root).forEach(x => x.classList.remove('drop-over', 'over'));
    });
    root.addEventListener('dragover', e => {
      if (!internalDrag) return;
      const t = dropTarget(e.target);
      $$('.drop-over, .over', root).forEach(x => x !== t?.el && x.classList.remove('drop-over', 'over'));
      if (t && okTarget(t.path)) { e.preventDefault(); e.dataTransfer.dropEffect = 'move'; t.el.classList.add(t.el.matches('[data-nav]') ? 'over' : 'drop-over'); }
    });
    root.addEventListener('drop', e => {
      if (!internalDrag) return;
      const t = dropTarget(e.target), paths = internalDrag;
      internalDrag = null;
      $$('.drop-over, .over', root).forEach(x => x.classList.remove('drop-over', 'over'));
      crumbs.classList.remove('drop-target');
      if (t && canDropOn(paths, t.path)) { e.preventDefault(); moveTo(paths, t.path); }
    });

    /* ---------- démarrage ---------- */
    load(cfg.hash ? fromHash() : BASE);
    root.fm = { reload, navigate, get cwd() { return st.cwd; }, upload: () => inFiles.click(), importZip: () => inZip.click() };
  }

  const init = () => $$('[data-fm]').forEach(el => { if (!el.fm) mount(el); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

/* =====================================================================
   Yabiso — pages « Mes sites » (sites.php) et gestion d'un site (site.php)
   Dépend de core.js (window.Y). Tout reste utilisable sans JavaScript.
   ===================================================================== */
(() => {
  'use strict';
  const Y = window.Y;
  if (!Y) return;
  const { $, $$ } = Y;
  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };

  /**
   * Vérifie en direct qu'une adresse est valide et libre (api.php?action=site_check_slug).
   * Retourne une fonction « debounce » à appeler à chaque saisie (+ .now() pour vérifier tout de suite).
   * opts.siteId : site en cours de modification ; opts.original : adresse actuelle (pas de vérification).
   */
  let slugApiOk = true;
  function slugChecker(input, status, opts = {}) {
    const RX = /^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/;
    let seq = 0;
    const show = (cls, html) => {
      if (!status) return;
      status.className = 'slug-status' + (cls ? ' ' + cls : '');
      status.innerHTML = html || '';
    };
    const bad = msg => show('bad', Y.ic('x-circle', 'sm') + `<span>${Y.esc(msg)}</span>`);
    const check = () => {
      if (!input) return;
      const v = input.value.trim();
      input.setCustomValidity('');
      const my = ++seq;
      if (v === '' || (opts.original !== undefined && v === opts.original)) return show('', '');
      if (!RX.test(v) || v.includes('--')) return bad('3 à 40 caractères : a-z, 0-9 et tirets');
      if (!slugApiOk) return show('', '');
      show('wait', '<span class="spinner" aria-hidden="true"></span><span>Vérification…</span>');
      const data = { slug: v };
      if (opts.siteId) data.id = opts.siteId;
      Y.api('site_check_slug', data, { method: 'GET' }).then(r => {
        if (my !== seq) return;
        if (r.available) return show('ok', Y.ic('check-circle', 'sm') + '<span>Adresse disponible</span>');
        const msg = r.problem || 'Cette adresse est déjà prise.';
        input.setCustomValidity(msg);
        bad(msg);
      }).catch(() => {
        // Vérification indisponible : le serveur tranchera à l'envoi, sans rien afficher ici.
        if (my !== seq) return;
        slugApiOk = false;
        show('', '');
      });
    };
    const deferred = debounce(check, 350);
    // L'erreur de validité est levée tout de suite à la saisie : l'envoi n'est jamais bloqué par un résultat périmé.
    const later = () => { if (input) input.setCustomValidity(''); seq++; deferred(); };
    later.now = check;
    return later;
  }

  /* ---------- dates relatives : <time data-rel="horodatage"> ---------- */
  $$('time[data-rel]').forEach(t => {
    const ts = +t.dataset.rel;
    if (ts > 0) t.textContent = Y.fmtRel(ts);
  });

  /* =====================================================================
     Nouveau site
     ===================================================================== */
  const form = $('#newSite');
  if (form) {
    const title = $('#title', form);
    const slug = $('#slug', form);
    const status = $('#slugStatus', form);

    /* ----- champs propres à certains choix (ZIP, dossier existant) ----- */
    const extras = $$('[data-start-for]', form);
    const startValue = () => $('input[name=start]:checked', form)?.value || '';
    const syncStart = () => {
      const v = startValue();
      extras.forEach(box => {
        const on = box.dataset.startFor === v;
        box.hidden = !on;
        $$('input, select', box).forEach(i => { i.required = on; });
      });
    };
    form.addEventListener('change', e => { if (e.target.name === 'start') syncStart(); });
    syncStart();

    // Nom proposé à partir du fichier ZIP ou du dossier choisi (si le nom est encore vide).
    const suggestTitle = name => {
      if (!title || title.value.trim() !== '' || !name) return;
      title.value = name.slice(0, 80);
      title.dispatchEvent(new Event('input', { bubbles: true }));
    };

    const zip = $('input[name=zip]', form);
    if (zip) zip.addEventListener('change', () => {
      const f = zip.files && zip.files[0];
      if (!f) return;
      const max = +zip.dataset.max || 0;
      if (!/\.zip$/i.test(f.name)) {
        Y.toast('Choisissez un fichier .zip.', 'error'); zip.value = ''; return;
      }
      if (max && f.size > max) {
        Y.toast(`Archive trop volumineuse (${Y.human(f.size)}). Limite : ${Y.human(max)}.`, 'error'); zip.value = ''; return;
      }
      suggestTitle(f.name.replace(/\.zip$/i, '').replace(/[-_]+/g, ' ').trim());
    });

    const folder = $('select[name=path]', form);
    if (folder) folder.addEventListener('change', () => suggestTitle(folder.value.split('/').pop()));

    /* ----- vérification de l'adresse ----- */
    const later = slugChecker(slug, status);
    if (slug) slug.addEventListener('input', later);
    // core.js remplit l'adresse à partir du nom sans émettre d'événement : on écoute aussi le nom.
    if (title) title.addEventListener('input', later);
    if (slug && slug.value) later.now();
  }

  /* =====================================================================
     Gestion d'un site
     ===================================================================== */

  /* ----- aperçu en direct ----- */
  const frame = $('#sitePreview');
  const fmRoot = $('[data-fm]');
  const base = fmRoot ? fmRoot.dataset.base || '' : null;
  const box = frame ? frame.closest('.site-preview') : null;
  const frameSrc = frame ? frame.dataset.src || frame.getAttribute('src') : '';
  const reload = () => {
    if (!frame || !frameSrc) return;
    frame.hidden = false;
    if (box) box.classList.add('reloading');
    const done = () => box && box.classList.remove('reloading');
    frame.addEventListener('load', done, { once: true });
    setTimeout(done, 4000);
    frame.setAttribute('src', frameSrc); // ré-affecter l'adresse recharge le cadre (site isolé : son contenu est inaccessible)
  };
  const reloadSoon = debounce(reload, 600);
  $$('[data-preview-refresh]').forEach(b => b.addEventListener('click', reload));

  // Le gestionnaire de fichiers émet « fm:change » après chaque affichage (detail : path, items, used…).
  // On ne recharge l'aperçu que si le contenu a vraiment changé (espace utilisé ou liste du dossier).
  if (frame || $('[data-when-no-index]')) {
    const quota = $('#sideQuota');
    let lastUsed = quota && quota.dataset.used !== undefined ? +quota.dataset.used : null;
    let lastPath = null, lastSig = null;
    const loadedAt = Date.now() / 1000 - 2;
    document.addEventListener('fm:change', e => {
      const d = (e && e.detail) || {};
      const items = Array.isArray(d.items) ? d.items : null;

      // Page d'accueil apparue (ou disparue) à la racine du site : on met l'interface à jour sans recharger la page.
      if (items && base !== null && d.path === base) {
        const has = items.some(i => !i.dir && /^index\.html?$/i.test(i.name));
        $$('[data-when-no-index]').forEach(x => { x.hidden = has; });
        $$('[data-when-index]').forEach(x => { x.hidden = !has; });
        if (has && frame && !frame.getAttribute('src')) { reload(); lastUsed = d.used != null ? +d.used : lastUsed; lastPath = d.path; lastSig = null; return; }
      }
      if (!frame || !frame.getAttribute('src')) return;

      if (!items && d.used === undefined) { reloadSoon(); return; }
      const sig = items ? items.map(i => [i.name, i.size, i.mtime].join(':')).join('|') : '';
      let changed = false;
      if (d.used != null && lastUsed !== null && +d.used !== lastUsed) changed = true;
      else if (lastPath !== null && d.path === lastPath && lastSig !== null && sig !== lastSig) changed = true;
      else if (lastPath === null && items && items.some(i => +i.mtime > loadedAt)) changed = true;
      if (d.used != null) lastUsed = +d.used;
      lastPath = d.path === undefined ? '' : d.path;
      lastSig = sig;
      if (changed) reloadSoon();
    });
  }

  /* ----- réglages : vérifier la nouvelle adresse et avertir qu'elle change ----- */
  const siteSlug = $('#siteSlug');
  const warn = $('#slugWarn');
  if (siteSlug) {
    const orig = siteSlug.dataset.original || '';
    const later = slugChecker(siteSlug, $('#siteSlugStatus'), { siteId: siteSlug.dataset.siteId, original: orig });
    siteSlug.addEventListener('input', () => {
      const v = siteSlug.value.toLowerCase().replace(/[^a-z0-9-]/g, '-').replace(/-{2,}/g, '-');
      if (v !== siteSlug.value) siteSlug.value = v;
      if (warn) warn.classList.toggle('on', v !== orig);
      later();
    });
  }

  /* ----- suppression : la confirmation précise ce que deviennent les fichiers ----- */
  const withFiles = $('input[name=with_files]');
  const delBtn = withFiles && withFiles.form ? $('[data-confirm][data-confirm-files]', withFiles.form) : null;
  if (delBtn) {
    const baseMsg = delBtn.dataset.confirm;
    const sync = () => { delBtn.dataset.confirm = baseMsg + ' ' + (withFiles.checked ? delBtn.dataset.confirmFiles : delBtn.dataset.confirmKeep); };
    withFiles.addEventListener('change', sync);
    sync();
  }
})();

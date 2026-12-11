/* =====================================================================
   Yabiso — fonctions communes à toutes les pages : window.Y
   ===================================================================== */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const csrf = $('meta[name=csrf]')?.content || '';
  const API = $('meta[name=api]')?.content || 'api.php';

  /* ---------- formatage ---------- */
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const human = b => {
    if (b == null || b === '') return '—';
    const u = ['o', 'Ko', 'Mo', 'Go', 'To']; let i = 0; b = +b;
    while (b >= 1024 && i < 4) { b /= 1024; i++; }
    if (!i) return Math.trunc(b) + ' o';
    // Même format que human_size() (PHP) : 2 décimales sous 10, sinon 1 ; espace entre les milliers.
    const [n, d] = b.toFixed(b < 10 ? 2 : 1).split('.');
    return n.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + d + ' ' + u[i];
  };
  const fmtDate = t => new Date(t * 1000).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });
  const rtf = 'Intl' in window && Intl.RelativeTimeFormat ? new Intl.RelativeTimeFormat('fr', { numeric: 'auto' }) : null;
  const fmtRel = t => {
    const d = (t * 1000 - Date.now()) / 1000, a = Math.abs(d);
    if (!rtf || a > 7 * 86400) return new Date(t * 1000).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: a > 300 * 86400 ? 'numeric' : undefined });
    if (a < 60) return 'à l’instant';
    if (a < 3600) return rtf.format(Math.round(d / 60), 'minute');
    if (a < 86400) return rtf.format(Math.round(d / 3600), 'hour');
    return rtf.format(Math.round(d / 86400), 'day');
  };
  const slugify = s => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
    .replace(/æ/g, 'ae').replace(/œ/g, 'oe').replace(/ß/g, 'ss')
    .replace(/[^a-z0-9]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '').slice(0, 40).replace(/-$/, '');

  /* ---------- icônes et types de fichiers ---------- */
  const ic = (name, cls = '') => `<svg class="ic${cls ? ' ' + cls : ''}" aria-hidden="true" focusable="false"><use href="#i-${name}"></use></svg>`;
  const KINDS = {};
  Object.entries({
    image: 'png jpg jpeg gif webp avif svg ico bmp heic tif tiff', video: 'mp4 mov webm mkv avi m4v 3gp',
    audio: 'mp3 wav ogg m4a aac flac opus', archive: 'zip rar 7z gz tar tgz bz2 xz', android: 'apk aab xapk', apple: 'ipa', pdf: 'pdf',
    code: 'json js mjs ts jsx tsx html htm css scss less xml yml yaml dart kt kts java swift php py rb go rs c h cpp sh bat gradle properties toml sql vue map webmanifest',
    text: 'txt md csv log ini env conf cfg plist', font: 'ttf otf woff woff2', doc: 'doc docx odt rtf xls xlsx ods ppt pptx odp',
  }).forEach(([k, list]) => list.split(' ').forEach(x => (KINDS[x] = k)));
  const KIND_ICON = { folder: 'folder', image: 'image', video: 'film', audio: 'music', archive: 'archive', android: 'smartphone', apple: 'smartphone',
    pdf: 'file-text', code: 'code', text: 'file-text', font: 'type', doc: 'file-text', site: 'globe', file: 'file' };
  const kindOf = (ext, dir) => dir ? 'folder' : (KINDS[String(ext || '').toLowerCase()] || 'file');
  const ficon = (ext, dir, size = '') => { const k = kindOf(ext, dir); return `<span class="ficon k-${k}${size ? ' ' + size : ''}">${ic(KIND_ICON[k])}</span>`; };

  /* ---------- notifications ---------- */
  function toast(msg, type = 'ok', opts = {}) {
    if (type === true) type = 'error';
    if (type === false || !type) type = 'ok';
    let box = $('#toasts');
    if (!box) { box = document.createElement('div'); box.id = 'toasts'; box.className = 'toasts'; document.body.appendChild(box); }
    if (box.showPopover) {
      // Conteneur « popover » : il passe dans la couche supérieure, au-dessus des fenêtres <dialog> ouvertes
      // (sinon les messages s'affichent sous le fond flou d'une fenêtre). Styles par défaut des popovers neutralisés.
      if (!box.hasAttribute('popover')) {
        box.popover = 'manual';
        Object.assign(box.style, { top: 'auto', right: 'auto', margin: '0', padding: '0', border: '0', background: 'transparent', overflow: 'visible', color: 'inherit', height: 'auto' });
      }
      try { if (box.matches(':popover-open')) box.hidePopover(); box.showPopover(); } catch {} // au-dessus de la dernière fenêtre
    }
    const t = document.createElement('div');
    t.className = 'toast ' + type;
    t.setAttribute('role', type === 'error' ? 'alert' : 'status');
    t.innerHTML = ic(type === 'error' ? 'x-circle' : type === 'info' ? 'info' : 'check-circle') + `<span>${esc(msg)}</span>`;
    if (opts.action) {
      const b = document.createElement('button'); b.type = 'button'; b.textContent = opts.action.label;
      b.onclick = () => { opts.action.fn(); hide(); };
      t.appendChild(b);
    }
    box.appendChild(t);
    while (box.children.length > 3) box.firstElementChild.remove();
    const hide = () => { t.classList.add('out'); setTimeout(() => t.remove(), 220); };
    setTimeout(hide, opts.duration || (type === 'error' ? 6000 : 3500));
    return t;
  }

  async function copy(text, msg) {
    try { await navigator.clipboard.writeText(text); }
    catch {
      const i = document.createElement('textarea'); i.value = text; i.setAttribute('readonly', ''); i.style.position = 'fixed'; i.style.opacity = '0';
      document.body.appendChild(i); i.select(); document.execCommand('copy'); i.remove();
    }
    toast(msg || 'Copié dans le presse-papiers');
  }

  /* ---------- appels à l'API (api.php) ---------- */
  async function api(action, data = {}, opts = {}) {
    const method = (opts.method || 'POST').toUpperCase();
    const params = new URLSearchParams({ action });
    if (opts.as) params.set('as', opts.as);
    const init = { method, headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' }, credentials: 'same-origin' };
    if (method === 'GET') {
      for (const k in data) if (data[k] !== undefined && data[k] !== null) params.set(k, data[k]);
    } else {
      // application/x-www-form-urlencoded : contrairement à FormData (multipart), les fins de ligne
      // du contenu envoyé (éditeur) restent telles quelles. FormData seulement s'il y a un fichier.
      const hasBlob = Object.values(data).some(v => v instanceof Blob);
      const fd = hasBlob ? new FormData() : new URLSearchParams(); fd.append('csrf', csrf);
      for (const k in data) {
        const v = data[k];
        if (v === undefined || v === null) continue;
        if (Array.isArray(v)) v.forEach(x => fd.append(k + '[]', x));
        else fd.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : v);
      }
      init.body = fd;
    }
    let r;
    try { r = await fetch((opts.url || API) + '?' + params, init); }
    catch { throw new Error('Connexion impossible. Vérifiez votre connexion Internet.'); }
    let j;
    try { j = await r.json(); }
    catch { throw new Error(r.status === 413 ? 'Fichier trop volumineux pour le serveur.' : 'Réponse inattendue du serveur (' + r.status + ').'); }
    if (r.status === 401) { toast(j.error || 'Session expirée. Reconnectez-vous.', 'error'); setTimeout(() => location.reload(), 1500); }
    if (!j.ok) throw new Error(j.error || 'Une erreur est survenue.');
    return j;
  }

  /* ---------- fenêtres (modales) ---------- */
  /**
   * Y.modal({ title, icon, body, actions, size, onOpen, onSubmit }) → Promise<valeur du bouton | null>
   * actions : [{ label, value, variant: 'primary'|'danger'|'ghost'…, icon, cancel: true, autofocus: true }]
   * Les actions « cancel » ferment sans valider le formulaire. Entrée dans un champ déclenche l'action
   * principale (variant « primary », sinon la première action non-cancel) ; autofocus : bouton qui reçoit
   * le focus à l'ouverture quand la fenêtre n'a pas de champ.
   */
  function modal({ title = '', icon = '', iconHtml = '', body = '', actions, size = '', onOpen, onSubmit } = {}) {
    actions = actions || [{ label: 'Fermer', value: 'close', variant: 'primary' }];
    return new Promise(resolve => {
      const d = document.createElement('dialog');
      d.className = 'modal' + (size ? ' ' + size : '');
      const submits = actions.filter(a => !a.cancel);
      const main = submits.find(a => /(^|\s)primary(\s|$)/.test(a.variant || '')) || submits[0];
      const btns = actions.map(a => a.cancel
        ? `<button type="button" class="btn ${a.variant || ''}" data-cancel="${esc(a.value ?? 'cancel')}"${a.autofocus ? ' data-autofocus' : ''}>${a.icon ? ic(a.icon) : ''}<span>${esc(a.label)}</span></button>`
        : `<button type="submit" value="${esc(a.value ?? 'ok')}" class="btn ${a.variant || ''}" ${a.id ? `id="${esc(a.id)}"` : ''}${a === main ? ' data-main' : ''}${a.autofocus ? ' data-autofocus' : ''}>${a.icon ? ic(a.icon) : ''}<span>${esc(a.label)}</span></button>`
      ).join('');
      // Envoi implicite (Entrée dans un champ) : le navigateur utilise le premier bouton « submit » du formulaire.
      // Un bouton invisible placé en tête porte donc l'action principale quand elle n'est pas la première.
      const implicit = main && main !== submits[0]
        ? `<button type="submit" value="${esc(main.value ?? 'ok')}" data-implicit hidden tabindex="-1" aria-hidden="true"></button>` : '';
      d.innerHTML = `<form method="dialog" class="modal-form" novalidate>${implicit}
        <div class="modal-head">${iconHtml || (icon ? `<span class="ficon k-site">${ic(icon)}</span>` : '')}<h2>${esc(title)}</h2>
          <button type="button" class="btn icon ghost sm modal-x" data-cancel="cancel" aria-label="Fermer">${ic('x')}</button></div>
        <div class="modal-body">${body}</div>
        ${btns ? `<div class="modal-foot">${btns}</div>` : ''}</form>`;
      document.body.appendChild(d);
      const form = d.querySelector('form');
      let value = null, busy = false, downOnBackdrop = false;
      // Fermeture par clic sur le fond seulement si le clic y a aussi commencé
      // (une sélection de texte relâchée hors de la fenêtre ne la ferme pas).
      d.addEventListener('pointerdown', e => { downOnBackdrop = e.target === d; });
      d.addEventListener('click', e => {
        const c = e.target.closest('[data-cancel]');
        if (c) { value = c.dataset.cancel === 'cancel' ? null : c.dataset.cancel; d.close(); }
        else if (e.target === d && downOnBackdrop) { value = null; d.close(); } // clic sur le fond
      });
      form.addEventListener('submit', async e => {
        e.preventDefault();
        if (busy) return; // nouvelle validation (Entrée) pendant l'opération en cours : ignorée
        let sub = e.submitter;
        if (sub && sub.hasAttribute('data-implicit')) sub = form.querySelector('.modal-foot [data-main]') || sub;
        if (sub && sub.formNoValidate !== true && !form.checkValidity()) { form.reportValidity(); return; }
        const v = sub ? sub.value : (main?.value ?? 'ok');
        if (onSubmit) {
          busy = true; sub?.classList.add('loading');
          try { const keep = await onSubmit(v, d); if (keep === false) return; }
          catch (err) { toast(err.message, 'error'); return; }
          finally { busy = false; sub?.classList.remove('loading'); }
        }
        value = v; d.close();
      });
      d.addEventListener('cancel', () => { value = null; });
      d.addEventListener('close', () => { resolve(value); setTimeout(() => d.remove(), 50); });
      d.showModal();
      const f = d.querySelector('.modal-body [autofocus], .modal-body input:not([type=hidden]):not([readonly]), .modal-body select, .modal-body textarea');
      if (f) f.focus(); else (d.querySelector('.modal-foot [data-autofocus]') || d.querySelector('.modal-foot button[type=submit]'))?.focus();
      if (onOpen) onOpen(d);
    });
  }

  /** Demande un texte. selectBase : pré-sélectionne le nom sans l'extension. */
  async function prompt({ title, label, value = '', placeholder = '', okLabel = 'Valider', hint = '', selectBase = false, icon = '', pattern = '' } = {}) {
    let out = null;
    const r = await modal({
      title, icon, size: 'sm',
      body: `<label class="field">${esc(label)}<input id="yPrompt" value="${esc(value)}" placeholder="${esc(placeholder)}" required autocomplete="off" ${pattern ? `pattern="${esc(pattern)}"` : ''}>${hint ? `<span class="field-hint">${hint}</span>` : ''}</label>`,
      actions: [{ label: 'Annuler', cancel: true, variant: 'ghost' }, { label: okLabel, value: 'ok', variant: 'primary' }],
      onOpen: d => {
        const i = d.querySelector('#yPrompt'); const v = i.value; const dot = v.lastIndexOf('.');
        i.setSelectionRange(0, selectBase && dot > 0 ? dot : v.length);
      },
      onSubmit: (v, d) => { out = d.querySelector('#yPrompt').value.trim(); return out !== '' ? true : false; },
    });
    return r === 'ok' ? out : null;
  }

  /** Demande une confirmation. message : HTML (échappez les données !). */
  async function confirm({ title = 'Confirmer', message = '', okLabel = 'Confirmer', danger = false, icon = '' } = {}) {
    const r = await modal({
      title, size: 'sm', iconHtml: icon ? `<span class="ficon ${danger ? 'k-pdf' : 'k-site'}">${ic(icon)}</span>` : '',
      body: `<p class="text-2">${message}</p>`,
      actions: [{ label: 'Annuler', cancel: true, variant: 'ghost' }, { label: okLabel, value: 'ok', variant: danger ? 'danger solid' : 'primary' }],
    });
    return r === 'ok';
  }

  /* ---------- menu contextuel ---------- */
  let openMenu = null;
  /**
   * Y.menu(bouton, [{ label, icon, value, danger, href, target, sep, title, disabled }]) → Promise<valeur | null>
   */
  function menu(anchor, items, { align = 'right' } = {}) {
    closeMenu();
    return new Promise(resolve => {
      const m = document.createElement('div');
      m.className = 'menu-pop'; m.setAttribute('role', 'menu');
      m.innerHTML = items.filter(Boolean).map((it, i) => {
        if (it.sep) return '<hr>';
        if (it.title) return `<div class="menu-label">${esc(it.title)}</div>`;
        const inner = `${it.icon ? ic(it.icon) : ''}<span>${esc(it.label)}</span>`;
        if (it.href) return `<a role="menuitem" href="${esc(it.href)}" ${it.target ? `target="${esc(it.target)}" rel="noopener"` : ''} class="${it.danger ? 'danger' : ''}" data-i="${i}">${inner}</a>`;
        return `<button type="button" role="menuitem" class="${it.danger ? 'danger' : ''}" data-i="${i}" ${it.disabled ? 'disabled' : ''}>${inner}</button>`;
      }).join('');
      document.body.appendChild(m);
      const r = anchor.getBoundingClientRect(), mw = m.offsetWidth, mh = m.offsetHeight;
      let left = align === 'left' ? r.left : r.right - mw;
      left = Math.max(8, Math.min(left, innerWidth - mw - 8));
      let top = r.bottom + 6;
      if (top + mh > innerHeight - 8) top = Math.max(8, r.top - mh - 6);
      m.style.left = left + 'px'; m.style.top = top + 'px';
      anchor.setAttribute('aria-expanded', 'true');
      const list = items.filter(Boolean);
      const done = v => { resolve(v); closeMenu(); };
      m.addEventListener('click', e => {
        const b = e.target.closest('[data-i]'); if (!b) return;
        const it = list[+b.dataset.i];
        if (it.href) { closeMenu(); resolve(null); return; }
        done(it.value);
      });
      m.addEventListener('keydown', e => {
        const all = $$('[data-i]:not([disabled])', m), i = all.indexOf(document.activeElement);
        if (e.key === 'ArrowDown') { e.preventDefault(); all[(i + 1) % all.length]?.focus(); }
        if (e.key === 'ArrowUp') { e.preventDefault(); all[(i - 1 + all.length) % all.length]?.focus(); }
        if (e.key === 'Escape') { e.preventDefault(); done(null); anchor.focus(); }
        if (e.key === 'Tab') done(null);
      });
      openMenu = { m, anchor, resolve };
      requestAnimationFrame(() => $('[data-i]:not([disabled])', m)?.focus({ preventScroll: true }));
    });
  }
  function closeMenu() {
    if (!openMenu) return;
    const { m, anchor, resolve } = openMenu; openMenu = null;
    const hadFocus = m.contains(document.activeElement);
    anchor.removeAttribute('aria-expanded'); m.remove();
    // Le focus clavier revient sur le bouton qui a ouvert le menu (et non au début de la page).
    if (hadFocus && anchor.isConnected) anchor.focus({ preventScroll: true });
    resolve(null);
  }
  document.addEventListener('pointerdown', e => { if (openMenu && !openMenu.m.contains(e.target) && !openMenu.anchor.contains(e.target)) closeMenu(); }, true);
  addEventListener('resize', closeMenu);
  addEventListener('scroll', e => { if (openMenu && !openMenu.m.contains(e.target)) closeMenu(); }, true);

  /* ---------- jauge de stockage de la barre latérale ---------- */
  function setQuota(used, quota) {
    const box = $('#sideQuota'); if (!box) return;
    const pct = quota ? Math.min(100, used / quota * 100) : 100;
    const m = $('.meter', box); if (!m) return;
    m.className = 'meter' + (pct >= 90 ? ' danger' : pct >= 70 ? ' warn' : '');
    $('span', m).style.width = pct.toFixed(1) + '%';
    const t = $('.meter-text', box);
    // Pourcentage arrondi à 0,1 comme quota_bar() (PHP) : « 0 % », « 12,5 % ».
    if (t) t.innerHTML = `<span>${human(used)} sur ${human(quota)}</span><span>${String(Math.round(pct * 10) / 10).replace('.', ',')} %</span>`;
  }

  /* ---------- thème ---------- */
  function setTheme(t) {
    try { t === 'auto' ? localStorage.removeItem('ys_theme') : localStorage.setItem('ys_theme', t); } catch {}
    if (t === 'auto') document.documentElement.removeAttribute('data-theme');
    else document.documentElement.setAttribute('data-theme', t);
    $$('[data-theme-set]').forEach(b => b.setAttribute('aria-pressed', b.dataset.themeSet === t ? 'true' : 'false'));
  }
  function currentTheme() { try { return localStorage.getItem('ys_theme') || 'auto'; } catch { return 'auto'; } }

  /* ---------- comportements déclaratifs ---------- */
  document.addEventListener('click', async e => {
    // [data-confirm="message"] : confirmation élégante avant un lien ou l'envoi d'un formulaire
    const c = e.target.closest('[data-confirm]');
    if (c && !c.dataset.confirmed) {
      e.preventDefault(); e.stopImmediatePropagation();
      const danger = c.classList.contains('danger') || c.dataset.danger !== undefined;
      const ok = await confirm({ title: c.dataset.confirmTitle || (danger ? 'Êtes-vous sûr ?' : 'Confirmer'), message: esc(c.dataset.confirm),
        okLabel: c.dataset.confirmOk || (danger ? 'Supprimer' : 'Confirmer'), danger, icon: danger ? 'alert' : 'info' });
      if (!ok) return;
      if (c.tagName === 'A') { location.href = c.href; return; }
      const form = c.form || c.closest('form');
      if (form) {
        c.dataset.confirmed = '1';
        if (form.requestSubmit) form.requestSubmit(c.type === 'submit' ? c : undefined); else c.click();
        setTimeout(() => delete c.dataset.confirmed, 0);
      }
      return;
    }
  }, true);

  /** Ferme la barre latérale (mobile) et rend le focus au bouton « menu » qui l'a ouverte. */
  function closeSidebar() {
    if (!document.body.classList.contains('side-open')) return;
    document.body.classList.remove('side-open');
    const b = $('[data-sidebar-open]');
    if (b && b.offsetParent !== null) b.focus({ preventScroll: true });
  }
  document.addEventListener('click', e => {
    // Un choix dans un menu <details class="dropdown"> referme le menu.
    const pick = e.target.closest('.dropdown-menu a, .dropdown-menu button[type=button]');
    if (pick) pick.closest('details.dropdown')?.removeAttribute('open');
    const cp = e.target.closest('[data-copy]');
    if (cp) { e.preventDefault(); copy(cp.dataset.copy, cp.dataset.copyMsg); return; }
    if (e.target.closest('[data-sidebar-open]')) { document.body.classList.add('side-open'); $('#sidebar a, #sidebar button')?.focus(); return; }
    if (e.target.closest('[data-sidebar-close]')) { closeSidebar(); return; }
    const th = e.target.closest('[data-theme-set]');
    if (th) { setTheme(th.dataset.themeSet); return; }
    const rv = e.target.closest('[data-reveal]');
    if (rv) {
      const i = document.getElementById(rv.dataset.reveal);
      if (i) { i.type = i.type === 'password' ? 'text' : 'password'; rv.setAttribute('aria-pressed', i.type === 'text'); rv.innerHTML = ic(i.type === 'text' ? 'eye-off' : 'eye'); }
      return;
    }
    // fermer les menus <details class="dropdown"> en cliquant ailleurs
    $$('details.dropdown[open]').forEach(d => { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
      closeSidebar();
      $$('details.dropdown[open]').forEach(d => d.removeAttribute('open'));
    }
  });
  document.addEventListener('change', e => {
    const t = e.target;
    if (t.matches('[data-autosubmit]')) t.form?.requestSubmit ? t.form.requestSubmit() : t.form?.submit();
    if (t.matches('[data-checkall]')) $$(t.dataset.checkall).forEach(c => { c.checked = t.checked; c.dispatchEvent(new Event('change', { bubbles: true })); });
  });
  // Empêche le double envoi des formulaires classiques (bouton en chargement)
  document.addEventListener('submit', e => {
    const f = e.target;
    if (f.method === 'dialog' || f.dataset.noLoading !== undefined || e.defaultPrevented) return;
    const b = e.submitter;
    if (b && b.classList.contains('btn')) setTimeout(() => { b.classList.add('loading'); }, 0);
  });

  /* ---------- onglets : <div data-tabs> <button class="tab" data-tab="x"> … <section data-panel="x"> ---------- */
  function initTabs(root) {
    const tabs = $$('[data-tab]', root), panels = $$('[data-panel]', root);
    if (!tabs.length) return;
    const show = (name, push) => {
      if (!panels.some(p => p.dataset.panel === name)) name = tabs[0].dataset.tab;
      tabs.forEach(t => { const on = t.dataset.tab === name; t.classList.toggle('on', on); t.setAttribute('aria-selected', on); });
      panels.forEach(p => (p.hidden = p.dataset.panel !== name));
      if (push) history.replaceState(null, '', '#' + name);
    };
    tabs.forEach(t => { t.setAttribute('role', 'tab'); t.addEventListener('click', e => { e.preventDefault(); show(t.dataset.tab, true); }); });
    const fromHash = () => {
      const h = decodeURIComponent(location.hash.slice(1));
      if (!h) return show(tabs[0].dataset.tab);
      const direct = panels.find(p => p.dataset.panel === h);
      if (direct) return show(h);
      const inner = h && document.getElementById(h);
      const p = inner && inner.closest('[data-panel]');
      show(p ? p.dataset.panel : tabs[0].dataset.tab);
      if (inner) setTimeout(() => inner.scrollIntoView({ block: 'start' }), 30);
    };
    fromHash();
    addEventListener('hashchange', fromHash);
    $$('[data-tab-link]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); show(a.dataset.tabLink, true); scrollTo({ top: 0 }); }));
  }

  /* ---------- adresse automatique : <input data-slug-from="#titre"> ---------- */
  function initSlugs() {
    $$('input[data-slug-from]').forEach(slug => {
      const src = $(slug.dataset.slugFrom); if (!src) return;
      const preview = slug.dataset.slugPreview ? $$(slug.dataset.slugPreview) : [];
      const upd = () => preview.forEach(p => (p.textContent = slug.value || 'mon-site'));
      let touched = slug.value !== '' && slug.value !== slugify(src.value), auto = false;
      src.addEventListener('input', () => {
        if (touched) return;
        slug.value = slugify(src.value); upd();
        // Prévient les scripts de la page (vérification de l'adresse…) sans marquer le champ comme modifié à la main.
        auto = true; slug.dispatchEvent(new Event('input', { bubbles: true })); auto = false;
      });
      slug.addEventListener('input', () => {
        if (auto) return;
        const v = slug.value.toLowerCase().replace(/[^a-z0-9-]/g, '-').replace(/-{2,}/g, '-');
        if (v !== slug.value) slug.value = v;
        touched = slug.value !== ''; upd();
      });
      upd();
    });
  }

  function init() {
    $$('[data-tabs]').forEach(initTabs);
    initSlugs();
    const t = currentTheme();
    $$('[data-theme-set]').forEach(b => b.setAttribute('aria-pressed', b.dataset.themeSet === t ? 'true' : 'false'));
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

  window.Y = { $, $$, esc, human, fmtDate, fmtRel, slugify, ic, kindOf, ficon, toast, copy, api, modal, prompt, confirm, menu, closeMenu, setQuota, setTheme, csrf, API };
  window.Yabiso = { copy, toast }; // compatibilité
})();

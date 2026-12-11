/* =====================================================================
   Administration (admin.php) — recherche et filtres, menus, création de compte
   Nécessite assets/js/core.js (window.Y).
   ===================================================================== */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const ic = n => (window.Y ? Y.ic(n) : '');
  const fold = s => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();

  /* ---------- recherche et filtres ----------
   * <div data-filter="#cible" data-filter-empty="#messageVide">
   *   <input data-filter-q>  <select data-filter-attr="tags">
   * Éléments filtrés : [data-search] dans #cible ; data-tags="admin inactive"…
   * Les titres [data-day] suivis d'une liste vide sont masqués (journal). */
  // Identifiants « @membre » de toute la page (membres, sites…) : « @bob » désigne exactement bob, même dans
  // une liste où bob n'apparaît pas (onglet Sites quand bob n'a pas de site : aucun résultat, pas « @bobby »).
  const known = new Set($$('[data-search]').flatMap(el => fold(el.dataset.search).split(/\s+/).filter(w => w.length > 1 && w[0] === '@')));
  $$('[data-filter]').forEach(box => {
    const target = $(box.dataset.filter);
    if (!target) return;
    const items = $$('[data-search]', target).map(el => { const text = fold(el.dataset.search); return { el, text, words: text.split(/\s+/) }; });
    const q = $('[data-filter-q]', box);
    const selects = $$('[data-filter-attr]', box);
    const empty = box.dataset.filterEmpty ? $(box.dataset.filterEmpty) : null;
    // Liste longue (journal) : affichage par pages de N éléments tant qu'aucune recherche n'est faite.
    const step = parseInt(box.dataset.filterLimit || '0', 10);
    const more = box.dataset.filterMore ? $(box.dataset.filterMore) : null;
    let limit = step;
    const apply = () => {
      const words = fold(q ? q.value : '').split(/\s+/).filter(Boolean);
      const paged = step > 0 && !words.length && !selects.some(s => s.value);
      let shown = 0, matched = 0;
      // « @identifiant » complet désigne exactement ce membre (« @bob » ne correspond pas à « @bobby »).
      // Un début d'identifiant (« @ali ») ou un domaine (« @gmail.com ») reste une recherche partielle.
      const exact = new Set(words.filter(w => w.length > 1 && w[0] === '@' && known.has(w)));
      items.forEach(({ el, text, words: own }) => {
        let ok = words.every(w => (exact.has(w) ? own.includes(w) : text.includes(w)));
        selects.forEach(s => {
          if (ok && s.value) ok = (el.dataset[s.dataset.filterAttr] || '').split(/\s+/).includes(s.value);
        });
        if (ok) matched++;
        if (ok && paged && matched > limit) ok = false;
        el.hidden = !ok;
        if (ok) shown++;
      });
      if (more) more.hidden = !(paged && matched > limit);
      $$('[data-day]', target).forEach(h => {
        const list = h.nextElementSibling;
        const any = list && $$('[data-search]', list).some(li => !li.hidden);
        h.hidden = !any;
        if (list) list.hidden = !any;
      });
      if (empty) empty.hidden = shown > 0 || !items.length;
    };
    q?.addEventListener('input', apply);
    q?.addEventListener('keydown', e => { if (e.key === 'Escape' && q.value) { e.stopPropagation(); q.value = ''; apply(); } });
    selects.forEach(s => s.addEventListener('change', apply));
    more?.querySelector('button')?.addEventListener('click', () => { limit += step; apply(); });
    box._applyFilter = apply;
    if (step || (q && q.value) || selects.some(s => s.value)) apply(); // pages, ou valeurs restaurées par le navigateur
  });

  /* ---------- « Sites » d'un membre : ouvre l'onglet Sites filtré ---------- */
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-sites-of]');
    if (!a) return;
    e.preventDefault();
    const input = $('#sitesSearch');
    if (input) {
      input.value = '@' + a.dataset.sitesOf;
      input.closest('[data-filter]')?._applyFilter?.();
    }
    $('.tab[data-tab="sites"]')?.click();
    scrollTo({ top: 0 });
  });

  /* ---------- menus « Plus d'actions » dans les tableaux ----------
   * Le menu passe en position fixe pour ne pas être coupé par le défilement horizontal du tableau. */
  const place = d => {
    const m = $('.dropdown-menu', d), s = $('summary', d);
    if (!m || !s) return;
    if (!d.open) { m.classList.remove('is-fixed'); m.style.left = m.style.top = ''; return; }
    m.classList.add('is-fixed');
    const r = s.getBoundingClientRect(), mw = m.offsetWidth, mh = m.offsetHeight;
    const left = Math.max(8, Math.min(r.right - mw, innerWidth - mw - 8));
    let top = r.bottom + 6;
    if (top + mh > innerHeight - 8) top = Math.max(8, r.top - mh - 6);
    m.style.left = left + 'px';
    m.style.top = top + 'px';
  };
  const menus = $$('.table-wrap details.dropdown');
  menus.forEach(d => d.addEventListener('toggle', () => {
    if (d.open) menus.forEach(o => { if (o !== d && o.open) o.open = false; });
    place(d);
  }));
  const replace = () => menus.forEach(d => { if (d.open) place(d); });
  addEventListener('resize', replace);
  addEventListener('scroll', e => { if (!(e.target instanceof Element && e.target.closest('.dropdown-menu'))) replace(); }, true);

  /* ---------- suppression d'un compte : bouton actif seulement si l'identifiant est bien tapé ---------- */
  $$('input[data-must-be]').forEach(i => {
    const btn = i.form && $('button:not([type=button])', i.form);
    if (!btn) return;
    const upd = () => { btn.disabled = i.value.trim() !== i.dataset.mustBe; };
    i.addEventListener('input', upd);
    upd();
  });

  /* ---------- « Créer un compte » : le formulaire s'ouvre dans une fenêtre ----------
   * Sans JavaScript, il reste affiché en bas de l'onglet Membres (#create). */
  const sec = $('#create');
  const form = sec && $('form', sec);
  let dlg = null;
  if (form && typeof HTMLDialogElement === 'function') {
    dlg = document.createElement('dialog');
    dlg.className = 'modal lg adm-dialog';
    dlg.setAttribute('aria-labelledby', 'createDlgTitle');
    dlg.innerHTML = `<div class="modal-head"><span class="ficon k-site">${ic('user-plus')}</span><h2 id="createDlgTitle">Créer un compte</h2>
      <button type="button" class="btn icon ghost sm modal-x" data-close aria-label="Fermer">${ic('x')}</button></div>
      <div class="modal-body"><p class="muted small">Pour ajouter un membre sans code d’inscription. Communiquez-lui ensuite son identifiant et son mot de passe.</p></div>`;
    $('.modal-body', dlg).appendChild(form);
    const actions = $('.form-actions', form);
    if (actions) {
      const cancel = document.createElement('button');
      cancel.type = 'button'; cancel.className = 'btn ghost'; cancel.dataset.close = '';
      cancel.innerHTML = '<span>Annuler</span>';
      actions.prepend(cancel);
    }
    document.body.appendChild(dlg);
    sec.remove();
    // Clic sur le fond : ne ferme que si le clic y a aussi commencé (une sélection de texte relâchée dehors ne ferme pas).
    let downOnBackdrop = false;
    dlg.addEventListener('pointerdown', e => { downOnBackdrop = e.target === dlg; });
    dlg.addEventListener('click', e => { if ((e.target === dlg && downOnBackdrop) || e.target.closest('[data-close]')) dlg.close(); });
  }
  const openCreate = () => {
    if (!dlg) { $('.tab[data-tab="members"]')?.click(); $('#create')?.scrollIntoView({ block: 'start' }); return; }
    if (!dlg.open) dlg.showModal();
    const first = $('input[name=username]', dlg);
    if (first) { first.focus(); if (first.value) first.select(); }
  };
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-open-create]');
    if (!a) return;
    e.preventDefault();
    openCreate();
  });
  if (location.hash === '#create') {
    // Retour après une erreur : la fenêtre se rouvre avec les valeurs saisies, sur l'onglet Membres.
    history.replaceState(null, '', '#members');
    $('.tab[data-tab="members"]')?.click();
    openCreate();
  }

  /* ---------- domaine des sites : aperçu de l'adresse ---------- */
  const dom = $('#sitesDomain');
  const ex = dom && $(dom.dataset.example);
  if (dom && ex) {
    const clean = v => v.toLowerCase().trim().replace(/^[a-z][a-z0-9+.-]*:\/\//, '').replace(/[/?#].*$/, '').replace(/^(\*\.)+/, '').replace(/\.+$/, '');
    const upd = () => {
      const v = clean(dom.value);
      ex.textContent = v ? `https://mon-site.${v}/` : ex.dataset.fallback;
    };
    dom.addEventListener('input', upd);
    upd();
  }

  /* ---------- onglet actif visible dans la barre défilante (mobile) ---------- */
  const tabs = $('.adm-tabs');
  const reveal = () => {
    const on = tabs && $('.tab.on', tabs);
    if (!on) return;
    const t = on.offsetLeft - tabs.offsetLeft, w = on.offsetWidth;
    if (t < tabs.scrollLeft || t + w > tabs.scrollLeft + tabs.clientWidth) tabs.scrollTo({ left: Math.max(0, t - 16), behavior: 'smooth' });
  };
  if (tabs) {
    reveal();
    tabs.addEventListener('click', () => setTimeout(reveal, 0));
    addEventListener('hashchange', () => setTimeout(reveal, 0));
  }
})();

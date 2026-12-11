/* =====================================================================
   Yabiso — petites améliorations des pages (accueil, liens, corbeille)
   Tout fonctionne sans JavaScript ; ce script rend simplement l'usage plus agréable.
   ===================================================================== */
(() => {
  'use strict';
  const Y = window.Y;
  if (!Y) return;
  const { $, $$ } = Y;

  /* ---------- dates relatives : <time data-rel="1733450000"> → « il y a 2 heures » ---------- */
  $$('time[data-rel]').forEach(t => {
    const ts = parseInt(t.dataset.rel, 10);
    if (ts > 0) t.textContent = Y.fmtRel(ts);
  });

  /* ---------- accueil : « Continuer » actif une fois un choix fait ---------- */
  $$('form[data-welcome]').forEach(form => {
    const go = $('[data-welcome-go]', form);
    if (!go) return;
    const sync = () => { go.disabled = !$('input[name=mode]:checked', form); };
    form.addEventListener('change', sync);
    sync();
    // Double-clic sur une carte : choix + validation immédiate
    form.addEventListener('dblclick', e => {
      const card = e.target.closest('.choice');
      if (!card) return;
      const r = $('input[type=radio]', card);
      if (r) { r.checked = true; sync(); form.requestSubmit ? form.requestSubmit(go) : form.submit(); }
    });
  });

  /* ---------- barre de sélection (corbeille) : <div data-selbar="sélecteur des cases"> ---------- */
  $$('[data-selbar]').forEach(bar => {
    const form = bar.closest('form');
    if (!form) return;
    const boxes = () => $$(bar.dataset.selbar, form);
    const count = $('[data-selcount]', bar);
    const all = $('[data-checkall]', form);
    const sync = () => {
      const list = boxes(), n = list.filter(c => c.checked).length;
      bar.hidden = n === 0;
      if (count) count.textContent = n + (n > 1 ? ' éléments sélectionnés' : ' élément sélectionné');
      if (all) { all.checked = n > 0 && n === list.length; all.indeterminate = n > 0 && n < list.length; }
    };
    // Mise à jour différée : « Tout sélectionner » (core.js) coche les cases une à une ;
    // on attend la fin de l'opération avant de recalculer l'état de la case générale.
    let timer = 0;
    form.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(sync, 0); });
    $('[data-selclear]', bar)?.addEventListener('click', () => { boxes().forEach(c => (c.checked = false)); sync(); });
    sync();
  });

  /* ---------- menus « ⋯ » (Liens partagés) : toujours entiers à l'écran, même sur un petit téléphone ----------
   * Le menu est aligné à droite sur son bouton. S'il dépasse à gauche, il est décalé vers la droite ;
   * s'il est plus large que l'écran, ses libellés passent à la ligne. S'il dépasse en bas (dernières lignes),
   * il s'ouvre au-dessus du bouton, ou, faute de place, la page défile pour le montrer en entier. */
  const fitMenu = d => {
    const m = $('.dropdown-menu', d);
    if (!m) return;
    const items = $$(':scope > button, :scope > a, :scope > form > button', m);
    m.style.right = m.style.minWidth = m.style.width = m.style.top = m.style.bottom = '';
    items.forEach(i => (i.style.whiteSpace = ''));
    if (!d.open) return;
    const room = document.documentElement.clientWidth - 16;
    if (m.offsetWidth > room) {
      m.style.minWidth = '0'; m.style.width = room + 'px';
      items.forEach(i => (i.style.whiteSpace = 'normal'));
    }
    const left = m.getBoundingClientRect().left;
    if (left < 8) m.style.right = Math.floor(left - 8) + 'px';
    const r = m.getBoundingClientRect(), s = $('summary', d).getBoundingClientRect();
    if (r.bottom > innerHeight - 8) {
      if (s.top - r.height - 6 >= 8) { m.style.top = 'auto'; m.style.bottom = 'calc(100% + 6px)'; }
      else m.scrollIntoView({ block: 'nearest' });
    }
  };
  const drops = $$('details.dropdown');
  drops.forEach(d => d.addEventListener('toggle', () => fitMenu(d)));
  if (drops.length) addEventListener('resize', () => drops.forEach(d => { if (d.open) fitMenu(d); }));
})();

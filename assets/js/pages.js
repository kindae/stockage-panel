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
})();

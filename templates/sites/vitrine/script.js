/* =====================================================================
   Page de présentation — petits effets (facultatifs)
   La page fonctionne aussi sans ce fichier.
   ===================================================================== */
(function () {
  'use strict';
  var root = document.documentElement;
  root.classList.add('js');

  /* 1. Apparition douce des blocs au défilement */
  var blocks = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('visible'); io.unobserve(en.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    blocks.forEach(function (b) { io.observe(b); });
  } else {
    blocks.forEach(function (b) { b.classList.add('visible'); });
  }

  /* 2. Bordure sous l’en-tête dès que l’on fait défiler la page */
  var nav = document.querySelector('.nav');
  var onScroll = function () { if (nav) nav.classList.toggle('scrolled', window.scrollY > 8); };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  /* 3. Met en avant la bonne boutique selon l’appareil du visiteur (Android ou iPhone) */
  var ua = navigator.userAgent || '';
  var platform = /android/i.test(ua) ? 'android' : (/iphone|ipad|ipod/i.test(ua) ? 'ios' : '');
  if (platform) {
    document.querySelectorAll('.store[data-store="' + platform + '"]').forEach(function (a) {
      a.classList.add('preferred');
      a.parentNode.insertBefore(a, a.parentNode.firstChild);
    });
  }

  /* 4. Liens de boutique pas encore renseignés (href="#") : petite bulle « Bientôt disponible » */
  document.querySelectorAll('.store').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (a.getAttribute('href') !== '#') return;
      e.preventDefault();
      if (a.querySelector('.soon')) return;
      var tip = document.createElement('span');
      tip.className = 'soon';
      tip.textContent = 'Bientôt disponible';
      a.appendChild(tip);
      setTimeout(function () { tip.remove(); }, 1800);
    });
  });

  /* 5. L’heure de la maquette de téléphone suit l’heure réelle */
  var clock = document.querySelector('.app-time');
  if (clock) {
    var d = new Date();
    clock.textContent = d.getHours() + ':' + String(d.getMinutes()).padStart(2, '0');
  }
})();

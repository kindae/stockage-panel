/* =====================================================================
   Script du site : ajoutez ici votre code JavaScript.
   Ce petit exemple répond au clic sur le bouton « Dire bonjour ».
   ===================================================================== */
(function () {
  'use strict';
  document.documentElement.classList.add('js');

  var button = document.getElementById('hello');
  var answer = document.getElementById('answer');
  if (!button || !answer) return;

  var messages = ['Bonjour !', 'Ravi de vous voir ici.', 'Votre JavaScript fonctionne.', 'À vous de jouer !'];
  var i = 0;
  button.addEventListener('click', function () {
    answer.textContent = messages[i % messages.length];
    i++;
  });
})();

'use strict';

/* Demande de retrait d'un contenu publié (ouverte à tous, sans compte). */
const alerte = document.getElementById('alerte');
const succes = document.getElementById('succes');
const formulaire = document.getElementById('formulaire');
const id = new URLSearchParams(window.location.search).get('id');

Layout.ready.then(async () => {
  if (!id) { Layout.showErrors(alerte, ['Contenu introuvable.']); return; }
  try {
    const contenu = await Api.get('/contenus/detail?id=' + encodeURIComponent(id));
    if (contenu.statut !== 'publie') { Layout.showErrors(alerte, ['Ce contenu n’est pas publié : aucune demande n’est possible.']); return; }
    document.getElementById('sur-contenu').textContent = 'Contenu concerné : « ' + contenu.titre + ' », par ' + contenu.createur + '.';
    document.getElementById('retour').href = '/contenu.html?id=' + encodeURIComponent(id);
    formulaire.hidden = false;
  } catch (error) { Layout.showErrors(alerte, error.erreurs || [error.message]); }
});

formulaire.addEventListener('submit', async event => {
  event.preventDefault(); Layout.hideErrors(alerte); succes.hidden = true;
  const bouton = formulaire.querySelector('button[type="submit"]'); bouton.disabled = true;
  try {
    const data = await Api.post('/contenus/demande-retrait', {
      contenu_id: Number(id),
      nom: document.getElementById('nom').value.trim(),
      contact: document.getElementById('contact').value.trim(),
      qualite: document.getElementById('qualite').value,
      motif: document.getElementById('motif').value.trim(),
    });
    formulaire.reset(); formulaire.hidden = true;
    succes.textContent = data.message; succes.hidden = false;
  } catch (error) { Layout.showErrors(alerte, error.erreurs || [error.message]); bouton.disabled = false; }
});

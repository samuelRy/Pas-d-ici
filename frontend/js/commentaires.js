'use strict';

/*
 * Avis et commentaires d'un contenu publié : lecture publique, publication par un utilisateur connecté,
 * signalement. Les textes saisis par les utilisateurs sont insérés avec textContent (jamais innerHTML).
 */
(() => {
  const el = Layout.el;
  const section = document.getElementById('section-commentaires');
  const liste = document.getElementById('liste-commentaires');
  const resume = document.getElementById('resume-notes');
  const formulaire = document.getElementById('formulaire-commentaire');
  const invite = document.getElementById('invite-connexion');
  const alerte = document.getElementById('alerte-commentaire');
  const succes = document.getElementById('succes-commentaire');
  const id = new URLSearchParams(window.location.search).get('id');
  let utilisateur = null;

  const etoiles = n => '★'.repeat(n) + '☆'.repeat(5 - n);

  function carte(c) {
    const tete = [el('strong', {}, c.auteur)];
    if (c.note) tete.push(el('span', { class: 'etoiles', 'aria-label': 'Note : ' + c.note + ' sur 5' }, etoiles(c.note)));
    tete.push(el('small', {}, String(c.cree_le).slice(0, 10)));
    const corps = [el('div', { class: 'commentaire-tete' }, ...tete)];
    if (c.texte) corps.push(el('p', {}, c.texte));
    if (utilisateur && utilisateur.id !== c.auteur_id) {
      const signaler = el('button', { type: 'button', class: 'bouton-lien' }, 'Signaler');
      signaler.addEventListener('click', async () => {
        signaler.disabled = true;
        try {
          await Api.post('/commentaires/signaler', { id: c.id });
          signaler.textContent = 'Signalé, merci';
        } catch (e) { signaler.disabled = false; Layout.showErrors(alerte, e.erreurs || [e.message]); }
      });
      corps.push(signaler);
    }
    return el('li', { class: 'commentaire' }, ...corps);
  }

  async function charger() {
    const data = await Api.get('/commentaires?contenu_id=' + encodeURIComponent(id));
    resume.textContent = data.nb_notes > 0
      ? 'Note moyenne : ' + String(data.moyenne).replace('.', ',') + ' sur 5 (' + data.nb_notes + ' note' + (data.nb_notes > 1 ? 's' : '') + ')'
      : 'Aucune note pour le moment.';
    liste.replaceChildren(...data.items.map(carte));
  }

  Layout.ready.then(async session => {
    if (!id) return;
    utilisateur = session.user ? { id: Number(session.user.id) } : null;
    try { await charger(); } catch { return; } // contenu non publié ou introuvable : pas de section
    formulaire.hidden = !utilisateur;
    invite.hidden = !!utilisateur;
    section.hidden = false;
  });

  formulaire.addEventListener('submit', async event => {
    event.preventDefault(); Layout.hideErrors(alerte); succes.hidden = true;
    const note = document.getElementById('note-commentaire').value;
    const texte = document.getElementById('texte-commentaire').value.trim();
    const bouton = formulaire.querySelector('button[type="submit"]'); bouton.disabled = true;
    try {
      await Api.post('/commentaires', { contenu_id: Number(id), note: note ? Number(note) : null, texte });
      formulaire.reset(); formulaire.hidden = true;
      succes.textContent = 'Merci, votre avis est publié.'; succes.hidden = false;
      await charger();
    } catch (e) { Layout.showErrors(alerte, e.erreurs || [e.message]); }
    finally { bouton.disabled = false; }
  });
})();

'use strict';

const el = Layout.el;
const alerte = document.getElementById('alerte');

const STATUTS = {
  brouillon: "Ce contenu est un brouillon : il n'est pas visible du public.",
  en_validation: "Ce contenu est en attente de validation : il n'est pas encore visible du public.",
  suspendu: "Ce contenu est suspendu le temps de l'examen d'une demande de retrait : il n'est plus visible du public.",
  retire: "Ce contenu a été retiré à la suite d'une demande de retrait : il n'est plus visible du public.",
  refuse: "Ce contenu a été refusé : il n'est pas visible du public.",
};
const TYPES = { video: 'Vidéo', photo: 'Photos', texte: 'Article' };

/* Qualités proposées : poids indicatifs mesurés sur une vidéo d'essai (voir le mémoire), en Mo par heure. */
const QUALITES = [
  { valeur: '360', libelle: 'Économique 360p', mo: 105 },
  { valeur: '480', libelle: 'Standard 480p', mo: 150 },
  { valeur: '720', libelle: 'Haute 720p', mo: 260 },
  { valeur: '', libelle: 'Originale (peut être très lourde)', mo: null },
];
function qualiteParDefaut() {
  try { const memo = localStorage.getItem('qualite_video'); if (memo !== null && QUALITES.some(q => q.valeur === memo)) return memo; } catch { /* stockage indisponible */ }
  const connexion = navigator.connection || {};
  if (connexion.saveData || ['slow-2g', '2g', '3g'].includes(connexion.effectiveType)) return '360';
  return window.innerWidth <= 800 ? '480' : '720';
}
function urlVideo(id, qualite) {
  return '/api/contenus/media?id=' + encodeURIComponent(id) + (qualite ? '&qualite=' + encodeURIComponent(qualite) : '');
}
function choixQualite(contenu, video) {
  const zone = document.getElementById('choix-qualite');
  const liste = document.getElementById('qualite-video');
  const aide = document.getElementById('aide-qualite');
  liste.replaceChildren(...QUALITES.map(q => el('option', { value: q.valeur }, q.libelle + (q.mo ? ' · environ ' + q.mo + ' Mo/h' : ''))));
  liste.value = video.dataset.qualite;
  aide.textContent = 'Une qualité plus basse consomme moins de données mobiles.';
  zone.hidden = false;
  liste.addEventListener('change', () => {
    const reprise = video.currentTime; const enPause = video.paused;
    try { localStorage.setItem('qualite_video', liste.value); } catch { /* stockage indisponible */ }
    video.dataset.qualite = liste.value;
    video.src = urlVideo(contenu.id, liste.value);
    video.addEventListener('loadedmetadata', () => { video.currentTime = reprise; if (!enPause) video.play().catch(() => {}); }, { once: true });
  });
}

function lecteur(contenu) {
  const zone = document.getElementById('lecteur');
  if (contenu.type === 'photo') {
    const medias = (contenu.medias || []).filter(m => contenu.peut_lire || m.apercu_gratuit);
    if (!medias.length) { zone.replaceChildren(el('div', { class: 'lecteur lecteur-verrouille' }, el('span', {}, 'Galerie réservée · débloquez l’accès pour voir les photos'))); return; }
    const gallery = el('div', { class: 'galerie-photos' });
    medias.forEach((m, index) => gallery.append(el('img', { class: 'image-galerie', alt: contenu.titre + ' — photo ' + (index + 1), src: '/api/contenus/media?id=' + encodeURIComponent(contenu.id) + '&media_id=' + encodeURIComponent(m.id) })));
    if (!contenu.peut_lire && contenu.mode_monetisation !== 'gratuit') gallery.append(el('p', { class: 'note' }, 'Aperçu gratuit. Débloquez la galerie pour accéder à toutes les photos.'));
    zone.replaceChildren(gallery); return;
  }
  if (!contenu.peut_lire && contenu.mode_monetisation !== 'gratuit') {
    const verrou = el('div', { class: 'lecteur lecteur-verrouille' });
    if (contenu.type === 'video' && contenu.couverture_id) {
      const image = el('img', {
        class: 'apercu-verrouille-image',
        src: '/api/contenus/media?id=' + encodeURIComponent(contenu.id) + '&media_id=' + encodeURIComponent(contenu.couverture_id),
        alt: 'Aperçu de ' + contenu.titre
      });
      image.addEventListener('error', () => image.remove(), { once: true });
      verrou.append(image);
    }
    verrou.append(el('span', { class: 'verrou-message' }, 'Aperçu · débloquez l’accès pour regarder la vidéo complète'));
    zone.replaceChildren(verrou);
    return;
  }
  if (contenu.type === 'video') {
    const qualite = qualiteParDefaut();
    const video = el('video', Object.assign({ controls: '', preload: 'metadata', 'data-qualite': qualite, src: urlVideo(contenu.id, qualite) }, contenu.couverture_id ? { poster: '/api/contenus/media?id=' + encodeURIComponent(contenu.id) + '&media_id=' + encodeURIComponent(contenu.couverture_id) } : {}));
    zone.replaceChildren(el('div', { class: 'lecteur' }, video));
    const duree = el('p', { class: 'ligne-detail duree-detail' });
    const afficherDuree = secondes => {
      const total = Math.floor(Number(secondes));
      if (!(total > 0)) return;
      const h = Math.floor(total / 3600), m = Math.floor((total % 3600) / 60), sec = total % 60;
      const label = h > 0 ? h + ':' + String(m).padStart(2, '0') + ':' + String(sec).padStart(2, '0') : m + ':' + String(sec).padStart(2, '0');
      duree.textContent = 'Durée : ' + label;
    };
    afficherDuree(contenu.duree_secondes);
    video.addEventListener('loadedmetadata', () => afficherDuree(video.duration), { once: true });
    zone.append(duree);
    choixQualite(contenu, video);
  } else {
    zone.replaceChildren(el('div', { class: 'article-couverture' }, el('span', {}, 'ARTICLE CULTUREL'), el('span', {}, contenu.danse)));
  }
}

function afficherArticle(contenu) {
  if (contenu.type !== 'texte') return;
  const section = document.getElementById('section-article');
  document.getElementById('chapeau-article').textContent = contenu.chapeau || '';
  const body = document.getElementById('corps-article');
  body.replaceChildren();
  if (contenu.corps) {
    // Rendu limité du balisage de mise en forme saisi dans l’éditeur ; le texte est échappé avant les balises autorisées.
    const safe = contenu.corps.split('\n').map(line => {
      let text = line.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
      text = text.replace(/\*\*(.+?)\*\*/g,'<strong>$1</strong>').replace(/\*(.+?)\*/g,'<em>$1</em>');
      text = text.replace(/\[([^\]]+)\]\((https?:\/\/[^ )]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
      if (text.startsWith('&gt; ')) return '<blockquote>' + text.slice(5) + '</blockquote>';
      return '<p>' + (text || '&nbsp;') + '</p>';
    }).join('');
    body.innerHTML = safe;
  } else if (contenu.mode_monetisation !== 'gratuit') {
    body.append(el('p', { class: 'note' }, 'Achetez ce contenu ou abonnez-vous à ce créateur pour lire l’article complet.'));
  }
  document.getElementById('sources-article').textContent = contenu.sources ? 'Sources citées : ' + contenu.sources : '';
  document.getElementById('temps-lecture').textContent = contenu.temps_lecture_min ? 'Temps de lecture estimé : ' + contenu.temps_lecture_min + ' min' : '';
  section.hidden = false;
}

function boiteAcces(contenu, user) {
  const boite = document.getElementById('acces');
  boite.replaceChildren();

  if (contenu.mode_monetisation === 'gratuit') {
    boite.append(el('p', { class: 'acces-titre' }, 'Accès libre'));
    return;
  }

  const unite = contenu.mode_monetisation === 'unite';
  const paiement = el('button', { type: 'button', class: 'bouton bouton-large',}, unite ? 'Achat à l’unité' : "S'abonner");
  if (unite) {
    paiement.addEventListener('click', () => {
      const params = new URLSearchParams(window.location.search);
      window.location.href = '/unite.html?id=' + encodeURIComponent(params.get('id') || '');
    });

  }
  else {
    paiement.addEventListener('click', () => {
      const params = new URLSearchParams(window.location.search);
      window.location.href = '/abonnement.html?id=' + encodeURIComponent(params.get('id') || '');
    });
  }
  boite.append(
    el(
      'div',
      { class: 'acces-ligne' },
      el('span', {}, unite ? 'Accès à la vidéo complète' : 'Réservé aux abonnés de ce créateur'),
      el('strong', { class: 'acces-prix' }, unite ? contenu.prix + ' FCFA' : '')
    ),
    paiement,
  );

  if (contenu.peut_lire && user) {
    boite.hidden=true;
    let messageAcces = unite ? 'La vidéo est disponible pour vous.' : 'Votre abonnement est actif.';
    if (user.role === 'admin') messageAcces = 'Vous voyez ce contenu en tant qu’administrateur.';
    else if (Number(user.id) === Number(contenu.createur_id)) messageAcces = 'Vous voyez votre propre contenu.';
  }
}

Layout.ready.then(async (session) => {
  const id = new URLSearchParams(window.location.search).get('id');
  if (!id) {
    Layout.showErrors(alerte, ['Contenu introuvable.']);
    return;
  }

  try {
    const contenu = await Api.get('/contenus/detail?id=' + encodeURIComponent(id));

    document.title = contenu.titre + ' — Danses du Bénin';
    document.getElementById('kicker').textContent = (TYPES[contenu.type] || contenu.type) + ' · ' + contenu.danse;
    document.getElementById('titre').textContent = contenu.titre;
    document.getElementById('createur').textContent = 'Par ' + contenu.createur;

    const note = document.getElementById('note-statut');
    if (contenu.statut !== 'publie') {
      note.textContent = STATUTS[contenu.statut] || '';
      note.hidden = false;
    }

    if (contenu.sensibilite === 'sensible') {
      const noteSensible = document.getElementById('note-sensible');
      noteSensible.textContent = 'Contenu sensible : accès libre, non monétisable. Communauté ou détenteur de savoir consulté : ' + (contenu.source_savoir || 'non précisé') + '.';
      noteSensible.hidden = false;
    }

    if (contenu.statut === 'publie') {
      document.getElementById('lien-retrait').href = '/demande-retrait.html?id=' + encodeURIComponent(contenu.id);
      document.getElementById('zone-retrait').hidden = false;
    }
    lecteur(contenu);
    afficherArticle(contenu);
    boiteAcces(contenu, session.user);

    if (contenu.contexte_culturel) {
      document.getElementById('contexte').textContent = contenu.contexte_culturel;
      document.getElementById('section-contexte').hidden = false;
    }
    document.getElementById('fiche').hidden = false;
  } catch (error) {
    Layout.showErrors(alerte, error.erreurs);
  }
});

'use strict';

/*
 * Cartes de contenu, présentées différemment selon le type (voir section 6.3 du cahier de charges) :
 * vidéo = vignette sombre avec bouton de lecture, photos = galerie, article = bloc éditorial.
 */
const Cartes = (() => {
  const TYPES = {
    video: { libelle: 'Vidéo', classe: 'carte-video' },
    photo: { libelle: 'Photos', classe: 'carte-photo' },
    texte: { libelle: 'Article', classe: 'carte-texte' },
  };

  function formaterDuree(secondes) {
    const total = Math.floor(Number(secondes));
    const heures = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const reste = total % 60;
    return heures > 0
      ? heures + ':' + String(minutes).padStart(2, '0') + ':' + String(reste).padStart(2, '0')
      : minutes + ':' + String(reste).padStart(2, '0');
  }

  function afficherDuree(vignette, contenu) {
    const afficher = secondes => {
      if (vignette.querySelector('.duree-video') || !(Number(secondes) > 0)) return;
      vignette.append(Layout.el('span', { class: 'duree-video' }, formaterDuree(secondes)));
    };
    afficher(contenu.duree_secondes);
    // Anciennes vidéos gratuites : récupère encore la durée directement depuis les métadonnées du fichier.
    if (!contenu.duree_secondes && contenu.mode_monetisation === 'gratuit' && contenu.type === 'video') {
      const sonde = document.createElement('video');
      sonde.preload = 'metadata';
      sonde.muted = true;
      sonde.addEventListener('loadedmetadata', () => {
        afficher(sonde.duration);
        sonde.removeAttribute('src');
        sonde.load();
      }, { once: true });
      sonde.addEventListener('error', () => {
        sonde.removeAttribute('src');
        sonde.load();
      }, { once: true });
      sonde.src = '/api/contenus/media?id=' + encodeURIComponent(contenu.id);
    }
  }

  function prix(contenu) {
    if (contenu.mode_monetisation === 'unite') return contenu.prix + ' FCFA';
    return contenu.mode_monetisation === 'abonnement' ? 'Abonnement' : 'Gratuit';
  }

  function contenu(c) {
    const type = TYPES[c.type] || TYPES.video;
    const vignette = Layout.el('div', { class: 'vignette' });
    if (c.couverture_id) {
      // Une vraie balise img est plus fiable qu'une image de fond sur les navigateurs mobiles.
      const image = Layout.el('img', {
        class: 'vignette-image',
        src: '/api/contenus/media?id=' + encodeURIComponent(c.id) + '&media_id=' + encodeURIComponent(c.couverture_id),
        alt: '',
        loading: 'lazy',
        decoding: 'async'
      });
      image.addEventListener('error', () => image.remove(), { once: true });
      vignette.append(image);
    }
    if (c.type === 'video') {
      vignette.append(Layout.el('span', { class: 'lecture', 'aria-hidden': 'true' }, '▶'));
      afficherDuree(vignette, c);
    }
    const pied = [Layout.el('span', { class: 'carte-sous-titre' }, c.danse + ' · ' + prix(c) + ' · par ' + c.createur)];
    if (c.sensibilite === 'sensible') pied.push(Layout.el('span', { class: 'badge-sensible' }, 'Contenu sensible · accès libre'));
    return Layout.el(
      'a',
      { class: 'carte-contenu ' + type.classe, href: '/contenu.html?id=' + encodeURIComponent(c.id) },
      vignette,
      Layout.el(
        'div',
        { class: 'carte-corps' },
        Layout.el('span', { class: 'etiquette' }, type.libelle),
        Layout.el('span', { class: 'carte-titre' }, c.titre),
        ...pied
      )
    );
  }

  return { contenu, prix };
})();

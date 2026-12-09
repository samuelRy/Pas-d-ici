'use strict';
const el = Layout.el;
const alerte = document.getElementById('alerte');
const confirmation = document.getElementById('confirmation');
const blocage = document.getElementById('blocage');
const espace = document.getElementById('espace');
const panels = { contenus: document.getElementById('panneau-contenus'), createurs: document.getElementById('panneau-createurs'), retraits: document.getElementById('panneau-retraits'), commentaires: document.getElementById('panneau-commentaires'), demandes: document.getElementById('panneau-demandes') };
const bodies = { contenus: document.getElementById('liste-contenus'), createurs: document.getElementById('liste-createurs'), retraits: document.getElementById('liste-retraits'), commentaires: document.getElementById('liste-commentaires'), demandes: document.getElementById('liste-demandes') };
const empty = { contenus: document.getElementById('vide-contenus'), createurs: document.getElementById('vide-createurs'), retraits: document.getElementById('vide-retraits'), commentaires: document.getElementById('vide-commentaires'), demandes: document.getElementById('vide-demandes') };
let treated = 0;
function money(n) { return new Intl.NumberFormat('fr-FR').format(Number(n || 0)) + ' FCFA'; }
function notify(message) { confirmation.textContent = message; confirmation.hidden = false; confirmation.scrollIntoView({behavior:'smooth',block:'nearest'}); }
function setTab(name) {
  Object.entries(panels).forEach(([key, panel]) => { panel.hidden = key !== name; });
  document.querySelectorAll('[data-admin-tab]').forEach(b => b.classList.toggle('actif', b.dataset.adminTab === name));
}
function row(...cells) { const tr = el('tr'); cells.forEach(c => tr.append(el('td', {}, c))); return tr; }
function button(label, cls, fn) { const b = el('button', {type:'button', class:'bouton ' + (cls || '')}, label); b.addEventListener('click', fn); return b; }
async function action(buttons, url, data, message, onSuccess) {
  Layout.hideErrors(alerte); buttons.forEach(b => b.disabled = true);
  try { await Api.post(url, data); treated++; document.getElementById('traites-session').textContent = String(treated); notify(message); onSuccess(); }
  catch (e) { Layout.showErrors(alerte, e.erreurs || [e.message]); buttons.forEach(b => b.disabled = false); }
}
function contenuRow(c) {
  const type = {video:'Vidéo',photo:'Photos',texte:'Article'}[c.type] || c.type;
  const title = el('div', {class:'admin-title-cell'}, el('strong',{},c.titre), el('small',{},c.mode_monetisation === 'unite' ? money(c.prix) : c.mode_monetisation === 'abonnement' ? 'Abonnement' : 'Gratuit'));
  if (c.sensibilite === 'sensible') title.append(el('small', {class:'badge-sensible'}, 'Sensible · source : ' + (c.source_savoir || 'non précisée') + ' — vérifier l’accord de la communauté avant approbation'));
  else if (c.source_savoir) title.append(el('small', {}, 'Source : ' + c.source_savoir));
  if (!c.consentement_atteste) title.append(el('small', {class:'badge-sensible'}, 'Aucune attestation de consentement (contenu antérieur au protocole)'));
  const actions = el('div',{class:'admin-actions'});
  const preview = button(c.type === 'video' ? 'Aperçu' : c.type === 'photo' ? 'Photo' : 'Lire', 'bouton-discret', () => {
    const existing = tr.nextElementSibling;
    if (existing && existing.classList.contains('preview-row')) { existing.remove(); return; }
    const pr = el('tr',{class:'preview-row'}); const td=el('td',{colspan:'5'});
    if(c.type==='video') td.append(el('video',{controls:'',preload:'metadata',src:'/api/admin/media?id='+encodeURIComponent(c.id)}));
    else if(c.type==='photo') td.append(el('img',{class:'image-contenu',alt:c.titre,src:'/api/admin/media?id='+encodeURIComponent(c.id)}));
    else { td.append(el('p',{class:'chapeau'},c.chapeau||'Résumé non renseigné.'),el('div',{class:'corps-article'},c.article_corps||'Article vide.')); if(c.sources) td.append(el('small',{},'Sources : '+c.sources)); }
    pr.append(td); tr.after(pr);
  });
  const approve = button('Approuver','',()=>action([approve, reject, preview],'/admin/contenus/decision',{id:c.id,decision:'approuver'},'« '+c.titre+' » a été approuvé.',()=>{if(tr.nextElementSibling && tr.nextElementSibling.classList.contains('preview-row')) tr.nextElementSibling.remove();tr.remove();refreshCounts('contenus');}));
  const reject = button('Refuser','bouton-contour-refus',()=>{const motif=window.prompt('Motif du refus (visible par le créateur) :');if(motif===null)return;if(!motif.trim()){Layout.showErrors(alerte,['Le motif du refus est obligatoire.']);return;}action([approve,reject,preview],'/admin/contenus/decision',{id:c.id,decision:'refuser',motif:motif.trim()},'« '+c.titre+' » a été refusé.',()=>{if(tr.nextElementSibling && tr.nextElementSibling.classList.contains('preview-row')) tr.nextElementSibling.remove();tr.remove();refreshCounts('contenus');});});
  actions.append(preview,approve,reject);
  const tr = row(type,title,c.createur,c.danse,actions); return tr;
}
function createurRow(c) {
  const details = el('div',{class:'ligne-texte'},el('strong',{},c.nom),el('small',{},c.email+' · inscrit le '+String(c.cree_le).slice(0,10)),c.region_origine?el('small',{},c.region_origine):'');
  const valider=button('Valider','',()=>action([valider,refuser],'/admin/createurs/decision',{id:c.id,decision:'valider'},'Le compte de '+c.nom+' a été validé.',()=>{tr.remove();refreshCounts('createurs');}));
  const refuser=button('Refuser','bouton-contour-refus',()=>{if(!confirm('Refuser le compte de '+c.nom+' ?'))return;action([valider,refuser],'/admin/createurs/decision',{id:c.id,decision:'refuser'},'Le compte de '+c.nom+' a été refusé.',()=>{tr.remove();refreshCounts('createurs');});});
  const tr=el('li',{class:'carte-admin'},details,el('div',{class:'rangee-actions'},valider,refuser)); return tr;
}
function retraitRow(r) {
  const who=el('div',{class:'ligne-texte'},el('strong',{},r.createur),el('small',{},r.email));
  const contact=el('div',{class:'ligne-texte'},r.operateur==='mtn_momo'?'MTN MoMo':'Moov Money',el('small',{},r.numero_telephone));
  const actions=el('div',{class:'admin-actions'});
  const approve=button('Confirmer le paiement','',()=>{if(!confirm('Confirmer que le retrait de '+money(r.montant)+' a bien été payé au créateur ?'))return;action([approve,reject],'/admin/retraits/decision',{id:r.id,decision:'approuver'},'Retrait confirmé comme payé. Effectuez le transfert réel séparément si vous quittez le mode simulation.',()=>{tr.remove();refreshCounts('retraits');});});
  const reject=button('Refuser','bouton-contour-refus',()=>{const motif=prompt('Motif du refus :');if(motif===null)return;if(!motif.trim()){Layout.showErrors(alerte,['Le motif du refus est obligatoire.']);return;}action([approve,reject],'/admin/retraits/decision',{id:r.id,decision:'refuser',motif:motif.trim()},'Retrait refusé : le solde a été recrédité.',()=>{tr.remove();refreshCounts('retraits');});});
  actions.append(approve,reject);
  const tr=row(who,money(r.montant),contact,String(r.demande_le).slice(0,16),actions); return tr;
}
function commentaireRow(c) {
  const contenu = el('div', {class:'admin-title-cell'}, el('a', {href:'/contenu.html?id='+encodeURIComponent(c.contenu_id)}, c.titre));
  const texte = el('div', {class:'ligne-texte'}, el('span', {}, (c.note ? '★'.repeat(c.note) + ' ' : '') + (c.texte || '(note seule)')), el('small', {}, c.statut === 'masque' ? 'Masqué' : 'Visible'));
  const actions = el('div', {class:'admin-actions'});
  const decider = (decision, message) => () => action([masquer, retablir, supprimer], '/admin/commentaires/decision', {id:c.id, decision}, message, () => { tr.remove(); refreshCounts('commentaires'); });
  const masquer = button('Masquer', 'bouton-discret', () => { if (c.statut === 'masque') { notify('Ce commentaire est déjà masqué.'); return; } decider('masquer', 'Commentaire masqué.')(); });
  const retablir = button('Rétablir', '', decider('retablir', 'Commentaire rétabli : les signalements sont effacés.'));
  const supprimer = button('Supprimer', 'bouton-contour-refus', () => { if (!confirm('Supprimer définitivement ce commentaire ?')) return; decider('supprimer', 'Commentaire supprimé.')(); });
  actions.append(masquer, retablir, supprimer);
  const tr = row(contenu, c.auteur, texte, String(c.nb_signalements), actions); return tr;
}
const QUALITES_DEMANDEUR = { personne_filmee: 'Personne filmée', troupe_ou_detenteur: 'Troupe / détenteur / communauté', representant_legal: 'Représentant légal', autre: 'Autre' };
function demandeRow(d) {
  const jours = Math.floor((Date.now() - new Date(String(d.cree_le).replace(' ', 'T')).getTime()) / 86400000);
  const contenu = el('div', {class:'admin-title-cell'}, el('a', {href:'/contenu.html?id='+encodeURIComponent(d.contenu_id)}, d.titre), el('small', {}, 'Créateur : ' + d.createur));
  const qui = el('div', {class:'ligne-texte'}, el('strong', {}, d.nom), el('small', {}, d.contact), el('small', {}, QUALITES_DEMANDEUR[d.qualite] || d.qualite));
  const depuis = el('span', {class: jours >= 7 ? 'badge-sensible' : ''}, jours <= 0 ? 'Aujourd’hui' : jours + ' j' + (jours >= 7 ? ' — au-delà de 7 jours' : ''));
  const actions = el('div', {class:'admin-actions'});
  const apres = () => { tr.remove(); refreshCounts('demandes'); };
  const accepter = button('Accepter le retrait', '', () => { if (!confirm('Retirer définitivement « ' + d.titre + ' » ?')) return; action([accepter, rejeter], '/admin/demandes-retrait/decision', {id:d.id, decision:'accepter'}, 'Contenu retiré.', apres); });
  const rejeter = button('Rejeter', 'bouton-contour-refus', () => { const motif = prompt('Motif du rejet (court) :'); if (motif === null) return; if (!motif.trim()) { Layout.showErrors(alerte, ['Le motif du rejet est obligatoire.']); return; } action([accepter, rejeter], '/admin/demandes-retrait/decision', {id:d.id, decision:'rejeter', motif:motif.trim()}, 'Demande rejetée. Le contenu est rétabli s’il ne reste aucune autre demande.', apres); });
  actions.append(accepter, rejeter);
  const tr = row(contenu, qui, d.motif, depuis, actions); return tr;
}
function refreshCounts(name) {
  const count = name === 'contenus' || name === 'retraits' || name === 'commentaires' || name === 'demandes' ? bodies[name].querySelectorAll('tr:not(.preview-row)').length : bodies[name].children.length;
  const nav=document.getElementById('nav-count-'+name); if(nav)nav.textContent=String(count);
  const big=document.getElementById('compte-contenus-grand'); if(name==='contenus'&&big)big.textContent=String(count);
  empty[name].hidden=count>0;
}
document.querySelectorAll('[data-admin-tab]').forEach(b=>b.addEventListener('click',()=>setTab(b.dataset.adminTab)));
Layout.ready.then(async session=>{
  if(!session.user){location.href='/connexion.html';return;}
  if(session.user.role!=='admin'){blocage.textContent='Cette page est réservée aux administrateurs.';blocage.hidden=false;return;}
  try {
    const [contenus,createurs,retraits,publies,commentaires,demandes]=await Promise.all([Api.get('/admin/contenus'),Api.get('/admin/createurs'),Api.get('/admin/retraits'),Api.get('/contenus?limite=1'),Api.get('/admin/commentaires'),Api.get('/admin/demandes-retrait')]);
    bodies.contenus.replaceChildren(...contenus.map(contenuRow));
    bodies.createurs.replaceChildren(...createurs.map(createurRow));
    bodies.retraits.replaceChildren(...retraits.map(retraitRow));
    bodies.commentaires.replaceChildren(...commentaires.map(commentaireRow));
    bodies.demandes.replaceChildren(...demandes.map(demandeRow));
    document.getElementById('contenus-publies').textContent=String(publies.total ?? '—');
    Object.keys(bodies).forEach(refreshCounts);
    document.getElementById('espace').hidden=false;
  } catch(e) { Layout.showErrors(alerte,e.erreurs||[e.message]); }
});

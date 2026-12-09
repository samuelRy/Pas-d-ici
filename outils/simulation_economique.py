# Dépend d'hypothèses explicites en tête de fichier (taux de change, prix, volumes) : les modifier puis relancer.
# Simulation du modèle économique et du coût des données (hypothèses explicites)
import json
USD = 570            # FCFA pour 1 USD (hypothèse, à actualiser)
PRIX_ABO = 2500      # FCFA/mois (valeur du prototype)
PRIX_UNITE = 500     # FCFA, prix moyen d'un achat à l'unité (hypothèse)
FRAIS_AGREGATEUR = 0.015  # 1,5 % mobile money Bénin (KkiaPay, d'après un blog ; à confirmer)
COMMISSIONS = [0.10, 0.15, 0.20]

# --- 1. revenus d'un créateur (mensuel) ---
profils = {"Débutant": (15, 8), "Établi": (80, 40), "Populaire": (300, 150)}  # (abonnés, achats unité)
rev = {}
for nom,(ab,un) in profils.items():
    brut = ab*PRIX_ABO + un*PRIX_UNITE
    rev[nom] = {"abonnes":ab,"achats":un,"brut":brut,
                **{f"net_{int(c*100)}": round(brut*(1-c)) for c in COMMISSIONS},
                **{f"comm_{int(c*100)}": round(brut*c) for c in COMMISSIONS}}
# --- 2. coûts techniques ---
# mesures ffmpeg (60 s de la vidéo 1080p) : Mo/min
mo_min = {"original_1080p":21.04,"720p":4.34,"480p":2.50,"360p":1.75,"240p":1.10}
echelle = mo_min["720p"]+mo_min["480p"]+mo_min["360p"]   # trois qualités conservées
duree_video = 5   # min, hypothèse
stock_par_video_go = echelle*duree_video/1000
stock_orig_par_video_go = mo_min["original_1080p"]*duree_video/1000
cout_go_mois_usd = 0.015   # Cloudflare R2
def stock_cost(nb_videos, original=False):
    go = nb_videos*(stock_par_video_go + (stock_orig_par_video_go if original else 0))
    return go, go*cout_go_mois_usd*USD
cat = {n: stock_cost(n) for n in (100,500,2000)}
cat_orig = {n: stock_cost(n, True) for n in (100,500,2000)}
# bande passante : un abonné regarde 3 h/mois en 480p
h=3; go_abo = mo_min["480p"]*60*h/1000
egress_s3_fcfa = go_abo*0.09*USD
# --- 3. coûts fixes mensuels (hypothèses) ---
fixes = {"Hébergement API + MySQL (≈25 USD)": 25*USD, "Nom de domaine et divers": 1500, "Alertes e-mail/SMS, sauvegardes": 5000}
F = sum(fixes.values())
# --- 4. seuil de rentabilité en abonnés (abonnement seul) ---
be = {}
for c in COMMISSIONS:
    marge = PRIX_ABO*c - PRIX_ABO*FRAIS_AGREGATEUR   # plateforme absorbe les frais d'agrégateur
    marge_cl = PRIX_ABO*c                              # frais à la charge du client
    be[int(c*100)] = {"abonnes_frais_client": round(F/marge_cl+0.5), "abonnes_frais_plateforme": round(F/marge+0.5)} if marge>0 else None
# --- 5. coût des données côté spectateur ---
prix_go = {"mars 2026 (≈430 FCFA/Go)":430, "depuis août 2026 (≈755 FCFA/Go)":755}
cout_h = {}
for q,mo in mo_min.items():
    go_h = mo*60/1000
    cout_h[q] = {"Mo_par_heure": round(mo*60), **{k: round(go_h*v) for k,v in prix_go.items()}}
out = dict(rev=rev, mo_min=mo_min, stock=cat, stock_orig=cat_orig, go_abo=go_abo, egress_s3_fcfa=egress_s3_fcfa, fixes=fixes, F=F, be=be, cout_h=cout_h, stock_par_video_go=stock_par_video_go)
print(json.dumps(out, indent=1, ensure_ascii=False, default=lambda x: x))
json.dump(out, open("sim.json","w"), ensure_ascii=False, indent=1)  # écrit sim.json à côté du script

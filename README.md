# Danses du Bénin — MVP (première tranche)

Plateforme de valorisation et de monétisation des danses traditionnelles béninoises.
Cette version comprend l'inscription et la connexion, les vidéos, les galeries photo, les articles culturels, la monétisation simulée (achat à l'unité et abonnement), le tableau de bord créateur, la modération des contenus et créateurs, et la validation administrative des demandes de retrait.

## Deux parties indépendantes
- `backend/` : toute la logique PHP (comptes, base de données, sécurité). Il ne répond qu'en JSON.
  Le contrat est décrit dans `backend/API.md`.
- `frontend/` : les pages HTML, le CSS et le JavaScript natif. Il ne fait qu'appeler l'API.
  Seul `frontend/js/api.js` sait comment parler au backend.

**Modifier le design** (HTML, CSS, JavaScript) ne demande aucune modification du backend tant que le
contrat de l'API ne change pas. Inversement, le backend peut évoluer sans toucher aux pages.

## Prérequis
- PHP 8.1 ou plus récent, avec l'extension `pdo_mysql`
- MySQL 8.0.16+ ou MariaDB 10.5+

## Installation locale
1. Créer la base : `mysql -u root -p < database/schema.sql`
2. Variables d'environnement si besoin (valeurs par défaut entre parenthèses) :
   `DB_HOST` (127.0.0.1), `DB_PORT` (3306), `DB_NAME` (danses_benin), `DB_USER` (root), `DB_PASS` (vide),
   `APP_DEBUG` (false ; `true` uniquement en développement).
3. Depuis ce dossier :
   `php -d upload_max_filesize=210M -d post_max_size=215M -S localhost:8000 dev-server.php`
   (les deux réglages `-d` autorisent l'envoi de vidéos jusqu'à 200 Mo ; par défaut PHP s'arrête à 2 Mo)
4. Ouvrir http://localhost:8000

`dev-server.php` ne sert qu'en local : il envoie `/api/...` vers le backend et le reste vers le frontend.

## Mise en ligne (Apache, exemple)
- La racine du site (`DocumentRoot`) pointe vers `frontend/`.
- L'adresse `/api` pointe vers `backend/public/` :
  `Alias /api /chemin/vers/danses-benin/backend/public`
  puis, pour ce dossier, `AllowOverride All` et `Require all granted`.
- Le reste de `backend/` (code, configuration, `storage/`) ne doit pas être accessible depuis le web.
- Activer HTTPS (le cookie de session passe alors automatiquement en `Secure`).

## Tester le parcours complet : publication puis modération
1. Créer deux comptes par la page d'inscription : un « Créateur » et un « Spectateur » (qui servira d'administrateur).
2. Donner le rôle administrateur au second, en ligne de commande :
   `php backend/bin/promouvoir-admin.php adresse-du-second-compte@exemple.com`
3. Se connecter avec ce compte : le lien « Administration » apparaît. Onglet « Créateurs à valider » : valider le créateur.
4. Se connecter avec le compte créateur : ouvrir « Publier » pour envoyer une vidéo MP4/WebM, une galerie de 1 à 20 photos JPG/PNG/WebP, ou un article culturel. Les contenus apparaissent en attente de validation dans le tableau de bord.
5. Côté administrateur, onglet « Contenus à valider » : regarder la vidéo, puis l'approuver, ou la refuser avec un motif.
6. Côté créateur, le statut change dans « Mon tableau de bord » ; en cas de refus, le motif s'affiche dans « Mes contenus ».
7. Les contenus approuvés apparaissent dans Explorer. Les paiements sont simulés : l'achat à l'unité déverrouille le contenu concerné et l'abonnement déverrouille les contenus payants du créateur pendant la durée choisie.

En production, régler `upload_max_filesize` et `post_max_size` dans `php.ini`, et la taille maximale
acceptée par l'application avec la variable d'environnement `UPLOAD_VIDEO_MAX_MO` (200 par défaut).
Les fichiers sont stockés hors du web dans `backend/storage/uploads/videos/` et `backend/storage/uploads/images/`, et sont servis par des routes qui vérifient les droits d'accès.

## Sécurité déjà en place
Fichiers déposés renommés et vérifiés sur leur contenu (pas sur l'extension), stockés hors du web,
Mots de passe hachés, requêtes préparées, jeton CSRF sur chaque requête qui modifie des données,
identifiant de session renouvelé à la connexion, cookie `HttpOnly` + `SameSite`, données du serveur
insérées dans les pages sans `innerHTML`, en-têtes de sécurité (dont une politique CSP stricte).

## Limites actuelles et prochaines étapes
Intégration d'un véritable prestataire de paiement et transfert réel des retraits. Les paiements et retraits restent simulés dans cette version.


## Paiement simulé et migration

Le fichier `database/schema.sql` contient désormais les tables et paramètres nécessaires au paiement simulé. Pour une base neuve, réimportez ce schéma. Pour une base déjà installée avec l’ancien schéma, sauvegardez d’abord la base puis exécutez **une seule fois** `database/migrations/2026-10-27_paiement_simule.sql` :

```sh
mysql -u root -p danses_benin < database/migrations/2026-10-27_paiement_simule.sql
```

La page `abonnement.html?id=<id_du_contenu>` est ouverte depuis une fiche de contenu en mode abonnement. Le parcours exige une session spectateur active. Les montants et la commission sont configurables dans la table `parametres`.


## Tableau de bord, publications et retraits

Le tableau de bord créateur est accessible à `/dashboard.html`. Il affiche le solde disponible, les vues, les contenus publiés/en attente et l'historique des demandes de retrait. Les galeries photo acceptent 1 à 20 images JPG/PNG/WebP de 10 Mo maximum chacune ; les articles acceptent un chapeau, un corps, des sources et une estimation du temps de lecture.

Pour une base déjà installée, sauvegardez-la puis exécutez une seule fois la migration des retraits :

```sh
mysql -u root -p danses_benin < database/migrations/2026-10-29_retraits_validation_admin.sql
```

Une demande de retrait réserve le montant sur le solde. L'administrateur peut confirmer qu'il a effectué le paiement ou refuser avec un motif ; un refus recrédite automatiquement le solde réservé. En mode simulation, aucun transfert Mobile Money réel n'est effectué.

## Stockage média Cloudinary (optionnel)

Par défaut, le projet conserve le stockage local historique dans `backend/storage/uploads` (utile avec WAMP). Pour utiliser Cloudinary sur Render, ajoutez les trois variables d'environnement suivantes dans **Render → votre service → Environment** :

- `CLOUDINARY_CLOUD_NAME` : nom du cloud dans la console Cloudinary ;
- `CLOUDINARY_API_KEY` : clé API ;
- `CLOUDINARY_API_SECRET` : secret API (à garder privé, ne pas le placer dans le dépôt Git).

Lorsque les trois variables sont renseignées, les nouveaux fichiers vidéo et photo sont envoyés vers Cloudinary. Le backend conserve un identifiant Cloudinary dans la colonne `medias.chemin_fichier` et relaie les fichiers après vérification des droits d'accès existants. Si les trois variables sont absentes, le stockage local est utilisé. Une configuration partielle provoque une erreur explicite plutôt qu'un basculement silencieux vers le stockage local.

L'extension PHP `cURL` est activée dans le `Dockerfile` pour les transferts Cloudinary. Les médias déjà présents sur le stockage local ne sont pas migrés automatiquement : ils restent accessibles tant que les fichiers locaux existent. Il faudra les migrer séparément avant de supprimer ou perdre l'ancien stockage.


## Protocole culturel, commentaires modérés et aperçu des vidéos (décembre 2026)

Pour une base déjà installée, sauvegardez-la puis exécutez **une seule fois** :

```sh
mysql -u root -p danses_benin < database/migrations/2026-12-06_protocole_culturel_commentaires.sql
```

- **Protocole culturel** : chaque publication demande une attestation de consentement ; un contenu « sensible » exige la mention de la troupe, du détenteur ou de la communauté consultée et reste gratuit (règle contrôlée par l'API et par la base). Voir `backend/API.md`.
- **Commentaires** : notes de 1 à 5 et texte, signalement par les utilisateurs, masquage automatique au troisième signalement, file de modération dans l'onglet « Commentaires signalés » de l'administration.
- **Aperçu des vidéos** : une image est extraite dans le navigateur au moment du choix du fichier et envoyée avec la vidéo. Aucun traitement vidéo n'est fait par le serveur. La politique de sécurité du navigateur autorise désormais `media-src 'self' blob:` (nécessaire pour lire la vidéo choisie avant l'envoi).

## Outils de mesure (`outils/`)

- `outils/mesure_donnees.sh fichier.mp4 [secondes]` : poids d'une vidéo à plusieurs qualités (ffmpeg requis), pour estimer le coût des données du spectateur.
- `outils/simulation_economique.py` : simulation du modèle économique (revenus d'un créateur, coûts de stockage, seuil de rentabilité, coût des données). Les hypothèses sont en tête du fichier.

## Limites actuelles

Les paiements et retraits restent simulés. Les vidéos ne sont pas transcodées en plusieurs qualités : la lecture adaptative est une piste (voir le mémoire). Les commentaires n'ont pas de réponses ni de notifications.

## Conversion des vidéos en plusieurs qualités et retrait à la demande (décembre 2026)

Pour une base déjà installée, exécutez **une seule fois**, après la migration du 2026-12-06 :

```sh
mysql -u root -p danses_benin < database/migrations/2026-12-07_retrait_a_la_demande.sql
```

### Qualités de lecture
- Le lecteur propose 360p, 480p, 720p ou l'original ; la qualité par défaut dépend de la connexion (mode économiseur ou connexion lente : 360p ; petit écran : 480p ; sinon 720p) et le choix est mémorisé dans le navigateur.
- **Avec Cloudinary** (stockage actuel) : aucune installation. Cloudinary génère la version réduite à la première demande (`c_limit`, `q_auto`, H.264). Limite documentée par Cloudinary : la transformation à la volée est refusée pour les vidéos de plus de **40 Mo sur les offres gratuites** (300 Mo sur les offres payantes) ; dans ce cas, et en cas de délai dépassé, l'API sert l'original et écrit une ligne dans le journal. Pour des vidéos plus lourdes, il faut une offre payante ou des transformations générées à l'avance (non faites ici).
- **Avec le stockage local** : installer ffmpeg (`apt-get install ffmpeg`, à ajouter au Dockerfile si besoin) puis lancer `php backend/bin/transcoder-videos.php` à la main ou par cron. Le script est relançable ; il produit des fichiers `<nom>.360p.mp4` et `<nom>.480p.mp4` à côté de l'original.
- Cette fonction n'a pas été testée sur un Cloudinary réel : à valider sur le prototype déployé (vidéo de moins de 40 Mo, puis de plus de 40 Mo).

### Retrait à la demande
Sur chaque fiche, le lien « Demander le retrait de ce contenu » ouvre un formulaire public (`demande-retrait.html`). La demande suspend aussitôt le contenu ; l'administrateur l'examine dans l'onglet « Demandes de retrait » (visée : sous 7 jours, signalée en rouge au-delà mais **non automatisée**). Limites : aucune notification automatique n'est envoyée au demandeur ni au créateur, aucun remboursement n'est géré pour les acheteurs d'un contenu retiré, et la limite d'envois est par session (un robot sans cookie la contourne).

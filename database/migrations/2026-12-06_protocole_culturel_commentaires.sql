-- ============================================================
-- Migration : protocole culturel + commentaires modérés
-- À exécuter UNE SEULE FOIS sur une base créée avant le 2026-12-06.
-- (Une base créée avec le nouveau schema.sql n'en a pas besoin.)
--   mysql -u root -p danses_benin < database/migrations/2026-12-06_protocole_culturel_commentaires.sql
-- ============================================================

USE danses_benin;

-- 1. Protocole culturel : attestation de consentement, niveau de sensibilité, source du savoir.
--    Un contenu « sensible » ne peut pas être monétisé (contrainte appliquée par la base elle-même).
ALTER TABLE contenus
  ADD COLUMN consentement_atteste TINYINT(1) NOT NULL DEFAULT 0
    COMMENT 'Le créateur atteste détenir les droits et l''accord des personnes et détenteurs concernés' AFTER motif_refus,
  ADD COLUMN sensibilite ENUM('ouverte', 'sensible') NOT NULL DEFAULT 'ouverte' AFTER consentement_atteste,
  ADD COLUMN source_savoir VARCHAR(255) NULL
    COMMENT 'Troupe, détenteur de savoir ou communauté consultée' AFTER sensibilite,
  ADD CONSTRAINT ck_contenus_sensible_gratuit CHECK (sensibilite <> 'sensible' OR mode_monetisation = 'gratuit');

-- 2. Commentaires : un commentaire par utilisateur et par contenu, avec statut de modération.
ALTER TABLE commentaires
  ADD COLUMN statut ENUM('publie', 'masque') NOT NULL DEFAULT 'publie' AFTER texte,
  ADD COLUMN nb_signalements SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER statut,
  ADD UNIQUE KEY uq_commentaires_auteur (contenu_id, utilisateur_id),
  ADD KEY idx_commentaires_signales (nb_signalements);

CREATE TABLE signalements_commentaires (
  commentaire_id   INT UNSIGNED NOT NULL,
  utilisateur_id   INT UNSIGNED NOT NULL,
  cree_le          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (commentaire_id, utilisateur_id),
  CONSTRAINT fk_signalements_commentaire FOREIGN KEY (commentaire_id) REFERENCES commentaires (id) ON DELETE CASCADE,
  CONSTRAINT fk_signalements_utilisateur FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id) ON DELETE CASCADE
) ENGINE=InnoDB;

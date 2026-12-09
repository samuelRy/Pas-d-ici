-- ============================================================
-- Migration : retrait de contenu à la demande (personne filmée, troupe, détenteur de savoir)
-- À exécuter UNE SEULE FOIS sur une base créée avant le 2026-12-07.
--   mysql -u root -p danses_benin < database/migrations/2026-12-07_retrait_a_la_demande.sql
-- ============================================================

USE danses_benin;

-- Deux nouveaux statuts : « suspendu » (provisoire, le temps de l'examen) et « retiré » (décision d'accepter la demande).
ALTER TABLE contenus
  MODIFY statut ENUM('brouillon', 'en_validation', 'publie', 'refuse', 'suspendu', 'retire') NOT NULL DEFAULT 'en_validation';

CREATE TABLE demandes_retrait_contenu (
  id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  contenu_id       INT UNSIGNED NOT NULL,
  nom              VARCHAR(120) NOT NULL,
  contact          VARCHAR(190) NOT NULL COMMENT 'Adresse e-mail ou téléphone ; donnée personnelle visible des seuls administrateurs',
  qualite          ENUM('personne_filmee', 'troupe_ou_detenteur', 'representant_legal', 'autre') NOT NULL,
  motif            TEXT NOT NULL,
  statut           ENUM('en_examen', 'acceptee', 'rejetee') NOT NULL DEFAULT 'en_examen',
  decision_motif   VARCHAR(255) NULL,
  traite_par       INT UNSIGNED NULL,
  cree_le          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  traite_le        DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_demandes_statut (statut, cree_le),
  KEY idx_demandes_contenu (contenu_id, statut),
  CONSTRAINT fk_demandes_contenu   FOREIGN KEY (contenu_id) REFERENCES contenus (id) ON DELETE CASCADE,
  CONSTRAINT fk_demandes_traite_par FOREIGN KEY (traite_par) REFERENCES utilisateurs (id) ON DELETE SET NULL
) ENGINE=InnoDB;

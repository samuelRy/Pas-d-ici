<?php
declare(strict_types=1);

/**
 * Commentaires et notes sur les contenus publiés.
 * Modération : un utilisateur connecté peut signaler un commentaire ; à SEUIL_MASQUAGE signalements
 * distincts, il est masqué automatiquement en attendant la décision d'un administrateur.
 */
final class Commentaire
{
    public const SEUIL_MASQUAGE = 3;

    /** Commentaires visibles d'un contenu, avec la note moyenne. */
    public static function pourContenu(int $contenuId): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT m.id, m.utilisateur_id, m.note, m.texte, m.cree_le, u.nom AS auteur
               FROM commentaires m
               JOIN utilisateurs u ON u.id = m.utilisateur_id
              WHERE m.contenu_id = :id AND m.statut = 'publie'
              ORDER BY m.cree_le DESC, m.id DESC
              LIMIT 100"
        );
        $stmt->execute(['id' => $contenuId]);
        $items = array_map(static fn (array $r): array => [
            'id'        => (int) $r['id'],
            'auteur_id' => (int) $r['utilisateur_id'],
            'auteur'    => $r['auteur'],
            'note'      => $r['note'] !== null ? (int) $r['note'] : null,
            'texte'     => $r['texte'],
            'cree_le'   => $r['cree_le'],
        ], $stmt->fetchAll());

        $stats = $pdo->prepare(
            "SELECT COUNT(note) AS nb_notes, AVG(note) AS moyenne
               FROM commentaires WHERE contenu_id = :id AND statut = 'publie'"
        );
        $stats->execute(['id' => $contenuId]);
        $s = $stats->fetch();

        return [
            'items'    => $items,
            'nb_notes' => (int) ($s['nb_notes'] ?? 0),
            'moyenne'  => ($s && $s['moyenne'] !== null) ? round((float) $s['moyenne'], 1) : null,
        ];
    }

    public static function creer(int $contenuId, int $utilisateurId, ?int $note, ?string $texte): int
    {
        $pdo = Database::pdo();
        try {
            $pdo->prepare(
                'INSERT INTO commentaires (contenu_id, utilisateur_id, note, texte) VALUES (:contenu, :utilisateur, :note, :texte)'
            )->execute(['contenu' => $contenuId, 'utilisateur' => $utilisateurId, 'note' => $note, 'texte' => $texte]);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                throw new ValidationException(['Vous avez déjà commenté ce contenu.'], 409);
            }
            throw $e;
        }
        return (int) $pdo->lastInsertId();
    }

    /** Enregistre le signalement d'un utilisateur (un seul par commentaire) et masque au seuil. */
    public static function signaler(int $id, int $utilisateurId): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT utilisateur_id FROM commentaires WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $auteur = $stmt->fetchColumn();
            if ($auteur === false) {
                throw new ValidationException(['Commentaire introuvable.'], 404);
            }
            if ((int) $auteur === $utilisateurId) {
                throw new ValidationException(['Vous ne pouvez pas signaler votre propre commentaire.'], 409);
            }
            $pdo->prepare('INSERT IGNORE INTO signalements_commentaires (commentaire_id, utilisateur_id) VALUES (:c, :u)')
                ->execute(['c' => $id, 'u' => $utilisateurId]);
            $seuil = (int) self::SEUIL_MASQUAGE;
            $pdo->prepare(
                "UPDATE commentaires
                    SET nb_signalements = (SELECT COUNT(*) FROM signalements_commentaires WHERE commentaire_id = :c1),
                        statut = IF((SELECT COUNT(*) FROM signalements_commentaires WHERE commentaire_id = :c2) >= $seuil, 'masque', statut)
                  WHERE id = :c3"
            )->execute(['c1' => $id, 'c2' => $id, 'c3' => $id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** File de modération : commentaires signalés, les plus signalés d'abord. */
    public static function signales(): array
    {
        $rows = Database::pdo()->query(
            "SELECT m.id, m.contenu_id, m.note, m.texte, m.statut, m.nb_signalements, m.cree_le,
                    u.nom AS auteur, c.titre
               FROM commentaires m
               JOIN utilisateurs u ON u.id = m.utilisateur_id
               JOIN contenus c ON c.id = m.contenu_id
              WHERE m.nb_signalements > 0
              ORDER BY m.nb_signalements DESC, m.id ASC"
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'contenu_id'      => (int) $r['contenu_id'],
            'titre'           => $r['titre'],
            'auteur'          => $r['auteur'],
            'note'            => $r['note'] !== null ? (int) $r['note'] : null,
            'texte'           => $r['texte'],
            'statut'          => $r['statut'],
            'nb_signalements' => (int) $r['nb_signalements'],
            'cree_le'         => $r['cree_le'],
        ], $rows);
    }

    /** Décision d'un administrateur : masquer, rétablir (efface les signalements) ou supprimer. */
    public static function decider(int $id, string $decision): void
    {
        $pdo = Database::pdo();
        $existe = $pdo->prepare('SELECT 1 FROM commentaires WHERE id = :id');
        $existe->execute(['id' => $id]);
        if (!$existe->fetchColumn()) {
            throw new ValidationException(['Commentaire introuvable.'], 404);
        }
        if ($decision === 'supprimer') {
            $pdo->prepare('DELETE FROM commentaires WHERE id = :id')->execute(['id' => $id]);
        } elseif ($decision === 'masquer') {
            $pdo->prepare("UPDATE commentaires SET statut = 'masque' WHERE id = :id")->execute(['id' => $id]);
        } else { // retablir
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM signalements_commentaires WHERE commentaire_id = :id')->execute(['id' => $id]);
                $pdo->prepare("UPDATE commentaires SET statut = 'publie', nb_signalements = 0 WHERE id = :id")->execute(['id' => $id]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }
    }
}

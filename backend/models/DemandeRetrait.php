<?php
declare(strict_types=1);

/**
 * Demandes de retrait d'un contenu publié, faites par une personne filmée, une troupe ou un détenteur de savoir.
 * Principe de précaution : une demande suspend immédiatement le contenu (il n'est plus visible du public) ;
 * un administrateur l'examine ensuite et accepte (retrait définitif) ou rejette (le contenu est rétabli
 * s'il ne reste aucune autre demande en cours).
 */
final class DemandeRetrait
{
    public const QUALITES = ['personne_filmee', 'troupe_ou_detenteur', 'representant_legal', 'autre'];
    public const MAX_EN_COURS_PAR_CONTENU = 10;

    public static function creer(int $contenuId, string $nom, string $contact, string $qualite, string $motif): int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT statut FROM contenus WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $contenuId]);
            $statut = $stmt->fetchColumn();
            if (!in_array($statut, ['publie', 'suspendu'], true)) {
                throw new ValidationException(['Contenu introuvable.'], 404);
            }
            $enCours = $pdo->prepare("SELECT COUNT(*) FROM demandes_retrait_contenu WHERE contenu_id = :id AND statut = 'en_examen'");
            $enCours->execute(['id' => $contenuId]);
            if ((int) $enCours->fetchColumn() >= self::MAX_EN_COURS_PAR_CONTENU) {
                throw new ValidationException(['Ce contenu fait déjà l’objet de plusieurs demandes en cours d’examen.'], 409);
            }
            $pdo->prepare(
                'INSERT INTO demandes_retrait_contenu (contenu_id, nom, contact, qualite, motif)
                 VALUES (:contenu, :nom, :contact, :qualite, :motif)'
            )->execute(['contenu' => $contenuId, 'nom' => $nom, 'contact' => $contact, 'qualite' => $qualite, 'motif' => $motif]);
            $id = (int) $pdo->lastInsertId();
            if ($statut === 'publie') {
                $pdo->prepare("UPDATE contenus SET statut = 'suspendu', motif_refus = :motif WHERE id = :id")
                    ->execute(['motif' => 'Suspendu le temps de l’examen d’une demande de retrait.', 'id' => $contenuId]);
            }
            $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Demandes en cours d'examen, les plus anciennes d'abord. */
    public static function enExamen(): array
    {
        $rows = Database::pdo()->query(
            "SELECT d.id, d.contenu_id, d.nom, d.contact, d.qualite, d.motif, d.cree_le, c.titre, c.statut AS statut_contenu, u.nom AS createur
               FROM demandes_retrait_contenu d
               JOIN contenus c ON c.id = d.contenu_id
               JOIN utilisateurs u ON u.id = c.createur_id
              WHERE d.statut = 'en_examen'
              ORDER BY d.cree_le ASC, d.id ASC"
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'id'             => (int) $r['id'],
            'contenu_id'     => (int) $r['contenu_id'],
            'titre'          => $r['titre'],
            'createur'       => $r['createur'],
            'statut_contenu' => $r['statut_contenu'],
            'nom'            => $r['nom'],
            'contact'        => $r['contact'],
            'qualite'        => $r['qualite'],
            'motif'          => $r['motif'],
            'cree_le'        => $r['cree_le'],
        ], $rows);
    }

    /** Décision d'un administrateur : accepter (contenu retiré) ou rejeter (motif obligatoire). */
    public static function decider(int $id, int $adminId, string $decision, ?string $motif): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT contenu_id, statut FROM demandes_retrait_contenu WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $demande = $stmt->fetch();
            if (!$demande) {
                throw new ValidationException(['Demande introuvable.'], 404);
            }
            if ($demande['statut'] !== 'en_examen') {
                throw new ValidationException(['Cette demande a déjà été traitée.'], 409);
            }
            $contenuId = (int) $demande['contenu_id'];
            $pdo->prepare('SELECT id FROM contenus WHERE id = :id FOR UPDATE')->execute(['id' => $contenuId]);

            $pdo->prepare(
                'UPDATE demandes_retrait_contenu SET statut = :statut, decision_motif = :motif, traite_par = :admin, traite_le = NOW() WHERE id = :id'
            )->execute([
                'statut' => $decision === 'accepter' ? 'acceptee' : 'rejetee',
                'motif'  => $motif,
                'admin'  => $adminId,
                'id'     => $id,
            ]);

            if ($decision === 'accepter') {
                // Retrait définitif ; les autres demandes en cours sur ce contenu n'ont plus d'objet.
                $pdo->prepare("UPDATE contenus SET statut = 'retire', motif_refus = :motif WHERE id = :id")
                    ->execute(['motif' => 'Retiré à la demande d’une personne ou d’une communauté concernée.', 'id' => $contenuId]);
                $pdo->prepare(
                    "UPDATE demandes_retrait_contenu
                        SET statut = 'acceptee', decision_motif = 'Contenu retiré à la suite d’une autre demande.', traite_par = :admin, traite_le = NOW()
                      WHERE contenu_id = :contenu AND statut = 'en_examen'"
                )->execute(['admin' => $adminId, 'contenu' => $contenuId]);
            } else {
                // Rejet : le contenu est rétabli seulement s'il ne reste aucune autre demande en cours.
                $reste = $pdo->prepare("SELECT COUNT(*) FROM demandes_retrait_contenu WHERE contenu_id = :id AND statut = 'en_examen'");
                $reste->execute(['id' => $contenuId]);
                if ((int) $reste->fetchColumn() === 0) {
                    $pdo->prepare("UPDATE contenus SET statut = 'publie', motif_refus = NULL WHERE id = :id AND statut = 'suspendu'")
                        ->execute(['id' => $contenuId]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

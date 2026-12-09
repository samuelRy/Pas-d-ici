<?php
declare(strict_types=1);

final class CommentaireController
{
    /** GET /api/commentaires?contenu_id= : commentaires visibles d'un contenu publié (public). */
    public function liste(): void
    {
        $contenu = self::contenuPublie($_GET['contenu_id'] ?? null);
        Response::ok(Commentaire::pourContenu((int) $contenu['id']));
    }

    /** POST /api/commentaires { contenu_id, note?, texte? } : un commentaire par utilisateur et par contenu. */
    public function creer(): void
    {
        Csrf::check();
        $user = Auth::requireUser();
        if ($user['statut_compte'] !== 'actif') {
            Response::erreurs(['Votre compte doit être actif pour commenter.'], 403);
        }
        $in = Request::json();
        $contenu = self::contenuPublie($in['contenu_id'] ?? null);

        $note = null;
        if (isset($in['note']) && $in['note'] !== '') {
            $note = filter_var($in['note'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
            if ($note === false) {
                throw new ValidationException(['La note doit être un entier de 1 à 5.']);
            }
        }
        $texte = is_string($in['texte'] ?? null) ? trim($in['texte']) : '';
        if (mb_strlen($texte) > 1000) {
            throw new ValidationException(['Le commentaire est limité à 1000 caractères.']);
        }
        if ($note === null && $texte === '') {
            throw new ValidationException(['Écrivez un commentaire ou choisissez une note.']);
        }

        $id = Commentaire::creer((int) $contenu['id'], (int) $user['id'], $note, $texte !== '' ? $texte : null);
        Response::ok(['id' => $id], 201);
    }

    /** POST /api/commentaires/signaler { id } : signale un commentaire à la modération. */
    public function signaler(): void
    {
        Csrf::check();
        $user = Auth::requireUser();
        $in = Request::json();
        $id = filter_var($in['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false) {
            throw new ValidationException(['Requête invalide.'], 400);
        }
        Commentaire::signaler((int) $id, (int) $user['id']);
        Response::ok(null);
    }

    /** Contenu publié désigné par $valeur, ou réponse 404. */
    private static function contenuPublie(mixed $valeur): array
    {
        $id = filter_var($valeur, FILTER_VALIDATE_INT);
        $contenu = $id === false ? null : Contenu::trouver((int) $id);
        if ($contenu === null || $contenu['statut'] !== 'publie') {
            Response::erreurs(['Contenu introuvable.'], 404);
        }
        return $contenu;
    }
}

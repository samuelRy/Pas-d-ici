<?php
declare(strict_types=1);

/** Demande de retrait d'un contenu publié : ouverte à tous (une personne filmée n'a pas forcément de compte). */
final class DemandeRetraitController
{
    private const MAX_PAR_HEURE_ET_SESSION = 3;

    /** POST /api/contenus/demande-retrait { contenu_id, nom, contact, qualite, motif } */
    public function creer(): void
    {
        Csrf::check();
        $in = Request::json();

        // Limite simple par session : 3 demandes par heure (freine les envois répétés, pas les robots sans cookie).
        $maintenant = time();
        $recentes = array_values(array_filter($_SESSION['demandes_retrait'] ?? [], static fn ($t) => is_int($t) && $t > $maintenant - 3600));
        if (count($recentes) >= self::MAX_PAR_HEURE_ET_SESSION) {
            Response::erreurs(['Trop de demandes en peu de temps. Réessayez plus tard.'], 429);
        }

        $erreurs = [];
        $contenuId = filter_var($in['contenu_id'] ?? null, FILTER_VALIDATE_INT);
        if ($contenuId === false) $erreurs[] = 'Contenu invalide.';
        $nom = is_string($in['nom'] ?? null) ? trim($in['nom']) : '';
        if (mb_strlen($nom) < 2 || mb_strlen($nom) > 120) $erreurs[] = 'Indiquez votre nom (2 à 120 caractères).';
        $contact = is_string($in['contact'] ?? null) ? trim($in['contact']) : '';
        $contactValide = filter_var($contact, FILTER_VALIDATE_EMAIL) !== false || preg_match('/^\+?[0-9 .\-]{8,20}$/', $contact) === 1;
        if (!$contactValide || mb_strlen($contact) > 190) $erreurs[] = 'Indiquez une adresse e-mail ou un numéro de téléphone valide pour vous joindre.';
        $qualite = is_string($in['qualite'] ?? null) ? $in['qualite'] : '';
        if (!in_array($qualite, DemandeRetrait::QUALITES, true)) $erreurs[] = 'Indiquez votre lien avec ce contenu.';
        $motif = is_string($in['motif'] ?? null) ? trim($in['motif']) : '';
        if (mb_strlen($motif) < 20 || mb_strlen($motif) > 2000) $erreurs[] = 'Expliquez votre demande en 20 à 2000 caractères.';
        if ($erreurs !== []) throw new ValidationException($erreurs);

        $id = DemandeRetrait::creer((int) $contenuId, $nom, $contact, $qualite, $motif);
        $recentes[] = $maintenant;
        $_SESSION['demandes_retrait'] = $recentes;
        Response::ok([
            'id'      => $id,
            'message' => 'Votre demande est enregistrée. Le contenu est suspendu le temps de son examen par l’équipe.',
        ], 201);
    }
}

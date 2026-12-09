<?php
declare(strict_types=1);

/**
 * Échelle de qualités des vidéos, pour réduire le coût des données du spectateur.
 * La qualité nominale (240, 360, 480, 720) est la hauteur d'une vidéo 16:9 ; elle limite le côté le plus long
 * (une vidéo verticale 9:16 en 480 donne donc 480 x 854). Les poids mesurés sont dans le mémoire (section « Mesure du coût des données »).
 */
final class QualiteVideo
{
    /** qualité => [côté le plus long en pixels, débit maximal en kbit/s] */
    public const ECHELLE = [
        240 => [427, 250],
        360 => [640, 500],
        480 => [854, 900],
        720 => [1280, 1800],
    ];

    /** Qualités produites par défaut par le script de conversion locale. */
    public const PAR_DEFAUT = [360, 480];

    /** Qualité demandée (entier de l'échelle), ou null si absente ; une valeur inconnue lève une erreur 400. */
    public static function demandee(mixed $valeur): ?int
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }
        $q = filter_var($valeur, FILTER_VALIDATE_INT);
        if ($q === false || !isset(self::ECHELLE[$q])) {
            throw new ValidationException(['Qualité vidéo invalide : choisissez 240, 360, 480 ou 720.'], 400);
        }
        return $q;
    }

    /** videos/<32 hex>.mp4|webm  =>  videos/<32 hex>.480p.mp4 */
    public static function cheminLocal(string $cheminOriginal, int $qualite): string
    {
        return (string) preg_replace('/\.(mp4|webm)$/', '.' . $qualite . 'p.mp4', $cheminOriginal);
    }

    /** Composant de transformation d'URL Cloudinary : réduction de taille, qualité automatique, H.264 en MP4. */
    public static function transformationCloudinary(int $qualite): string
    {
        $cote = self::ECHELLE[$qualite][0];
        return 'c_limit,w_' . $cote . ',h_' . $cote . ',q_auto,vc_h264,f_mp4';
    }

    /** Commande ffmpeg (arguments déjà échappés) pour produire la version $qualite de $source dans $destination. */
    public static function commandeFfmpeg(string $source, string $destination, int $qualite): string
    {
        [$cote, $debit] = self::ECHELLE[$qualite];
        $filtre = "scale=w=$cote:h=$cote:force_original_aspect_ratio=decrease,scale=trunc(iw/2)*2:trunc(ih/2)*2";
        return 'ffmpeg -y -v error -i ' . escapeshellarg($source)
            . ' -vf ' . escapeshellarg($filtre)
            . ' -c:v libx264 -preset veryfast -crf 28 -maxrate ' . $debit . 'k -bufsize 2M -pix_fmt yuv420p'
            . ' -c:a aac -b:a 64k -movflags +faststart -f mp4 ' . escapeshellarg($destination);
    }
}

<?php
declare(strict_types=1);

/*
 * Convertit les vidéos STOCKÉES LOCALEMENT en versions plus légères (360p et 480p par défaut).
 * À lancer à la main ou par cron, jamais pendant une requête web (la conversion de 60 s de vidéo prend
 * environ 10 s de calcul) :
 *   php backend/bin/transcoder-videos.php                    # 360p et 480p
 *   php backend/bin/transcoder-videos.php --qualites=480,720 # autres qualités
 *   php backend/bin/transcoder-videos.php --max=5            # au plus 5 conversions par passage
 * Prérequis : ffmpeg (avec libx264) dans le PATH. Les médias Cloudinary ne sont pas concernés : ils sont
 * transformés à la demande par Cloudinary (voir README). Le script peut être relancé sans risque : les
 * versions déjà produites sont ignorées.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BACKEND_PATH', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (!preg_match('/^[A-Za-z]+$/', $class)) {
        return;
    }
    foreach (['core', 'models', 'services'] as $dir) {
        $file = BACKEND_PATH . "/$dir/$class.php";
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

Config::load(require BACKEND_PATH . '/config/config.php');

$qualites = QualiteVideo::PAR_DEFAUT;
$max = PHP_INT_MAX;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--qualites=([0-9,]+)$/', $arg, $m)) {
        $qualites = array_map('intval', explode(',', $m[1]));
        foreach ($qualites as $q) {
            if (!isset(QualiteVideo::ECHELLE[$q])) {
                fwrite(STDERR, "Qualité inconnue : $q (valeurs possibles : " . implode(', ', array_keys(QualiteVideo::ECHELLE)) . ")\n");
                exit(1);
            }
        }
    } elseif (preg_match('/^--max=(\d+)$/', $arg, $m)) {
        $max = (int) $m[1];
    } else {
        fwrite(STDERR, "Argument inconnu : $arg\n");
        exit(1);
    }
}

exec('ffmpeg -version 2>&1', $sortie, $code);
if ($code !== 0) {
    fwrite(STDERR, "ffmpeg est introuvable : installez-le (par exemple « apt-get install ffmpeg ») puis relancez.\n");
    exit(1);
}

$racine = BACKEND_PATH . '/storage/uploads';
$lignes = Database::pdo()->query(
    "SELECT m.chemin_fichier FROM medias m JOIN contenus c ON c.id = m.contenu_id
      WHERE c.type = 'video' AND m.ordre = 1 AND m.chemin_fichier LIKE 'videos/%' ORDER BY m.id"
)->fetchAll(PDO::FETCH_COLUMN);

$faites = 0; $echecs = 0;
foreach ($lignes as $chemin) {
    if (!preg_match('#^videos/[a-f0-9]{32}\.(mp4|webm)$#', (string) $chemin)) {
        continue;
    }
    $source = $racine . '/' . $chemin;
    if (!is_file($source)) {
        fwrite(STDERR, "Fichier absent, ignoré : $chemin\n");
        continue;
    }
    foreach ($qualites as $q) {
        if ($faites >= $max) {
            echo "Limite de $max conversion(s) atteinte.\n";
            break 2;
        }
        $cible = $racine . '/' . QualiteVideo::cheminLocal($chemin, $q);
        if (is_file($cible)) {
            continue;
        }
        $temporaire = preg_replace('/\.mp4$/', '.part.mp4', $cible);
        $debut = microtime(true);
        exec(QualiteVideo::commandeFfmpeg($source, $temporaire, $q) . ' 2>&1', $log, $code);
        if ($code === 0 && is_file($temporaire) && filesize($temporaire) > 0) {
            rename($temporaire, $cible);
            @chmod($cible, 0640);
            $faites++;
            printf("%s en %dp : %.1f Mo (%.0f s)\n", $chemin, $q, filesize($cible) / 1048576, microtime(true) - $debut);
        } else {
            @unlink($temporaire);
            $echecs++;
            fwrite(STDERR, "Échec de la conversion de $chemin en {$q}p : " . implode(' ', array_slice($log, -2)) . "\n");
        }
        $log = [];
    }
}
echo "Terminé : $faites version(s) produite(s), $echecs échec(s).\n";
exit($echecs > 0 ? 2 : 0);

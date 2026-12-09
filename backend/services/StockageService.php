<?php
declare(strict_types=1);

/**
 * Stockage des médias des créateurs.
 * Cloudinary est utilisé lorsque les trois identifiants sont configurés ; sinon,
 * le stockage local historique reste actif (WAMP et développement).
 * Les médias Cloudinary transitent par cette API afin de conserver les contrôles
 * d'accès effectués par ContenuController avant leur envoi au navigateur.
 */
final class StockageService
{
    private const TYPES_VIDEO = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];
    private const TYPES_IMAGE = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function enregistrerVideo(mixed $fichier): string
    {
        self::validerFichier($fichier, 'video');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
        if (!is_string($mime) || !isset(self::TYPES_VIDEO[$mime])) {
            throw new ValidationException(['Format non accepté : envoyez une vidéo MP4 ou WebM.'], 415);
        }
        $extension = self::TYPES_VIDEO[$mime];
        if (self::cloudinaryConfigure()) {
            return self::envoyerCloudinary($fichier['tmp_name'], $mime, 'video', $extension);
        }
        return self::enregistrerLocal($fichier['tmp_name'], 'videos', $extension);
    }

    public static function enregistrerImage(mixed $fichier): string
    {
        self::validerFichier($fichier, 'image');
        if ((int) $fichier['size'] > 10 * 1024 * 1024) {
            throw new ValidationException(['Chaque photo doit peser 10 Mo maximum.'], 413);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($fichier['tmp_name']);
        if (!is_string($mime) || !isset(self::TYPES_IMAGE[$mime])) {
            throw new ValidationException(['Format photo non accepté : utilisez JPG, PNG ou WebP.'], 415);
        }
        $extension = self::TYPES_IMAGE[$mime];
        if (self::cloudinaryConfigure()) {
            return self::envoyerCloudinary($fichier['tmp_name'], $mime, 'image', $extension);
        }
        return self::enregistrerLocal($fichier['tmp_name'], 'images', $extension);
    }

    private static function validerFichier(mixed $fichier, string $type): void
    {
        $message = $type === 'video' ? 'Choisissez un fichier vidéo.' : 'Choisissez au moins une photo.';
        if (!is_array($fichier) || !isset($fichier['error'], $fichier['tmp_name'], $fichier['size'])) {
            throw new ValidationException([$message]);
        }
        switch ($fichier['error']) {
            case UPLOAD_ERR_OK: break;
            case UPLOAD_ERR_NO_FILE: throw new ValidationException([$message]);
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE: throw new ValidationException(['Le fichier est trop volumineux.'], 413);
            default: throw new ValidationException(['Le dépôt du fichier a échoué. Réessayez.'], 400);
        }
        if ($type === 'video') {
            $max = (int) Config::get('upload.video_max_mo', 200) * 1024 * 1024;
            if ((int) $fichier['size'] > $max) {
                throw new ValidationException(['Le fichier dépasse la taille maximale de ' . (int) Config::get('upload.video_max_mo', 200) . ' Mo.'], 413);
            }
        }
        if (!is_uploaded_file($fichier['tmp_name'])) {
            throw new ValidationException(['Fichier invalide.'], 400);
        }
    }

    private static function enregistrerLocal(string $tmp, string $dossierRelatif, string $extension): string
    {
        $dossier = self::racine() . '/' . $dossierRelatif;
        if (!is_dir($dossier) && !mkdir($dossier, 0750, true) && !is_dir($dossier)) {
            throw new RuntimeException('Impossible de créer le dossier de stockage des médias.');
        }
        $nom = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($tmp, $dossier . '/' . $nom)) {
            throw new RuntimeException('Impossible d’enregistrer le fichier déposé.');
        }
        @chmod($dossier . '/' . $nom, 0640);
        return $dossierRelatif . '/' . $nom;
    }

    /** Retourne null si aucune clé n'est définie ; refuse une configuration partielle. */
    private static function identifiantsCloudinary(): ?array
    {
        $cloud = trim((string) Config::get('cloudinary.cloud_name', ''));
        $key = trim((string) Config::get('cloudinary.api_key', ''));
        $secret = trim((string) Config::get('cloudinary.api_secret', ''));
        if ($cloud === '' && $key === '' && $secret === '') return null;
        if ($cloud === '' || $key === '' || $secret === '') {
            throw new RuntimeException('Configuration Cloudinary incomplète : renseignez CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY et CLOUDINARY_API_SECRET.');
        }
        return ['cloud' => $cloud, 'key' => $key, 'secret' => $secret];
    }

    private static function cloudinaryConfigure(): bool
    {
        return self::identifiantsCloudinary() !== null;
    }

    private static function envoyerCloudinary(string $tmp, string $mime, string $type, string $extension): string
    {
        $credentials = self::identifiantsCloudinary();
        if ($credentials === null) throw new RuntimeException('Cloudinary n’est pas configuré.');
        self::exigerCurl();

        $publicId = 'danses-benin/' . ($type === 'video' ? 'videos' : 'images') . '/' . bin2hex(random_bytes(16));
        $timestamp = time();
        $params = ['public_id' => $publicId, 'timestamp' => $timestamp];
        $signature = self::signer($params, $credentials['secret']);
        $url = 'https://api.cloudinary.com/v1_1/' . rawurlencode($credentials['cloud']) . '/' . $type . '/upload';
        $post = $params + ['api_key' => $credentials['key'], 'signature' => $signature,
            'file' => new CURLFile($tmp, $mime, basename($tmp))];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 0]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($body === false || $status < 200 || $status >= 300 || !is_array($data) || empty($data['public_id'])) {
            error_log('Cloudinary upload failed: HTTP ' . $status . ' ' . $error . ' ' . (is_array($data) ? ($data['error']['message'] ?? '') : ''));
            throw new RuntimeException('Le transfert vers Cloudinary a échoué. Vérifiez la configuration et réessayez.');
        }
        return 'cloudinary:' . $type . ':' . $data['public_id'] . '.' . $extension;
    }

    private static function signer(array $params, string $secret): string
    {
        ksort($params);
        $parts = [];
        foreach ($params as $key => $value) $parts[] = $key . '=' . $value;
        return sha1(implode('&', $parts) . $secret);
    }

    public static function supprimer(string $cheminRelatif): void
    {
        if (preg_match('#^cloudinary:(image|video):([A-Za-z0-9_/-]+)\.(jpg|png|webp|mp4|webm)$#', $cheminRelatif, $m)) {
            self::supprimerCloudinary($m[2], $m[1]);
            return;
        }
        if (!preg_match('#^(videos/[a-f0-9]{32}\.(mp4|webm)|images/[a-f0-9]{32}\.(jpg|png|webp))$#', $cheminRelatif)) return;
        $fichier = self::racine() . '/' . $cheminRelatif;
        if (is_file($fichier)) @unlink($fichier);
        if (str_starts_with($cheminRelatif, 'videos/')) {
            foreach (array_keys(QualiteVideo::ECHELLE) as $q) {
                $derive = self::racine() . '/' . QualiteVideo::cheminLocal($cheminRelatif, $q);
                if (is_file($derive)) @unlink($derive);
            }
        }
    }

    private static function supprimerCloudinary(string $publicIdAvecExtension, string $type): void
    {
        $credentials = self::identifiantsCloudinary();
        if ($credentials === null) return;
        self::exigerCurl();
        $publicId = preg_replace('/\.(jpg|png|webp|mp4|webm)$/', '', $publicIdAvecExtension);
        $timestamp = time();
        $params = ['public_id' => $publicId, 'timestamp' => $timestamp];
        $post = $params + ['api_key' => $credentials['key'], 'signature' => self::signer($params, $credentials['secret'])];
        $url = 'https://api.cloudinary.com/v1_1/' . rawurlencode($credentials['cloud']) . '/' . $type . '/destroy';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false || $status < 200 || $status >= 300) error_log('Cloudinary delete failed: HTTP ' . $status . ' ' . $error);
    }

    /** Sert un média local ou relaie un média Cloudinary sans exposer son URL publique. */
    public static function envoyer(string $cheminRelatif, ?int $qualite = null): never
    {
        if (preg_match('#^cloudinary:(image|video):([A-Za-z0-9_/-]+)\.(jpg|png|webp|mp4|webm)$#', $cheminRelatif, $m)) {
            self::relayerCloudinary($m[1], $m[2], $m[3], $qualite);
        }
        if (!preg_match('#^(videos/[a-f0-9]{32}\.(mp4|webm)|images/[a-f0-9]{32}\.(jpg|png|webp))$#', $cheminRelatif, $m)) {
            Response::erreurs(['Fichier introuvable.'], 404);
        }
        // Qualité réduite demandée : on sert la version convertie si elle existe, sinon l'original.
        if ($qualite !== null && str_starts_with($cheminRelatif, 'videos/')) {
            $derive = QualiteVideo::cheminLocal($cheminRelatif, $qualite);
            if (is_file(self::racine() . '/' . $derive)) $cheminRelatif = $derive;
        }
        $fichier = self::racine() . '/' . $cheminRelatif;
        if (!is_file($fichier)) Response::erreurs(['Fichier introuvable.'], 404);
        $taille = (int) filesize($fichier);
        $extension = strtolower(pathinfo($cheminRelatif, PATHINFO_EXTENSION));
        $mime = match ($extension) { 'webm' => 'video/webm', 'mp4' => 'video/mp4', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', default => 'application/octet-stream' };
        if (str_starts_with($mime, 'image/')) {
            session_write_close(); header('Content-Type: ' . $mime); header('Content-Length: ' . $taille);
            header('X-Content-Type-Options: nosniff'); readfile($fichier); exit;
        }
        $debut = 0; $fin = $taille - 1; $statut = 200;
        session_write_close(); header('Accept-Ranges: bytes');
        if (isset($_SERVER['HTTP_RANGE'])) {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $r) || ($r[1] === '' && $r[2] === '')) {
                http_response_code(416); header('Content-Range: bytes */' . $taille); exit;
            }
            if ($r[1] === '') $debut = max(0, $taille - (int) $r[2]);
            else { $debut = (int) $r[1]; if ($r[2] !== '') $fin = min((int) $r[2], $taille - 1); }
            if ($debut > $fin || $debut >= $taille) { http_response_code(416); header('Content-Range: bytes */' . $taille); exit; }
            $statut = 206; header('Content-Range: bytes ' . $debut . '-' . $fin . '/' . $taille);
        }
        http_response_code($statut); header('Content-Type: ' . $mime); header('Content-Length: ' . ($fin - $debut + 1));
        header('X-Content-Type-Options: nosniff');
        $flux = fopen($fichier, 'rb'); fseek($flux, $debut); $reste = $fin - $debut + 1;
        while ($reste > 0 && !feof($flux)) { $morceau = fread($flux, min(65536, $reste)); if ($morceau === false || $morceau === '') break; echo $morceau; $reste -= strlen($morceau); flush(); }
        fclose($flux); exit;
    }

    private static function relayerCloudinary(string $type, string $publicId, string $extension, ?int $qualite = null): never
    {
        $credentials = self::identifiantsCloudinary();
        if ($credentials === null) Response::erreurs(['Stockage Cloudinary non configuré.'], 503);
        self::exigerCurl();
        $mime = match ($extension) { 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm' };
        $url = 'https://res.cloudinary.com/' . rawurlencode($credentials['cloud']) . '/' . $type . '/upload/' . implode('/', array_map('rawurlencode', explode('/', $publicId))) . '.' . $extension;
        session_write_close();
        if ($type === 'video' && $qualite !== null) {
            // Version réduite générée par Cloudinary à la demande. Si elle n'est pas disponible (vidéo trop grosse
            // pour la transformation à la volée sur l'offre gratuite, délai dépassé, erreur), on sert l'original.
            $urlReduite = 'https://res.cloudinary.com/' . rawurlencode($credentials['cloud']) . '/video/upload/'
                . QualiteVideo::transformationCloudinary($qualite) . '/'
                . implode('/', array_map('rawurlencode', explode('/', $publicId))) . '.mp4';
            $sonde = curl_init($urlReduite);
            curl_setopt_array($sonde, [CURLOPT_NOBODY => true, CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 25, CURLOPT_RETURNTRANSFER => true]);
            curl_exec($sonde);
            $etat = (int) curl_getinfo($sonde, CURLINFO_HTTP_CODE);
            curl_close($sonde);
            if ($etat >= 200 && $etat < 300) {
                $url = $urlReduite;
                $mime = 'video/mp4';
            } else {
                error_log('Cloudinary : version ' . $qualite . 'p indisponible (HTTP ' . $etat . '), original servi.');
            }
        }
        while (ob_get_level() > 0) ob_end_clean();
        $ch = curl_init($url);
        $headersSent = false;
        $requestHeaders = [];
        if ($type === 'video' && isset($_SERVER['HTTP_RANGE'])) $requestHeaders[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
        curl_setopt_array($ch, [CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 0,
            CURLOPT_HTTPHEADER => $requestHeaders, CURLOPT_BUFFERSIZE => 65536,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headersSent, $mime): int {
                $len = strlen($line);
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $status)) { http_response_code((int) $status[1]); $headersSent = true; return $len; }
                if (preg_match('/^(Content-Type|Content-Length|Content-Range|Accept-Ranges):\s*(.+)$/i', trim($line), $h)) header($h[1] . ': ' . trim($h[2]));
                return $len;
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk): int { echo $chunk; flush(); return strlen($chunk); },
        ]);
        $ok = curl_exec($ch); $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
        if ($ok === false || $status >= 400) {
            error_log('Cloudinary delivery failed: HTTP ' . $status . ' ' . $error);
            if (!$headersSent) http_response_code(502);
        }
        exit;
    }

    private static function exigerCurl(): void
    {
        if (!function_exists('curl_init')) throw new RuntimeException('L’extension PHP cURL est nécessaire pour utiliser Cloudinary.');
    }

    private static function racine(): string
    {
        return BACKEND_PATH . '/storage/uploads';
    }
}

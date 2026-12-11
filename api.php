<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

function media_row(string $id): ?array
{
    $query = db()->prepare('SELECT * FROM media_files WHERE id = ?');
    $query->execute([$id]);
    $row = $query->fetch();
    return $row ?: null;
}

function json_setting_keys(): array
{
    return ['profile', 'cv', 'experience', 'education', 'skills', 'languages', 'certifications', 'references', 'appearance', 'sections', 'seo', 'website', 'security'];
}

function validate_setting(string $key, mixed $value): bool
{
    if (!in_array($key, json_setting_keys(), true) || !is_array($value)) {
        return false;
    }
    $encoded = json_encode($value, JSON_INVALID_UTF8_SUBSTITUTE);
    if ($encoded === false || strlen($encoded) > 512 * 1024) {
        return false;
    }
    if ($key === 'profile') {
        foreach (['name' => 120, 'title' => 180, 'intro' => 3000, 'bio' => 6000, 'email' => 254, 'phone' => 80, 'alternatePhone' => 80, 'location' => 160, 'address' => 300] as $field => $limit) {
            if (array_key_exists($field, $value) && !safe_string($value[$field], $limit, $field === 'bio')) return false;
        }
        if (isset($value['email']) && $value['email'] !== '' && !filter_var($value['email'], FILTER_VALIDATE_EMAIL)) return false;
        if (isset($value['photoRemoved']) && !is_bool($value['photoRemoved'])) return false;
        if (isset($value['social'])) {
            if (!is_array($value['social'])) return false;
            foreach ($value['social'] as $url) if (!valid_url_or_empty($url)) return false;
        }
    }
    if ($key === 'cv' && (!isset($value['publicDownload']) || !is_bool($value['publicDownload']) || (isset($value['removed']) && !is_bool($value['removed'])))) return false;
    if ($key === 'appearance') {
        foreach (['navy', 'gold'] as $color) {
            if (isset($value[$color]) && (!is_string($value[$color]) || !preg_match('/^#[0-9a-fA-F]{6}$/', $value[$color]))) return false;
        }
        foreach (['fontBody', 'fontHeading', 'theme', 'layout'] as $field) {
            if (isset($value[$field]) && !safe_string($value[$field], 80, false)) return false;
        }
        if (isset($value['theme']) && !in_array($value['theme'], ['classic', 'navy', 'warm', 'high-contrast'], true)) return false;
        if (isset($value['background']) && (!is_string($value['background']) || !preg_match('/^#[0-9a-fA-F]{6}$/', $value['background']))) return false;
        if (isset($value['animations']) && !is_bool($value['animations'])) return false;
        if (isset($value['layout']) && !in_array($value['layout'], ['executive', 'compact', 'wide'], true)) return false;
        foreach (['fontBody', 'fontHeading'] as $field) {
            if (isset($value[$field]) && !preg_match('/^[A-Za-z0-9 ,\'-]{1,80}$/', $value[$field])) return false;
        }
    }
    if ($key === 'seo') {
        foreach (['title' => 180, 'description' => 500, 'canonicalUrl' => 500, 'socialImage' => 500, 'robots' => 80] as $field => $limit) {
            if (isset($value[$field]) && !safe_string($value[$field], $limit)) return false;
        }
        foreach (['canonicalUrl', 'socialImage'] as $field) {
            if (isset($value[$field]) && !valid_url_or_empty($value[$field])) return false;
        }
        if (isset($value['robots']) && !preg_match('/^(index|noindex),(follow|nofollow)$/', (string)$value['robots'])) return false;
        if (isset($value['structuredDataEnabled']) && !is_bool($value['structuredDataEnabled'])) return false;
        if (isset($value['structuredData']) && !is_array($value['structuredData'])) return false;
    }
    if ($key === 'website') {
        if (isset($value['name']) && !safe_string($value['name'], 120, false)) return false;
        if (isset($value['domain']) && !valid_url_or_empty($value['domain'])) return false;
        if (isset($value['maintenanceMode']) && !is_bool($value['maintenanceMode'])) return false;
        if (isset($value['sitemapEnabled']) && !is_bool($value['sitemapEnabled'])) return false;
        if (isset($value['publicFeatures'])) {
            if (!is_array($value['publicFeatures'])) return false;
            foreach ($value['publicFeatures'] as $enabled) if (!is_bool($enabled)) return false;
        }
        if (isset($value['voicePlayer'])) {
            if (!is_array($value['voicePlayer'])) return false;
            foreach (['title' => 180, 'subtitle' => 500] as $field => $limit) {
                if (isset($value['voicePlayer'][$field]) && !safe_string($value['voicePlayer'][$field], $limit)) return false;
            }
        }
    }
    if ($key === 'sections') {
        if (!is_array($value['items'] ?? null) || count($value['items']) > 40) return false;
        if (isset($value['footer']) && !safe_string($value['footer'], 3000)) return false;
        $ids = [];
        foreach ($value['items'] as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null) || !preg_match('/^[a-z][a-z0-9-]{0,40}$/', $item['id'])) return false;
            if (in_array($item['id'], $ids, true) || !is_bool($item['enabled'] ?? null)) return false;
            $ids[] = $item['id'];
            foreach (['label' => 80, 'title' => 120, 'content' => 6000] as $field => $limit) {
                if (isset($item[$field]) && !safe_string($item[$field], $limit)) return false;
            }
            if (isset($item['order']) && (!is_int($item['order']) || $item['order'] < 0 || $item['order'] > 1000)) return false;
        }
    }
    if ($key === 'security') {
        $minutes = $value['sessionMinutes'] ?? 480;
        if (!is_int($minutes) || $minutes < 15 || $minutes > 1440) return false;
        if (isset($value['recoveryEmail']) && (!is_string($value['recoveryEmail']) || strlen($value['recoveryEmail']) > 254)) return false;
    }
    if (in_array($key, ['experience', 'education', 'skills', 'languages', 'certifications', 'references'], true)) {
        if (array_is_list($value) && count($value) > 200) return false;
        if (array_is_list($value)) {
            foreach ($value as $item) {
                if ((!is_array($item) && !is_string($item)) || strlen((string)json_encode($item)) > 12000) return false;
            }
        }
    }
    return true;
}

function issue_mail_token(string $email, string $purpose): void
{
    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $insert = db()->prepare(
        'INSERT INTO recovery_tokens (token_hash, owner_id, purpose, expires_at) VALUES (?, 1, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))'
    );
    $insert->execute([$tokenHash, $purpose]);
    $applicationUrl = rtrim((string)config('APP_URL', ''), '/');
    if ($applicationUrl === '') {
        $scheme = $isHttps ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? '');
        if (!preg_match('/^[A-Za-z0-9.-]+(?::\d{1,5})?$/', $host)) {
            db()->prepare('DELETE FROM recovery_tokens WHERE token_hash = ?')->execute([$tokenHash]);
            json_response(['error' => 'Set APP_URL before sending account recovery email.'], 503);
        }
        $applicationUrl = $scheme . '://' . $host;
    }
    if (!filter_var($applicationUrl, FILTER_VALIDATE_URL) || !in_array(parse_url($applicationUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
        db()->prepare('DELETE FROM recovery_tokens WHERE token_hash = ?')->execute([$tokenHash]);
        json_response(['error' => 'APP_URL must be a valid HTTP or HTTPS origin.'], 503);
    }
    $urlParts = parse_url($applicationUrl);
    if (!is_array($urlParts) || !empty($urlParts['query']) || !empty($urlParts['fragment']) || !in_array($urlParts['path'] ?? '', ['', '/'], true)) {
        db()->prepare('DELETE FROM recovery_tokens WHERE token_hash = ?')->execute([$tokenHash]);
        json_response(['error' => 'APP_URL must be the site origin without a path, query, or fragment.'], 503);
    }
    if (config('APP_ENV') === 'production' && strtolower((string)$urlParts['scheme']) !== 'https') {
        db()->prepare('DELETE FROM recovery_tokens WHERE token_hash = ?')->execute([$tokenHash]);
        json_response(['error' => 'APP_URL must use HTTPS in production.'], 503);
    }
    $action = $purpose === 'verify_email' ? 'verify-email' : 'reset-password';
    $link = $applicationUrl . '/owner?' . $action . '=' . rawurlencode($token);
    $subject = $purpose === 'verify_email' ? 'Verify your portfolio recovery email' : 'Reset your portfolio owner password';
    $message = "A request was made for your Mubtasim Fuad portfolio account.\n\nComplete it using this secure link within 30 minutes:\n{$link}\n\nIf you did not make this request, you can ignore this email.";
    $applicationHost = parse_url($applicationUrl, PHP_URL_HOST) ?: 'localhost';
    $from = config('MAIL_FROM', 'no-reply@' . $applicationHost);
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
        db()->prepare('DELETE FROM recovery_tokens WHERE token_hash = ?')->execute([$tokenHash]);
        json_response(['error' => 'MAIL_FROM must be a valid email address.'], 503);
    }
    $sent = mail($email, $subject, $message, ['From' => $from, 'Content-Type' => 'text/plain; charset=UTF-8']);
    if (!$sent) {
        db()->prepare('DELETE FROM recovery_tokens WHERE token_hash = ?')->execute([$tokenHash]);
        json_response(['error' => 'Email could not be sent. Configure server mail delivery and try again.'], 503);
    }
}

function audio_metadata(array $row): array
{
    return [
        'id' => $row['id'],
        'originalName' => $row['original_name'],
        'mimeType' => $row['mime_type'],
        'size' => (int)$row['byte_size'],
        'status' => $row['status'],
        'createdAt' => $row['created_at'],
        'publishedAt' => $row['published_at'],
        'audioUrl' => $row['status'] === 'published' ? '/api/voice-introduction/audio/' . $row['id'] : null,
        'previewUrl' => '/api/admin/audio/' . $row['id'] . '/preview',
    ];
}

function stream_media(array $row, bool $download = false): never
{
    $filePath = storage_directory() . DIRECTORY_SEPARATOR . $row['storage_name'];
    if (!is_file($filePath) || !is_readable($filePath)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $row['mime_type']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . ($download ? 'private, no-store' : 'public, max-age=3600'));
    $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $row['original_name']) ?: 'download';
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $name . '"');
    $size = filesize($filePath);
    $start = 0;
    $end = $size - 1;
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '' && $row['media_kind'] === 'voice' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches)) {
        if ($matches[1] === '' && $matches[2] !== '') {
            $start = max(0, $size - (int)$matches[2]);
        } elseif ($matches[1] !== '') {
            $start = (int)$matches[1];
            if ($matches[2] !== '') $end = min((int)$matches[2], $end);
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        $end = min($end, $size - 1);
        http_response_code(206);
        header("Content-Range: bytes {$start}-{$end}/{$size}");
        header('Accept-Ranges: bytes');
    }
    header('Content-Length: ' . ($end - $start + 1));
    $stream = fopen($filePath, 'rb');
    if ($stream === false) {
        http_response_code(404);
        exit;
    }
    fseek($stream, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($stream)) {
        $chunk = fread($stream, min(8192, $remaining));
        if ($chunk === false || $chunk === '') break;
        echo $chunk;
        $remaining -= strlen($chunk);
    }
    fclose($stream);
    exit;
}

$action = (string)($_GET['action'] ?? '');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    if ($action === 'voice' && $method === 'GET') {
        $voice = db()->query("SELECT id FROM media_files WHERE media_kind = 'voice' AND status = 'published' ORDER BY published_at DESC LIMIT 1")->fetch();
        $website = setting('website', []);
        $enabled = empty($website['maintenanceMode']) && !empty($website['publicFeatures']['voiceIntroduction']);
        json_response(['audioUrl' => $enabled && $voice ? '/api/voice-introduction/audio/' . $voice['id'] : null]);
    }

    if ($action === 'public-settings' && $method === 'GET') {
        $keys = ['profile', 'cv', 'experience', 'education', 'skills', 'languages', 'certifications', 'references', 'appearance', 'sections', 'seo', 'website'];
        $public = [];
        foreach ($keys as $key) $public[$key] = setting($key, []);
        if (isset($public['profile']['photoId'])) {
            $public['profile']['photoUrl'] = '/api/media/' . $public['profile']['photoId'];
            unset($public['profile']['photoId']);
        }
        if (!empty($public['cv']['fileId']) && !empty($public['cv']['publicDownload'])) {
            $public['cv']['downloadUrl'] = '/api/media/' . $public['cv']['fileId'];
        } else {
            $public['cv']['downloadUrl'] = null;
        }
        unset($public['cv']['fileId']);
        unset($public['website']['domain']);
        $managed = db()->query('SELECT setting_key FROM site_settings WHERE owner_updated = 1')->fetchAll(PDO::FETCH_COLUMN);
        json_response(['settings' => $public, 'managed' => $managed]);
    }

    if ($action === 'robots' && $method === 'GET') {
        $seo = setting('seo', []);
        $site = setting('website', []);
        $domain = (string)($seo['canonicalUrl'] ?? $site['domain'] ?? '');
        $blocked = !empty($site['maintenanceMode']) || str_starts_with((string)($seo['robots'] ?? ''), 'noindex');
        $robots = $blocked ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nAllow: /\n";
        if (!empty($site['sitemapEnabled']) && filter_var($domain, FILTER_VALIDATE_URL)) {
            $parts = parse_url($domain);
            $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
            $robots .= 'Sitemap: ' . $origin . "/sitemap.xml\n";
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo $robots;
        exit;
    }

    if ($action === 'sitemap' && $method === 'GET') {
        $site = setting('website', []);
        if (empty($site['sitemapEnabled'])) {
            http_response_code(404);
            exit;
        }
        if (!empty($site['maintenanceMode'])) {
            http_response_code(503);
            header('Retry-After: 3600');
        }
        $seo = setting('seo', []);
        $domain = (string)($seo['canonicalUrl'] ?? $site['domain'] ?? '');
        if (!filter_var($domain, FILTER_VALIDATE_URL)) {
            $scheme = $isHttps ? 'https' : 'http';
            $host = preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $domain = $scheme . '://' . $host;
        }
        $location = htmlspecialchars(rtrim($domain, '/') . '/', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>' . $location . '</loc></url></urlset>';
        exit;
    }

    if ($action === 'voice-stream' && $method === 'GET') {
        $website = setting('website', []);
        if (!empty($website['maintenanceMode']) || empty($website['publicFeatures']['voiceIntroduction'])) json_response(['error' => 'Audio not found.'], 404);
        $voice = media_row((string)($_GET['id'] ?? ''));
        if (!$voice || $voice['media_kind'] !== 'voice' || $voice['status'] !== 'published') {
            json_response(['error' => 'Audio not found.'], 404);
        }
        stream_media($voice);
    }

    if ($action === 'media' && $method === 'GET') {
        $website = setting('website', []);
        if (!empty($website['maintenanceMode'])) json_response(['error' => 'Media not found.'], 404);
        $file = media_row((string)($_GET['id'] ?? ''));
        $cv = setting('cv', []);
        $profile = setting('profile', []);
        $public = $file && (
            ($file['status'] === 'published' && $file['media_kind'] === 'photo' && ($profile['photoId'] ?? null) === $file['id'])
            || ($file['status'] === 'published' && $file['media_kind'] === 'cv' && ($cv['fileId'] ?? null) === $file['id'] && !empty($cv['publicDownload']))
        );
        if (!$file || !$public) json_response(['error' => 'Media not found.'], 404);
        stream_media($file, $file['media_kind'] === 'cv');
    }

    if ($action === 'admin-login' && $method === 'POST') {
        require_same_origin();
        $ip = client_ip();
        db()->exec("DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 30 DAY");
        $count = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
        $count->execute([$ip]);
        if ((int)$count->fetchColumn() >= 8) json_response(['error' => 'Too many sign-in attempts. Please wait and try again.'], 429);
        $body = read_json_body();
        $username = is_string($body['username'] ?? null) ? trim($body['username']) : '';
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if ($username === '' || strlen($username) > 80 || $password === '' || strlen($password) > 1024) {
            db()->prepare('INSERT INTO login_attempts (ip_address, was_successful) VALUES (?, 0)')->execute([$ip]);
            json_response(['error' => 'The username or password is incorrect.'], 401);
        }
        $query = db()->prepare('SELECT id, username, password_hash FROM owners WHERE id = 1 AND username = ?');
        $query->execute([$username]);
        $owner = $query->fetch();
        $valid = $owner && strlen($password) <= 1024 && password_verify($password, $owner['password_hash']);
        db()->prepare('INSERT INTO login_attempts (ip_address, was_successful) VALUES (?, ?)')->execute([$ip, $valid ? 1 : 0]);
        if (!$valid) json_response(['error' => 'The username or password is incorrect.'], 401);

        session_regenerate_id(true);
        $_SESSION = ['owner_id' => 1, 'username' => OWNER_USERNAME, 'csrf_token' => bin2hex(random_bytes(32))];
        $sessionHash = hash('sha256', session_id());
        $_SESSION['session_hash'] = $sessionHash;
        $security = setting('security', []);
        $minutes = max(15, min(1440, (int)($security['sessionMinutes'] ?? 480)));
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+' . $minutes . ' minutes')
            ->format('Y-m-d H:i:s');
        db()->prepare(
            'INSERT INTO owner_sessions (session_hash, owner_id, ip_address, user_agent, expires_at) VALUES (?, 1, ?, ?, ?)'
        )->execute([$sessionHash, $ip, substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $expiresAt]);
        log_activity('owner.login');
        json_response(['authenticated' => true, 'username' => OWNER_NAME]);
    }

    if ($action === 'admin-session' && $method === 'GET') {
        require_owner();
        json_response(['authenticated' => true, 'username' => OWNER_NAME, 'role' => 'Website Owner & Administrator']);
    }

    if ($action === 'admin-csrf' && $method === 'GET') {
        require_owner();
        json_response(['token' => $_SESSION['csrf_token']]);
    }

    if ($action === 'admin-logout' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        log_activity('owner.logout');
        db()->prepare('DELETE FROM owner_sessions WHERE session_hash = ?')->execute([$_SESSION['session_hash']]);
        $_SESSION = [];
        session_destroy();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $isHttps, 'httponly' => true, 'samesite' => 'Strict']);
        json_response(['authenticated' => false]);
    }

    if ($action === 'admin-settings' && in_array($method, ['GET', 'POST'], true)) {
        require_owner();
        if ($method === 'GET') {
            $all = [];
            foreach (json_setting_keys() as $key) $all[$key] = setting($key, []);
            $owner = db()->query('SELECT email, email_verified_at FROM owners WHERE id = 1')->fetch();
            $all['security']['recoveryEmail'] = setting('security', [])['recoveryEmail'] ?? ($owner['email'] ?? '');
            $all['security']['recoveryEmailVerified'] = !empty($owner['email_verified_at']);
            json_response(['settings' => $all]);
        }
        require_same_origin();
        require_csrf();
        $body = read_json_body();
        $key = is_string($body['key'] ?? null) ? $body['key'] : '';
        $value = $body['value'] ?? null;
        if (!validate_setting($key, $value)) json_response(['error' => 'The settings data is invalid or too large.'], 422);
        if ($key === 'security') {
            $previous = setting('security', []);
            $incomingEmail = trim((string)($value['recoveryEmail'] ?? ''));
            if ($incomingEmail !== trim((string)($previous['recoveryEmail'] ?? ''))) {
                $value['recoveryEmail'] = $previous['recoveryEmail'] ?? '';
                json_response(['error' => 'Use the verified recovery-email workflow to change this address.'], 422);
            }
            unset($value['recoveryEmailVerified']);
        }
        save_setting($key, $value);
        log_activity('settings.update', ['section' => $key]);
        json_response(['message' => 'Settings saved.', 'settings' => [$key => $value]]);
    }

    if ($action === 'admin-audio' && in_array($method, ['GET', 'POST'], true)) {
        require_owner();
        if ($method === 'GET') {
            $rows = db()->query("SELECT * FROM media_files WHERE media_kind = 'voice' ORDER BY created_at DESC")->fetchAll();
            json_response(['audio' => array_map('audio_metadata', $rows)]);
        }
        require_same_origin();
        require_csrf();
        if (!isset($_FILES['audio']) || $_FILES['audio']['error'] !== UPLOAD_ERR_OK) json_response(['error' => 'Choose an audio file to upload.'], 400);
        $file = $_FILES['audio'];
        if ($file['size'] < 1 || $file['size'] > MAX_UPLOAD_BYTES) json_response(['error' => 'Audio must be between 1 byte and 20 MB.'], 413);
        $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $audioTypes = ['mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4'];
        if (!isset($audioTypes[$extension])) json_response(['error' => 'Choose an MP3, WAV, OGG, or M4A audio file.'], 415);
        $bytes = file_get_contents($file['tmp_name']);
        $signatureOk = match ($extension) {
            'mp3' => str_starts_with($bytes, 'ID3') || (strlen($bytes) > 2 && ord($bytes[0]) === 0xff && (ord($bytes[1]) & 0xe0) === 0xe0),
            'wav' => strlen($bytes) >= 12 && substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WAVE',
            'ogg' => str_starts_with($bytes, 'OggS'),
            'm4a' => strlen($bytes) >= 12 && substr($bytes, 4, 4) === 'ftyp',
        };
        if (!$signatureOk) json_response(['error' => 'The file contents do not match a supported audio format.'], 415);
        $id = new_uuid();
        $storageName = $id . '.' . $extension;
        $target = storage_directory() . DIRECTORY_SEPARATOR . $storageName;
        if (!move_uploaded_file($file['tmp_name'], $target)) json_response(['error' => 'The uploaded file could not be stored securely.'], 500);
        chmod($target, 0600);
        try {
            $insert = db()->prepare('INSERT INTO media_files (id, storage_name, original_name, media_kind, mime_type, byte_size, status) VALUES (?, ?, ?, \'voice\', ?, ?, \'draft\')');
            $insert->execute([$id, $storageName, substr(basename((string)$file['name']), 0, 180), $audioTypes[$extension], (int)$file['size']]);
        } catch (Throwable $error) {
            unlink($target);
            throw $error;
        }
        $keptIds = array_column($preparedFiles, 'row');
        $keptIds = array_column($keptIds, 'id');
        foreach ($oldFiles as $oldFile) {
            if (!in_array($oldFile['id'], $keptIds, true)) {
                $oldPath = storage_directory() . DIRECTORY_SEPARATOR . $oldFile['storage_name'];
                if (is_file($oldPath)) unlink($oldPath);
            }
        }
        log_activity('voice.upload', ['mediaId' => $id]);
        json_response(['audio' => audio_metadata(media_row($id)), 'message' => 'Voice note saved as a draft. Publish it when ready.'], 201);
    }

    if ($action === 'audio-preview' && $method === 'GET') {
        require_owner();
        $row = media_row((string)($_GET['id'] ?? ''));
        if (!$row || $row['media_kind'] !== 'voice') json_response(['error' => 'Audio not found.'], 404);
        stream_media($row);
    }

    if ($action === 'audio-publish' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        $id = (string)($_GET['id'] ?? '');
        $row = media_row($id);
        if (!$row || $row['media_kind'] !== 'voice' || !is_file(storage_directory() . DIRECTORY_SEPARATOR . $row['storage_name'])) json_response(['error' => 'Audio file not found.'], 404);
        $pdo = db();
        $pdo->beginTransaction();
        $pdo->exec("UPDATE media_files SET status = 'draft', published_at = NULL WHERE media_kind = 'voice' AND status = 'published'");
        $pdo->prepare("UPDATE media_files SET status = 'published', published_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$id]);
        $pdo->commit();
        log_activity('voice.publish', ['mediaId' => $id]);
        json_response(['audio' => audio_metadata(media_row($id)), 'message' => 'Voice introduction published.']);
    }

    if ($action === 'audio-unpublish' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        $id = (string)($_GET['id'] ?? '');
        $row = media_row($id);
        if (!$row || $row['media_kind'] !== 'voice' || $row['status'] !== 'published') json_response(['error' => 'Published audio not found.'], 404);
        db()->prepare("UPDATE media_files SET status = 'draft', published_at = NULL WHERE id = ?")->execute([$id]);
        log_activity('voice.unpublish', ['mediaId' => $id]);
        json_response(['audio' => audio_metadata(media_row($id)), 'message' => 'Voice introduction unpublished.']);
    }

    if ($action === 'audio-delete' && $method === 'DELETE') {
        require_owner();
        require_same_origin();
        require_csrf();
        $row = media_row((string)($_GET['id'] ?? ''));
        if (!$row || $row['media_kind'] !== 'voice') json_response(['error' => 'Audio not found.'], 404);
        if (is_file(storage_directory() . DIRECTORY_SEPARATOR . $row['storage_name']) && !unlink(storage_directory() . DIRECTORY_SEPARATOR . $row['storage_name'])) {
            json_response(['error' => 'The file could not be deleted.'], 500);
        }
        db()->prepare('DELETE FROM media_files WHERE id = ?')->execute([$row['id']]);
        log_activity('voice.delete', ['mediaId' => $row['id']]);
        json_response(['message' => 'Voice note deleted.']);
    }

    if ($action === 'admin-upload' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        $kind = (string)($_POST['kind'] ?? '');
        if (!in_array($kind, ['photo', 'cv'], true) || !isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            json_response(['error' => 'Choose a valid profile image or CV file.'], 400);
        }
        $file = $_FILES['file'];
        if ($file['size'] < 1 || $file['size'] > MAX_CV_BYTES) json_response(['error' => 'The file must be between 1 byte and 20 MB.'], 413);
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $allowed = $kind === 'cv'
            ? ['application/pdf' => 'pdf']
            : ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowed[$mime])) json_response(['error' => $kind === 'cv' ? 'CV uploads must be PDF files.' : 'Use a JPEG, PNG, or WebP profile image.'], 415);
        if ($kind === 'cv' && !str_starts_with((string)file_get_contents($file['tmp_name'], false, null, 0, 5), '%PDF-')) {
            json_response(['error' => 'The file does not contain a valid PDF signature.'], 415);
        }
        $id = new_uuid();
        $storageName = $id . '.' . $allowed[$mime];
        $target = storage_directory() . DIRECTORY_SEPARATOR . $storageName;
        if (!move_uploaded_file($file['tmp_name'], $target)) json_response(['error' => 'The uploaded file could not be stored securely.'], 500);
        chmod($target, 0600);
        try {
            $previous = $kind === 'cv' ? setting('cv', []) : setting('profile', []);
            $previousId = $previous['fileId'] ?? $previous['photoId'] ?? null;
            db()->prepare('INSERT INTO media_files (id, storage_name, original_name, media_kind, mime_type, byte_size, status) VALUES (?, ?, ?, ?, ?, ?, \'published\')')
                ->execute([$id, $storageName, substr(basename((string)$file['name']), 0, 180), $kind, $mime, (int)$file['size']]);
            if ($kind === 'cv') {
                $cv = setting('cv', []);
                $cv['fileId'] = $id;
                save_setting('cv', $cv);
            } else {
                $profile = setting('profile', []);
                $profile['photoId'] = $id;
                $profile['photoRemoved'] = false;
                save_setting('profile', $profile);
            }
            if ($kind === 'cv') {
                $cv = setting('cv', []);
                $cv['removed'] = false;
                save_setting('cv', $cv);
            }
            if (is_string($previousId) && $previousId !== $id) {
                $old = media_row($previousId);
                if ($old && in_array($old['media_kind'], ['cv', 'photo'], true)) {
                    $oldPath = storage_directory() . DIRECTORY_SEPARATOR . $old['storage_name'];
                    if (is_file($oldPath) && !unlink($oldPath)) error_log('Could not remove replaced private media ' . $previousId);
                    db()->prepare('DELETE FROM media_files WHERE id = ?')->execute([$previousId]);
                }
            }
        } catch (Throwable $error) {
            unlink($target);
            throw $error;
        }
        log_activity($kind . '.upload', ['mediaId' => $id]);
        json_response(['id' => $id, 'url' => '/api/media/' . $id, 'message' => 'File uploaded and published.'], 201);
    }

    if ($action === 'admin-media-remove' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        $body = read_json_body();
        $id = is_string($body['id'] ?? null) ? $body['id'] : '';
        $row = media_row($id);
        if (!$row || !in_array($row['media_kind'], ['cv', 'photo'], true)) json_response(['error' => 'Published media not found.'], 404);
        $kind = $row['media_kind'];
        if ($kind === 'cv') {
            $cv = setting('cv', []);
            if (($cv['fileId'] ?? null) === $id) { $cv['fileId'] = null; $cv['removed'] = true; save_setting('cv', $cv); }
        } else {
            $profile = setting('profile', []);
            if (($profile['photoId'] ?? null) === $id) { $profile['photoId'] = null; $profile['photoRemoved'] = true; save_setting('profile', $profile); }
        }
        $path = storage_directory() . DIRECTORY_SEPARATOR . $row['storage_name'];
        if (is_file($path) && !unlink($path)) json_response(['error' => 'The media file could not be deleted.'], 500);
        db()->prepare('DELETE FROM media_files WHERE id = ?')->execute([$id]);
        log_activity($kind . '.delete', ['mediaId' => $id]);
        json_response(['message' => ucfirst($kind) . ' removed.']);
    }

    if ($action === 'admin-security' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        $body = read_json_body();
        $current = is_string($body['currentPassword'] ?? null) ? $body['currentPassword'] : '';
        $next = is_string($body['newPassword'] ?? null) ? $body['newPassword'] : '';
        $owner = db()->query('SELECT password_hash FROM owners WHERE id = 1')->fetch();
        if (!$owner || !password_verify($current, $owner['password_hash'])) json_response(['error' => 'The current password is incorrect.'], 403);
        if (strlen($next) < 12 || strlen($next) > 1024) json_response(['error' => 'Use a new password between 12 and 1024 characters.'], 422);
        $hash = hash('sha256', session_id());
        db()->prepare('UPDATE owners SET password_hash = ? WHERE id = 1')->execute([password_hash($next, PASSWORD_BCRYPT, ['cost' => 12])]);
        db()->prepare('DELETE FROM owner_sessions WHERE session_hash <> ?')->execute([$hash]);
        session_regenerate_id(true);
        $newHash = hash('sha256', session_id());
        db()->prepare('UPDATE owner_sessions SET session_hash = ? WHERE session_hash = ?')->execute([$newHash, $hash]);
        $_SESSION['session_hash'] = $newHash;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        log_activity('security.password_change');
        json_response(['message' => 'Password changed. Other active sessions have been revoked.']);
    }

    if ($action === 'admin-recovery-email' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        $body = read_json_body();
        $email = trim(is_string($body['email'] ?? null) ? $body['email'] : '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'Enter a valid recovery email address.'], 422);
        save_setting('security', array_merge(setting('security', []), ['pendingRecoveryEmail' => $email]));
        issue_mail_token($email, 'verify_email');
        json_response(['message' => 'Verification email sent. Confirm the link to enable password recovery.']);
    }

    if ($action === 'recovery-verify-email' && $method === 'POST') {
        require_same_origin();
        $body = read_json_body();
        $token = is_string($body['token'] ?? null) ? $body['token'] : '';
        $hash = hash('sha256', $token);
        $pdo = db();
        $pdo->beginTransaction();
        $query = $pdo->prepare("SELECT * FROM recovery_tokens WHERE token_hash = ? AND purpose = 'verify_email' AND consumed_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE");
        $query->execute([$hash]);
        $row = $query->fetch();
        $security = setting('security', []);
        $email = $security['pendingRecoveryEmail'] ?? '';
        if (!$row || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $pdo->rollBack();
            json_response(['error' => 'The verification link is invalid or expired.'], 400);
        }
        $pdo->prepare('UPDATE owners SET email = ?, email_verified_at = UTC_TIMESTAMP() WHERE id = 1')->execute([$email]);
        $pdo->prepare('UPDATE recovery_tokens SET consumed_at = UTC_TIMESTAMP() WHERE token_hash = ?')->execute([$hash]);
        unset($security['pendingRecoveryEmail']);
        $security['recoveryEmail'] = $email;
        save_setting('security', $security);
        $pdo->prepare('INSERT INTO admin_activity (owner_id, action, detail, ip_address) VALUES (1, ?, ?, ?)')
            ->execute(['security.recovery_email_verified', json_encode(new stdClass()), client_ip()]);
        $pdo->commit();
        json_response(['message' => 'Recovery email verified.']);
    }

    if ($action === 'recovery-request' && $method === 'POST') {
        require_same_origin();
        $body = read_json_body();
        $email = trim(is_string($body['email'] ?? null) ? $body['email'] : '');
        $ip = client_ip();
        $query = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE");
        $query->execute([$ip]);
        if ((int)$query->fetchColumn() >= 8) json_response(['error' => 'Too many requests. Wait and try again.'], 429);
        db()->prepare('INSERT INTO login_attempts (ip_address, was_successful) VALUES (?, 0)')->execute([$ip]);
        $owner = db()->query('SELECT email, email_verified_at FROM owners WHERE id = 1')->fetch();
        if ($owner && $owner['email_verified_at'] && hash_equals((string)$owner['email'], $email)) issue_mail_token($email, 'password_reset');
        json_response(['message' => 'If that verified recovery address is registered, a reset link has been sent.']);
    }

    if ($action === 'recovery-reset' && $method === 'POST') {
        require_same_origin();
        $body = read_json_body();
        $token = is_string($body['token'] ?? null) ? $body['token'] : '';
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        if (strlen($password) < 12 || strlen($password) > 1024) json_response(['error' => 'Use a password between 12 and 1024 characters.'], 422);
        $hash = hash('sha256', $token);
        $pdo = db();
        $pdo->beginTransaction();
        $query = $pdo->prepare("SELECT token_hash FROM recovery_tokens WHERE token_hash = ? AND purpose = 'password_reset' AND consumed_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE");
        $query->execute([$hash]);
        if (!$query->fetch()) {
            $pdo->rollBack();
            json_response(['error' => 'The reset link is invalid or expired.'], 400);
        }
        $pdo->prepare('UPDATE owners SET password_hash = ? WHERE id = 1')->execute([password_hash($password, PASSWORD_BCRYPT, ['cost' => 12])]);
        $pdo->prepare("UPDATE recovery_tokens SET consumed_at = UTC_TIMESTAMP() WHERE token_hash = ?")->execute([$hash]);
        $pdo->exec("UPDATE owner_sessions SET revoked_at = UTC_TIMESTAMP() WHERE revoked_at IS NULL");
        $pdo->prepare('INSERT INTO admin_activity (owner_id, action, detail, ip_address) VALUES (1, ?, ?, ?)')
            ->execute(['security.password_reset', json_encode(new stdClass()), client_ip()]);
        $pdo->commit();
        json_response(['message' => 'Password reset. Sign in with your new password.']);
    }

    if ($action === 'admin-sessions' && $method === 'GET') {
        require_owner();
        $rows = db()->query('SELECT session_hash, ip_address, user_agent, created_at, last_seen_at, expires_at, revoked_at FROM owner_sessions ORDER BY created_at DESC LIMIT 100')->fetchAll();
        foreach ($rows as &$row) {
            $row['current'] = hash_equals((string)$_SESSION['session_hash'], (string)$row['session_hash']);
            $row['sessionHash'] = $row['session_hash'];
            unset($row['session_hash']);
        }
        json_response(['sessions' => $rows]);
    }

    if ($action === 'admin-revoke-session' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        $body = read_json_body();
        $target = is_string($body['sessionHash'] ?? null) ? $body['sessionHash'] : '';
        if (!preg_match('/^[a-f0-9]{64}$/', $target)) json_response(['error' => 'Invalid session identifier.'], 422);
        db()->prepare('UPDATE owner_sessions SET revoked_at = UTC_TIMESTAMP() WHERE session_hash = ? AND owner_id = 1')->execute([$target]);
        log_activity('security.session_revoked');
        json_response(['message' => 'Session revoked. Sign out and sign in again to refresh the list.']);
    }

    if ($action === 'admin-attempts' && $method === 'GET') {
        require_owner();
        $rows = db()->query('SELECT ip_address, attempted_at, was_successful FROM login_attempts ORDER BY attempted_at DESC LIMIT 100')->fetchAll();
        json_response(['attempts' => $rows]);
    }

    if ($action === 'admin-activity' && $method === 'GET') {
        require_owner();
        $rows = db()->query('SELECT action, detail, ip_address, created_at FROM admin_activity ORDER BY created_at DESC LIMIT 100')->fetchAll();
        foreach ($rows as &$row) $row['detail'] = json_decode((string)$row['detail'], true);
        json_response(['activity' => $rows]);
    }

    if ($action === 'admin-backup' && $method === 'GET') {
        require_owner();
        $settings = [];
        foreach (json_setting_keys() as $key) {
            if ($key === 'security') {
                $settings[$key] = ['sessionMinutes' => setting('security', [])['sessionMinutes'] ?? 480];
            } else {
                $settings[$key] = setting($key, []);
            }
        }
        $files = db()->query('SELECT id, storage_name, original_name, media_kind, mime_type, byte_size, status, published_at FROM media_files ORDER BY created_at')->fetchAll();
        $totalBytes = 0;
        foreach ($files as &$file) {
            $location = storage_directory() . DIRECTORY_SEPARATOR . $file['storage_name'];
            $contents = is_file($location) ? file_get_contents($location) : false;
            if ($contents === false) json_response(['error' => 'A saved media file is missing; the backup was not created.'], 409);
            $totalBytes += strlen($contents);
            if ($totalBytes > 25 * 1024 * 1024) json_response(['error' => 'Media exceeds the 25 MB backup limit. Remove older drafts or export them separately.'], 413);
            $file['contents'] = base64_encode($contents);
        }
        log_activity('backup.export');
        db()->exec("INSERT INTO backup_history (operation, status) VALUES ('export', 'success')");
        $managedSettings = db()->query('SELECT setting_key FROM site_settings WHERE owner_updated = 1')->fetchAll(PDO::FETCH_COLUMN);
        $backup = ['format' => 'mubtasim-portfolio-backup-v1', 'createdAt' => gmdate(DATE_ATOM), 'settings' => $settings, 'managed' => $managedSettings, 'media' => $files];
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="mubtasim-portfolio-backup-' . gmdate('Ymd-His') . '.json.gz"');
        header('Cache-Control: no-store');
        echo gzencode(json_encode($backup, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), 6);
        exit;
    }

    if ($action === 'admin-restore' && $method === 'POST') {
        require_owner();
        require_same_origin();
        require_csrf();
        if (!isset($_FILES['backup']) || $_FILES['backup']['error'] !== UPLOAD_ERR_OK || $_FILES['backup']['size'] > 200 * 1024 * 1024) {
            json_response(['error' => 'Choose a valid backup file no larger than 200 MB.'], 400);
        }
        $confirmation = (string)($_POST['confirmation'] ?? '');
        if ($confirmation !== 'RESTORE MUBTASIM FUAD') json_response(['error' => 'Type RESTORE MUBTASIM FUAD to confirm the restore.'], 422);
        $raw = file_get_contents($_FILES['backup']['tmp_name']);
        $decoded = @gzdecode($raw ?: '', 128 * 1024 * 1024);
        try {
            $backup = json_decode($decoded === false ? '' : $decoded, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            json_response(['error' => 'The backup file is invalid.'], 422);
        }
        if (!is_array($backup) || ($backup['format'] ?? '') !== 'mubtasim-portfolio-backup-v1' || !is_array($backup['settings'] ?? null) || !is_array($backup['managed'] ?? null) || !is_array($backup['media'] ?? null)) {
            json_response(['error' => 'The backup format is not supported.'], 422);
        }
        foreach (json_setting_keys() as $requiredKey) {
            if (!array_key_exists($requiredKey, $backup['settings'])) json_response(['error' => 'The backup does not contain all portfolio settings.'], 422);
        }
        foreach ($backup['managed'] as $managedKey) {
            if (!is_string($managedKey) || !in_array($managedKey, json_setting_keys(), true)) json_response(['error' => 'Backup contains invalid managed-settings metadata.'], 422);
        }
        $preparedFiles = [];
        $seenMediaIds = [];
        $totalBytes = 0;
        $publishedVoiceCount = 0;
        foreach ($backup['media'] as $file) {
            if (!is_array($file) || !preg_match('/^[a-f0-9-]{36}$/i', (string)($file['id'] ?? '')) || !in_array($file['media_kind'] ?? '', ['photo', 'cv', 'voice'], true)) {
                json_response(['error' => 'Backup contains invalid media metadata.'], 422);
            }
            if (isset($seenMediaIds[$file['id']])) json_response(['error' => 'Backup contains duplicate media identifiers.'], 422);
            $seenMediaIds[$file['id']] = true;
            if (!is_string($file['contents'] ?? null) || !is_string($file['mime_type'] ?? null) || !is_string($file['original_name'] ?? null)
                || !in_array($file['status'] ?? '', ['draft', 'published'], true) || !is_numeric($file['byte_size'] ?? null)
                || (($file['media_kind'] !== 'voice') && $file['status'] !== 'published')
                || (isset($file['published_at']) && !is_string($file['published_at']))) {
                json_response(['error' => 'Backup is missing media contents or status metadata.'], 422);
            }
            if ($file['media_kind'] === 'voice' && $file['status'] === 'published') $publishedVoiceCount++;
            $contents = base64_decode((string)$file['contents'], true);
            if ($contents === false || strlen($contents) !== (int)$file['byte_size'] || strlen($contents) > MAX_CV_BYTES) {
                json_response(['error' => 'Backup contains a corrupt or oversized media file.'], 422);
            }
            $totalBytes += strlen($contents);
            if ($totalBytes > 25 * 1024 * 1024) json_response(['error' => 'Backup media exceeds the 25 MB restore limit.'], 413);
            $kind = $file['media_kind'];
            $mime = (string)$file['mime_type'];
            $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
            $valid = $kind === 'cv'
                ? $mime === 'application/pdf' && str_starts_with($contents, '%PDF-')
                : ($kind === 'photo'
                    ? in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && $detectedMime === $mime
                    : match ($mime) {
                        'audio/mpeg' => str_starts_with($contents, 'ID3') || (strlen($contents) > 2 && ord($contents[0]) === 0xff && (ord($contents[1]) & 0xe0) === 0xe0),
                        'audio/wav' => strlen($contents) >= 12 && substr($contents, 0, 4) === 'RIFF' && substr($contents, 8, 4) === 'WAVE',
                        'audio/ogg' => str_starts_with($contents, 'OggS'),
                        'audio/mp4' => strlen($contents) >= 12 && substr($contents, 4, 4) === 'ftyp',
                        default => false,
                    });
            if (!$valid) json_response(['error' => 'Backup media does not match the allowed file type.'], 422);
            $extensions = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a'];
            if (!isset($extensions[$file['mime_type']])) json_response(['error' => 'Backup contains an unsupported media type.'], 422);
            $name = new_uuid() . '.' . $extensions[$file['mime_type']];
            $preparedFiles[] = ['row' => $file, 'name' => $name, 'bytes' => $contents];
        }
        if ($publishedVoiceCount > 1) json_response(['error' => 'Backup contains multiple published voice introductions.'], 422);
        foreach ($backup['settings'] as $key => $value) {
            if (!validate_setting((string)$key, $value)) json_response(['error' => 'Backup contains invalid settings.'], 422);
        }
        $backupMedia = [];
        foreach ($preparedFiles as $entry) $backupMedia[$entry['row']['id']] = $entry['row']['media_kind'];
        $backupProfile = $backup['settings']['profile'] ?? [];
        $backupCv = $backup['settings']['cv'] ?? [];
        if (
            (!empty($backupProfile['photoId']) && ($backupMedia[$backupProfile['photoId']] ?? null) !== 'photo')
            || (!empty($backupCv['fileId']) && ($backupMedia[$backupCv['fileId']] ?? null) !== 'cv')
        ) {
            json_response(['error' => 'Backup settings refer to a missing media file.'], 422);
        }
        $pdo = db();
        $oldFiles = $pdo->query('SELECT id, storage_name FROM media_files')->fetchAll();
        $pdo->beginTransaction();
        try {
            foreach ($backup['settings'] as $key => $value) {
                if ($key === 'security') $value = array_merge(setting('security', []), $value);
                save_setting((string)$key, $value, in_array($key, $backup['managed'], true));
            }
            $pdo->exec('DELETE FROM media_files');
            foreach ($preparedFiles as $entry) {
                $path = storage_directory() . DIRECTORY_SEPARATOR . $entry['name'];
                if (file_put_contents($path, $entry['bytes'], LOCK_EX) === false) throw new RuntimeException('Backup media could not be restored.');
                chmod($path, 0600);
                $row = $entry['row'];
                $pdo->prepare(
                    'INSERT INTO media_files (id, storage_name, original_name, media_kind, mime_type, byte_size, status, published_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$row['id'], $entry['name'], substr((string)$row['original_name'], 0, 180), $row['media_kind'], $row['mime_type'], (int)$row['byte_size'], $row['status'] === 'published' ? 'published' : 'draft', $row['published_at']]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
        log_activity('backup.restore', ['createdAt' => $backup['createdAt'] ?? null]);
        db()->exec("INSERT INTO backup_history (operation, status) VALUES ('restore', 'success')");
        json_response(['message' => 'Backup restored. Owner credentials and recovery settings were not changed.']);
    }

    if ($action === 'admin-backup-status' && $method === 'GET') {
        require_owner();
        $rows = db()->query('SELECT operation, status, created_at FROM backup_history ORDER BY created_at DESC LIMIT 10')->fetchAll();
        json_response(['history' => $rows]);
    }

    json_response(['error' => 'Not found.'], 404);
} catch (Throwable $error) {
    error_log('Portfolio API error: ' . $error->getMessage());
    json_response(['error' => 'The request could not be completed. Check server configuration and try again.'], 500);
}

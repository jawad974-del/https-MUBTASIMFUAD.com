<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$password = getenv('OWNER_PASSWORD');
$email = getenv('OWNER_EMAIL') ?: null;
if (!is_string($password) || strlen($password) < 12 || strlen($password) > 1024) {
    fwrite(STDERR, "Set OWNER_PASSWORD to a unique password with at least 12 characters.\n");
    exit(1);
}
if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "OWNER_EMAIL must be a valid email address.\n");
    exit(1);
}

try {
    $existing = db()->query('SELECT id FROM owners WHERE id = 1')->fetchColumn();
    if ($existing !== false) {
        fwrite(STDERR, "The sole owner account already exists; this script never creates or replaces accounts.\n");
        exit(1);
    }
    $statement = db()->prepare('INSERT INTO owners (id, username, email, password_hash) VALUES (1, ?, ?, ?)');
    $statement->execute([
        OWNER_USERNAME,
        $email,
        password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
    ]);
    fwrite(STDOUT, "Created the sole owner account for " . OWNER_NAME . ".\n");
} catch (Throwable $error) {
    fwrite(STDERR, "Owner setup failed: " . $error->getMessage() . "\n");
    exit(1);
}

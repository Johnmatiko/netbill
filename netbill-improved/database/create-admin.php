<?php
// CLI only:  php database/create-admin.php admin@example.com
if (PHP_SAPI !== 'cli') exit('CLI only');
define('NB_NO_SESSION', true);
require __DIR__ . '/../config/app.php';
$email = $argv[1] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) exit("Usage: php database/create-admin.php admin@example.com\n");
fwrite(STDOUT, 'Password (min 12 chars): ');
system('stty -echo 2>/dev/null'); $pw = trim(fgets(STDIN)); system('stty echo 2>/dev/null'); echo "\n";
if (strlen($pw) < 12) exit("Password too short.\n");
db()->prepare("INSERT INTO tenant_users (tenant_id, role, email, password_hash) VALUES (1,'SuperAdmin',?,?)
               ON DUPLICATE KEY UPDATE password_hash=VALUES(password_hash), role='SuperAdmin', is_active=1")
    ->execute([$email, password_hash($pw, PASSWORD_ARGON2ID)]);
echo "Super admin ready: $email\n";

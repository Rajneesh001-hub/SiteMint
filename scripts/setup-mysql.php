<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();

$database = $_ENV['DB_DATABASE'] ?? '';
$username = $_ENV['DB_USERNAME'] ?? '';
$password = $_ENV['DB_PASSWORD'] ?? '';

if (! preg_match('/^[A-Za-z0-9_]+$/', $database) || ! preg_match('/^[A-Za-z0-9_]+$/', $username) || $password === '') {
    fwrite(STDERR, "Set DB_DATABASE, DB_USERNAME and a nonempty DB_PASSWORD in .env first.\n");
    exit(1);
}

try {
    $root = new PDO('mysql:unix_socket=/tmp/mysql.sock;dbname=mysql;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException) {
    fwrite(STDERR, "Could not connect as passwordless MySQL root through /tmp/mysql.sock.\n");
    exit(1);
}

try {
    $root->exec("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    foreach (['localhost', '127.0.0.1'] as $host) {
        $account = $root->quote($username).'@'.$root->quote($host);
        $secret = $root->quote($password);
        $root->exec("CREATE USER IF NOT EXISTS $account IDENTIFIED BY $secret");
        $root->exec("ALTER USER $account IDENTIFIED BY $secret");
        $root->exec("GRANT ALL PRIVILEGES ON `$database`.* TO $account");
    }
    $connection = new PDO('mysql:host=127.0.0.1;port=3306;dbname='.$database.';charset=utf8mb4', $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $connection->query('SELECT 1')->fetchColumn();
    echo "MySQL database and application login are ready.\n";
} catch (PDOException) {
    fwrite(STDERR, "MySQL setup or application login failed. Check that the .env password is valid and root has account-management privileges.\n");
    exit(1);
}

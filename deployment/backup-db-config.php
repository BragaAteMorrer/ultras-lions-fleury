<?php
declare(strict_types=1);
// CLI only; never output or pass DB credentials on the shell command line.
if (PHP_SAPI !== 'cli' || $argc !== 3) { exit(2); }
umask(0077);
$root = $argv[1];
$out = $argv[2];
try {
    require $root.'/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env', 'prod');
    if (($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? '') !== 'prod') {
        throw new RuntimeException('Expected prod environment');
    }
    $url = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL');
    $p = is_string($url) ? parse_url($url) : false;
    if (!$p || !in_array($p['scheme'] ?? '', ['mysql','mariadb'], true)) {
        throw new RuntimeException('Unsupported DSN');
    }
    $db = rawurldecode(ltrim($p['path'] ?? '', '/'));
    parse_str($p['query'] ?? '', $query);
    if (!preg_match('/^[A-Za-z0-9_]+$/D', $db) || empty($p['host']) || !isset($p['user']) || isset($query['unix_socket']) || isset($query['sslmode']) || isset($query['sslca']) || isset($query['ssl_ca'])) {
        throw new RuntimeException('Unsupported database configuration');
    }
    $quote = static function (string $v): string {
        if (preg_match('/[\x00-\x1f\x7f]/', $v)) { throw new RuntimeException('Invalid option'); }
        return '"'.str_replace(['\\','"'], ['\\\\','\\"'], $v).'"';
    };
    $ini = "[client]\nprotocol=tcp\nhost=".$quote($p['host'])."\nport=".((int)($p['port'] ?? 3306))."\nuser=".$quote(rawurldecode($p['user']))."\npassword=".$quote(rawurldecode($p['pass'] ?? ''))."\n";
    $h = fopen($out, 'x');
    if (!$h || fwrite($h, $ini) !== strlen($ini) || !fclose($h)) { throw new RuntimeException('Cannot write private config'); }
    echo $db;
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot derive safe production backup configuration; review locally without exposing secrets.\n");
    exit(1);
}

<?php
declare(strict_types=1);

function inventoryDatabase(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $value = static function (string $name): ?string {
        $result = getenv($name);
        return $result === false || $result === '' ? null : $result;
    };

    $localConfig = [];
    $localConfigPath = __DIR__ . '/db.local.php';
    if (is_file($localConfigPath)) {
        $loadedConfig = require $localConfigPath;
        if (!is_array($loadedConfig)) {
            throw new RuntimeException('api/db.local.php must return a database configuration array.');
        }
        $localConfig = $loadedConfig;
    }

    $localValue = static function (string $name) use ($localConfig): ?string {
        if (!array_key_exists($name, $localConfig) || $localConfig[$name] === null) {
            return null;
        }
        $result = $localConfig[$name];
        if (!is_string($result) && !is_int($result)) {
            throw new RuntimeException("Database configuration value '{$name}' must be a string.");
        }
        $value = (string) $result;
        return $name === 'password' || $value !== '' ? $value : null;
    };

    $url = $value('DATABASE_URL') ?? $value('POSTGRES_URL') ?? $value('POSTGRES_PUBLIC_URL');
    $urlConfig = [];
    $sslMode = null;
    if ($url !== null) {
        $parts = parse_url($url);
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['postgres', 'postgresql'], true)) {
            throw new RuntimeException('DATABASE_URL must be a valid postgres:// or postgresql:// URL.');
        }
        parse_str($parts['query'] ?? '', $urlQuery);
        if (isset($urlQuery['sslmode']) && is_string($urlQuery['sslmode'])) {
            $sslMode = $urlQuery['sslmode'];
        }
        $urlConfig = [
            'host' => $parts['host'] ?? null,
            'port' => isset($parts['port']) ? (string) $parts['port'] : null,
            'database' => isset($parts['path']) ? rawurldecode(ltrim($parts['path'], '/')) : null,
            'username' => isset($parts['user']) ? rawurldecode($parts['user']) : null,
            'password' => isset($parts['pass']) ? rawurldecode($parts['pass']) : null,
        ];
    }

    $host = $value('PREMIER_DB_HOST') ?? $value('PGHOST') ?? $urlConfig['host'] ?? $localValue('host');
    $port = $value('PREMIER_DB_PORT') ?? $value('PGPORT') ?? $urlConfig['port'] ?? $localValue('port') ?? '5432';
    $database = $value('PREMIER_DB_NAME') ?? $value('PGDATABASE') ?? $urlConfig['database'] ?? $localValue('database');
    $username = $value('PREMIER_DB_USER') ?? $value('PGUSER') ?? $urlConfig['username'] ?? $localValue('username');
    $password = $value('PREMIER_DB_PASSWORD') ?? $value('PGPASSWORD') ?? $urlConfig['password'] ?? $localValue('password');

    $httpHost = (string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    $isLocalRequest = PHP_SAPI === 'cli'
        || in_array(strtolower($httpHost), ['localhost', '127.0.0.1', '::1'], true);

    if ($host === null && $isLocalRequest
        && $value('RAILWAY_ENVIRONMENT') === null && $value('RAILWAY_PROJECT_ID') === null) {
        $host = '127.0.0.1';
        $database ??= 'premier_samgyupsal';
        $username ??= 'postgres';
        $password ??= '';
    }

    if ($host === null || $port === null || $database === null || $username === null || $password === null
        || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('PostgreSQL configuration is incomplete. Set PGHOST, PGPORT, PGDATABASE, PGUSER, and PGPASSWORD or DATABASE_URL, or create api/db.local.php from api/db.local.example.php.');
    }

    $dsn = "pgsql:host={$host};port={$port};dbname={$database}";
    if ($sslMode !== null) {
        if (!in_array($sslMode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            throw new RuntimeException('DATABASE_URL contains an unsupported PostgreSQL sslmode value.');
        }
        $dsn .= ";sslmode={$sslMode}";
    }

    $connection = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}

function inventoryJsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

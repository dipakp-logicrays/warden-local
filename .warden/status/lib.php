<?php
declare(strict_types=1);

const DOCKER_SOCKET = '/var/run/docker.sock';
const DOCKER_API_VERSION = 'v1.43';

/**
 * Collects PHP runtime issues + Docker API failures across one request.
 * Rendered in a panel at the top of <main> on every page.
 */
class StatusErrorBag
{
    /** @var array<int, array{type: string, message: string, ctx: array<string, mixed>}> */
    public static array $errors = [];

    public static function add(string $type, string $message, array $ctx = []): void
    {
        self::$errors[] = ['type' => $type, 'message' => $message, 'ctx' => $ctx];
    }

    public static function hasErrors(): bool
    {
        return !empty(self::$errors);
    }
}

/**
 * Severity → label mapping. Anything not present falls back to 'unknown'.
 */
function statusErrorTypeName(int $severity): string
{
    static $map = [
        E_ERROR             => 'error',
        E_WARNING           => 'warning',
        E_NOTICE            => 'notice',
        E_DEPRECATED        => 'deprecated',
        E_USER_ERROR        => 'error',
        E_USER_WARNING      => 'warning',
        E_USER_NOTICE       => 'notice',
        E_USER_DEPRECATED   => 'deprecated',
        E_RECOVERABLE_ERROR => 'error',
        E_PARSE             => 'fatal',
        E_CORE_ERROR        => 'fatal',
        E_COMPILE_ERROR     => 'fatal',
    ];
    return $map[$severity] ?? 'unknown';
}

/**
 * Render the runtime errors panel. Returns empty string if no errors.
 */
function renderErrorPanel(): string
{
    if (!StatusErrorBag::hasErrors()) {
        return '';
    }
    $count = count(StatusErrorBag::$errors);
    $html  = '<div class="runtime-errors" role="alert">';
    $html .= '<div class="runtime-errors-head">';
    $html .= '<span class="runtime-errors-icon" aria-hidden="true">⚠</span>';
    $html .= '<div class="runtime-errors-title"><h3>Runtime issues detected</h3>';
    $html .= '<p>' . $count . ' issue' . ($count === 1 ? '' : 's') . ' captured during this page render. Each entry shows the source so you can fix it.</p>';
    $html .= '</div></div>';
    $html .= '<div class="runtime-errors-body">';
    foreach (StatusErrorBag::$errors as $err) {
        $type = (string)$err['type'];
        $loc  = '';
        if (!empty($err['ctx']['file'])) {
            $loc = (string)$err['ctx']['file'];
            if (!empty($err['ctx']['line'])) {
                $loc .= ':' . (int)$err['ctx']['line'];
            }
        }
        $extra = '';
        if (!empty($err['ctx']['endpoint'])) {
            $extra = ' · <code>' . htmlspecialchars((string)$err['ctx']['endpoint']) . '</code>';
        }
        if (!empty($err['ctx']['class'])) {
            $extra = ' · ' . htmlspecialchars((string)$err['ctx']['class']) . $extra;
        }
        $html .= '<div class="runtime-error runtime-error--' . htmlspecialchars($type) . '">';
        $html .= '<span class="runtime-error-type">' . htmlspecialchars(strtoupper($type)) . '</span>';
        $html .= '<span class="runtime-error-message">' . htmlspecialchars((string)$err['message']) . '</span>';
        if ($loc !== '') {
            $html .= '<span class="runtime-error-loc">' . htmlspecialchars($loc) . '</span>';
        }
        if ($extra !== '') {
            $html .= '<span class="runtime-error-extra">' . $extra . '</span>';
        }
        $html .= '</div>';
    }
    $html .= '</div></div>';
    return $html;
}

/**
 * Wire up PHP error / exception / shutdown handlers and start an output buffer
 * that injects the error panel into <main> if any issues were captured.
 */
function statusInitErrorHandling(): void
{
    static $initialised = false;
    if ($initialised) {
        return;
    }
    $initialised = true;

    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        StatusErrorBag::add(
            statusErrorTypeName($severity),
            $message,
            ['file' => basename($file), 'line' => $line]
        );
        return true;
    });

    set_exception_handler(static function (Throwable $e): void {
        StatusErrorBag::add('exception', $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
    });

    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
            StatusErrorBag::add('fatal', (string)$err['message'], [
                'file' => basename((string)($err['file'] ?? '')),
                'line' => (int)($err['line'] ?? 0),
            ]);
            // If output buffering already flushed, render the panel directly.
            if (ob_get_level() === 0 && StatusErrorBag::hasErrors()) {
                echo "\n" . renderErrorPanel();
            }
        }
    });

    ob_start(static function (string $output): string {
        if (!StatusErrorBag::hasErrors()) {
            return $output;
        }
        $panel = renderErrorPanel();
        if (preg_match('/<main\b[^>]*>/', $output)) {
            return preg_replace('/(<main\b[^>]*>)/', '$1' . $panel, $output, 1) ?: ($output . $panel);
        }
        return $output . $panel;
    });
}

statusInitErrorHandling();

/**
 * Warden's shared global services — these run once per host (not per project)
 * and have generic names with no project prefix. They show up alongside project
 * containers in the dashboard.
 */
const SHARED_CONTAINERS = [
    'traefik',
    'dnsmasq',
    'mailpit',
    'phpmyadmin',
    'tunnel',
];

/**
 * Project prefix from .env's WARDEN_ENV_NAME (e.g. 'm248ci', 'acme-shop').
 * Falls back to the WARDEN_ENV_NAME OS env var, then to 'warden'.
 *
 * Used to filter "project" containers in containers.php / activity.php / inspect.php.
 */
function getProjectPrefix(): string
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $env  = readWardenEnv();
    $name = $env['WARDEN_ENV_NAME'] ?? (getenv('WARDEN_ENV_NAME') ?: 'warden');
    return $cache = (string)$name;
}

/**
 * Display label for the project — by default the WARDEN_ENV_NAME but can be
 * overridden via STATUS_DASHBOARD_LABEL in .env (so e.g. 'm248ci' can show
 * as 'Cell-Israel' in the header dropdown).
 */
function getProjectLabel(): string
{
    $env = readWardenEnv();
    if (!empty($env['STATUS_DASHBOARD_LABEL'])) {
        return (string)$env['STATUS_DASHBOARD_LABEL'];
    }
    return getProjectPrefix();
}

/**
 * Traefik root domain from .env (default 'warden.test').
 * The status dashboard is published at 'status.<TRAEFIK_DOMAIN>'.
 */
function getTraefikDomain(): string
{
    $env = readWardenEnv();
    return (string)($env['TRAEFIK_DOMAIN'] ?? 'warden.test');
}

/**
 * App subdomain from .env (default 'app').
 */
function getTraefikSubdomain(): string
{
    $env = readWardenEnv();
    return (string)($env['TRAEFIK_SUBDOMAIN'] ?? 'app');
}

/**
 * Full app host: '<TRAEFIK_SUBDOMAIN>.<TRAEFIK_DOMAIN>'.
 */
function getAppHost(): string
{
    return getTraefikSubdomain() . '.' . getTraefikDomain();
}

function dockerApi(string $path): array
{
    try {
        if (!file_exists(DOCKER_SOCKET)) {
            $msg = 'Docker socket not available at ' . DOCKER_SOCKET;
            StatusErrorBag::add('docker', $msg, ['endpoint' => $path]);
            return ['error' => $msg];
        }

        $ch = curl_init();
        if ($ch === false) {
            $msg = 'Failed to initialise curl handle';
            StatusErrorBag::add('docker', $msg, ['endpoint' => $path]);
            return ['error' => $msg];
        }
        curl_setopt($ch, CURLOPT_UNIX_SOCKET_PATH, DOCKER_SOCKET);
        curl_setopt($ch, CURLOPT_URL, 'http://localhost/' . DOCKER_API_VERSION . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code >= 400) {
            $msg = sprintf('Docker API failed (HTTP %d): %s', $code, $err ?: 'unknown error');
            StatusErrorBag::add('docker', $msg, ['endpoint' => $path]);
            return ['error' => $msg];
        }

        $decoded = json_decode((string)$body, true);
        if (!is_array($decoded)) {
            $jsonErr = json_last_error_msg();
            $msg = 'Invalid JSON from Docker API: ' . $jsonErr;
            StatusErrorBag::add('docker', $msg, ['endpoint' => $path]);
            return ['error' => $msg];
        }
        return $decoded;
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', $e->getMessage(), [
            'class'    => get_class($e),
            'file'     => basename($e->getFile()),
            'line'     => $e->getLine(),
            'endpoint' => 'dockerApi(' . $path . ')',
        ]);
        return ['error' => 'Exception in dockerApi(): ' . $e->getMessage()];
    }
}

function listContainers(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $all = dockerApi('/containers/json?all=true');
    if (isset($all['error'])) {
        return $cache = ['error' => $all['error']];
    }

    $rows = [];
    foreach ($all as $c) {
        $name = ltrim($c['Names'][0] ?? '', '/');
        if (!isProjectContainer($name)) {
            continue;
        }

        $rows[] = [
            'id'      => $c['Id'] ?? '',
            'name'    => $name,
            'image'   => $c['Image'] ?? '-',
            'state'   => $c['State'] ?? 'unknown',
            'status'  => $c['Status'] ?? '-',
            'created' => (int)($c['Created'] ?? 0),
            'ports'   => formatPorts($c['Ports'] ?? []),
            'ips'     => extractIpAddresses($c['NetworkSettings']['Networks'] ?? []),
            'health'  => extractHealth($c['Status'] ?? ''),
        ];
    }

    usort($rows, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
    return $cache = $rows;
}

function isProjectContainer(string $name): bool
{
    if (str_starts_with($name, getProjectPrefix() . '-')) {
        return true;
    }
    return in_array($name, SHARED_CONTAINERS, true);
}

function formatPorts(array $ports): string
{
    $parts = [];
    foreach ($ports as $p) {
        $priv = $p['PrivatePort'] ?? null;
        $pub  = $p['PublicPort'] ?? null;
        $type = $p['Type'] ?? 'tcp';
        if ($priv === null) {
            continue;
        }
        $parts[] = $pub ? "{$pub}->{$priv}/{$type}" : "{$priv}/{$type}";
    }
    return $parts ? implode(', ', array_unique($parts)) : '-';
}

/**
 * Pulls per-network IP addresses for a container (e.g. ["myproject_default" => "172.21.0.10"]).
 * Returns "<network>:<ip>" pairs joined by newline; if only one network, just the IP.
 */
function extractIpAddresses(array $networks): string
{
    $pairs = [];
    foreach ($networks as $netName => $netConf) {
        $ip = $netConf['IPAddress'] ?? '';
        if ($ip === '') {
            continue;
        }
        $pairs[$netName] = $ip;
    }
    if (!$pairs) {
        return '-';
    }
    if (count($pairs) === 1) {
        return reset($pairs);
    }
    $out = [];
    foreach ($pairs as $net => $ip) {
        $out[] = $ip . ' (' . $net . ')';
    }
    return implode("\n", $out);
}

function extractHealth(string $status): ?string
{
    if (preg_match('/\(([^)]+)\)/', $status, $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Extract a short uptime string from Docker's status text (e.g. "Up 2 hours (healthy)" -> "2 hours").
 * Falls back to "-" for non-running states.
 */
function shortUptime(string $status, string $state): string
{
    if ($state !== 'running') {
        return '-';
    }
    if (preg_match('/^Up\s+(.+?)(?:\s+\(.*\))?$/', $status, $m)) {
        return $m[1];
    }
    return $status;
}

function stateBadge(string $state, ?string $health): string
{
    $cls = match ($state) {
        'running'    => $health === 'unhealthy' ? 'badge badge-warn' : 'badge badge-ok',
        'restarting' => 'badge badge-warn',
        'exited',
        'dead',
        'paused'     => 'badge badge-bad',
        default      => 'badge badge-mute',
    };
    $label = $state . ($health ? " ({$health})" : '');
    return '<span class="' . $cls . '">' . htmlspecialchars($label) . '</span>';
}

/**
 * HTTP GET against an internal Docker-network URL with timeout.
 * Returns ['ok' => bool, 'http' => int, 'body' => string, 'error' => ?string].
 */
function httpProbe(string $url, ?string $basicAuth = null, int $timeoutSec = 3): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeoutSec);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeoutSec);
    if ($basicAuth) {
        curl_setopt($ch, CURLOPT_USERPWD, $basicAuth);
    }
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    return [
        'ok'    => $body !== false && $code >= 200 && $code < 400,
        'http'  => $code,
        'body'  => is_string($body) ? $body : '',
        'error' => $err ?: null,
    ];
}

/**
 * PHP-FPM health: TCP-connects to php-fpm:9000 and sends a FastCGI
 * management record (FCGI_GET_VALUES, type=9). A correct response is type=10
 * (FCGI_GET_VALUES_RESULT) — that's the real protocol handshake, not just
 * a TCP port check.
 */
function checkPhpFpm(): array
{
    try {
        $errno = 0; $err = '';
        $start = microtime(true);
        $fp = @fsockopen('php-fpm', 9000, $errno, $err, 3);
        if (!$fp) {
            return ['state' => 'unreachable', 'label' => 'unreachable', 'detail' => $err ?: "errno {$errno}"];
        }
        $latencyMs = (microtime(true) - $start) * 1000;
        stream_set_timeout($fp, 2);

        // FCGI_GET_VALUES: version=1, type=9, requestId=0, contentLength=0
        fwrite($fp, "\x01\x09\x00\x00\x00\x00\x00\x00");
        $resp = (string)fread($fp, 8);
        fclose($fp);

        if (strlen($resp) < 8 || ord($resp[0]) !== 1 || ord($resp[1]) !== 10) {
            return [
                'state'  => 'warn',
                'label'  => 'TCP only',
                'detail' => sprintf('TCP open at %.0fms · no FastCGI handshake', $latencyMs),
            ];
        }

        return [
            'state'  => 'ok',
            'label'  => 'ready',
            'detail' => sprintf('FastCGI handshake · TCP %.0fms', $latencyMs),
        ];
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', 'PHP-FPM check failed: ' . $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
        return ['state' => 'unreachable', 'label' => 'check failed', 'detail' => $e->getMessage()];
    }
}

/**
 * Mailpit info — message counts and DB size.
 */
function checkMailpit(): array
{
    $r = httpProbe('http://mailpit:8025/api/v1/info');
    if (!$r['ok']) {
        return ['state' => 'unreachable', 'label' => 'unreachable', 'detail' => $r['error'] ?: 'HTTP ' . $r['http']];
    }
    $data = json_decode($r['body'], true) ?: [];
    $detail = sprintf(
        '%s · %d messages (%d unread) · DB %s',
        $data['Version'] ?? '?',
        $data['Messages'] ?? 0,
        $data['Unread'] ?? 0,
        formatBytes((int)($data['DatabaseSize'] ?? 0))
    );
    return ['state' => 'ok', 'label' => 'running', 'detail' => $detail];
}

function formatBytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB'];
    $val = $bytes / 1024;
    foreach ($units as $u) {
        if ($val < 1024) {
            return number_format($val, 1) . ' ' . $u;
        }
        $val /= 1024;
    }
    return number_format($val, 1) . ' TB';
}

/**
 * MySQL health: connect using either MYSQL_* overrides from the project .env
 * or the Warden wordpress-env defaults (wordpress/wordpress/wordpress) and
 * report key metrics.
 */
function checkMySQL(): array
{
    try {
    $env  = readWardenEnv();
    $host = $env['MYSQL_HOST']     ?? 'db';
    $user = $env['MYSQL_USER']     ?? 'wordpress';
    $pass = $env['MYSQL_PASSWORD'] ?? 'wordpress';
    $name = $env['MYSQL_DATABASE'] ?? 'wordpress';

    if (!function_exists('mysqli_connect')) {
        return ['state' => 'unreachable', 'label' => 'mysqli missing', 'detail' => 'Rebuild status image with mysqli ext'];
    }

    $mysqli = @mysqli_init();
    @mysqli_options($mysqli, MYSQLI_OPT_CONNECT_TIMEOUT, 3);
    if (!@mysqli_real_connect($mysqli, $host, $user, $pass, $name, 3306)) {
        return ['state' => 'unreachable', 'label' => 'connect failed', 'detail' => mysqli_connect_error() ?: 'unknown'];
    }
    $version = $mysqli->server_info;

    $threads = '?';
    if ($r = @$mysqli->query("SHOW STATUS LIKE 'Threads_connected'")) {
        if ($row = $r->fetch_assoc()) {
            $threads = $row['Value'] ?? '?';
        }
    }

    $uptime = '?';
    if ($r = @$mysqli->query("SHOW STATUS LIKE 'Uptime'")) {
        if ($row = $r->fetch_assoc()) {
            $uptime = formatDurationSeconds((int)($row['Value'] ?? 0));
        }
    }

    $tableCount = '?';
    if ($r = @$mysqli->query('SELECT COUNT(*) c FROM information_schema.tables WHERE table_schema = DATABASE()')) {
        if ($row = $r->fetch_assoc()) {
            $tableCount = $row['c'];
        }
    }

    $mysqli->close();

    $detail = sprintf(
        'v%s · DB %s · %s tables · %s connections · uptime %s',
        $version,
        $name,
        $tableCount,
        $threads,
        $uptime
    );
    return ['state' => 'ok', 'label' => 'connected', 'detail' => $detail];
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', 'MySQL check failed: ' . $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
        return ['state' => 'unreachable', 'label' => 'check failed', 'detail' => $e->getMessage()];
    }
}

function formatDurationSeconds(int $sec): string
{
    if ($sec < 60) return $sec . 's';
    $m = intdiv($sec, 60);
    if ($m < 60) return $m . 'm';
    $h = intdiv($m, 60);
    if ($h < 24) return $h . 'h ' . ($m % 60) . 'm';
    $d = intdiv($h, 24);
    return $d . 'd ' . ($h % 24) . 'h';
}

/**
 * Project info banner: env name and PHP version.
 */
function getProjectInfo(): array
{
    // Read the project's PHP_VERSION from the mounted Warden .env so the tile
    // reflects the php-fpm container, not the status container's own runtime
    // (the status image is FROM php:8.4-apache-bookworm).
    $wardenEnv = readWardenEnv();
    $phpVersion = $wardenEnv['PHP_VERSION'] ?? PHP_VERSION;

    return [
        'env' => getProjectPrefix(),
        'php' => $phpVersion,
    ];
}

/**
 * Fetch live CPU/Mem stats for a list of container IDs in parallel via curl_multi.
 * Returns ['<container_id>' => ['cpu_percent' => float, 'mem_used' => int, 'mem_limit' => int]].
 */
function getContainerStats(array $ids): array
{
    if (!$ids || !file_exists(DOCKER_SOCKET)) {
        return [];
    }
    try {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($ids as $id) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_UNIX_SOCKET_PATH, DOCKER_SOCKET);
            curl_setopt($ch, CURLOPT_URL, 'http://localhost/' . DOCKER_API_VERSION . '/containers/' . $id . '/stats?stream=false&one-shot=true');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            curl_multi_add_handle($mh, $ch);
            $handles[$id] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            curl_multi_select($mh, 0.1);
        } while ($running > 0);

        $out = [];
        foreach ($handles as $id => $ch) {
            $body = curl_multi_getcontent($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            $stat = json_decode((string)$body, true);
            if (!is_array($stat) || !isset($stat['cpu_stats'])) {
                continue;
            }
            try {
                $out[$id] = parseStats($stat);
            } catch (Throwable $e) {
                StatusErrorBag::add('exception', 'parseStats failed for container ' . substr($id, 0, 12) . ': ' . $e->getMessage(), [
                    'file' => basename($e->getFile()),
                    'line' => $e->getLine(),
                ]);
            }
        }
        curl_multi_close($mh);
        return $out;
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', 'getContainerStats failed: ' . $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
        return [];
    }
}

function parseStats(array $s): array
{
    $cpuDelta    = ($s['cpu_stats']['cpu_usage']['total_usage'] ?? 0) - ($s['precpu_stats']['cpu_usage']['total_usage'] ?? 0);
    $systemDelta = ($s['cpu_stats']['system_cpu_usage'] ?? 0) - ($s['precpu_stats']['system_cpu_usage'] ?? 0);
    $cpuCount    = $s['cpu_stats']['online_cpus'] ?? count($s['cpu_stats']['cpu_usage']['percpu_usage'] ?? []) ?: 1;
    $cpuPct      = ($systemDelta > 0 && $cpuDelta > 0) ? ($cpuDelta / $systemDelta) * $cpuCount * 100 : 0.0;

    $memUsage = (int)($s['memory_stats']['usage'] ?? 0);
    $cache    = (int)($s['memory_stats']['stats']['inactive_file'] ?? $s['memory_stats']['stats']['cache'] ?? 0);
    $memUsed  = max(0, $memUsage - $cache);
    $memLimit = (int)($s['memory_stats']['limit'] ?? 0);

    return ['cpu_percent' => $cpuPct, 'mem_used' => $memUsed, 'mem_limit' => $memLimit];
}

/**
 * Docker disk usage summary via /system/df.
 */
function getDiskUsage(): array
{
    $r = dockerApi('/system/df');
    if (isset($r['error'])) {
        return ['error' => $r['error']];
    }

    $imagesSize = 0;
    foreach ($r['Images'] ?? [] as $img) {
        $imagesSize += (int)($img['Size'] ?? 0);
    }
    $containersSize = 0;
    foreach ($r['Containers'] ?? [] as $c) {
        $containersSize += (int)($c['SizeRw'] ?? 0);
    }
    $volumesSize = 0;
    foreach ($r['Volumes'] ?? [] as $v) {
        $volumesSize += (int)($v['UsageData']['Size'] ?? 0);
    }
    $buildCacheSize = 0;
    foreach ($r['BuildCache'] ?? [] as $b) {
        $buildCacheSize += (int)($b['Size'] ?? 0);
    }

    return [
        'images_count'     => count($r['Images'] ?? []),
        'images_size'      => $imagesSize,
        'containers_count' => count($r['Containers'] ?? []),
        'containers_size'  => $containersSize,
        'volumes_count'    => count($r['Volumes'] ?? []),
        'volumes_size'     => $volumesSize,
        'buildcache_size'  => $buildCacheSize,
    ];
}

/**
 * List networks attached to project containers, with their containers and IPs.
 * Returns a list of networks scoped to the current project (filters out unrelated networks).
 */
function listProjectNetworks(): array
{
    $all = dockerApi('/networks');
    if (!is_array($all) || isset($all['error'])) {
        return ['error' => $all['error'] ?? 'Networks unavailable'];
    }

    $projectContainerNames = array_map(static fn(array $r): string => $r['name'], listContainers());
    $networks = [];

    foreach ($all as $n) {
        $name = (string)($n['Name'] ?? '');
        $detail = dockerApi('/networks/' . urlencode((string)($n['Id'] ?? '')));
        if (!is_array($detail) || isset($detail['error'])) {
            continue;
        }
        $attached = [];
        foreach (($detail['Containers'] ?? []) as $cid => $c) {
            $cname = ltrim((string)($c['Name'] ?? ''), '/');
            if (!isProjectContainer($cname)) {
                continue;
            }
            $attached[] = [
                'name' => $cname,
                'id'   => substr((string)$cid, 0, 12),
                'ipv4' => (string)($c['IPv4Address'] ?? ''),
                'mac'  => (string)($c['MacAddress'] ?? ''),
            ];
        }
        // Skip networks that have no project containers (warden's user-defined networks
        // can include shared bits like the system bridge).
        if (!$attached && !str_contains($name, getProjectPrefix())) {
            continue;
        }
        usort($attached, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        $ipam = $detail['IPAM']['Config'][0] ?? [];
        $networks[] = [
            'id'       => substr((string)($detail['Id'] ?? ''), 0, 12),
            'name'     => $name,
            'driver'   => (string)($detail['Driver'] ?? '?'),
            'scope'    => (string)($detail['Scope']  ?? '?'),
            'subnet'   => (string)($ipam['Subnet']   ?? ''),
            'gateway'  => (string)($ipam['Gateway']  ?? ''),
            'internal' => !empty($detail['Internal']),
            'attached' => $attached,
        ];
    }
    usort($networks, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
    return $networks;
}

/**
 * List all named Docker volumes with usage data (when available via /system/df).
 * Project volumes (those starting with the project prefix) are flagged.
 */
function listVolumes(): array
{
    $df = dockerApi('/system/df');
    if (!is_array($df) || isset($df['error'])) {
        return ['error' => $df['error'] ?? 'Volumes unavailable'];
    }
    $volumes = [];
    foreach (($df['Volumes'] ?? []) as $v) {
        $name = (string)($v['Name'] ?? '');
        if ($name === '') {
            continue;
        }
        $isProject = isProjectContainer($name) || str_contains($name, getProjectPrefix());
        $volumes[] = [
            'name'         => $name,
            'driver'       => (string)($v['Driver'] ?? '?'),
            'mountpoint'   => (string)($v['Mountpoint'] ?? ''),
            'size'         => (int)($v['UsageData']['Size']     ?? 0),
            'ref_count'    => (int)($v['UsageData']['RefCount'] ?? 0),
            'created_at'   => (string)($v['CreatedAt']   ?? ''),
            'is_project'   => $isProject,
            'labels'       => $v['Labels'] ?? [],
        ];
    }
    usort($volumes, static function (array $a, array $b): int {
        if ($a['is_project'] !== $b['is_project']) {
            return $a['is_project'] ? -1 : 1;
        }
        return $b['size'] <=> $a['size'];
    });
    return $volumes;
}

/**
 * Read the Warden .env file from the host project root (mounted RO at /host).
 * Returns flat key=>value, with values dequoted.
 */
function readWardenEnv(): array
{
    $path = '/host/.env';
    if (!is_readable($path)) {
        return [];
    }
    try {
        $vars = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            StatusErrorBag::add('warden', 'Failed to read Warden .env at ' . $path);
            return [];
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
                continue;
            }
            $value = trim($m[2]);
            if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }
            $vars[$m[1]] = $value;
        }
        return $vars;
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', 'Failed to parse Warden .env: ' . $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
        return [];
    }
}

/**
 * Distill Warden .env into a presentation-friendly structure with grouped capabilities.
 */
function summarizeWardenEnv(array $env): array
{
    $bool = static fn(?string $v): bool => $v !== null
        && in_array(strtolower($v), ['1', 'true', 'on', 'yes'], true);
    return [
        'name'    => $env['WARDEN_ENV_NAME']       ?? '?',
        'type'    => $env['WARDEN_ENV_TYPE']       ?? '?',
        'domain'  => $env['TRAEFIK_DOMAIN']        ?? '?',
        'tls'     => $bool($env['TRAEFIK_TLS_RESOLVER'] ?? null) || $bool($env['WARDEN_TLS_ENABLED'] ?? null),
        'php'     => $env['PHP_VERSION']           ?? null,
        'node'    => $env['NODE_VERSION']          ?? null,
        'composer'=> $env['COMPOSER_VERSION']      ?? null,
        'db_dist' => $env['DB_DISTRIBUTION']       ?? 'mariadb',
        'db_ver'  => $env['MARIADB_VERSION'] ?? $env['MYSQL_VERSION'] ?? null,
        'redis'   => $env['REDIS_VERSION']         ?? null,
        'opensearch' => $env['OPENSEARCH_VERSION'] ?? $env['ELASTICSEARCH_VERSION'] ?? null,
        'rabbitmq'=> $env['RABBITMQ_VERSION']      ?? null,
        'varnish' => $bool($env['WARDEN_VARNISH']  ?? null),
        'blackfire' => $bool($env['WARDEN_BLACKFIRE'] ?? null),
        'splitdb' => $bool($env['WARDEN_SPLIT_DB'] ?? null),
        'magepack'=> $bool($env['WARDEN_MAGEPACK'] ?? null),
        'allure'  => $bool($env['WARDEN_ALLURE']   ?? null),
        'tunnel'  => $bool($env['WARDEN_TUNNEL']   ?? null),
    ];
}

/**
 * List all images known to the daemon, with size and tags.
 */
function listImages(): array
{
    $all = dockerApi('/images/json?all=false');
    if (!is_array($all) || isset($all['error'])) {
        return ['error' => $all['error'] ?? 'Images unavailable'];
    }
    $images = [];
    foreach ($all as $img) {
        $tags = $img['RepoTags'] ?? [];
        if (!$tags) {
            $tags = ['<none>:<none>'];
        }
        $images[] = [
            'id'       => substr((string)($img['Id'] ?? ''), 7, 12), // strip "sha256:"
            'tags'     => array_values(array_filter($tags, static fn($t) => $t !== '<none>:<none>' || count($tags) === 1)),
            'size'     => (int)($img['Size']          ?? 0),
            'shared'   => (int)($img['SharedSize']    ?? 0),
            'created'  => (int)($img['Created']       ?? 0),
            'containers' => (int)($img['Containers']  ?? -1),
        ];
    }
    usort($images, static fn(array $a, array $b): int => $b['size'] <=> $a['size']);
    return $images;
}

/**
 * Running processes inside a container via /containers/{id}/top.
 * Returns ['titles' => ['UID','PID',...], 'processes' => [['root','1',...], ...]] or ['error' => msg].
 * Works only on running containers; non-running ones get an error.
 */
function getContainerTop(string $id): array
{
    if ($id === '') {
        return ['error' => 'Empty container id'];
    }
    $r = dockerApi('/containers/' . $id . '/top');
    if (!is_array($r) || isset($r['error'])) {
        return ['error' => $r['error'] ?? 'Container not running or top unavailable'];
    }
    return [
        'titles'    => $r['Titles']    ?? [],
        'processes' => $r['Processes'] ?? [],
    ];
}

/**
 * Engine version + OS + kernel from Docker's /version endpoint.
 * Returns ['engine' => '29.4.2', 'api' => '1.43', 'os' => 'linux', ...] or ['error' => msg].
 */
function getDockerVersion(): array
{
    $r = dockerApi('/version');
    if (isset($r['error'])) {
        return ['error' => $r['error']];
    }
    return [
        'engine' => (string)($r['Version'] ?? '?'),
        'api'    => (string)($r['ApiVersion'] ?? '?'),
        'os'     => (string)($r['Os'] ?? '?'),
        'arch'   => (string)($r['Arch'] ?? '?'),
        'kernel' => (string)($r['KernelVersion'] ?? '?'),
    ];
}

/**
 * Docker daemon info (`docker info`): host capacity, storage driver, plugin set, etc.
 * Returns a flat array of useful fields or ['error' => msg].
 */
function getDockerInfo(): array
{
    $r = dockerApi('/info');
    if (!is_array($r) || isset($r['error'])) {
        return ['error' => $r['error'] ?? 'Docker /info unavailable'];
    }
    return [
        'containers'         => (int)($r['Containers']         ?? 0),
        'containers_running' => (int)($r['ContainersRunning']  ?? 0),
        'containers_stopped' => (int)($r['ContainersStopped']  ?? 0),
        'images'             => (int)($r['Images']             ?? 0),
        'cpus'               => (int)($r['NCPU']               ?? 0),
        'memory_total'       => (int)($r['MemTotal']           ?? 0),
        'storage_driver'     => (string)($r['Driver']          ?? '?'),
        'logging_driver'     => (string)($r['LoggingDriver']   ?? '?'),
        'cgroup_driver'      => (string)($r['CgroupDriver']    ?? '?'),
        'kernel'             => (string)($r['KernelVersion']   ?? '?'),
        'os'                 => (string)($r['OperatingSystem'] ?? '?'),
        'architecture'       => (string)($r['Architecture']    ?? '?'),
        'server_version'     => (string)($r['ServerVersion']   ?? '?'),
        'name'               => (string)($r['Name']            ?? '?'),
    ];
}

/**
 * Pull Docker Compose version off a project container label.
 * Compose stamps com.docker.compose.version on every container it launches.
 */
function getComposeVersion(): ?string
{
    $filters = json_encode(['label' => ['com.docker.compose.version']]);
    $list = dockerApi('/containers/json?all=true&filters=' . urlencode((string)$filters));
    if (!is_array($list) || isset($list['error'])) {
        return null;
    }
    foreach ($list as $c) {
        $v = $c['Labels']['com.docker.compose.version'] ?? null;
        if ($v) {
            return (string)$v;
        }
    }
    return null;
}

function healthBadge(string $state): string
{
    $cls = match ($state) {
        'ok'    => 'badge badge-ok',
        'warn'  => 'badge badge-warn',
        'bad', 'unreachable' => 'badge badge-bad',
        default => 'badge badge-mute',
    };
    return $cls;
}

/**
 * Full container inspect via /containers/{id}/json. Returns null on failure.
 */
function getContainerDetails(string $id): ?array
{
    if ($id === '') {
        return null;
    }
    $info = dockerApi('/containers/' . $id . '/json');
    if (!is_array($info) || isset($info['error'])) {
        return null;
    }
    return $info;
}

/**
 * Mask values whose key suggests a secret (KEY/PASSWORD/SECRET/TOKEN/AUTH).
 */
function maskSensitiveEnv(string $key, string $value): string
{
    $needles = ['PASSWORD', 'SECRET', 'TOKEN', 'AUTH'];
    foreach ($needles as $needle) {
        if (stripos($key, $needle) !== false) {
            return $value === '' ? '' : str_repeat('•', 8);
        }
    }
    if (preg_match('/(^|_)KEY($|_)/i', $key) && stripos($key, 'KEYBOARD') === false) {
        return $value === '' ? '' : str_repeat('•', 8);
    }
    return $value;
}

/**
 * Format a Docker ISO timestamp into local readable form. "0001-01-01T00:00:00Z" → "-".
 */
function formatDockerTime(?string $iso): string
{
    if (!$iso || str_starts_with((string)$iso, '0001-')) {
        return '-';
    }
    $ts = strtotime($iso);
    return $ts ? date('Y-m-d H:i:s', $ts) : $iso;
}

/**
 * Fetch container logs (stdout+stderr) with timestamps.
 *  - mode=tail  → last $count lines (Docker's native tail param).
 *  - mode=head  → first $count lines from the very start of the stream.
 *    Docker has no head endpoint, so we fetch all logs and slice; cheap for dev
 *    containers but capped via the curl timeout.
 *
 * Returns ['frames' => [['stream' => 'stdout|stderr', 'line' => string], ...]] or ['error' => msg].
 */
function getContainerLogs(string $id, int $count = 200, string $mode = 'tail'): array
{
    if ($id === '' || !file_exists(DOCKER_SOCKET)) {
        return ['error' => 'Docker socket unavailable'];
    }
    $count = max(1, min($count, 10000));
    $mode  = in_array($mode, ['tail', 'head'], true) ? $mode : 'tail';
    $tailParam = $mode === 'head' ? 'all' : (string)$count;

    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_UNIX_SOCKET_PATH, DOCKER_SOCKET);
        curl_setopt($ch, CURLOPT_URL, sprintf(
            'http://localhost/%s/containers/%s/logs?stdout=true&stderr=true&timestamps=true&tail=%s',
            DOCKER_API_VERSION,
            urlencode($id),
            urlencode($tailParam)
        ));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code >= 400) {
            $msg = sprintf('Docker logs API failed (HTTP %d): %s', $code, $err ?: 'unknown');
            StatusErrorBag::add('docker', $msg, ['endpoint' => '/containers/' . substr($id, 0, 12) . '/logs']);
            return ['error' => $msg];
        }

        $frames = parseDockerLogStream((string)$body);
        if ($mode === 'head' && count($frames) > $count) {
            $frames = array_slice($frames, 0, $count);
        }
        return ['frames' => $frames, 'mode' => $mode];
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', 'getContainerLogs failed: ' . $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
        return ['error' => 'Exception fetching logs: ' . $e->getMessage()];
    }
}

/**
 * Fetch recent Docker container events (start/stop/health changes) for project containers.
 * Pulls from the /events endpoint with since/until window so it returns historical data
 * and closes the connection (no streaming).
 *
 * Filters out chatty exec_* events that fire on every healthcheck.
 */
function getRecentDockerEvents(int $minutes = 60, int $limit = 30, string $filter = 'lifecycle', string $containerFilter = ''): array
{
    if (!file_exists(DOCKER_SOCKET)) {
        return ['error' => 'Docker socket unavailable'];
    }
    $filter  = in_array($filter, ['lifecycle', 'all'], true) ? $filter : 'lifecycle';
    $until   = time();
    $since   = $until - max(60, $minutes * 60);
    $filters = json_encode(['type' => ['container']]);

    try {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_UNIX_SOCKET_PATH, DOCKER_SOCKET);
        curl_setopt($ch, CURLOPT_URL, sprintf(
            'http://localhost/%s/events?since=%d&until=%d&filters=%s',
            DOCKER_API_VERSION,
            $since,
            $until,
            urlencode((string)$filters)
        ));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code >= 400) {
            $msg = sprintf('Docker events API failed (HTTP %d): %s', $code, $err ?: 'unknown');
            StatusErrorBag::add('docker', $msg, ['endpoint' => '/events']);
            return ['error' => $msg];
        }
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', 'getRecentDockerEvents failed: ' . $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
        return ['error' => 'Exception fetching events: ' . $e->getMessage()];
    }

    $events = [];
    $totalSeen = 0;
    $filteredOut = 0;
    $lifecycleActions = [
        'create', 'start', 'stop', 'kill', 'die', 'restart',
        'pause', 'unpause', 'destroy', 'rename', 'oom',
    ];
    foreach (preg_split('/\r?\n/', trim((string)$body)) as $line) {
        if ($line === '') {
            continue;
        }
        $e = json_decode($line, true);
        if (!is_array($e)) {
            continue;
        }
        $name = (string)($e['Actor']['Attributes']['name'] ?? '');
        if (!isProjectContainer($name)) {
            continue;
        }
        if ($containerFilter !== '' && $name !== $containerFilter) {
            continue;
        }
        $totalSeen++;
        $action  = (string)($e['Action'] ?? '?');
        $isHealth = str_starts_with($action, 'health_status');
        $isLifecycle = $isHealth || in_array($action, $lifecycleActions, true);

        if ($filter === 'lifecycle' && !$isLifecycle) {
            $filteredOut++;
            continue;
        }

        // Categorize for visual styling
        if ($isLifecycle) {
            $category = 'lifecycle';
        } elseif (str_starts_with($action, 'exec_')) {
            $category = 'exec';
        } elseif ($action === 'top') {
            $category = 'top';
        } else {
            $category = 'other';
        }

        $events[] = [
            'time'      => (int)($e['time'] ?? 0),
            'action'    => $action,
            'name'      => $name,
            'image'     => (string)($e['Actor']['Attributes']['image'] ?? ''),
            'id'        => substr((string)($e['Actor']['ID'] ?? ''), 0, 12),
            'exit_code' => $e['Actor']['Attributes']['exitCode'] ?? null,
            'category'  => $category,
        ];
    }
    $events = array_reverse($events);
    if (count($events) > $limit) {
        $events = array_slice($events, 0, $limit);
    }
    return [
        'events'        => $events,
        'total_seen'    => $totalSeen,
        'filtered_out'  => $filteredOut,
        'filter'        => $filter,
    ];
}

/**
 * Map a Docker event action to one of: ok | bad | warn | mute.
 * Used to choose the badge color for the event row.
 */
function eventActionState(string $action): string
{
    $action = strtolower($action);
    if (str_contains($action, 'health_status: healthy')) return 'ok';
    if (str_contains($action, 'health_status: unhealthy')) return 'bad';
    if (in_array($action, ['start', 'restart', 'unpause'], true))   return 'ok';
    if (in_array($action, ['die', 'kill', 'oom', 'destroy'], true)) return 'bad';
    if (in_array($action, ['stop', 'pause', 'rename'], true))       return 'warn';
    return 'mute';
}

/**
 * Human-readable "X ago" — keeps event timeline scannable without absolute timestamps.
 */
function timeAgo(int $ts): string
{
    if ($ts <= 0) return '-';
    $diff = max(0, time() - $ts);
    if ($diff < 5)      return 'just now';
    if ($diff < 60)     return $diff . 's ago';
    if ($diff < 3600)   return intdiv($diff, 60) . 'm ago';
    if ($diff < 86400)  return intdiv($diff, 3600) . 'h ago';
    return intdiv($diff, 86400) . 'd ago';
}

/**
 * Decode Docker's multiplexed log stream framing.
 * Frame: 1 byte stream (1=stdout, 2=stderr), 3 zero bytes, 4 bytes BE size, payload.
 * Falls back to plain split when the container was started with TTY (no framing).
 */
function parseDockerLogStream(string $raw): array
{
    try {
        $frames = [];
        $len = strlen($raw);
        if ($len === 0) {
            return $frames;
        }

        $multiplexed = $len >= 8
            && in_array(ord($raw[0]), [0, 1, 2], true)
            && ord($raw[1]) === 0 && ord($raw[2]) === 0 && ord($raw[3]) === 0;

        if (!$multiplexed) {
            foreach (preg_split('/\r?\n/', rtrim($raw, "\r\n")) as $line) {
                if ($line === '') continue;
                $frames[] = ['stream' => 'stdout', 'line' => $line];
            }
            return $frames;
        }

        $offset = 0;
        while ($offset + 8 <= $len) {
            $streamType = ord($raw[$offset]);
            if ($streamType !== 1 && $streamType !== 2 && $streamType !== 0) {
                break;
            }
            $sizeData = unpack('N', substr($raw, $offset + 4, 4));
            $size = $sizeData[1] ?? 0;
            $offset += 8;
            if ($size <= 0 || $offset + $size > $len) {
                break;
            }
            $payload = substr($raw, $offset, $size);
            $offset += $size;
            $stream = $streamType === 2 ? 'stderr' : 'stdout';
            foreach (preg_split('/\r?\n/', rtrim($payload, "\r\n")) as $line) {
                if ($line === '') continue;
                $frames[] = ['stream' => $stream, 'line' => $line];
            }
        }
        return $frames;
    } catch (Throwable $e) {
        StatusErrorBag::add('exception', 'parseDockerLogStream failed: ' . $e->getMessage(), [
            'class' => get_class($e),
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
        ]);
        return [];
    }
}

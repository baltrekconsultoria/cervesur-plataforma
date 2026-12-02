<?php
declare(strict_types=1);

/**
 * MON-BI-01D: Power BI app-only authentication probe.
 *
 * CLI only; read-only SELECT from Cervesur MySQL and GET calls to Power BI.
 * The token endpoint is a standard OAuth client_credentials POST.
 * Never prints tenant secrets, bearer tokens, response bodies or credentials.
 *
 * Usage:
 * php ops/mon-bi/verify-app-auth-readonly.php \
 *   --target=WORKSPACE_UUID:CENTROS_A.Diaz \
 *   --target=WORKSPACE_UUID:CUENTAS_A.Corzo
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
error_reporting(E_ERROR | E_PARSE);

$targets = [];
foreach (array_slice($argv, 1) as $arg) {
    if (!str_starts_with($arg, '--target=')) {
        fwrite(STDERR, "ERROR=INVALID_ARGUMENT\n");
        exit(2);
    }
    $target = substr($arg, strlen('--target='));
    if (!preg_match('/^([0-9a-fA-F-]{36}):([a-zA-Z0-9_.-]+)$/D', $target, $m)) {
        fwrite(STDERR, "ERROR=INVALID_TARGET\n");
        exit(2);
    }
    $targets[] = ['workspace' => strtolower($m[1]), 'model' => $m[2]];
}
if ($targets === [] || count($targets) > 5) {
    fwrite(STDERR, "ERROR=REQUIRE_1_TO_5_TARGETS\n");
    exit(2);
}

function httpJson(string $url, string $method = 'GET', array $headers = [], ?string $content = null): array
{
    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => 15,
            'ignore_errors' => true,
            'follow_location' => 0,
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ];
    if ($content !== null) {
        $options['http']['content'] = $content;
    }
    $context = stream_context_create($options);
    $raw = @file_get_contents($url, false, $context);
    $status = 0;
    foreach (($http_response_header ?? []) as $line) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $line, $m)) {
            $status = (int)$m[1];
        }
    }
    $json = is_string($raw) ? json_decode($raw, true) : null;
    return [$status, is_array($json) ? $json : []];
}

function errorTag(array $response): string
{
    $code = $response['error'] ?? '';
    if (!is_string($code)) {
        $code = '';
    }
    $numbers = $response['error_codes'] ?? [];
    $extra = (is_array($numbers) && isset($numbers[0])) ? '_' . (int)$numbers[0] : '';
    $label = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', $code));
    return substr($label . $extra, 0, 50) ?: 'UNKNOWN';
}

require_once __DIR__ . '/../../backend/lib/db.php';
if (!isset($pdo) || !($pdo instanceof PDO)) {
    fwrite(STDERR, "ERROR=DB_UNAVAILABLE\n");
    exit(3);
}
try {
    $rows = $pdo->query('SELECT powerbi_tenant, powerbi_client, powerbi_clientsecret FROM empresa WHERE activo = 1')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR=DB_QUERY_FAILED\n");
    exit(3);
}

$apps = [];
foreach ($rows as $row) {
    $tenant = trim((string)($row['powerbi_tenant'] ?? ''));
    $client = trim((string)($row['powerbi_client'] ?? ''));
    $secret = (string)($row['powerbi_clientsecret'] ?? '');
    if (!preg_match('/^[0-9a-fA-F-]{36}$/D', $tenant) ||
        !preg_match('/^[0-9a-fA-F-]{36}$/D', $client) || $secret === '') {
        continue;
    }
    $unique = hash('sha256', strtolower($tenant) . ':' . strtolower($client) . ':' . $secret);
    if (!isset($apps[$unique])) {
        $apps[$unique] = [
            'tenant' => $tenant, 'client' => $client, 'secret' => $secret,
            'fingerprint' => substr(hash('sha256', strtolower($tenant) . ':' . strtolower($client)), 0, 10),
        ];
    }
}
unset($rows, $row, $secret, $unique);

printf("MON_BI_APP_PROBE=READ_ONLY\nAPLICACIONES_CON_CREDENCIALES=%d\n", count($apps));
if (!$apps || count($apps) > 12) {
    echo "RESULTADO=REVISAR_CANTIDAD_APLICACIONES\n";
    exit(3);
}

$success = array_fill(0, count($targets), false);
foreach ($apps as $app) {
    $fp = $app['fingerprint'];
    $tokenUrl = 'https://login.microsoftonline.com/' . rawurlencode($app['tenant']) . '/oauth2/token';
    [$status, $tokenData] = httpJson($tokenUrl, 'POST', [
        'Content-Type: application/x-www-form-urlencoded',
    ], http_build_query([
        'grant_type' => 'client_credentials',
        'client_id' => $app['client'],
        'client_secret' => $app['secret'],
        'resource' => 'https://analysis.windows.net/powerbi/api',
    ]));
    if ($status !== 200 || empty($tokenData['access_token'])) {
        printf("APP=%s TOKEN=HTTP_%d ERROR=%s\n", $fp, $status, errorTag($tokenData));
        continue;
    }
    $authorization = 'Authorization: Bearer ' . $tokenData['access_token'];
    unset($tokenData);
    echo "APP=$fp TOKEN=PASS\n";

    [$status, $groups] = httpJson('https://api.powerbi.com/v1.0/myorg/groups', 'GET', [$authorization, 'Accept: application/json']);
    if ($status !== 200) {
        printf("APP=%s GROUPS=HTTP_%d\n", $fp, $status);
        unset($authorization, $groups);
        continue;
    }
    $visible = [];
    foreach (($groups['value'] ?? []) as $group) {
        if (is_array($group) && isset($group['id'])) {
            $visible[strtolower((string)$group['id'])] = true;
        }
    }
    printf("APP=%s GROUPS=PASS COUNT=%d\n", $fp, count($visible));
    unset($groups);

    foreach ($targets as $index => $target) {
        $label = 'TARGET_' . ($index + 1);
        if (!isset($visible[$target['workspace']])) {
            printf("APP=%s %s=WORKSPACE_NOT_VISIBLE\n", $fp, $label);
            continue;
        }
        $base = 'https://api.powerbi.com/v1.0/myorg/groups/' . $target['workspace'] . '/datasets';
        [$status, $datasets] = httpJson($base, 'GET', [$authorization, 'Accept: application/json']);
        if ($status !== 200) {
            printf("APP=%s %s=DATASETS_HTTP_%d\n", $fp, $label, $status);
            continue;
        }
        $datasetId = null;
        foreach (($datasets['value'] ?? []) as $dataset) {
            if (is_array($dataset) && ($dataset['name'] ?? null) === $target['model']) {
                $datasetId = $dataset['id'] ?? null;
                break;
            }
        }
        unset($datasets);
        if (!is_string($datasetId) || !preg_match('/^[0-9a-fA-F-]{36}$/D', $datasetId)) {
            printf("APP=%s %s=MODEL_NOT_FOUND\n", $fp, $label);
            continue;
        }
        [$status, $history] = httpJson($base . '/' . $datasetId . '/refreshes?%24top=1', 'GET', [$authorization, 'Accept: application/json']);
        if ($status === 200) {
            $count = count($history['value'] ?? []);
            printf("APP=%s %s=HISTORY_PASS COUNT=%d\n", $fp, $label, $count);
            $success[$index] = true;
        } else {
            printf("APP=%s %s=HISTORY_HTTP_%d\n", $fp, $label, $status);
        }
        unset($history);
    }
    unset($authorization);
}
unset($apps);

foreach ($targets as $index => $_) {
    printf("RESUMEN_TARGET_%d=%s\n", $index + 1, $success[$index] ? 'PASS' : 'PENDIENTE');
}
echo "MON_BI_APP_PROBE=FIN\n";
exit(in_array(false, $success, true) ? 1 : 0);

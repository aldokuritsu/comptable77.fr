<?php
declare(strict_types=1);

/**
 * Relais de mesure d'audience.
 * Sert /m/s.js et /m/api/send sans exposer l'origine amont dans le HTML.
 */

const METRICS_ORIGIN = 'https://umami.doknets.fr';

function visitor_ip(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        $_SERVER['HTTP_X_REAL_IP'] ?? '',
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        $_SERVER['REMOTE_ADDR'] ?? '',
    ];

    foreach ($candidates as $candidate) {
        if ($candidate === '') {
            continue;
        }
        $ip = trim(explode(',', $candidate)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }

    return '';
}

function request_header(string $name): string
{
    $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : '';
}

$route = $_GET['r'] ?? '';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($route === 'script' && ($method === 'GET' || $method === 'HEAD')) {
    $upstream = METRICS_ORIGIN . '/script.js';
    $forwardBody = false;
} elseif ($route === 'send' && $method === 'POST') {
    $upstream = METRICS_ORIGIN . '/api/send';
    $forwardBody = true;
} else {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not found';
    exit;
}

if (!function_exists('curl_init')) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Relay unavailable';
    exit;
}

$headers = [
    'Accept: ' . (request_header('Accept') ?: '*/*'),
];

$userAgent = request_header('User-Agent');
if ($userAgent !== '') {
    $headers[] = 'User-Agent: ' . $userAgent;
}

$acceptLanguage = request_header('Accept-Language');
if ($acceptLanguage !== '') {
    $headers[] = 'Accept-Language: ' . $acceptLanguage;
}

$ip = visitor_ip();
if ($ip !== '') {
    $headers[] = 'X-Forwarded-For: ' . $ip;
    $headers[] = 'X-Real-IP: ' . $ip;
}

if ($forwardBody) {
    $contentType = request_header('Content-Type') ?: 'application/json';
    $headers[] = 'Content-Type: ' . $contentType;

    foreach (['X-Umami-Website-Id', 'X-Umami-Hostname', 'X-Umami-Cache'] as $name) {
        $value = request_header($name);
        if ($value !== '') {
            $headers[] = $name . ': ' . $value;
        }
    }
}

$body = $forwardBody ? (string) file_get_contents('php://input') : null;

$curl = curl_init($upstream);
curl_setopt_array($curl, [
    CURLOPT_CUSTOMREQUEST => $method === 'HEAD' ? 'GET' : $method,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_CONNECTTIMEOUT => 5,
]);

if ($forwardBody) {
    curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
}

$response = curl_exec($curl);
if ($response === false) {
    curl_close($curl);
    http_response_code(502);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Relay error';
    exit;
}

$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
$headerSize = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
curl_close($curl);

$rawHeaders = substr($response, 0, $headerSize);
$payload = substr($response, $headerSize);

http_response_code($status > 0 ? $status : 502);

$contentType = $route === 'script'
    ? 'application/javascript; charset=UTF-8'
    : 'application/json; charset=UTF-8';

foreach (explode("\r\n", $rawHeaders) as $line) {
    if (stripos($line, 'Content-Type:') === 0) {
        $contentType = trim(substr($line, strlen('Content-Type:')));
        break;
    }
}

header('Content-Type: ' . $contentType);
header('X-Content-Type-Options: nosniff');
if ($route === 'script') {
    header('Cache-Control: public, max-age=86400');
} else {
    header('Cache-Control: no-store');
}

if ($method !== 'HEAD') {
    echo $payload;
}

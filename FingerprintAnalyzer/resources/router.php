<?php declare(strict_types=1);

/**
 * Router for `php -S`: serves the collector page and stores the posted fingerprints.
 *   GET  /?id=<name>        page that runs collector.js and posts the result
 *   POST /result?id=<name>  writes <SILENT_FP_RESULTS>/<name>.json
 */

$resultsDir = getenv('SILENT_FP_RESULTS') ?: sys_get_temp_dir();
$collector = getenv('SILENT_FP_COLLECTOR') ?: __DIR__ . '/collector.js';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$id = $_GET['id'] ?? '';

if (!preg_match('/^[a-z0-9-]{1,32}$/', $id)) {
    http_response_code(400);
    echo 'bad id';
    return true;
}

if ($path === '/result' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = file_get_contents('php://input');
    json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    file_put_contents($resultsDir . '/' . $id . '.json', $body);
    http_response_code(204);
    return true;
}

if ($path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    $script = trim((string) file_get_contents($collector));
    // nowdoc + placeholders: the collector uses JS template literals (${...}) that heredoc would interpolate
    $page = <<<'HTML'
    <!doctype html>
    <html lang="en">
    <head><meta charset="utf-8"><title>Fingerprint</title></head>
    <body>
    <p id="status">collecting…</p>
    <script>
    (async () => {
        const send = (data) => fetch('/result?id=__ID__', { method: 'POST', body: JSON.stringify(data) });
        try {
            await send(await (__COLLECTOR__)());
            document.getElementById('status').textContent = 'done';
        } catch (e) {
            await send({ __error: String((e && e.message) || e) });
            document.getElementById('status').textContent = 'failed';
        }
    })();
    </script>
    </body>
    </html>
    HTML;
    echo strtr($page, ['__ID__' => $id, '__COLLECTOR__' => $script]);
    return true;
}

http_response_code(404);
return true;

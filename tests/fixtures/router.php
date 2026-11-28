<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/slow') {
    usleep(350000);
}
if ($path === '/redirect') {
    header('Location: /echo');
    http_response_code(302);
    echo 'redirect';
    return;
}
if ($path === '/foreign') {
    header('Location: http://localhost:' . $_SERVER['SERVER_PORT'] . '/echo');
    http_response_code(307);
    return;
}
if ($path === '/protocol') {
    header('Location: file:///etc/passwd');
    http_response_code(302);
    return;
}
if ($path === '/loop') {
    header('Location: /loop');
    http_response_code(302);
    return;
}
if ($path === '/error') {
    http_response_code(500);
}
header('Content-Type: application/json');
header('X-Repeat: one', false);
header('X-Repeat: two', false);
echo json_encode(['method' => $_SERVER['REQUEST_METHOD'], 'query' => $_GET, 'form' => $_POST,
            'body' => file_get_contents('php://input'), 'headers' => getallheaders()], JSON_THROW_ON_ERROR);

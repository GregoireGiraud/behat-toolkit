<?php

declare(strict_types=1);

header('Content-Type: application/json');

if ('DELETE' === $_SERVER['REQUEST_METHOD']) {
    http_response_code(($_SERVER['HTTP_MCP_SESSION_ID'] ?? null) === 'behat-fixture' ? 204 : 404);

    return;
}

$request = json_decode((string) file_get_contents('php://input'), false, flags: \JSON_THROW_ON_ERROR);
if (($_SERVER['HTTP_AUTHORIZATION'] ?? null) !== 'Bearer fixture') {
    http_response_code(401);
    echo '{"message":"Authentication required"}';

    return;
}

if ('initialize' === $request->method) {
    if (isset($_SERVER['HTTP_MCP_SESSION_ID']) || 1 !== $request->id) {
        throw new RuntimeException('Initialization carried state from an earlier scenario.');
    }

    header('Mcp-Session-Id: behat-fixture');
    $result = ['protocolVersion' => '2025-11-25'];
} elseif (($_SERVER['HTTP_MCP_SESSION_ID'] ?? null) !== 'behat-fixture' || ($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? null) !== '2025-11-25') {
    http_response_code(400);
    echo '{"message":"Missing session or protocol header"}';

    return;
} elseif ('notifications/initialized' === $request->method) {
    http_response_code(isset($request->id) ? 400 : 202);

    return;
} else {
    $result = match ($request->method) {
        'tools/list' => isset($request->params->cursor)
            ? ['tools' => [['name' => 'read', 'description' => 'Read a value.']]]
            : ['tools' => [['name' => 'create', 'description' => 'Create a value.']], 'nextCursor' => 'second'],
        'tools/call' => match ($request->params->name) {
            'create' => ['content' => [], 'structuredContent' => ['id' => 42, 'enabled' => false]],
            'read' => ['isError' => false, 'content' => [['type' => 'text', 'text' => json_encode($request->params->arguments, \JSON_THROW_ON_ERROR)]]],
            'fail' => ['isError' => true, 'content' => [['type' => 'text', 'text' => '{"code":"fixture/rejected"}']]],
            default => null,
        },
        'resources/read' => ['contents' => [['uri' => $request->params->uri, 'mimeType' => 'application/pdf', 'blob' => base64_encode('%PDF-fixture')]]],
        default => null,
    };
}

$message = ['jsonrpc' => '2.0', 'id' => $request->id];
$message += null === $result
    ? ['error' => ['code' => -32601, 'message' => 'Method not found']]
    : ['result' => $result];
$body = json_encode($message, \JSON_THROW_ON_ERROR);

if ('tools/call' === $request->method && 'read' === $request->params->name) {
    header('Content-Type: text/event-stream');
    echo ": keepalive\r\n\r\n";
    echo "event: message\r\ndata: {\"jsonrpc\":\"2.0\",\"method\":\"notifications/message\"}\r\n\r\n";
    echo "event: message\r\ndata: $body\r\n\r\n";

    return;
}

echo $body;

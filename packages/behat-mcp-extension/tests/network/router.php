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

$params = $request->params;
$meta = $params->_meta ?? null;
$version = $meta->{'io.modelcontextprotocol/protocolVersion'} ?? null;
$name = $params->name ?? $params->uri ?? null;
if ('2026-07-28' !== $version || $version !== ($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? null)
    || !$meta->{'io.modelcontextprotocol/clientCapabilities'} instanceof stdClass
    || $request->method !== ($_SERVER['HTTP_MCP_METHOD'] ?? null)
    || $name !== ($_SERVER['HTTP_MCP_NAME'] ?? null)
    || isset($_SERVER['HTTP_MCP_SESSION_ID'])) {
    http_response_code(400);
    echo '{"message":"Invalid modern request metadata"}';

    return;
}

if ('tools/call' === $request->method && 'requires_argument' === $name) {
    http_response_code(400);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => $request->id,
        'error' => ['code' => -32602, 'message' => 'Missing argument.'],
    ], \JSON_THROW_ON_ERROR);

    return;
}

$result = match ($request->method) {
    'tools/list' => isset($params->cursor)
        ? ['tools' => [
            [
                'name' => 'read',
                'description' => 'Read a value.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'enabled' => ['type' => 'boolean', 'x-mcp-header' => 'Enabled'],
                ]],
            ],
        ]]
        : ['tools' => [['name' => 'create', 'description' => 'Create a value.', 'inputSchema' => ['type' => 'object']]], 'nextCursor' => 'second'],
    'tools/call' => match ($params->name) {
        'create' => ['content' => [], 'structuredContent' => ['id' => 42, 'enabled' => false]],
        'read' => ($_SERVER['HTTP_MCP_PARAM_ENABLED'] ?? null) === 'false'
            ? ['isError' => false, 'content' => [['type' => 'text', 'text' => json_encode($params->arguments, \JSON_THROW_ON_ERROR)]]]
            : ['isError' => true, 'content' => [['type' => 'text', 'text' => '{"code":"fixture/missing-header"}']]],
        'fail' => ['isError' => true, 'content' => [['type' => 'text', 'text' => '{"code":"fixture/rejected"}']]],
        'fail_structured' => ['isError' => true, 'content' => [], 'structuredContent' => ['code' => 'fixture/rejected']],
        default => null,
    },
    'resources/read' => ['contents' => [['uri' => $params->uri, 'mimeType' => 'application/pdf', 'blob' => base64_encode('%PDF-fixture')]]],
    default => null,
};

if (null === $result) {
    http_response_code(404);
} else {
    $result['resultType'] = 'complete';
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

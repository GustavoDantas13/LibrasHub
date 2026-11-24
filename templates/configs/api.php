<?php
declare(strict_types=1);

/** Preserva as chaves lidas pelas telas legadas e uniformiza o envelope JSON. */
function apiReply(int $status, array $data = []): never
{
    $ok = $status >= 200 && $status < 300
        && ($data['ok'] ?? true) !== false && ($data['success'] ?? true) !== false
        && ($data['status'] ?? '') !== 'erro';
    unset($data['resposta_flask'], $data['resposta_python'], $data['detalhes'], $data['erro_json']);
    if (!$ok) unset($data['resposta'], $data['pasta_historico'], $data['destino']);
    if (!$ok) {
        if ($status < 400) $status = 422;
        $message = $data['message'] ?? $data['error'] ?? 'Não foi possível concluir a operação.';
        $data['message'] = $data['error'] = is_string($message) ? $message : 'Não foi possível concluir a operação.';
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'success' => $ok] + $data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function apiMethod(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        apiReply(405, ['message' => 'Método não permitido.']);
    }
}

function apiCsrf(string $key, mixed $provided): void
{
    $expected = $_SESSION[$key] ?? '';
    if ($expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
        apiReply(403, ['message' => 'Token de segurança inválido.']);
    }
}

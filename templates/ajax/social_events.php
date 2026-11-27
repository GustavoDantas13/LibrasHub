<?php
declare(strict_types=1);

require_once __DIR__ . '/../configs/config.php';
require_once __DIR__ . '/../configs/social_schema.php';

$uid = (int) ($_SESSION['usuario_id'] ?? 0);
$chat = filter_var($_GET['chat'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$last = max(0, (int) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? $_GET['after'] ?? 0));
if (!$uid || $chat === false) {
    http_response_code(!$uid ? 401 : 422);
    exit;
}

try {
    ensureSocialSchema($pdo);
    $hasBlocks = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE()
        AND table_name='social_relacoes_usuario'")->fetchColumn();
    $allowed = "SELECT 1 FROM social_chat_membros viewer
        WHERE viewer.id_chat=? AND viewer.id_usuario=?";
    if ($hasBlocks) {
        $allowed .= " AND NOT EXISTS (
            SELECT 1 FROM social_chat_membros participant JOIN social_relacoes_usuario b ON b.st_bloqueado=1 AND
                ((b.id_usuario=viewer.id_usuario AND b.id_usuario_alvo=participant.id_usuario) OR
                 (b.id_usuario=participant.id_usuario AND b.id_usuario_alvo=viewer.id_usuario))
            WHERE participant.id_chat=viewer.id_chat AND participant.id_usuario<>viewer.id_usuario
        )";
    }
    $check = $pdo->prepare($allowed);
    $check->execute([$chat, $uid]);
    if (!$check->fetchColumn()) {
        http_response_code(403);
        exit;
    }

    session_write_close();
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');

    // A checagem no SELECT continua valendo após alteração de vínculo ou bloqueio.
    $query = $pdo->prepare("SELECT m.*, u.nm_usuario, u.foto_perfil, rm.texto AS resposta_texto,
            rm.tipo_anexo AS resposta_tipo_anexo, ru.nm_usuario AS resposta_autor
        FROM social_mensagens m JOIN usuario u ON u.id_usuario=m.id_usuario
        LEFT JOIN social_mensagens rm ON rm.id_mensagem=m.id_mensagem_resposta AND rm.id_chat=m.id_chat
        LEFT JOIN usuario ru ON ru.id_usuario=rm.id_usuario
        WHERE m.id_chat=? AND m.id_mensagem>? AND EXISTS ({$allowed})
        ORDER BY m.id_mensagem LIMIT 50");
    $deadline = time() + 25;
    while (time() < $deadline && !connection_aborted()) {
        $query->execute([$chat, $last, $chat, $uid]);
        foreach ($query->fetchAll() as $message) {
            $last = (int) $message['id_mensagem'];
            $json = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            echo "id: {$last}\nevent: message\ndata: {$json}\n\n";
        }
        echo ": keepalive\n\n";
        if (ob_get_level() > 0) ob_flush();
        flush();
        usleep(900000);
    }
    echo "event: reconnect\ndata: {}\n\n";
} catch (Throwable $error) {
    error_log('LibrasHub: fluxo de mensagens indisponível: ' . $error->getMessage());
    if (!headers_sent()) http_response_code(503);
}

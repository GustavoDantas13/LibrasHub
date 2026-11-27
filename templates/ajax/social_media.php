<?php
declare(strict_types=1);

require_once __DIR__ . '/../configs/api.php';
require_once __DIR__ . '/../configs/config.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    apiReply(405, ['message' => 'Método não permitido.']);
}
require_once __DIR__ . '/../configs/mobile_media_auth.php';
$mobile = mobileMediaIdentity($pdo);
$uid = (int) ($mobile['id_usuario'] ?? $_SESSION['usuario_id'] ?? 0);
if ($uid < 1) apiReply(401, ['message' => 'Faça login para visualizar esta mídia.']);

$file = $_GET['file'] ?? '';
if (!is_string($file) || !preg_match('~\A(?:(?:feed|communities|chat)/)?[a-zA-Z0-9_-]+\.(?:jpe?g|png|gif|webp|mp4|webm)\z~i', $file)) {
    apiReply(404, ['message' => 'Mídia não encontrada.']);
}
$isModerator = strcasecmp((string) ($mobile['tp_usuario'] ?? $_SESSION['usuario_tipo'] ?? ''), 'Administrador') === 0;
session_write_close();

try {
    $url = 'static/uploads/social/' . $file;
    // A fila de denúncias pode exibir a evidência vinculada sem abrir a comunidade.
    if (str_starts_with($file, 'communities/')) {
        $statement = $pdo->prepare("SELECT 1 FROM social_comunidades c
            LEFT JOIN social_comunidade_membros m ON m.id_comunidade = c.id_comunidade AND m.id_usuario = ?
            WHERE RIGHT(SUBSTRING_INDEX(c.imagem_capa,'?',1),?) = ? AND (c.privada = 0 OR m.status = 'ativo' OR (? = 1 AND EXISTS (
                SELECT 1 FROM social_denuncias d WHERE d.tipo_alvo = 'comunidade' AND d.id_alvo = c.id_comunidade
            ))) LIMIT 1");
        $statement->execute([$uid, strlen($url), $url, (int) $isModerator]);
    } elseif (str_starts_with($file, 'feed/')) {
        $statement = $pdo->prepare("SELECT 1 FROM social_posts p
            LEFT JOIN social_comunidade_membros m ON m.id_comunidade = p.id_comunidade AND m.id_usuario = ?
            WHERE RIGHT(SUBSTRING_INDEX(p.midia_url,'?',1),?) = ? AND (p.id_comunidade IS NULL OR m.status = 'ativo' OR (? = 1 AND EXISTS (
                SELECT 1 FROM social_denuncias d WHERE d.tipo_alvo = 'post' AND d.id_alvo = p.id_post
            ))) LIMIT 1");
        $statement->execute([$uid, strlen($url), $url, (int) $isModerator]);
    } else {
        $statement = $pdo->prepare('SELECT 1 FROM social_mensagens m JOIN social_chat_membros c
            ON c.id_chat = m.id_chat AND c.id_usuario = ? WHERE RIGHT(m.anexo_url,?) = ? LIMIT 1');
        $statement->execute([$uid, strlen($url), $url]);
    }
    $permitted = (bool)$statement->fetchColumn();
    if (!$permitted && str_starts_with($file,'feed/')) {
        // Publicações mobile podem possuir vários anexos na tabela compartilhada.
        $exists = $pdo->query("SHOW TABLES LIKE 'social_post_anexos'")->fetchColumn();
        if ($exists) {
            $cols = $pdo->query('SHOW COLUMNS FROM social_post_anexos')->fetchAll(PDO::FETCH_COLUMN);
            $column = in_array('ds_caminho',$cols,true) ? 'ds_caminho' : (in_array('caminho',$cols,true) ? 'caminho' : null);
            if ($column) {
                $suffix = 'static/uploads/social/' . $file;
                $q = $pdo->prepare("SELECT 1 FROM social_post_anexos a JOIN social_posts p ON p.id_post=a.id_post LEFT JOIN social_comunidade_membros m ON m.id_comunidade=p.id_comunidade AND m.id_usuario=? WHERE RIGHT(SUBSTRING_INDEX(a.`$column`,'?',1),?)=? AND (p.id_comunidade IS NULL OR m.status='ativo') LIMIT 1");
                $q->execute([$uid,strlen($suffix),$suffix]); $permitted=(bool)$q->fetchColumn();
            }
        }
    }
    if (!$permitted) apiReply(404, ['message' => 'Mídia não encontrada.']);
} catch (Throwable $error) {
    error_log($error->getMessage());
    apiReply(503, ['message' => 'Mídia temporariamente indisponível.']);
}

$root = realpath(dirname(__DIR__, 2) . '/static/uploads/social');
$path = $root ? realpath($root . '/' . $file) : false;
if (!$path || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
    apiReply(404, ['message' => 'Mídia não encontrada.']);
}
$stream = @fopen($path, 'rb');
if (!$stream) apiReply(404, ['message' => 'Mídia não encontrada.']);
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'video/mp4', 'video/webm'], true)) {
    fclose($stream);
    apiReply(404, ['message' => 'Mídia não encontrada.']);
}
$size = (int) fstat($stream)['size'];
$start = 0;
$end = $size - 1;
$range = $_SERVER['HTTP_RANGE'] ?? '';
if ($range !== '') {
    if ($size === 0 || !preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $match) || $match[1] . $match[2] === '') {
        header("Content-Range: bytes */{$size}");
        fclose($stream);
        apiReply(416, ['message' => 'Intervalo de mídia inválido.']);
    }
    if ($match[1] === '') $start = max(0, $size - (int) $match[2]);
    else {
        $start = (int) $match[1];
        if ($match[2] !== '') $end = min($end, (int) $match[2]);
    }
    if ($start > $end || fseek($stream, $start) !== 0) {
        header("Content-Range: bytes */{$size}");
        fclose($stream);
        apiReply(416, ['message' => 'Intervalo de mídia inválido.']);
    }
    http_response_code(206);
    header("Content-Range: bytes {$start}-{$end}/{$size}");
}
$length = $end - $start + 1;
header('Content-Type: ' . $mime);
header('Content-Length: ' . $length);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');
if ($method === 'GET' && $length > 0) stream_copy_to_stream($stream, fopen('php://output', 'wb'), $length);
fclose($stream);

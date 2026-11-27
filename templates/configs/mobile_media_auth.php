<?php
declare(strict_types=1);
// O token é validado no mesmo banco utilizado pela API mobile.
function mobileMediaIdentity(PDO $pdo): ?array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer ([^\s]{16,512})$/iD', $header, $m)) return null;
    try { $q = $pdo->prepare('SELECT u.id_usuario,u.nm_usuario,u.email_usuario,u.tp_usuario FROM api_token t JOIN usuario u ON u.id_usuario=t.id_usuario WHERE t.token_hash=? AND t.expira_em>NOW() LIMIT 1');
    $q->execute([hash('sha256', $m[1])]);
    return $q->fetch() ?: null; } catch (PDOException $e) { error_log('LibrasHub: falha na validação do token mobile.'); return null; }
}
function requireMobileMediaIdentity(PDO $pdo): array {
    $user = mobileMediaIdentity($pdo);
    if (!$user) apiReply(401, ['message'=>'Token mobile inválido ou expirado.']);
    return $user;
}
function enableMobileMediaWrite(PDO $pdo, array $allowed): bool {
    if (empty($_SERVER['HTTP_AUTHORIZATION']) && empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) return false;
    $user = requireMobileMediaIdentity($pdo);
    if (!in_array($_GET['action'] ?? '', $allowed, true)) apiReply(403,['message'=>'Ação mobile não permitida nesta rota.']);
    // Identidade apenas durante esta requisição; não criar sessão web persistente.
    session_write_close();
    $_SESSION = ['usuario_id'=>$user['id_usuario'],'usuario_tipo'=>$user['tp_usuario']];
    return true;
}

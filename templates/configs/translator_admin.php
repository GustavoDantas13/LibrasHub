<?php
declare(strict_types=1);

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/python.php';

function translatorAdmin(PDO $pdo, string $method = 'POST'): int
{
    apiMethod($method);
    $id = (int) ($_SESSION['usuario_id'] ?? 0);
    if ($id < 1) apiReply(401, ['message' => 'Faça login para continuar.']);

    try {
        $statement = $pdo->prepare('SELECT tp_usuario FROM usuario WHERE id_usuario = ?');
        $statement->execute([$id]);
        $role = $statement->fetchColumn();
    } catch (PDOException $error) {
        error_log($error->getMessage());
        apiReply(503, ['message' => 'Não foi possível consultar a permissão administrativa.']);
    }
    if (strcasecmp(trim((string) $role), 'Administrador') !== 0) {
        apiReply(403, ['message' => 'Acesso restrito à administração.']);
    }

    apiCsrf('translator_admin_csrf', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    return $id;
}

/**
 * Reserva temporaria compartilhada entre requisicoes PHP.
 * Os gestos finalizados continuam registrados exclusivamente em `gesto`.
 * O arquivo fica no diretorio temporario do servidor, fora da pasta publica.
 * Nao remova o arquivo em uso: flock deve permanecer no mesmo inode.
 */
function translatorDatasetFile(): string
{
    $projeto = realpath(dirname(__DIR__, 2)) ?: dirname(__DIR__, 2);
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'librashub_dataset_' . hash('sha256', $projeto) . '.lock';
}

/** Executa uma transacao curta com bloqueio exclusivo entre processos. */
function translatorDatasetLocked(callable $callback): mixed
{
    $path = translatorDatasetFile();
    $handle = @fopen($path, 'c+b');
    if ($handle === false) {
        error_log('Tradutor: nao foi possivel abrir controle: ' . $path);
        apiReply(503, ['message' => 'Controle de operacoes do tradutor indisponivel (arquivo temporario).']);
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            apiReply(503, ['message' => 'Nao foi possivel bloquear o controle de operacoes do tradutor.']);
        }
        rewind($handle);
        $raw = stream_get_contents($handle);
        $row = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($row)) $row = null;

        // Reservas abandonadas expiram. O prazo pode ser ajustado se um dataset
        // exigir mais de 12 horas entre o primeiro upload e a finalizacao.
        if ($row && (time() - (int)($row['atualizado_em'] ?? 0) > 12 * 3600)) {
            $row = null;
        }

        [$result, $newRow] = $callback($row);
        $encoded = $newRow === null ? '' : json_encode($newRow, JSON_UNESCAPED_UNICODE);
        if ($encoded === false || !rewind($handle) || !ftruncate($handle, 0)
            || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
            apiReply(503, ['message' => 'Nao foi possivel gravar o controle temporario do tradutor.']);
        }
        return $result;
    } finally {
        @flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Evita dois administradores/sessoes processando o mesmo diretorio global
 * `libraas`, sem depender de uma tabela SQL adicional.
 */
function translatorDataset(PDO $pdo, int $owner, ?string $name, bool $reserve = false): void
{
    $session = session_id();
    if ($session === '') {
        apiReply(401, ['message' => 'Sessao administrativa nao disponivel.']);
    }

    translatorDatasetLocked(static function (?array $row) use ($owner, $session, $name, $reserve): array {
        if ($row === null) {
            if (!$reserve || $name === null || $name === '') {
                apiReply(409, ['message' => 'Nao existe processamento de dataset ativo nesta sessao.']);
            }
            $row = [
                'id_usuario' => $owner,
                'sessao' => hash('sha256', $session),
                'dataset' => $name,
                'atualizado_em' => time(),
            ];
        } else {
            $sameOwner = (int)($row['id_usuario'] ?? 0) === $owner;
            $sameSession = hash_equals((string)($row['sessao'] ?? ''), hash('sha256', $session));
            $sameDataset = $name === null || (string)($row['dataset'] ?? '') === $name;
            if (!$sameOwner || !$sameSession || !$sameDataset) {
                apiReply(409, ['message' => 'Ja existe uma operacao de dataset ativa ou ela pertence a outra sessao.']);
            }
            $row['atualizado_em'] = time();
        }
        return [null, $row];
    });
}

function translatorDatasetRelease(PDO $pdo, int $owner): void
{
    $session = session_id();
    translatorDatasetLocked(static function (?array $row) use ($owner, $session): array {
        if ($row !== null && (int)($row['id_usuario'] ?? 0) === $owner
            && $session !== '' && hash_equals((string)($row['sessao'] ?? ''), hash('sha256', $session))) {
            return [null, null];
        }
        return [null, $row];
    });
}

function translatorCheckJob(mixed $job): string
{
    $expected = $_SESSION['translator_training_job'] ?? '';
    if (!is_string($job) || $job === '' || $expected === '' || !hash_equals($expected, $job)) {
        apiReply(403, ['message' => 'A tarefa informada não pertence a esta sessão administrativa.']);
    }
    return $job;
}

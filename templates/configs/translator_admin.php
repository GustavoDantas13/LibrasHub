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

/** O cancelamento de dataset observado no PHP chama um cancelamento global no Python. */
function translatorDataset(PDO $pdo, int $owner, ?string $name, bool $reserve = false): void
{
    try {
        if ($reserve && $name !== null) {
            $statement = $pdo->prepare(
                'INSERT INTO translator_dataset_lease (slot, id_usuario, dataset)
                 VALUES (1, ?, ?) ON DUPLICATE KEY UPDATE slot = 1'
            );
            $statement->execute([$owner, $name]);
        }
        $row = $pdo->query('SELECT id_usuario, dataset FROM translator_dataset_lease WHERE slot = 1')->fetch();
    } catch (PDOException $error) {
        error_log($error->getMessage());
        apiReply(503, ['message' => 'Controle de operações do tradutor indisponível.']);
    }
    if (!$row || (int) $row['id_usuario'] !== $owner || ($name !== null && $row['dataset'] !== $name)) {
        apiReply(409, ['message' => 'Esta operação não pertence ao seu processamento de dataset ativo.']);
    }
}

function translatorDatasetRelease(PDO $pdo, int $owner): void
{
    $statement = $pdo->prepare('DELETE FROM translator_dataset_lease WHERE slot = 1 AND id_usuario = ?');
    $statement->execute([$owner]);
}

function translatorCheckJob(mixed $job): string
{
    $expected = $_SESSION['translator_training_job'] ?? '';
    if (!is_string($job) || $job === '' || $expected === '' || !hash_equals($expected, $job)) {
        apiReply(403, ['message' => 'A tarefa informada não pertence a esta sessão administrativa.']);
    }
    return $job;
}

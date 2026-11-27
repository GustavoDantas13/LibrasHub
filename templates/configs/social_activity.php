<?php
declare(strict_types=1);

/** Use os mesmos controles de sessão, pertencimento e bloqueio da API social. */
function privateChatContact(PDO $pdo, int $chat, int $viewer): array
{
    member($pdo, $chat, $viewer);
    $query = $pdo->prepare("SELECT u.id_usuario, u.nm_usuario
        FROM social_chats c
        JOIN social_chat_membros m ON m.id_chat = c.id_chat AND m.id_usuario <> ?
        JOIN usuario u ON u.id_usuario = m.id_usuario
        WHERE c.id_chat = ? AND c.tipo = 'privado' ORDER BY m.id_usuario LIMIT 1");
    $query->execute([$viewer, $chat]);
    $contact = $query->fetch();
    if (!$contact) {
        respond(false, ['message' => 'Conversa privada indisponível.'], 404);
    }
    return $contact;
}

function discoveryCommunities(PDO $pdo, int $viewer): array
{
    // O catálogo divulga somente nome e quantidade de membros das comunidades públicas.
    $query = $pdo->prepare("SELECT c.id_comunidade, c.nome, COUNT(m.id_usuario) AS membros
        FROM social_comunidades c
        LEFT JOIN social_comunidade_membros m ON m.id_comunidade = c.id_comunidade AND m.status = 'ativo'
        WHERE c.privada = 0 AND NOT EXISTS (
            SELECT 1 FROM social_comunidade_membros v WHERE v.id_comunidade = c.id_comunidade AND v.id_usuario = ?
        )
        GROUP BY c.id_comunidade, c.nome
        ORDER BY membros DESC, c.id_comunidade DESC LIMIT 8");
    $query->execute([$viewer]);
    return $query->fetchAll();
}

/** O filtro usa exclusivamente aliases definidos nas consultas abaixo. */
function activityVisibilityFilter(PDO $pdo, string $author): string
{
    if (!optionalSocialTableExists($pdo, 'social_relacoes_usuario')) {
        return '';
    }
    return " AND NOT EXISTS (SELECT 1 FROM social_relacoes_usuario b WHERE b.st_bloqueado = 1 AND
        ((b.id_usuario = ? AND b.id_usuario_alvo = {$author}) OR
         (b.id_usuario = {$author} AND b.id_usuario_alvo = ?)))";
}

function socialActivity(PDO $pdo, int $viewer): array
{
    $messageVisibility = activityVisibilityFilter($pdo, 'm.id_usuario');
    $postsVisibility = activityVisibilityFilter($pdo, 'p.id_usuario');
    $query = $pdo->prepare("SELECT m.id_chat, COUNT(*) AS total
        FROM social_chat_membros v JOIN social_chats c ON c.id_chat = v.id_chat
        JOIN social_mensagens m ON m.id_chat = c.id_chat
        LEFT JOIN social_chat_preferencias r ON r.id_chat = v.id_chat AND r.id_usuario = v.id_usuario
        WHERE v.id_usuario = ? AND c.tipo = 'privado' AND m.id_usuario <> v.id_usuario
          AND m.id_mensagem > COALESCE(r.ultima_mensagem_lida, 0) {$messageVisibility}
        GROUP BY m.id_chat");
    $query->execute($messageVisibility === '' ? [$viewer] : [$viewer, $viewer, $viewer]);
    $chats = $query->fetchAll(PDO::FETCH_KEY_PAIR);

    $query = $pdo->prepare("SELECT p.id_comunidade, COUNT(*) AS total
        FROM social_comunidade_membros v
        JOIN social_posts p ON p.id_comunidade = v.id_comunidade AND p.criado_em >= v.entrou_em
        LEFT JOIN social_post_leituras r ON r.id_post = p.id_post AND r.id_usuario = v.id_usuario
        WHERE v.id_usuario = ? AND v.status = 'ativo' AND p.id_usuario <> v.id_usuario
          AND r.id_post IS NULL {$postsVisibility} GROUP BY p.id_comunidade");
    $query->execute($postsVisibility === '' ? [$viewer] : [$viewer, $viewer, $viewer]);
    $communities = $query->fetchAll(PDO::FETCH_KEY_PAIR);

    $query = $pdo->prepare("SELECT COUNT(*)
        FROM social_seguidores v JOIN social_posts p ON p.id_usuario = v.id_seguido AND p.criado_em >= v.criado_em
        LEFT JOIN social_post_leituras r ON r.id_post = p.id_post AND r.id_usuario = v.id_seguidor
        WHERE v.id_seguidor = ? AND p.id_comunidade IS NULL AND r.id_post IS NULL {$postsVisibility}");
    $query->execute($postsVisibility === '' ? [$viewer] : [$viewer, $viewer, $viewer]);
    $following = (int) $query->fetchColumn();

    return [
        'chats' => (object) $chats,
        'communities' => (object) $communities,
        'totals' => ['private' => array_sum($chats), 'communities' => array_sum($communities), 'following' => $following],
    ];
}

function activityId(mixed $value): int
{
    $id = is_int($value) || is_string($value)
        ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
    if ($id === false) {
        respond(false, ['message' => 'Identificador inválido.'], 422);
    }
    return $id;
}

function markDisplayedPosts(PDO $pdo, int $viewer, array $ids): void
{
    // A verificação é feita no INSERT para que uma associação removida não grave novas leituras.
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $pdo->prepare("INSERT INTO social_post_leituras (id_usuario, id_post)
        SELECT ?, p.id_post FROM social_posts p
        LEFT JOIN social_comunidade_membros m ON m.id_comunidade=p.id_comunidade AND m.id_usuario=?
        WHERE p.id_post IN ({$placeholders}) AND p.id_usuario<>?
          AND (m.status='ativo' OR (p.id_comunidade IS NULL AND EXISTS (
            SELECT 1 FROM social_seguidores f WHERE f.id_seguidor=? AND f.id_seguido=p.id_usuario
          )))
        ON DUPLICATE KEY UPDATE id_post = social_post_leituras.id_post");
    $statement->execute([$viewer, $viewer, ...$ids, $viewer, $viewer]);
}

function handleSocialActivity(PDO $pdo, int $viewer, string $action): void
{
    switch ($action) {
        case 'discover_communities':
            apiMethod('GET');
            respond(true, ['popular' => discoveryCommunities($pdo, $viewer)]);

        case 'activity':
            apiMethod('GET');
            respond(true, socialActivity($pdo, $viewer));

        case 'private_chat_info':
            apiMethod('GET');
            $chat = activityId($_GET['chat'] ?? null);
            $contact = privateChatContact($pdo, $chat, $viewer);
            $query = $pdo->prepare('SELECT papel_parede FROM social_chat_preferencias WHERE id_chat = ? AND id_usuario = ?');
            $query->execute([$chat, $viewer]);
            respond(true, ['contact' => $contact, 'wallpaper' => $query->fetchColumn() ?: 'padrao']);

        case 'save_chat_wallpaper':
            $data = input();
            requireCsrf($data);
            $chat = activityId($data['chat'] ?? null);
            privateChatContact($pdo, $chat, $viewer);
            $wallpaper = $data['wallpaper'] ?? null;
            if (!in_array($wallpaper, ['padrao', 'ondas', 'geometrico', 'pontos'], true)) {
                respond(false, ['message' => 'Selecione um papel de parede disponível.'], 422);
            }
            $query = $pdo->prepare('INSERT INTO social_chat_preferencias (id_chat, id_usuario, papel_parede)
                VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE papel_parede = VALUES(papel_parede)');
            $query->execute([$chat, $viewer, $wallpaper]);
            respond(true, ['wallpaper' => $wallpaper]);

        case 'read_chat':
            $data = input();
            requireCsrf($data);
            $chat = activityId($data['chat'] ?? null);
            $message = activityId($data['through'] ?? null);
            privateChatContact($pdo, $chat, $viewer);
            // Uma resposta atrasada ou de outra aba nunca reduz o ponto de leitura.
            $query = $pdo->prepare("INSERT INTO social_chat_preferencias (id_chat, id_usuario, ultima_mensagem_lida)
                SELECT m.id_chat, v.id_usuario, m.id_mensagem FROM social_mensagens m
                JOIN social_chat_membros v ON v.id_chat = m.id_chat AND v.id_usuario = ?
                WHERE m.id_chat = ? AND m.id_mensagem = ?
                ON DUPLICATE KEY UPDATE ultima_mensagem_lida = GREATEST(ultima_mensagem_lida, VALUES(ultima_mensagem_lida))");
            $query->execute([$viewer, $chat, $message]);
            respond(true);

        case 'read_community':
            $data = input();
            requireCsrf($data);
            $community = activityId($data['community'] ?? null);
            $post = activityId($data['through'] ?? null);
            requireCommunityMembership($pdo, $community, $viewer);
            // Limita a leitura à última publicação carregada e valida seu vínculo.
            $query = $pdo->prepare("INSERT INTO social_post_leituras (id_usuario, id_post)
                SELECT m.id_usuario, p.id_post FROM social_posts p
                JOIN social_comunidade_membros m ON m.id_comunidade=p.id_comunidade AND m.id_usuario=? AND m.status='ativo'
                JOIN social_posts latest ON latest.id_comunidade=p.id_comunidade AND latest.id_post=?
                LEFT JOIN social_post_leituras existing ON existing.id_post=p.id_post AND existing.id_usuario=m.id_usuario
                WHERE existing.id_post IS NULL AND p.id_comunidade=? AND p.id_post<=latest.id_post AND p.criado_em >= m.entrou_em AND p.id_usuario<>m.id_usuario
                ON DUPLICATE KEY UPDATE id_post = social_post_leituras.id_post");
            $query->execute([$viewer, $post, $community]);
            respond(true);

        case 'read_posts':
            $data = input();
            requireCsrf($data);
            $ids = $data['posts'] ?? null;
            if (!is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > 100) {
                respond(false, ['message' => 'Informe as publicações carregadas.'], 422);
            }
            $ids = array_values(array_unique(array_map('activityId', $ids)));
            if (count($ids) === 1) {
                readablePost($pdo, $ids[0], $viewer);
            }
            markDisplayedPosts($pdo, $viewer, $ids);
            respond(true);
    }
}

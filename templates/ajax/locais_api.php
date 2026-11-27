<?php
declare(strict_types=1);

require_once __DIR__ . '/../configs/api.php';
require_once __DIR__ . '/../configs/config.php';
require_once __DIR__ . '/../configs/upload_helpers.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(bool $ok, array $data = [], int $status = 200): never
{
    apiReply($status, ['ok' => $ok] + $data);
}

require_once __DIR__.'/../configs/mobile_media_auth.php';
$mobileMediaWrite = enableMobileMediaWrite($pdo,['create','update','list','popular','detail']);
if (empty($_SESSION['usuario_id'])) {
    out(false, ['message' => 'Faça login para acessar os locais.'], 401);
}

require_once __DIR__ . '/../configs/config.php';
require_once __DIR__ . '/../configs/social_schema.php';
try { ensureSocialSchema($pdo); }
catch (Throwable $error) {
    error_log($error->getMessage());
    out(false, ['message' => 'Banco de locais indisponível.'], 503);
}

$uid = (int) $_SESSION['usuario_id'];
if (empty($_SESSION['locais_csrf'])) {
    $_SESSION['locais_csrf'] = bin2hex(random_bytes(24));
}

try {
    $communityColumn = $pdo->query("SHOW COLUMNS FROM usuario LIKE 'is_community_user'")->fetch();
    if (!$communityColumn) {
        $pdo->exec("ALTER TABLE usuario ADD COLUMN is_community_user TINYINT(1) NOT NULL DEFAULT 0 AFTER tp_usuario");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS locais (
        id_local INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_usuario_criador INT NOT NULL,
        nome VARCHAR(140) NOT NULL,
        descricao TEXT NOT NULL,
        tipo VARCHAR(80) NOT NULL,
        cep CHAR(8) NOT NULL,
        logradouro VARCHAR(160) NOT NULL,
        numero VARCHAR(20) NOT NULL,
        complemento VARCHAR(100),
        bairro VARCHAR(100) NOT NULL,
        cidade VARCHAR(100) NOT NULL,
        uf CHAR(2) NOT NULL,
        latitude DECIMAL(10,7) NULL,
        longitude DECIMAL(10,7) NULL,
        coordinates_confirmed TINYINT(1) NOT NULL DEFAULT 0,
        visualizacoes INT UNSIGNED NOT NULL DEFAULT 0,
        horario_funcionamento TEXT NOT NULL,
        datas_funcionamento VARCHAR(255),
        acessibilidades JSON NOT NULL,
        imagem_principal VARCHAR(255) NOT NULL,
        galeria JSON,
        status ENUM('pendente','aprovado','rejeitado') NOT NULL DEFAULT 'aprovado',
        criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX(status,cidade),
        INDEX(tipo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    foreach ([
        'latitude' => 'DECIMAL(10,7) NULL AFTER uf',
        'longitude' => 'DECIMAL(10,7) NULL AFTER latitude',
        'coordinates_confirmed' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER longitude',
        'visualizacoes' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER longitude',
    ] as $column => $definition) {
        $check = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='locais' AND column_name=?");
        $check->execute([$column]);
        if (!(bool) $check->fetchColumn()) {
            $pdo->exec("ALTER TABLE locais ADD COLUMN $column $definition");
        }
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS avaliacoes (
        id_avaliacao INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_local INT UNSIGNED NOT NULL,
        id_usuario INT NOT NULL,
        nota TINYINT UNSIGNED NOT NULL,
        resenha VARCHAR(2000) NOT NULL,
        criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        atualizado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY(id_local,id_usuario),
        FOREIGN KEY(id_local) REFERENCES locais(id_local) ON DELETE CASCADE,
        FOREIGN KEY(id_usuario) REFERENCES usuario(id_usuario) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    out(false, ['message' => 'Não foi possível preparar o módulo de locais.'], 500);
}

$action = (string) ($_REQUEST['action'] ?? 'list');

function csrf(): void
{
    apiMethod('POST');
    if (empty($GLOBALS['mobileMediaWrite'])) apiCsrf('locais_csrf', $_POST['csrf'] ?? null);
}

function clean(string $value, int $max): string
{
    return mb_substr(trim($value), 0, $max);
}

function isAdmin(): bool
{
    return strcasecmp(trim((string) ($_SESSION['usuario_tipo'] ?? '')), 'Administrador') === 0;
}

function canPublishPlace(PDO $pdo, int $uid): bool
{
    $punishment = $pdo->prepare("SELECT 1 FROM usuario_punicoes WHERE id_usuario=? AND tipo='cadastrar_locais' AND revogada_em IS NULL AND expira_em>NOW() LIMIT 1");
    $punishment->execute([$uid]);
    if ($punishment->fetchColumn()) return false;
    if (isAdmin()) {
        return true;
    }
    $statement = $pdo->prepare('SELECT is_community_user FROM usuario WHERE id_usuario=?');
    $statement->execute([$uid]);
    return (bool) $statement->fetchColumn();
}

function findManagedPlace(PDO $pdo, int $uid, int $id): array
{
    $statement = $pdo->prepare("SELECT * FROM locais WHERE id_local=? AND status='aprovado'");
    $statement->execute([$id]);
    $local = $statement->fetch();
    if (!$local) {
        out(false, ['message' => 'Local não encontrado.'], 404);
    }
    if (!isAdmin() && (int) $local['id_usuario_criador'] !== $uid) {
        out(false, ['message' => 'Você não tem permissão para alterar este local.'], 403);
    }
    return $local;
}

function validCoordinates(mixed $latitude, mixed $longitude): bool
{
    if (!is_numeric($latitude) || !is_numeric($longitude)) {
        return false;
    }
    $lat = (float) $latitude;
    $lng = (float) $longitude;
    return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && !($lat === 0.0 && $lng === 0.0);
}

function requestJson(string $url, array $headers = [], int $timeout = 9): ?array
{
    $body = false;
    $status = 0;
    $headers = array_merge(['Accept: application/json'], $headers);

    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
    } elseif ((bool) ini_get('allow_url_fopen')) {
        $context = stream_context_create(['http' => [
            'timeout' => $timeout,
            'ignore_errors' => true,
            'header' => implode("\r\n", $headers) . "\r\n",
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = $body === false ? 0 : 200;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $match)) {
            $status = (int) $match[1];
        }
    }

    if ($status < 200 || $status >= 300 || !is_string($body)) {
        return null;
    }
    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}

function normalizedLocationText(string $value): string
{
    $value = mb_strtolower(trim($value), 'UTF-8');
    $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) : false;
    return preg_replace('/[^a-z0-9]+/', ' ', $ascii !== false ? $ascii : $value) ?: '';
}

function nominatimSearch(array $params): ?array
{
    // O Nominatim exige identificação do cliente e limite de aproximadamente 1 req/s.
    $lock = @fopen(sys_get_temp_dir() . '/librashub-nominatim.lock', 'c+');
    if ($lock) {
        flock($lock, LOCK_EX);
        rewind($lock);
        $last = (float) stream_get_contents($lock);
        $wait = 1.05 - (microtime(true) - $last);
        if ($wait > 0) usleep((int) ($wait * 1000000));
    }

    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query($params);
    $host = preg_replace('/[^a-z0-9.:-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'librashub.local'));
    $json = requestJson($url, [
        'User-Agent: LibrasHub/1.2 (' . $host . ')',
        'Accept-Language: pt-BR,pt;q=0.9',
    ], 12);

    if ($lock) {
        rewind($lock);
        ftruncate($lock, 0);
        fwrite($lock, (string) microtime(true));
        fflush($lock);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    return $json;
}

function geocodeWithNominatim(array $local): ?array
{
    $cep = preg_replace('/\D/', '', (string) ($local['cep'] ?? ''));
    if (strlen($cep) !== 8) return null;

    $street = trim((string) ($local['logradouro'] ?? ''));
    $number = trim((string) ($local['numero'] ?? ''));
    $city = trim((string) ($local['cidade'] ?? ''));
    $uf = strtoupper(trim((string) ($local['uf'] ?? '')));
    if ($city === '' || $uf === '') return null;

    $base = [
        'city' => $city,
        'state' => $uf,
        'postalcode' => $cep,
        'country' => 'Brasil',
        'countrycodes' => 'br',
        'format' => 'jsonv2',
        'addressdetails' => 1,
        'limit' => 10,
        'dedupe' => 1,
    ];

    // Primeiro tenta o endereço completo; depois a rua associada ao CEP.
    $queries = [];
    if ($street !== '') {
        $queries[] = $base + ['street' => trim($number . ' ' . $street)];
        $queries[] = $base + ['street' => $street];
    }
    // Último recurso: centro/área postal do CEP, nunca apresentado como número exato.
    $queries[] = [
        'postalcode' => $cep,
        'city' => $city,
        'state' => $uf,
        'country' => 'Brasil',
        'countrycodes' => 'br',
        'format' => 'jsonv2',
        'addressdetails' => 1,
        'limit' => 10,
        'dedupe' => 1,
    ];

    foreach ($queries as $params) {
        $results = nominatimSearch($params);
        if (!$results) continue;
        $match = selectGeocodeCandidate($local, $results);
        if ($match) return $match;
    }
    return null;
}

/** Seleciona o resultado mais aderente ao CEP e ao endereço informado. */
function selectGeocodeCandidate(array $local, array $candidates): ?array
{
    $wantedCity = trim(normalizedLocationText((string) ($local['cidade'] ?? '')));
    $wantedUf = strtoupper(trim((string) ($local['uf'] ?? '')));
    $wantedCep = preg_replace('/\D/', '', (string) ($local['cep'] ?? ''));
    $wantedNumber = trim(normalizedLocationText((string) ($local['numero'] ?? '')));
    $wantedDistrict = trim(normalizedLocationText((string) ($local['bairro'] ?? '')));
    $streetKey = static function (string $value): string {
        $normalized = trim(normalizedLocationText($value));
        return preg_replace('/^(rua|r|avenida|av|travessa|tv|rodovia|rod|estrada|est|alameda|al) +/', '', $normalized) ?? '';
    };
    $wantedStreet = $streetKey((string) ($local['logradouro'] ?? ''));
    if (strlen($wantedCep) !== 8 || $wantedCity === '') return null;

    $best = null;
    $bestScore = -1;
    foreach ($candidates as $candidate) {
        if (!is_array($candidate) || !validCoordinates($candidate['lat'] ?? null, $candidate['lon'] ?? null)) continue;
        $address = $candidate['address'] ?? null;
        if (!is_array($address)) continue;
        if (isset($address['country_code']) && strtolower((string) $address['country_code']) !== 'br') continue;

        $cep = preg_replace('/\D/', '', (string) ($address['postcode'] ?? ''));
        $cepMatches = strlen($cep) === 8 && hash_equals($wantedCep, $cep);
        // Não aceita resultado de outro CEP quando o provedor informa o CEP retornado.
        if ($cep !== '' && strlen($cep) === 8 && !$cepMatches) continue;

        $cityValues = [];
        foreach (['city', 'town', 'village', 'municipality', 'county'] as $key) {
            if (!empty($address[$key])) $cityValues[] = normalizedLocationText((string) $address[$key]);
        }
        $cityMatches = in_array($wantedCity, $cityValues, true);
        if (!$cityMatches) continue;

        $iso = strtoupper((string) ($address['ISO3166-2-lvl4'] ?? ''));
        if ($wantedUf !== '' && $iso !== '' && $iso !== 'BR-' . $wantedUf) continue;
        $stateMatches = $wantedUf !== '' && $iso === 'BR-' . $wantedUf;

        $street = (string) ($address['road'] ?? $address['pedestrian'] ?? $address['residential']
            ?? $address['footway'] ?? $address['cycleway'] ?? '');
        if ($street === '' && in_array((string) ($candidate['type'] ?? ''), ['road', 'residential', 'pedestrian'], true)) {
            $street = (string) ($candidate['name'] ?? '');
        }
        $streetMatches = $wantedStreet !== '' && $street !== '' && $streetKey($street) === $wantedStreet;

        $number = trim(normalizedLocationText((string) ($address['house_number'] ?? '')));
        $numberMatches = $wantedNumber !== '' && $number !== '' && $number === $wantedNumber;
        if ($number !== '' && $wantedNumber !== '' && !$numberMatches && $streetMatches) continue;

        $district = trim(normalizedLocationText((string) ($address['suburb'] ?? $address['neighbourhood'] ?? $address['quarter'] ?? '')));
        $districtMatches = $district !== '' && $wantedDistrict !== '' && $district === $wantedDistrict;
        $type = (string) ($candidate['addresstype'] ?? $candidate['type'] ?? '');

        // Pontuação: CEP exato é obrigatório quando disponível; rua/número refinam o ponto.
        $score = ($cepMatches ? 100 : 0)
            + ($cityMatches ? 30 : 0)
            + ($stateMatches ? 15 : 0)
            + ($streetMatches ? 40 : 0)
            + ($numberMatches ? 80 : 0)
            + ($districtMatches ? 10 : 0);

        // Não usar um resultado genérico de cidade/estado como se fosse o endereço.
        $isPostcode = $type === 'postcode' || $type === 'postal_code';
        if (!$streetMatches && !$isPostcode && !$cepMatches) continue;
        if (!$streetMatches && !$isPostcode && $cepMatches) continue;
        if ($isPostcode && !$cepMatches) continue;
        if ($score <= $bestScore) continue;

        $precision = $numberMatches ? 'numero' : ($streetMatches ? 'rua' : 'cep');
        $bestScore = $score;
        $best = [
            'latitude' => (float) $candidate['lat'],
            'longitude' => (float) $candidate['lon'],
            'label' => clean((string) ($candidate['display_name'] ?? ''), 500),
            'precision' => $precision,
        ];
    }
    return $best;
}

function resolveCoordinates(array $local): ?array
{
    return geocodeWithNominatim($local);
}

function normalizePlaceInput(array $source): array
{
    $required = ['nome', 'descricao', 'tipo', 'cep', 'logradouro', 'numero', 'bairro', 'cidade', 'uf', 'horario'];
    foreach ($required as $field) {
        if (trim((string) ($source[$field] ?? '')) === '') {
            out(false, ['message' => 'Preencha todos os campos obrigatórios.'], 422);
        }
    }
    $cep = preg_replace('/\D/', '', (string) $source['cep']);
    if (strlen($cep) !== 8) {
        out(false, ['message' => 'Informe um CEP válido com 8 números.'], 422);
    }
    $allowedAccessibility = ['libras', 'rampa', 'elevador', 'banheiro', 'piso_tatil', 'braille', 'atendimento_prioritario', 'vaga_pcd'];
    return [
        'nome' => clean((string) $source['nome'], 140),
        'descricao' => clean((string) $source['descricao'], 5000),
        'tipo' => clean((string) $source['tipo'], 80),
        'cep' => $cep,
        'logradouro' => clean((string) $source['logradouro'], 160),
        'numero' => clean((string) $source['numero'], 20),
        'complemento' => clean((string) ($source['complemento'] ?? ''), 100),
        'bairro' => clean((string) $source['bairro'], 100),
        'cidade' => clean((string) $source['cidade'], 100),
        'uf' => strtoupper(clean((string) $source['uf'], 2)),
        'horario' => clean((string) $source['horario'], 1000),
        'datas' => clean((string) ($source['datas'] ?? ''), 255),
        'acessibilidades' => array_values(array_intersect((array) ($source['acessibilidades'] ?? []), $allowedAccessibility)),
    ];
}

function coordinatesFromInput(array $source): array
{
    if (validCoordinates($source['latitude'] ?? null, $source['longitude'] ?? null)
        && hash_equals('1', (string) ($source['coordinates_confirmed'] ?? ''))) {
        return [(float) $source['latitude'], (float) $source['longitude']];
    }
    out(false, [
        'code' => 'coordinates_confirmation_required',
        'message' => 'Confirme o ponto exato no mapa antes de salvar o local.',
    ], 422);
}

function uploadImages(array $files): array
{
    $saved = [];
    $validated = [];
    $directory = dirname(__DIR__, 2) . '/static/uploads/locais';
    if (!is_dir($directory) && !mkdir($directory, 0775, true)) {
        out(false, ['message' => 'Diretório de imagens indisponível.'], 500);
    }

    $names = (array) ($files['name'] ?? []);
    $sent = count(array_filter($names, static fn($name): bool => trim((string) $name) !== ''));
    if ($sent > 10) {
        out(false, ['message' => 'Envie no máximo 10 imagens por estabelecimento.'], 422);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    foreach ($names as $index => $unused) {
        $error = (int) ($files['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK || (int) ($files['size'][$index] ?? 0) > 5 * 1024 * 1024) {
            out(false, ['message' => 'Cada imagem deve ter no máximo 5 MB.'], 422);
        }
        $temporary = (string) ($files['tmp_name'][$index] ?? '');
        if ($temporary === '' || !is_uploaded_file($temporary)) {
            out(false, ['message' => 'Upload de imagem inválido.'], 422);
        }
        $mime = $finfo->file($temporary);
        if (!isset($allowed[$mime])) {
            out(false, ['message' => 'Use imagens JPG, PNG ou WebP.'], 422);
        }
        $validated[] = [$temporary, $allowed[$mime]];
    }

    foreach ($validated as [$temporary, $extension]) {
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($temporary, $directory . '/' . $name)) {
            out(false, ['message' => 'Falha ao salvar uma imagem.'], 500);
        }
        $url = '../static/uploads/locais/' . $name;
        stageStoredUpload($url);
        $saved[] = $url;
    }
    return $saved;
}

function fetchPlace(PDO $pdo, int $id): array|false
{
    $statement = $pdo->prepare("SELECT l.*, u.nm_usuario autor, u.is_community_user,
        COALESCE(AVG(a.nota),0) nota_media, COUNT(a.id_avaliacao) total_avaliacoes
        FROM locais l
        JOIN usuario u ON u.id_usuario=l.id_usuario_criador
        LEFT JOIN avaliacoes a ON a.id_local=l.id_local
        WHERE l.id_local=? AND l.status='aprovado'
        GROUP BY l.id_local");
    $statement->execute([$id]);
    return $statement->fetch();
}

try {
    if ($action === 'list') {
        $query = clean((string) ($_GET['q'] ?? ''), 80);
        $type = clean((string) ($_GET['type'] ?? ''), 80);
        $accessibility = clean((string) ($_GET['accessibility'] ?? ''), 40);
        $allowedAccessibility = ['libras', 'rampa', 'elevador', 'banheiro', 'piso_tatil', 'braille', 'atendimento_prioritario', 'vaga_pcd'];
        $where = ["l.status='aprovado'"];
        $parameters = [];
        if ($query !== '') {
            $where[] = '(l.nome LIKE ? OR l.tipo LIKE ? OR l.cidade LIKE ? OR l.bairro LIKE ?)';
            $like = "%$query%";
            array_push($parameters, $like, $like, $like, $like);
        }
        if ($type !== '') {
            $where[] = 'l.tipo=?';
            $parameters[] = $type;
        }
        if (in_array($accessibility, $allowedAccessibility, true)) {
            $where[] = 'JSON_CONTAINS(l.acessibilidades,JSON_QUOTE(?))';
            $parameters[] = $accessibility;
        }
        $sql = "SELECT l.*,u.nm_usuario autor,u.is_community_user,COALESCE(AVG(a.nota),0) nota_media,COUNT(a.id_avaliacao) total_avaliacoes
            FROM locais l JOIN usuario u ON u.id_usuario=l.id_usuario_criador
            LEFT JOIN avaliacoes a ON a.id_local=l.id_local
            WHERE " . implode(' AND ', $where) . '
            GROUP BY l.id_local ORDER BY l.criado_em DESC LIMIT 1000';
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        out(true, ['locais' => $statement->fetchAll()]);
    }

    if ($action === 'popular') {
        $statement = $pdo->query("SELECT l.*,u.nm_usuario autor,u.is_community_user,COALESCE(AVG(a.nota),0) nota_media,COUNT(a.id_avaliacao) total_avaliacoes
            FROM locais l JOIN usuario u ON u.id_usuario=l.id_usuario_criador
            LEFT JOIN avaliacoes a ON a.id_local=l.id_local
            WHERE l.status='aprovado' GROUP BY l.id_local
            ORDER BY nota_media DESC,total_avaliacoes DESC,l.visualizacoes DESC LIMIT 4");
        out(true, ['locais' => $statement->fetchAll()]);
    }

    if ($action === 'preview_geocode') {
        csrf();
        $managedId = (int) ($_POST['id_local'] ?? 0);
        if ($managedId > 0) {
            findManagedPlace($pdo, $uid, $managedId);
        } elseif (!canPublishPlace($pdo, $uid)) {
            out(false, ['message' => 'Você não tem permissão para cadastrar locais.'], 403);
        }
        $place = [
            'cep' => clean((string) ($_POST['cep'] ?? ''), 9),
            'logradouro' => clean((string) ($_POST['logradouro'] ?? ''), 160),
            'numero' => clean((string) ($_POST['numero'] ?? ''), 20),
            'bairro' => clean((string) ($_POST['bairro'] ?? ''), 100),
            'cidade' => clean((string) ($_POST['cidade'] ?? ''), 100),
            'uf' => strtoupper(clean((string) ($_POST['uf'] ?? ''), 2)),
        ];
        $coordinates = resolveCoordinates($place);
        if (!$coordinates) {
            out(false, ['code' => 'coordinates_required', 'message' => 'Endereço não encontrado automaticamente. Clique no mapa para marcar o ponto exato.'], 404);
        }
        out(true, $coordinates);
    }

    if ($action === 'geocode') {
        csrf();
        $id = (int) ($_POST['id'] ?? 0);
        $statement = $pdo->prepare("SELECT id_local,logradouro,numero,bairro,cidade,uf,cep,latitude,longitude,coordinates_confirmed FROM locais WHERE id_local=? AND status='aprovado'");
        $statement->execute([$id]);
        $local = $statement->fetch();
        if (!$local) {
            out(false, ['message' => 'Local não encontrado.'], 404);
        }
        if ((bool) $local['coordinates_confirmed'] && validCoordinates($local['latitude'], $local['longitude'])) {
            out(true, ['latitude' => (float) $local['latitude'], 'longitude' => (float) $local['longitude']]);
        }
        $coordinates = resolveCoordinates($local);
        if (!$coordinates || $coordinates['precision'] !== 'numero') {
            out(false, ['message' => 'Este local precisa ter o ponto confirmado. Edite-o e marque a posição exata no mapa.'], 409);
        }
        // Preserve a confirmação manual se o endereço mudou durante a consulta.
        $update = $pdo->prepare("UPDATE locais SET latitude=?,longitude=?,coordinates_confirmed=1
            WHERE id_local=? AND status='aprovado' AND coordinates_confirmed=0
            AND logradouro <=> ? AND numero <=> ? AND bairro <=> ? AND cidade <=> ? AND uf <=> ? AND cep <=> ?");
        $update->execute([$coordinates['latitude'], $coordinates['longitude'], $id,
            $local['logradouro'], $local['numero'], $local['bairro'], $local['cidade'], $local['uf'], $local['cep']]);
        if (!$update->rowCount()) {
            $statement->execute([$id]);
            $current = $statement->fetch();
            if (!$current || !(bool) $current['coordinates_confirmed'] || !validCoordinates($current['latitude'], $current['longitude'])) {
                out(false, ['message' => 'O endereço mudou. Atualize a listagem antes de localizar novamente.'], 409);
            }
            out(true, ['latitude' => (float) $current['latitude'], 'longitude' => (float) $current['longitude']]);
        }
        out(true, ['latitude' => $coordinates['latitude'], 'longitude' => $coordinates['longitude']]);
    }

    if ($action === 'detail') {
        $id = (int) ($_GET['id'] ?? 0);
        if (($_GET['track'] ?? '1') !== '0') {
            $pdo->prepare("UPDATE locais SET visualizacoes=visualizacoes+1 WHERE id_local=? AND status='aprovado'")->execute([$id]);
        }
        $local = fetchPlace($pdo, $id);
        if (!$local) {
            out(false, ['message' => 'Local não encontrado.'], 404);
        }
        $statement = $pdo->prepare('SELECT a.*,u.nm_usuario autor,u.is_community_user FROM avaliacoes a JOIN usuario u ON u.id_usuario=a.id_usuario WHERE a.id_local=? ORDER BY a.criado_em DESC');
        $statement->execute([$id]);
        out(true, ['local' => $local, 'avaliacoes' => $statement->fetchAll()]);
    }

    if ($action === 'create') {
        csrf();
        if (!canPublishPlace($pdo, $uid)) {
            out(false, ['message' => 'Apenas usuários comunitários e administradores podem cadastrar locais.'], 403);
        }
        $place = normalizePlaceInput($_POST);
        $coordinates = coordinatesFromInput($_POST);
        $images = uploadImages($_FILES['imagens'] ?? []);
        if (!$images) {
            out(false, ['message' => 'Envie pelo menos uma imagem.'], 422);
        }
        $statement = $pdo->prepare('INSERT INTO locais (
            id_usuario_criador,nome,descricao,tipo,cep,logradouro,numero,complemento,bairro,cidade,uf,latitude,longitude,
            coordinates_confirmed,horario_funcionamento,datas_funcionamento,acessibilidades,imagem_principal,galeria
        ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $statement->execute([
            $uid, $place['nome'], $place['descricao'], $place['tipo'], $place['cep'], $place['logradouro'], $place['numero'],
            $place['complemento'], $place['bairro'], $place['cidade'], $place['uf'], $coordinates[0], $coordinates[1], 1,
            $place['horario'], $place['datas'], json_encode($place['acessibilidades']), $images[0], json_encode($images),
        ]);
        commitStoredUploads();
        $id = (int) $pdo->lastInsertId();
        out(true, ['id' => $id, 'local' => fetchPlace($pdo, $id), 'message' => 'Local publicado com sucesso.']);
    }

    if ($action === 'update') {
        csrf();
        $id = (int) ($_POST['id_local'] ?? 0);
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT id_local FROM locais WHERE id_local = ? FOR UPDATE');
        $lock->execute([$id]);
        $current = findManagedPlace($pdo, $uid, $id);
        $place = normalizePlaceInput($_POST);
        $coordinates = coordinatesFromInput($_POST);
        $newImages = uploadImages($_FILES['imagens'] ?? []);
        $images = $newImages ?: (json_decode((string) $current['galeria'], true) ?: [(string) $current['imagem_principal']]);

        $statement = $pdo->prepare('UPDATE locais SET
            nome=?,descricao=?,tipo=?,cep=?,logradouro=?,numero=?,complemento=?,bairro=?,cidade=?,uf=?,latitude=?,longitude=?,coordinates_confirmed=1,
            horario_funcionamento=?,datas_funcionamento=?,acessibilidades=?,imagem_principal=?,galeria=?
            WHERE id_local=?');
        $statement->execute([
            $place['nome'], $place['descricao'], $place['tipo'], $place['cep'], $place['logradouro'], $place['numero'],
            $place['complemento'], $place['bairro'], $place['cidade'], $place['uf'], $coordinates[0], $coordinates[1],
            $place['horario'], $place['datas'], json_encode($place['acessibilidades']), $images[0], json_encode($images), $id,
        ]);
        $pdo->commit();
        commitStoredUploads();
        if ($newImages) {
            $previous = json_decode((string) $current['galeria'], true);
            if (!is_array($previous)) $previous = [];
            $previous[] = (string) $current['imagem_principal'];
            foreach (array_unique($previous) as $url) {
                if (is_string($url) && preg_match('~^\.\./static/uploads/locais/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', $url)) {
                    removeStoredUpload($url);
                }
            }
        }
        out(true, ['local' => fetchPlace($pdo, $id), 'message' => 'Local atualizado com sucesso.']);
    }

    if ($action === 'delete') {
        csrf();
        $id = (int) ($_POST['id_local'] ?? 0);
        findManagedPlace($pdo, $uid, $id);
        $statement = $pdo->prepare("UPDATE locais SET status='rejeitado' WHERE id_local=? AND status='aprovado'");
        $statement->execute([$id]);
        out(true, ['id' => $id, 'message' => 'Local excluído com sucesso.']);
    }

    if ($action === 'review') {
        csrf();
        $id = (int) ($_POST['id_local'] ?? 0);
        $grade = (int) ($_POST['nota'] ?? 0);
        $text = clean((string) ($_POST['resenha'] ?? ''), 2000);
        if ($id < 1 || $grade < 1 || $grade > 5 || mb_strlen($text) < 3) {
            out(false, ['message' => 'Informe nota de 1 a 5 e uma resenha.'], 422);
        }
        $exists = $pdo->prepare("SELECT 1 FROM locais WHERE id_local=? AND status='aprovado'");
        $exists->execute([$id]);
        if (!$exists->fetchColumn()) {
            out(false, ['message' => 'Local não encontrado.'], 404);
        }
        $statement = $pdo->prepare('INSERT INTO avaliacoes(id_local,id_usuario,nota,resenha) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE nota=VALUES(nota),resenha=VALUES(resenha),atualizado_em=CURRENT_TIMESTAMP');
        $statement->execute([$id, $uid, $grade, $text]);
        out(true, ['message' => 'Avaliação salva.']);
    }

    out(false, ['message' => 'Ação inválida.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log($e->getMessage());
    out(false, ['message' => 'Não foi possível concluir a operação.'], 500);
}

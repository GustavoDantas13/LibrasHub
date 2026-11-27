<?php
require_once __DIR__ . '/../configs/api.php';
require_once __DIR__ . '/../configs/python.php';

header(
    "Content-Type: application/json; charset=utf-8"
);

ini_set(
    "display_errors",
    "0"
);

error_reporting(
    E_ALL
);

require_once __DIR__ . "/../configs/config.php";

apiMethod('POST');
if (empty($_SESSION['usuario_id'])) {
    apiReply(401, ['status' => 'erro', 'message' => 'Faça login para continuar.']);
}
apiCsrf('translator_reader_csrf', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
$readerId = (int) $_SESSION['usuario_id'];
$translationId = translationSessionId();
session_write_close();

if (
    !isset(
        $_FILES["frame"]
    )
) {

    apiReply(400, [
        "status" => "erro",
        "error" => "Nenhum frame recebido pelo PHP."
    ]);
}


if (
    $_FILES["frame"]["error"]
    !==
    UPLOAD_ERR_OK
) {

    apiReply(400, [
        "status" => "erro",
        "error" => "Erro no upload do frame.",
        "codigo" => $_FILES["frame"]["error"]
    ]);
}


$frame = $_FILES['frame'];
if (($frame['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    || !is_string($frame['tmp_name'] ?? null)
    || !is_uploaded_file($frame['tmp_name'])
    || ($frame['size'] ?? 0) < 1 || $frame['size'] > 4 * 1024 * 1024
    || (new finfo(FILEINFO_MIME_TYPE))->file($frame['tmp_name']) !== 'image/jpeg') {
    apiReply(422, ['status' => 'erro', 'message' => 'Envie um quadro JPEG válido de até 4 MB.']);
}

$tempDir = sys_get_temp_dir();


if (
    !is_dir(
        $tempDir
    )
) {

    if (
        !mkdir(
            $tempDir,
            0777,
            true
        )
    ) {

        apiReply(500, [
            "status" => "erro",
            "error" => "Não foi possível criar a pasta temporária."
        ]);
    }
}


$nomeArquivo =
    "frame_"
    .
    bin2hex(
        random_bytes(
            8
        )
    )
    .
    ".jpg";


$caminho =
    $tempDir
    .
    DIRECTORY_SEPARATOR
    .
    $nomeArquivo;


if (
    !move_uploaded_file(
        $_FILES["frame"]["tmp_name"],
        $caminho
    )
) {

    apiReply(500, [
        "status" => "erro",
        "error" => "Não foi possível salvar o frame temporariamente."
    ]);
}


register_shutdown_function(static function () use ($caminho): void {
    if (is_file($caminho)) @unlink($caminho);
});

if (
    !function_exists(
        "curl_init"
    )
) {

    @unlink(
        $caminho
    );

    apiReply(500, [
        "status" => "erro",
        "error" => "A extensão cURL do PHP não está habilitada."
    ]);
}


$curl =
    curl_init();


curl_setopt_array(
    $curl,
    [

        CURLOPT_URL =>
            pythonTranslatorUrl("/traducao_tempo_real"),

        CURLOPT_POST =>
            true,

        CURLOPT_RETURNTRANSFER =>
            true,

        CURLOPT_CONNECTTIMEOUT =>
            5,

        CURLOPT_TIMEOUT =>
            30,

        CURLOPT_POSTFIELDS => [
            "sessao_traducao" => $translationId,
            "frame" =>
                new CURLFile(
                    $caminho,
                    "image/jpeg",
                    "frame.jpg"
                )
        ]

    ]
);


$resposta =
    curl_exec(
        $curl
    );


$erroCurl =
    curl_error(
        $curl
    );


$codigoHttp =
    curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );


curl_close(
    $curl
);


if (
    is_file(
        $caminho
    )
) {

    @unlink(
        $caminho
    );
}


if ($resposta === false || $codigoHttp < 200 || $codigoHttp >= 300) {
    error_log("Falha de comunicação com o tradutor (HTTP {$codigoHttp}).");
    apiReply(502, ['status' => 'erro', 'message' => 'Reconhecimento temporariamente indisponível.']);
}
try {
    $json = json_decode($resposta, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($json) || !is_string($json['status'] ?? null)) {
        throw new UnexpectedValueException('Status do tradutor inválido.');
    }
} catch (JsonException | UnexpectedValueException $error) {
    apiReply(502, ['status' => 'erro', 'message' => 'Resposta inválida do tradutor.']);
}

// Registra somente traduções confirmadas. Frames de análise e resultados
// repetidos em poucos segundos não geram itens duplicados no histórico.
if (($json["status"] ?? "") === "traduzido") {
    $textoHistorico = trim((string) ($json["texto"] ?? $json["gesto"] ?? ""));
    $gestoHistorico = trim((string) ($json["gesto"] ?? ""));

    if ($textoHistorico !== "") {
        try {
            $idGesto = null;
            if ($gestoHistorico !== "") {
                $gestoStmt = $pdo->prepare(
                    "SELECT id_gesto FROM gesto WHERE LOWER(TRIM(nm_gesto)) = LOWER(TRIM(?)) LIMIT 1"
                );
                $gestoStmt->execute([$gestoHistorico]);
                $idEncontrado = $gestoStmt->fetchColumn();
                $idGesto = $idEncontrado ? (int) $idEncontrado : null;
            }

            $pdo->beginTransaction();
            $owner = $pdo->prepare('SELECT id_usuario FROM usuario WHERE id_usuario = ? FOR UPDATE');
            $owner->execute([$readerId]);
            $duplicado = $pdo->prepare(
                "SELECT id_historico FROM historico
                 WHERE id_usuario = ? AND origem = 'camera_tempo_real'
                   AND texto_resultado = ? AND criado_em >= DATE_SUB(NOW(), INTERVAL 8 SECOND)
                 LIMIT 1"
            );
            $duplicado->execute([$readerId, $textoHistorico]);

            if (!$duplicado->fetchColumn()) {
                $historicoStmt = $pdo->prepare(
                    "INSERT INTO historico (id_usuario,id_gesto,url_arquivo,origem,texto_resultado)
                     VALUES (?,?,NULL,'camera_tempo_real',?)"
                );
                $historicoStmt->execute([$readerId, $idGesto, $textoHistorico]);
                $json["historico_registrado"] = true;
            }
            $pdo->commit();
        } catch (PDOException $historicoError) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // A tradução continua sendo devolvida mesmo se o histórico estiver
            // temporariamente indisponível ou a migração ainda não foi aplicada.
            $json["historico_registrado"] = false;
        }
    }
}


apiReply(200, $json);

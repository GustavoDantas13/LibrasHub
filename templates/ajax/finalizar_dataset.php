<?php
require_once __DIR__ . '/../configs/translator_admin.php';
require_once __DIR__ . '/../configs/config.php';
$operationOwner = translatorAdmin($pdo, 'POST');


header("Content-Type: application/json; charset=utf-8");

ini_set("display_errors", "0");
ini_set("log_errors", "1");

error_reporting(E_ALL);

set_time_limit(0);


function responder(
    array $dados,
    int $codigo = 200
): void {
    apiReply($codigo, $dados);
}


if (
    !is_string($_POST["dataset"] ?? null) ||
    trim($_POST["dataset"]) === ""
) {

    responder([
        "success" => false,
        "error" => "Dataset não informado."
    ], 400);
}


if (!function_exists("curl_init")) {

    responder([
        "success" => false,
        "error" => "A extensão cURL do PHP não está habilitada."
    ], 500);
}


$dataset = trim(
    $_POST["dataset"]
);



if (mb_strlen($dataset) > 255 || preg_match('~[/\\\x00-\x1F]~', $dataset)
    || in_array($dataset, ['.', '..'], true)) {
    apiReply(422, ['message' => 'Nome de dataset inválido.']);
}
translatorDataset($pdo, $operationOwner, $dataset);
$curl = curl_init();


curl_setopt_array($curl, [

    CURLOPT_URL =>
        pythonTranslatorUrl("/finalizar_dataset"),

    CURLOPT_POST => true,

    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_POSTFIELDS => [
        "dataset" => $dataset
    ],

    CURLOPT_CONNECTTIMEOUT => 30,

    /*
     * O processamento dos vídeos pode demorar.
     */
    CURLOPT_TIMEOUT => 0,

    CURLOPT_HTTPHEADER => [
        "Accept: application/json"
    ]
]);


$resposta = curl_exec(
    $curl
);


$erroCurl = curl_error(
    $curl
);


$codigoHttp = curl_getinfo(
    $curl,
    CURLINFO_HTTP_CODE
);


if ($resposta === false) {

    responder([
        "success" => false,
        "error" => "Falha ao comunicar com o Flask.",
        "detalhes" => $erroCurl
    ], 502);
}


$json = json_decode(
    $resposta,
    true
);


if (!is_array($json)) {

    responder([
        "success" => false,
        "error" => "O Flask retornou uma resposta inválida.",
        "http_code_flask" => $codigoHttp,
        "resposta_flask" => $resposta,
        "erro_json" => json_last_error_msg()
    ], 502);
}


if (
    $codigoHttp < 200 ||
    $codigoHttp >= 300
) {

    $json["success"] = false;

    $json["http_code_flask"] =
        $codigoHttp;

    responder(
        $json,
        $codigoHttp
    );
}


if (($json["success"] ?? true) !== false) translatorDatasetRelease($pdo, $operationOwner);
responder($json, 200);
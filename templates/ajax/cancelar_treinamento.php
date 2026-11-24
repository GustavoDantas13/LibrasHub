<?php
require_once __DIR__ . '/../configs/translator_admin.php';
require_once __DIR__ . '/../configs/config.php';
$operationOwner = translatorAdmin($pdo, 'POST');


header("Content-Type: application/json; charset=utf-8");

ini_set("display_errors", "0");
ini_set("log_errors", "1");
error_reporting(E_ALL);

set_time_limit(30);


if (!function_exists("curl_init")) {

    apiReply(500, [
        "success" => false,
        "error" => "A extensão cURL do PHP não está habilitada."
    ]);
}

$jobId = translatorCheckJob($_POST["job_id"] ?? null);

$postFields = [];

if ($jobId !== "") {
    $postFields["job_id"] = $jobId;
}


$curl = curl_init();

curl_setopt_array($curl, [

    CURLOPT_URL =>
        pythonTranslatorUrl("/cancelar_treinamento"),

    CURLOPT_POST => true,

    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_POSTFIELDS => $postFields,

    CURLOPT_CONNECTTIMEOUT => 5,

    CURLOPT_TIMEOUT => 20,

    CURLOPT_HTTPHEADER => [
        "Accept: application/json"
    ]

]);

$resposta = curl_exec($curl);

$erroCurl = curl_error($curl);

$codigoHttp = curl_getinfo(
    $curl,
    CURLINFO_HTTP_CODE
);



if ($resposta === false) {

    apiReply(502, [
        "success" => false,
        "error" => "Não foi possível solicitar o cancelamento.",
        "detalhes" => $erroCurl
    ]);
}


$json = json_decode(
    $resposta,
    true
);

if (!is_array($json)) {

    apiReply(502, [
        "success" => false,
        "error" => "O Flask retornou uma resposta inválida.",
        "http_code_flask" => $codigoHttp,
        "resposta_flask" => $resposta,
        "erro_json" => json_last_error_msg()
    ]);
}



if ($codigoHttp >= 400) {

    http_response_code($codigoHttp);

} else {

    http_response_code(200);
}



apiReply($codigoHttp >= 400 ? $codigoHttp : 200, $json);

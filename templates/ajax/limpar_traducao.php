<?php
declare(strict_types=1);

require_once __DIR__ . '/../configs/api.php';
require_once __DIR__ . '/../configs/config.php';
require_once __DIR__ . '/../configs/python.php';

apiMethod('POST');
if (empty($_SESSION['usuario_id'])) apiReply(401, ['message' => 'Faça login para continuar.']);
apiCsrf('translator_reader_csrf', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

// Limpa apenas o estado de reconhecimento desta sessao autenticada.
$translationId = translationSessionId();
session_write_close();
if (!function_exists('curl_init')) {
    apiReply(502, ['message' => 'Reconhecimento temporariamente indisponível.']);
}
$curl = curl_init(pythonTranslatorUrl('/limpar_traducao'));
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => ['sessao_traducao' => $translationId],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 10,
]);
$resposta = curl_exec($curl);
$codigo = curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);
$json = is_string($resposta) ? json_decode($resposta, true) : null;
if ($codigo < 200 || $codigo >= 300 || !is_array($json) || empty($json['ok'])) {
    apiReply(502, ['message' => 'Não foi possível limpar a sessão do tradutor.']);
}
apiReply(200, ['message' => 'Texto da sessão de leitura limpo.']);

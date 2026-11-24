<?php
declare(strict_types=1);

require_once __DIR__ . '/../configs/api.php';
require_once __DIR__ . '/../configs/config.php';

apiMethod('POST');
if (empty($_SESSION['usuario_id'])) apiReply(401, ['message' => 'Faça login para continuar.']);
apiCsrf('translator_reader_csrf', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

// A interface limpa seu próprio texto. O contrato fornecido não demonstra
// que o reset do Python possa ser limitado à tradução deste usuário.
apiReply(200, ['message' => 'Texto da sessão de leitura limpo.']);

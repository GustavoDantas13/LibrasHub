<?php
declare(strict_types=1);

require_once __DIR__ . '/../configs/api.php';

// Endpoint legado aposentado. Cada processamento limpa apenas seu temporário.
apiReply(410, ['message' => 'A limpeza global de vídeos foi desativada.']);

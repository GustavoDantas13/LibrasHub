<?php
require_once __DIR__ . '/configs/config.php';

if (!empty($_SESSION['usuario_id'])) {
    header('Location: home.php', true, 303);
    exit;
}

$erro = '';
$TIPOS_PERMITIDOS = ['Usuário Comum', 'Usuário Comunitário'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(authPostString('nome'));
    $email = authNormalizeEmail(authPostString('email'));
    $type = authPostString('tipo_usuario');
    $password = authPostString('senha');
    $confirmation = authPostString('confirmar_senha');

    if (!authValidForm()) {
        $erro = 'O formulário expirou. Tente cadastrar novamente.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
        $erro = 'Informe um nome entre 2 e 120 caracteres.';
    } elseif (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido.';
    } elseif (!in_array($type, $TIPOS_PERMITIDOS, true)) {
        $erro = 'Selecione um tipo de usuário válido.';
    } elseif (mb_strlen($password) < 6 || strlen($password) > 72 || str_contains($password, chr(0))) {
        $erro = 'Use pelo menos 6 caracteres e no máximo 72 bytes na senha.';
    } elseif ($password !== $confirmation) {
        $erro = 'As senhas não coincidem.';
    } else {
        try {
            $exists = $pdo->prepare('SELECT id_usuario FROM usuario WHERE LOWER(TRIM(email_usuario)) = ? LIMIT 1');
            $exists->execute([$email]);
            if ($exists->fetchColumn()) {
                $erro = 'Já existe uma conta cadastrada com este e-mail.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $columns = $pdo->query('SHOW COLUMNS FROM usuario')->fetchAll(PDO::FETCH_COLUMN);
                $pdo->beginTransaction();

                // Preserve o perfil comunitário em bases web e nas que já usam o Selo.
                $hasCommunityFlag = in_array('is_community_user', $columns, true);
                $sql = 'INSERT INTO usuario (nm_usuario, email_usuario, senha_usuario, tp_usuario'
                    . ($hasCommunityFlag ? ', is_community_user) VALUES (?, ?, ?, ?, ?)' : ') VALUES (?, ?, ?, ?)');
                $values = [$name, $email, $hash, $type];
                if ($hasCommunityFlag) {
                    $values[] = (int) ($type === 'Usuário Comunitário');
                }

                $pdo->prepare($sql)->execute($values);
                $userId = (int) $pdo->lastInsertId();
                if (in_array('social_handle', $columns, true)) {
                    $pdo->prepare('UPDATE usuario SET social_handle = ? WHERE id_usuario = ?')
                        ->execute(['u' . $userId, $userId]);
                }
                $pdo->commit();

                authEstablishSession([
                    'id_usuario' => $userId, 'nm_usuario' => $name,
                    'email_usuario' => $email, 'tp_usuario' => $type,
                ]);
                header('Location: home.php', true, 303);
                exit;
            }
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $duplicate = $error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062;
            $erro = $duplicate
                ? 'Já existe uma conta cadastrada com este e-mail.'
                : 'Não foi possível concluir o cadastro agora. Tente novamente ou entre se a conta já tiver sido criada.';
            if (!$duplicate) {
                error_log('LibrasHub: falha no cadastro: ' . $error->getCode());
                http_response_code(503);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <link rel="icon" type="image/png" href="../static/images/librashub-logo.png">

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0, viewport-fit=cover"
    >

    <title>LibrasHub - Cadastro</title>

    <link
        rel="stylesheet"
        href="../static/css/style.css?v=80"
    >
    <link rel="stylesheet" href="../static/css/app-shell.css?v=80">
    <link rel="stylesheet" href="../static/css/auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

    <style>
        * {
            box-sizing: border-box;
        }

        html,
        body {
            width: 100%;
            max-width: 100%;
            overflow-x: hidden;
        }

        body {
            min-height: 100vh;
            min-height: 100dvh;
        }

        .auth-wrap {
            width: 100%;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: clamp(24px, 5vw, 56px) 20px;
        }

        .auth-box {
            width: min(100%, 46rem);
            max-width: 46rem;
            margin: 0 auto;
        }

        .auth-icon {
            font-size: clamp(2.2rem, 6vw, 3rem);
            line-height: 1;
        }

        .auth-title {
            font-size: clamp(1.55rem, 4vw, 2rem);
            line-height: 1.2;
        }

        .auth-subtitle {
            font-size: clamp(.88rem, 2vw, 1rem);
            line-height: 1.5;
        }

        .field {
            width: 100%;
        }

        .field input,
        .field select {
            width: 100%;
            max-width: 100%;
            min-height: 46px;
        }

        .btn.btn-block {
            width: 100%;
            min-height: 46px;
            white-space: normal;
        }

        .alert {
            width: 100%;
            max-width: 100%;
            overflow-wrap: anywhere;
        }

        .auth-footer {
            text-align: center;
            line-height: 1.6;
        }

        @media (max-width: 768px) {
            .auth-wrap {
                align-items: flex-start;
                padding: 34px 18px;
            }

            .auth-box {
                width: 100%;
                max-width: 520px;
            }
        }

        @media (max-width: 600px) {
            .auth-wrap {
                padding: 22px 14px;
            }

            .auth-box {
                padding: 22px 18px;
                border-radius: 14px;
            }

            .auth-title,
            .auth-subtitle,
            .auth-icon {
                text-align: center;
            }

            .field {
                margin-bottom: 14px;
            }

            .field label {
                display: block;
                margin-bottom: 6px;
            }

            .field input,
            .field select {
                min-height: 48px;
                font-size: 16px;
            }

            .btn.btn-block {
                min-height: 48px;
                font-size: 16px;
            }

            .alert {
                font-size: .9rem;
            }
        }

        @media (max-width: 380px) {
            .auth-wrap {
                padding: 14px 10px;
            }

            .auth-box {
                padding: 18px 14px;
                border-radius: 12px;
            }

            .auth-title {
                font-size: 1.45rem;
            }

            .auth-subtitle {
                font-size: .86rem;
            }
        }

        @media (min-width: 1200px) {
            .auth-box {
                max-width: 46rem;
            }
        }
    </style>

<link rel="stylesheet" href="../static/css/layout.css?v=82">
</head>

<body class="app-shell auth-page auth-register-page">


<div class="auth-wrap">


    <div class="auth-box">

        <a class="auth-brand" href="../index.php"><img src="../static/images/librashub-logo.png" alt=""><span class="librashub-wordmark"><span>Libras</span><span>Hub</span></span></a>


        <div class="auth-icon">

            <i class="fa-solid fa-user" aria-hidden="true"></i>

        </div>


        <div class="auth-title">

            Criar Conta

        </div>


        <div class="auth-subtitle">

            Cadastre-se no LibrasHub

        </div>


        <?php if ($erro): ?>

            <div class="alert alert-error" role="alert">

                <span aria-hidden="true">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                </span>

                <span>

                    <?= htmlspecialchars(
                        $erro,
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>

                </span>

            </div>

        <?php endif; ?>


        <form
            method="POST"
            action="cadastro.php"
        >
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(authFormToken(), ENT_QUOTES, 'UTF-8') ?>">



            <div class="field">

                <label for="nome">
                    Nome Completo
                </label>

                <input
                    type="text"
                    id="nome"
                    name="nome" minlength="2" maxlength="120"
                    placeholder="Seu nome"
                    autocomplete="name"
                    value="<?= htmlspecialchars(
                        authPostString("nome")
                        ?? "",
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>"
                    required
                >

            </div>


            <div class="field">

                <label for="email">
                    Email
                </label>

                <input
                    type="email"
                    id="email"
                    name="email" maxlength="255"
                    placeholder="seuemail@exemplo.com"
                    autocomplete="email"
                    value="<?= htmlspecialchars(
                        authPostString("email")
                        ?? "",
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>"
                    required
                >

            </div>


            <div class="field">

                <label for="tipo_usuario">
                    Tipo de Usuário
                </label>

                <select
                    name="tipo_usuario"
                    id="tipo_usuario"
                    required
                >

                    <?php foreach (
                        $TIPOS_PERMITIDOS
                        as $tipo
                    ): ?>

                        <option
                            value="<?= htmlspecialchars(
                                $tipo,
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>"
                            <?= (
                                (authPostString("tipo_usuario") ?: "Usuário Comum")
                                ===
                                $tipo
                            )
                                ? "selected"
                                : ""
                            ?>
                        >

                            <?= htmlspecialchars(
                                $tipo,
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <div class="field">

                <label for="senha">
                    Senha
                </label>

                <input
                    type="password"
                    id="senha"
                    name="senha"
                    placeholder="••••••••"
                    autocomplete="new-password"
                    required
                    minlength="6" maxlength="72"
                >

            </div>


            <div class="field">

                <label for="confirmar_senha">
                    Confirmar Senha
                </label>

                <input
                    type="password"
                    id="confirmar_senha"
                    name="confirmar_senha"
                    placeholder="••••••••"
                    autocomplete="new-password"
                    required
                    minlength="6" maxlength="72"
                >

            </div>


            <button
                type="submit"
                class="btn btn-block"
            >
                Criar Conta
            </button>


        </form>


        <div class="auth-footer">

            Já tem uma conta?

            <a href="Login.php">
                Entrar
            </a>

        </div>

        <a class="auth-back" href="../index.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Voltar para a página inicial</a>


    </div>


</div>


<script>
    const password = document.getElementById('senha');
    const confirmation = document.getElementById('confirmar_senha');

    const validatePasswords = () => {
        password.setCustomValidity(new TextEncoder().encode(password.value).length > 72
            ? 'Use uma senha de até 72 bytes.' : '');
        confirmation.setCustomValidity(confirmation.value && confirmation.value !== password.value
            ? 'As senhas não coincidem.' : '');
    };

    password.addEventListener('input', validatePasswords);
    confirmation.addEventListener('input', validatePasswords);
</script>
<script src="../static/js/password-toggle.js?v=1" defer></script>
<script src="../static/js/acessibility.js?v=82" defer></script>
<script src="../static/js/i18n.js" defer></script>
<?php require __DIR__ . '/partials/hand-talk.php'; ?>
</body>

</html>

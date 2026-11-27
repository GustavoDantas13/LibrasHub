<?php
require_once __DIR__ . '/configs/config.php';

$erro = '';
$allowedPages = [
    'home.php', 'comunidade.php', 'locais.php', 'social.php', 'chats.php',
    'leitor.php', 'upload.php', 'historico.php', 'ajuda.php', 'usuario.php',
    'perfil.php', 'configuracoes.php', 'admin.php', 'denuncias.php',
];
$requestedPage = $_POST['redirect'] ?? $_GET['redirect'] ?? '';
$redirect = in_array($requestedPage, $allowedPages, true) ? $requestedPage : 'home.php';

if (!empty($_SESSION['usuario_id'])) {
    header('Location: ' . $redirect, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = authNormalizeEmail(authPostString('email'));
    $password = authPostString('senha');

    if (!authValidForm()) {
        $erro = 'O formulário expirou. Tente entrar novamente.';
    } elseif ($password === '' || strlen($password) > 4096 || str_contains($password, chr(0))) {
        $erro = 'Informe uma senha válida.';
    } elseif (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido.';
    } else {
        try {
            $statement = $pdo->prepare('SELECT id_usuario, nm_usuario, email_usuario, senha_usuario, tp_usuario
                FROM usuario WHERE LOWER(TRIM(email_usuario)) = ? LIMIT 1');
            $statement->execute([$email]);
            $user = $statement->fetch();

            if (!$user || !authVerifyUserPassword($pdo, $user, $password)) {
                $erro = 'E-mail ou senha incorretos.';
            } else {
                authEstablishSession($user);
                try {
                    authRevokeRememberToken($pdo);
                    authCreateRememberToken($pdo, (int) $user['id_usuario']);
                } catch (Throwable $error) {
                    error_log('LibrasHub: token de login persistente indisponível.');
                    authForgetCookie();
                }
                header('Location: ' . $redirect, true, 303);
                exit;
            }
        } catch (Throwable $error) {
            error_log('LibrasHub: falha de autenticação: ' . $error->getCode());
            http_response_code(503);
            $erro = 'Não foi possível entrar agora. Tente novamente em instantes.';
        }
    }
}
?>
<!DOCTYPE html>

<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        LibrasHub - Login
    </title>

    <link rel="icon" type="image/png" href="../static/images/librashub-logo.png">

    <link
        rel="stylesheet"
        href="../static/css/style.css?v=80"
    >
    <link rel="stylesheet" href="../static/css/app-shell.css?v=80">
    <link rel="stylesheet" href="../static/css/auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">

<link rel="stylesheet" href="../static/css/layout.css?v=82">
</head>


<body class="app-shell auth-page">


<div class="auth-wrap">


    <div class="auth-box">

        <a class="auth-brand" href="../index.php"><img src="../static/images/librashub-logo.png" alt=""><span class="librashub-wordmark"><span>Libras</span><span>Hub</span></span></a>


        <div class="auth-icon">

            <i class="fa-solid fa-user" aria-hidden="true"></i>

        </div>


        <div class="auth-title">

            Entrar

        </div>


        <?php if (
            $redirect === "comunidade.php"
        ): ?>

            <div class="auth-subtitle">

                Entre para acessar a Comunidade

            </div>

        <?php else: ?>

            <div class="auth-subtitle">

                Acesse sua conta

            </div>

        <?php endif; ?>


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
            action="Login.php"
        >
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(authFormToken(), ENT_QUOTES, 'UTF-8') ?>">



            <input
                type="hidden"
                name="redirect"
                value="<?= htmlspecialchars(
                    $redirect,
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>"
            >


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
                        authPostString('email'),
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>"
                    required
                >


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
                    autocomplete="current-password"
                    required
                >


            </div>


            <button
                type="submit"
                class="btn btn-block"
            >

                Entrar

            </button>


        </form>


        <div class="auth-footer">

            Não tem uma conta?

            <a href="cadastro.php">

                Cadastre-se

            </a>

        </div>

        <a class="auth-back" href="../index.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Voltar para a página inicial</a>


    </div>


</div>


<script src="../static/js/password-toggle.js?v=1" defer></script>
<script src="../static/js/acessibility.js?v=82" defer></script>
<script src="../static/js/i18n.js" defer></script>
<?php require __DIR__ . '/partials/hand-talk.php'; ?>
</body>

</html>

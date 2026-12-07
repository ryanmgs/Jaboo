<?php

require_once __DIR__ . "/includes/database.php";
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/includes/seguranca.php";

jaboo_redirecionar_logado();

$erro = "";
$modo = $_GET["modo"] ?? "entrar";

$emailLogin = "";
$nomeCadastro = "";
$emailCadastro = "";
$perguntaCadastro = "";
$perguntasSeguranca = jaboo_perguntas_seguranca();

if (!in_array($modo, ["entrar", "cadastrar"], true)) {
    $modo = "entrar";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    jaboo_validar_csrf();

    $acao = $_POST["acao"] ?? "";


    if ($acao === "entrar") {

        $emailLogin = strtolower(trim((string) ($_POST["email"] ?? "")));
        $senha = $_POST["senha"] ?? "";

        if (!filter_var($emailLogin, FILTER_VALIDATE_EMAIL)) {
            $erro = "Informe um endereço de e-mail válido.";
        } elseif ($senha === "") {
            $erro = "Informe sua senha.";
        } else {

            $sql = "SELECT id, nome, email, senha_hash
                    FROM usuarios
                    WHERE email = ? AND ativo = 1
                    LIMIT 1";

            $stmt = $conexao->prepare($sql);

            if ($stmt) {

                $stmt->bind_param("s", $emailLogin);
                $stmt->execute();

                $resultado = $stmt->get_result();
                $usuario = $resultado->fetch_assoc();

                $stmt->close();

                if ($usuario && password_verify($senha, $usuario["senha_hash"])) {

                    session_regenerate_id(true);

                    $_SESSION["usuario_id"] = (int) $usuario["id"];
                    $_SESSION["usuario_nome"] = $usuario["nome"];
                    $_SESSION["usuario_email"] = $usuario["email"];

                    $_SESSION["usuario"] = [
                        "id" => (int) $usuario["id"],
                        "nome" => $usuario["nome"],
                        "email" => $usuario["email"]
                    ];

                    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

                    if (password_needs_rehash(
                        $usuario["senha_hash"],
                        defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT
                    )) {

                        $novoHash = password_hash(
                            $senha,
                            defined("PASSWORD_ARGON2ID") ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT
                        );

                        $update = $conexao->prepare(
                            "UPDATE usuarios SET senha_hash = ? WHERE id = ?"
                        );

                        if ($update) {
                            $idUsuario = (int) $usuario["id"];
                            $update->bind_param("si", $novoHash, $idUsuario);
                            $update->execute();
                            $update->close();
                        }
                    }

                    header("Location: index.php");
                    exit;

                } else {
                    $erro = "E-mail ou senha incorretos.";
                }

            } else {
                $erro = "Não foi possível realizar o login. Tente novamente.";
            }
        }

        $modo = "entrar";
    }


    elseif ($acao === "cadastrar") {

        $nomeCadastro = trim($_POST["nome"] ?? "");
        $emailCadastro = strtolower(trim((string) ($_POST["email"] ?? "")));
        $perguntaCadastro = trim((string) ($_POST["pergunta_seguranca"] ?? ""));
        $respostaCadastro = jaboo_normalizar_resposta_seguranca((string) ($_POST["resposta_seguranca"] ?? ""));
        $senha = $_POST["senha"] ?? "";
        $confirmarSenha = $_POST["confirmar_senha"] ?? "";

        if (mb_strlen($nomeCadastro) < 2 || mb_strlen($nomeCadastro) > 100) {
            $erro = "O nome deve ter entre 2 e 100 caracteres.";

        } elseif (!filter_var($emailCadastro, FILTER_VALIDATE_EMAIL)) {
            $erro = "Informe um endereço de e-mail válido.";

        } elseif (strlen($emailCadastro) > 190) {
            $erro = "O endereço de e-mail é muito longo.";

        } elseif (!array_key_exists($perguntaCadastro, $perguntasSeguranca)) {
            $erro = "Selecione uma pergunta de segurança.";

        } elseif (mb_strlen($respostaCadastro) < 2 || mb_strlen($respostaCadastro) > 120) {
            $erro = "A resposta de segurança deve ter entre 2 e 120 caracteres.";

        } elseif (strlen($senha) < 8) {
            $erro = "A senha precisa ter pelo menos 8 caracteres.";

        } elseif ($senha !== $confirmarSenha) {
            $erro = "As senhas não são iguais.";

        } else {

            $sqlVerificar = "SELECT id FROM usuarios WHERE email = ? LIMIT 1";
            $stmtVerificar = $conexao->prepare($sqlVerificar);

            if ($stmtVerificar) {

                $stmtVerificar->bind_param("s", $emailCadastro);
                $stmtVerificar->execute();

                $resultado = $stmtVerificar->get_result();
                $emailExiste = $resultado->num_rows > 0;

                $stmtVerificar->close();

                if ($emailExiste) {
                    $erro = "Este e-mail já está cadastrado.";

                } else {

                    $algoritmo = defined("PASSWORD_ARGON2ID")
                        ? PASSWORD_ARGON2ID
                        : PASSWORD_DEFAULT;

                    $senhaHash = password_hash($senha, $algoritmo);

                    $respostaSegurancaHash = jaboo_hash_resposta_seguranca($respostaCadastro);

                    $sqlCadastro = "INSERT INTO usuarios
                                    (nome, email, senha_hash, pergunta_seguranca, resposta_seguranca_hash)
                                    VALUES (?, ?, ?, ?, ?)";

                    $stmtCadastro = $conexao->prepare($sqlCadastro);

                    if ($stmtCadastro) {

                        $stmtCadastro->bind_param(
                            "sssss",
                            $nomeCadastro,
                            $emailCadastro,
                            $senhaHash,
                            $perguntaCadastro,
                            $respostaSegurancaHash
                        );

                        if ($stmtCadastro->execute()) {

                            $novoId = (int) $conexao->insert_id;

                            session_regenerate_id(true);

                            $_SESSION["usuario_id"] = $novoId;
                            $_SESSION["usuario_nome"] = $nomeCadastro;
                            $_SESSION["usuario_email"] = $emailCadastro;

                            $_SESSION["usuario"] = [
                                "id" => $novoId,
                                "nome" => $nomeCadastro,
                                "email" => $emailCadastro
                            ];

                            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

                            $stmtCadastro->close();

                            header("Location: index.php");
                            exit;

                        } else {

                            if ($conexao->errno === 1062) {
                                $erro = "Este e-mail já está cadastrado.";
                            } else {
                                $erro = "Não foi possível criar sua conta. Tente novamente.";
                            }

                            $stmtCadastro->close();
                        }

                    } else {
                        $erro = "Não foi possível preparar o cadastro.";
                    }
                }

            } else {
                $erro = "Não foi possível verificar o e-mail.";
            }
        }

        $modo = "cadastrar";
    }
}

$tokenCSRF = jaboo_csrf_token();

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>JABOO | Acesse sua conta</title>

    <link rel="icon" type="image/png" href="assets/imagens/Logo.png">
    <link rel="stylesheet" href="assets/login.css?v=<?= filemtime(__DIR__ . '/assets/login.css') ?>">
</head>

<body>

    <main class="auth-container <?= $modo === "cadastrar" ? "modo-cadastro" : "" ?>">

        <section class="auth-intro">

            <div class="intro-brand">
                <img
                    src="assets/imagens/Logo.png"
                    alt="JABOO"
                    class="intro-brand-icon"
                >

                <span>JABOO</span>
            </div>

            <div class="intro-content">

                <span class="intro-eyebrow">SUA VIDA FINANCEIRA</span>

                <h1>
                    Construa seu futuro
                    <span>Um passo de cada vez!</span>
                </h1>

                <p>
                    Organize suas finanças, acompanhe seus objetivos
                    e tenha mais controle sobre suas escolhas.
                </p>

            </div>

            <div class="intro-bottom">
                <span class="intro-line"></span>
                <p>Pequenos passos. Grandes conquistas.</p>
            </div>

        </section>



        <section class="auth-scene">

            <div class="auth-card-inner">


                <div
                    class="auth-face auth-face--front"
                    aria-hidden="<?= $modo === "cadastrar" ? "true" : "false" ?>"
                    <?= $modo === "cadastrar" ? "inert" : "" ?>
                >

                    <div class="auth-header">

                        <div class="logo">
                            <img
                                src="assets/imagens/Logo.png"
                                alt="JABOO"
                                class="logo-icon"
                            >

                            <span>JABOO</span>
                        </div>

                        <h2>Bem-vindo de volta!</h2>

                        <p class="auth-subtitle">
                            Entre na sua conta para continuar.
                        </p>

                    </div>

                    <?php if ($erro !== "" && $modo === "entrar"): ?>
                        <div class="message-error" role="alert">
                            <?= htmlspecialchars($erro, ENT_QUOTES, "UTF-8") ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php" class="auth-form">

                        <input type="hidden" name="csrf_token"
                               value="<?= htmlspecialchars($tokenCSRF, ENT_QUOTES, "UTF-8") ?>">

                        <input type="hidden" name="acao" value="entrar">

                        <div class="input-group">
                            <label for="login-email">E-mail</label>

                            <input
                                type="email"
                                id="login-email"
                                name="email"
                                placeholder="seuemail@exemplo.com"
                                value="<?= htmlspecialchars($emailLogin, ENT_QUOTES, "UTF-8") ?>"
                                maxlength="190"
                                autocomplete="email"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="login-senha">Senha</label>

                            <input
                                type="password"
                                id="login-senha"
                                name="senha"
                                placeholder="Digite sua senha"
                                autocomplete="current-password"
                                required
                            >
                        </div>

                        <button type="submit" class="btn-primary">
                            Entrar na minha conta
                            <span class="btn-arrow">→</span>
                        </button>

                    </form>

                    <div class="auth-recovery-link">
                        <a href="recuperar_senha.php">Esqueci minha senha</a>
                    </div>

                    <div class="auth-footer">
                        <p>
                            Ainda não tem uma conta?
                            <button type="button" class="auth-switch" data-mode="cadastrar">
                                Criar conta
                            </button>
                        </p>
                    </div>

                </div>



                <div
                    class="auth-face auth-face--back"
                    aria-hidden="<?= $modo === "cadastrar" ? "false" : "true" ?>"
                    <?= $modo !== "cadastrar" ? "inert" : "" ?>
                >

                    <div class="auth-header">

                        <div class="logo">
                            <img
                                src="assets/imagens/Logo.png"
                                alt="JABOO"
                                class="logo-icon"
                            >

                            <span>JABOO</span>
                        </div>

                        <h2>Crie sua conta</h2>

                        <p class="auth-subtitle">
                            Comece a organizar sua vida financeira.
                        </p>

                    </div>

                    <?php if ($erro !== "" && $modo === "cadastrar"): ?>
                        <div class="message-error" role="alert">
                            <?= htmlspecialchars($erro, ENT_QUOTES, "UTF-8") ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php?modo=cadastrar" class="auth-form">

                        <input type="hidden" name="csrf_token"
                               value="<?= htmlspecialchars($tokenCSRF, ENT_QUOTES, "UTF-8") ?>">

                        <input type="hidden" name="acao" value="cadastrar">

                        <div class="input-group">
                            <label for="cadastro-nome">Nome completo</label>

                            <input
                                type="text"
                                id="cadastro-nome"
                                name="nome"
                                placeholder="Como podemos te chamar?"
                                value="<?= htmlspecialchars($nomeCadastro, ENT_QUOTES, "UTF-8") ?>"
                                minlength="2"
                                maxlength="100"
                                autocomplete="name"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="cadastro-email">E-mail</label>

                            <input
                                type="email"
                                id="cadastro-email"
                                name="email"
                                placeholder="seuemail@exemplo.com"
                                value="<?= htmlspecialchars($emailCadastro, ENT_QUOTES, "UTF-8") ?>"
                                maxlength="190"
                                autocomplete="email"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="cadastro-pergunta">Pergunta de segurança</label>
                            <select
                                id="cadastro-pergunta"
                                name="pergunta_seguranca"
                                required
                            >
                                <option value="">Escolha uma pergunta</option>
                                <?php foreach ($perguntasSeguranca as $chavePergunta => $textoPergunta): ?>
                                    <option
                                        value="<?= htmlspecialchars($chavePergunta, ENT_QUOTES, "UTF-8") ?>"
                                        <?= $perguntaCadastro === $chavePergunta ? "selected" : "" ?>
                                    >
                                        <?= htmlspecialchars($textoPergunta, ENT_QUOTES, "UTF-8") ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="input-group">
                            <label for="cadastro-resposta">Resposta de segurança</label>
                            <input
                                type="password"
                                id="cadastro-resposta"
                                name="resposta_seguranca"
                                placeholder="Digite uma resposta que você lembre"
                                minlength="2"
                                maxlength="120"
                                autocomplete="off"
                                required
                            >
                            <small class="auth-field-help">Você usará essa resposta caso precise recuperar sua senha. A resposta não diferencia letras maiúsculas de minúsculas.</small>
                        </div>

                        <div class="input-group">
                            <label for="cadastro-senha">Senha</label>

                            <input
                                type="password"
                                id="cadastro-senha"
                                name="senha"
                                placeholder="Mínimo de 8 caracteres"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="cadastro-confirmar">Confirmar senha</label>

                            <input
                                type="password"
                                id="cadastro-confirmar"
                                name="confirmar_senha"
                                placeholder="Digite sua senha novamente"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                        </div>

                        <button type="submit" class="btn-primary">
                            Criar minha conta
                            <span class="btn-arrow">→</span>
                        </button>

                    </form>

                    <div class="auth-footer">
                        <p>
                            Já possui uma conta?
                            <button type="button" class="auth-switch" data-mode="entrar">
                                Fazer login
                            </button>
                        </p>
                    </div>

                </div>

            </div>

        </section>

    </main>



    <script>
    const container = document.querySelector(".auth-container");
    const card = document.querySelector(".auth-card-inner");

    const faceLogin = document.querySelector(".auth-face--front");
    const faceCadastro = document.querySelector(".auth-face--back");

    function mudarModo(modo, atualizarHistorico = true) {

        const cadastroAtivo = modo === "cadastrar";

        card.classList.toggle("modo-cadastro", cadastroAtivo);
        container.classList.toggle("modo-cadastro", cadastroAtivo);

        faceLogin.inert = cadastroAtivo;
        faceCadastro.inert = !cadastroAtivo;

        faceLogin.setAttribute(
            "aria-hidden",
            cadastroAtivo ? "true" : "false"
        );

        faceCadastro.setAttribute(
            "aria-hidden",
            cadastroAtivo ? "false" : "true"
        );

        if (atualizarHistorico) {
            const novaUrl = cadastroAtivo
                ? "login.php?modo=cadastrar"
                : "login.php";

            history.replaceState(null, "", novaUrl);
        }

        const faceAtiva = cadastroAtivo
            ? faceCadastro
            : faceLogin;

        const primeiroCampo = faceAtiva.querySelector(
            "input:not([type='hidden'])"
        );

        if (primeiroCampo) {
            setTimeout(() => primeiroCampo.focus(), 450);
        }
    }

    document.querySelectorAll(".auth-switch").forEach(botao => {
        botao.addEventListener("click", () => {
            mudarModo(botao.dataset.mode);
        });
    });

    window.addEventListener("popstate", () => {
        const parametros = new URLSearchParams(window.location.search);

        mudarModo(
            parametros.get("modo") === "cadastrar"
                ? "cadastrar"
                : "entrar",
            false
        );
    });

    const parametros = new URLSearchParams(window.location.search);

    mudarModo(
        parametros.get("modo") === "cadastrar"
            ? "cadastrar"
            : "entrar",
        false
    );
</script>


<script>
document.addEventListener("DOMContentLoaded", function () {

    const formularios = document.querySelectorAll(".auth-form");

    formularios.forEach(function (formulario) {

        formulario.addEventListener("submit", function (event) {

            if (formulario.dataset.enviando === "true") {
                event.preventDefault();
                return;
            }

            formulario.dataset.enviando = "true";

            document.body.classList.add("jaboo-saindo");

            event.preventDefault();

            const tempo = window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            ).matches ? 0 : 220;

            setTimeout(function () {
                formulario.submit();
            }, tempo);

        });

    });

});
</script>


</body>
</html>
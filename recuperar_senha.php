[<?php

require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/seguranca.php';

$perguntasSeguranca = jaboo_perguntas_seguranca();
$erro = '';
$sucesso = '';
$email = '';
$perguntaInformada = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    jaboo_validar_csrf();

    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $pergunta = trim((string) ($_POST['pergunta_seguranca'] ?? ''));
    $perguntaInformada = $pergunta;
    $resposta = jaboo_normalizar_resposta_seguranca((string) ($_POST['resposta_seguranca'] ?? ''));
    $senhaNova = (string) ($_POST['senha_nova'] ?? '');
    $confirmarSenha = (string) ($_POST['confirmar_senha'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $erro = 'Informe um e-mail válido.';
    } elseif (!array_key_exists($pergunta, $perguntasSeguranca)) {
        $erro = 'Selecione a pergunta de segurança que você cadastrou.';
    } elseif (mb_strlen($resposta) < 2 || mb_strlen($resposta) > 120) {
        $erro = 'Informe a resposta de segurança cadastrada.';
    } elseif (strlen($senhaNova) < 8) {
        $erro = 'A nova senha precisa ter pelo menos 8 caracteres.';
    } elseif ($senhaNova !== $confirmarSenha) {
        $erro = 'A confirmação da nova senha não corresponde.';
    } else {
        $chaveTentativa = jaboo_chave_tentativa_recuperacao($email);
        $tentativas = 0;
        $bloqueadoAte = null;

        $stmtTentativas = $conexao->prepare(
            'SELECT tentativas, bloqueado_ate
             FROM recuperacao_tentativas
             WHERE chave_hash = ?
             LIMIT 1'
        );
        $stmtTentativas->bind_param('s', $chaveTentativa);
        $stmtTentativas->execute();
        $registroTentativas = $stmtTentativas->get_result()->fetch_assoc();
        $stmtTentativas->close();

        if ($registroTentativas) {
            $tentativas = (int) $registroTentativas['tentativas'];
            $bloqueadoAte = $registroTentativas['bloqueado_ate'];

            if ($bloqueadoAte && strtotime($bloqueadoAte) > time()) {
                $erro = 'Muitas tentativas. Por segurança, tente novamente em 15 minutos.';
            } elseif ($bloqueadoAte && strtotime($bloqueadoAte) <= time()) {
                $tentativas = 0;
                $bloqueadoAte = null;
            }
        }

        if ($erro === '') {
            $stmtUsuario = $conexao->prepare(
                'SELECT id, pergunta_seguranca, resposta_seguranca_hash
                 FROM usuarios
                 WHERE email = ? AND ativo = 1
                 LIMIT 1'
            );
            $stmtUsuario->bind_param('s', $email);
            $stmtUsuario->execute();
            $usuario = $stmtUsuario->get_result()->fetch_assoc();
            $stmtUsuario->close();

            $dadosCorretos = false;
            if (
                $usuario &&
                (string) $usuario['pergunta_seguranca'] === $pergunta &&
                !empty($usuario['resposta_seguranca_hash'])
            ) {
                $dadosCorretos = password_verify(
                    $resposta,
                    $usuario['resposta_seguranca_hash']
                );
            }

            if (!$dadosCorretos) {
                $tentativas++;
                $bloqueadoAte = $tentativas >= 5
                    ? date('Y-m-d H:i:s', time() + 900)
                    : null;

                $stmtFalha = $conexao->prepare(
                    'INSERT INTO recuperacao_tentativas (chave_hash, tentativas, bloqueado_ate)
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                        tentativas = VALUES(tentativas),
                        bloqueado_ate = VALUES(bloqueado_ate),
                        atualizado_em = CURRENT_TIMESTAMP'
                );
                $stmtFalha->bind_param('sis', $chaveTentativa, $tentativas, $bloqueadoAte);
                $stmtFalha->execute();
                $stmtFalha->close();

                $erro = $tentativas >= 5
                    ? 'Muitas tentativas. Por segurança, aguarde 15 minutos antes de tentar novamente.'
                    : 'Não foi possível confirmar os dados. Confira as informações e tente novamente.';
            } else {
                $algoritmo = defined('PASSWORD_ARGON2ID')
                    ? PASSWORD_ARGON2ID
                    : PASSWORD_DEFAULT;
                $novaSenhaHash = password_hash($senhaNova, $algoritmo);
                $usuarioId = (int) $usuario['id'];

                $transacaoIniciada = false;
                try {
                    $conexao->begin_transaction();
                    $transacaoIniciada = true;

                    $stmtAtualizar = $conexao->prepare(
                        'UPDATE usuarios SET senha_hash = ? WHERE id = ? AND ativo = 1'
                    );
                    $stmtAtualizar->bind_param('si', $novaSenhaHash, $usuarioId);
                    $stmtAtualizar->execute();

                    if ($stmtAtualizar->affected_rows !== 1) {
                        throw new RuntimeException('Não foi possível atualizar a senha.');
                    }

                    $stmtLimpar = $conexao->prepare(
                        'DELETE FROM recuperacao_tentativas WHERE chave_hash = ?'
                    );
                    $stmtLimpar->bind_param('s', $chaveTentativa);
                    $stmtLimpar->execute();

                    $conexao->commit();
                    $transacaoIniciada = false;
                    session_regenerate_id(true);
                    $sucesso = 'Sua senha foi redefinida. Agora você já pode entrar no JABOO com a nova senha.';
                    $email = '';
                } catch (Throwable $e) {
                    if ($transacaoIniciada) {
                        $conexao->rollback();
                    }
                    error_log('Erro ao redefinir senha no JABOO: ' . $e->getMessage());
                    $erro = 'Não foi possível redefinir sua senha neste momento. Tente novamente.';
                }
            }
        }
    }
}

$tokenCSRF = jaboo_csrf_token();

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JABOO | Recuperar senha</title>
    <link rel="icon" type="image/png" href="assets/imagens/Logo.png">
    <link rel="stylesheet" href="assets/login.css?v=<?= is_file(__DIR__ . '/assets/login.css') ? filemtime(__DIR__ . '/assets/login.css') : '1' ?>">
</head>
<body>
    <main class="auth-container recovery-container">
        <section class="auth-intro">
            <div class="intro-brand">
                <img src="assets/imagens/Logo.png" alt="JABOO" class="intro-brand-icon">
                <span>JABOO</span>
            </div>
            <div class="intro-content">
                <span class="intro-eyebrow">SEGURANÇA DA SUA CONTA</span>
                <h1>Recupere seu acesso.<span>Continue no controle.</span></h1>
                <p>Confirme os dados de segurança cadastrados para criar uma nova senha.</p>
            </div>
            <div class="intro-bottom">
                <span class="intro-line"></span>
                <p>Pequenos passos. Grandes conquistas.</p>
            </div>
        </section>

        <section class="auth-scene">
            <div class="recovery-card">
                <div class="auth-header">
                    <div class="logo">
                        <img src="assets/imagens/Logo.png" alt="JABOO" class="logo-icon">
                        <span>JABOO</span>
                    </div>
                    <h2>Esqueceu sua senha?</h2>
                    <p class="auth-subtitle">Preencha os dados usados na criação da sua conta.</p>
                </div>

                <?php if ($erro !== ''): ?>
                    <div class="message-error" role="alert">
                        <?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <?php if ($sucesso !== ''): ?>
                    <div class="recovery-message-success" role="status">
                        <?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php else: ?>
                    <form method="POST" action="recuperar_senha.php" class="auth-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($tokenCSRF, ENT_QUOTES, 'UTF-8') ?>">

                        <div class="input-group">
                            <label for="recuperar-email">E-mail cadastrado</label>
                            <input
                                type="email"
                                id="recuperar-email"
                                name="email"
                                placeholder="seuemail@exemplo.com"
                                value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="190"
                                autocomplete="email"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="recuperar-pergunta">Pergunta de segurança</label>
                            <select id="recuperar-pergunta" name="pergunta_seguranca" required>
                                <option value="">Selecione a pergunta cadastrada</option>
                                <?php foreach ($perguntasSeguranca as $chavePergunta => $textoPergunta): ?>
                                    <option value="<?= htmlspecialchars($chavePergunta, ENT_QUOTES, 'UTF-8') ?>" <?= $perguntaInformada === $chavePergunta ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($textoPergunta, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="input-group">
                            <label for="recuperar-resposta">Resposta de segurança</label>
                            <input
                                type="password"
                                id="recuperar-resposta"
                                name="resposta_seguranca"
                                placeholder="Digite a resposta cadastrada"
                                minlength="2"
                                maxlength="120"
                                autocomplete="off"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="recuperar-senha">Nova senha</label>
                            <input
                                type="password"
                                id="recuperar-senha"
                                name="senha_nova"
                                placeholder="Mínimo de 8 caracteres"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                        </div>

                        <div class="input-group">
                            <label for="recuperar-confirmar">Confirmar nova senha</label>
                            <input
                                type="password"
                                id="recuperar-confirmar"
                                name="confirmar_senha"
                                placeholder="Digite a nova senha novamente"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >
                        </div>

                        <button type="submit" class="btn-primary">
                            Redefinir minha senha
                            <span class="btn-arrow">→</span>
                        </button>
                    </form>
                <?php endif; ?>

                <div class="auth-footer">
                    <p><a class="auth-text-link" href="login.php">Voltar para o login</a></p>
                </div>
            </div>
        </section>
    </main>
</body>
</html>]
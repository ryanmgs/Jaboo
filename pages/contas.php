
<?php

require_once __DIR__ . "/jaboo_page_helpers.php";

$db = jaboo_tela_db();
$usuarioId = $jabooUsuarioId;

$tiposConta = [
    "conta_corrente" => "Conta corrente",
    "conta_poupanca" => "Conta poupança",
    "conta_digital" => "Conta digital",
    "carteira" => "Carteira",
    "dinheiro" => "Dinheiro",
    "outro" => "Outro"
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        jaboo_tela_validar_csrf();

        $acao = (string) ($_POST["acao"] ?? "");

        if ($acao === "salvar_conta") {
            $id = (int) ($_POST["id"] ?? 0);
            $nome = trim((string) ($_POST["nome"] ?? ""));
            $tipo = (string) ($_POST["tipo"] ?? "");
            $instituicao = trim((string) ($_POST["instituicao"] ?? ""));
            $saldoInicial = jaboo_tela_decimal($_POST["saldo_inicial"] ?? "");
            $cor = (string) ($_POST["cor"] ?? "#245B40");
            $incluirNoPatrimonio = isset($_POST["incluir_no_patrimonio"]) ? 1 : 0;

            if ($nome === "" || mb_strlen($nome) > 150 || !preg_match("~^[\\p{L}\\p{N}][\\p{L}\\p{N}\\s.,'()&/-]{0,149}$~u", $nome)) {
                throw new RuntimeException("Use apenas letras, números, espaços e pontuação simples no nome da conta.");
            }

            if (!array_key_exists($tipo, $tiposConta)) {
                throw new RuntimeException("Selecione um tipo de conta válido.");
            }

            if ($instituicao !== "" && (mb_strlen($instituicao) > 150 || !preg_match("~^[\\p{L}\\p{N}][\\p{L}\\p{N}\\s.,'()&/-]{0,149}$~u", $instituicao))) {
                throw new RuntimeException("Use apenas letras, números, espaços e pontuação simples no nome da instituição.");
            }

            if (!is_finite($saldoInicial) || $saldoInicial < 0 || $saldoInicial > 9999999999999.99) {
                throw new RuntimeException("Informe um saldo inicial válido, de até 13 dígitos antes dos centavos.");
            }

            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cor)) {
                $cor = "#245B40";
            }

            $instituicaoBanco = $instituicao !== "" ? $instituicao : null;

            if ($id > 0) {
                $stmt = $db->prepare("UPDATE contas SET nome = ?, tipo = ?, instituicao = ?, cor = ?, saldo_inicial = ?, incluir_no_patrimonio = ? WHERE id = ? AND usuario_id = ?");
                $stmt->bind_param(
                    "ssssdiii",
                    $nome,
                    $tipo,
                    $instituicaoBanco,
                    $cor,
                    $saldoInicial,
                    $incluirNoPatrimonio,
                    $id,
                    $usuarioId
                );
                $stmt->execute();
                $stmt->close();
                jaboo_tela_flash_definir("sucesso", "Conta atualizada com sucesso.");
            } else {
                $stmt = $db->prepare("INSERT INTO contas (usuario_id, nome, tipo, instituicao, cor, saldo_inicial, incluir_no_patrimonio, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
                $stmt->bind_param(
                    "issssdi",
                    $usuarioId,
                    $nome,
                    $tipo,
                    $instituicaoBanco,
                    $cor,
                    $saldoInicial,
                    $incluirNoPatrimonio
                );
                $stmt->execute();
                $stmt->close();
                jaboo_tela_flash_definir("sucesso", "Conta cadastrada com sucesso.");
            }

            jaboo_tela_redirecionar("contas");
        }

        if ($acao === "alternar_ativo") {
            $id = (int) ($_POST["id"] ?? 0);
            $novoStatus = (int) ($_POST["novo_status"] ?? -1);

            if ($id <= 0 || !in_array($novoStatus, [0, 1], true)) {
                throw new RuntimeException("Não foi possível atualizar esta conta.");
            }

            $stmt = $db->prepare("UPDATE contas SET ativo = ? WHERE id = ? AND usuario_id = ?");
            $stmt->bind_param("iii", $novoStatus, $id, $usuarioId);
            $stmt->execute();
            $stmt->close();

            jaboo_tela_flash_definir(
                "sucesso",
                $novoStatus === 1 ? "Conta reativada com sucesso." : "Conta arquivada com sucesso."
            );

            jaboo_tela_redirecionar("contas");
        }

        throw new RuntimeException("Ação não reconhecida.");
    } catch (Throwable $erro) {
        error_log("JABOO - Erro na tela de contas: " . $erro->getMessage());
        jaboo_tela_flash_definir("erro", $erro->getMessage());
        jaboo_tela_redirecionar("contas");
    }
}

$contaEdicao = null;
$editarId = (int) ($_GET["editar"] ?? 0);

if ($editarId > 0) {
    $stmt = $db->prepare("SELECT id, nome, tipo, instituicao, cor, saldo_inicial, incluir_no_patrimonio FROM contas WHERE id = ? AND usuario_id = ? LIMIT 1");
    $stmt->bind_param("ii", $editarId, $usuarioId);
    $stmt->execute();
    $contaEdicao = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$contaEdicao) {
        jaboo_tela_flash_definir("erro", "Conta não encontrada.");
        jaboo_tela_redirecionar("contas");
    }
}

$stmt = $db->prepare("SELECT c.id, c.nome, c.tipo, c.instituicao, c.cor, c.saldo_inicial, c.ativo, c.incluir_no_patrimonio, c.saldo_inicial + COALESCE(m.receitas, 0) - COALESCE(m.despesas, 0) AS saldo_atual FROM contas c LEFT JOIN (SELECT usuario_id, conta_id, SUM(CASE WHEN tipo = 'receita' AND status = 'efetivada' THEN valor ELSE 0 END) AS receitas, SUM(CASE WHEN tipo = 'despesa' AND status = 'efetivada' THEN valor ELSE 0 END) AS despesas FROM transacoes WHERE usuario_id = ? GROUP BY usuario_id, conta_id) m ON m.usuario_id = c.usuario_id AND m.conta_id = c.id WHERE c.usuario_id = ? ORDER BY c.ativo DESC, c.nome ASC");
$stmt->bind_param("ii", $usuarioId, $usuarioId);
$stmt->execute();
$contas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$totalContasAtivas = 0;
$saldoTotalAtivo = 0.0;

foreach ($contas as $conta) {
    if ((int) $conta["ativo"] === 1) {
        $totalContasAtivas++;
        $saldoTotalAtivo += (float) $conta["saldo_atual"];
    }
}

$mostrarFormulario = isset($_GET["novo"]) || $contaEdicao !== null;

$dadosFormulario = $contaEdicao ?: [
    "id" => 0,
    "nome" => "",
    "tipo" => "conta_corrente",
    "instituicao" => "",
    "cor" => "#245B40",
    "saldo_inicial" => "",
    "incluir_no_patrimonio" => 1
];

$tipoFormularioValido = array_key_exists(
    (string) $dadosFormulario["tipo"],
    $tiposConta
);

$saldoInicialExibicao = $dadosFormulario["saldo_inicial"] !== ""
    ? number_format((float) $dadosFormulario["saldo_inicial"], 2, ",", ".")
    : "";

?>

<div class="contas-page">

    <header class="contas-heading">
        <div>
            <span class="contas-eyebrow">ORGANIZAÇÃO FINANCEIRA</span>
            <h2>Minhas contas</h2>
            <p>Gerencie seus bancos, carteiras e saldos.</p>
        </div>

        <a class="contas-add-button" href="index.php?pagina=contas&amp;novo=1#formulario-conta">
            <span>+</span> Adicionar conta
        </a>
    </header>

    <?php jaboo_tela_flash_exibir(); ?>

    <section class="contas-resumo">

        <article class="contas-resumo-card">
            <div class="contas-resumo-icon">$</div>
            <div>
                <span class="contas-resumo-label">Saldo total das contas ativas</span>
                <strong><?= jaboo_tela_moeda($saldoTotalAtivo) ?></strong>
            </div>
        </article>

        <article class="contas-resumo-card">
            <div class="contas-resumo-icon">C</div>
            <div>
                <span class="contas-resumo-label">Contas ativas</span>
                <strong><?= $totalContasAtivas ?></strong>
            </div>
        </article>

    </section>

    <section class="contas-list-section">

        <div class="contas-section-heading">
            <div>
                <h3>Suas contas</h3>
                <p>Consulte os saldos e gerencie cada conta cadastrada.</p>
            </div>

            <span class="contas-counter"><?= count($contas) ?> cadastrada(s)</span>
        </div>

        <?php if (!$contas): ?>

            <div class="contas-empty">
                <div class="contas-empty-icon">+</div>
                <h4>Nenhuma conta cadastrada</h4>
                <p>Adicione sua primeira conta para começar a acompanhar seus saldos e movimentações.</p>
            </div>

        <?php else: ?>

            <div class="contas-list">

                <?php foreach ($contas as $conta): ?>

                    <?php
                    $contaAtiva = (int) $conta["ativo"] === 1;

                    $corConta = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $conta["cor"])
                        ? $conta["cor"]
                        : "#245B40";

                    $tipoContaTexto = $tiposConta[$conta["tipo"]]
                        ?? "Outro";

                    $instituicaoConta = trim((string) ($conta["instituicao"] ?? ""));
                    ?>

                    <article class="conta-item <?= $contaAtiva ? "" : "conta-inativa" ?>">

                        <div class="conta-item-main">

                            <div class="conta-item-icon" style="--conta-cor: <?= jaboo_tela_escape($corConta) ?>">
                                <?= jaboo_tela_escape(mb_strtoupper(mb_substr($conta["nome"], 0, 1))) ?>
                            </div>

                            <div class="conta-item-info">

                                <div class="conta-item-name">
                                    <strong><?= jaboo_tela_escape($conta["nome"]) ?></strong>

                                    <?php if (!$contaAtiva): ?>
                                        <span class="conta-status-inativo">Arquivada</span>
                                    <?php endif; ?>
                                </div>

                                <span><?= jaboo_tela_escape($tipoContaTexto) ?><?= $instituicaoConta !== "" ? " · " . jaboo_tela_escape($instituicaoConta) : "" ?></span>

                                <small>
                                    <?= (int) $conta["incluir_no_patrimonio"] === 1 ? "Incluída no patrimônio" : "Fora do patrimônio" ?>
                                </small>

                            </div>

                        </div>

                        <div class="conta-item-balance">
                            <span>Saldo atual</span>
                            <strong><?= jaboo_tela_moeda($conta["saldo_atual"]) ?></strong>
                        </div>

                        <div class="conta-item-actions">

                            <a class="conta-edit-button" href="index.php?pagina=contas&amp;editar=<?= (int) $conta["id"] ?>#formulario-conta">
                                Editar
                            </a>

                            <a class="conta-edit-button" href="index.php?pagina=transacoes&amp;conta=<?= (int) $conta["id"] ?>">
                                Movimentações
                            </a>

                            <form method="post">
                                <?= jaboo_tela_csrf_input() ?>

                                <input type="hidden" name="acao" value="alternar_ativo">
                                <input type="hidden" name="id" value="<?= (int) $conta["id"] ?>">
                                <input type="hidden" name="novo_status" value="<?= $contaAtiva ? 0 : 1 ?>">

                                <button class="<?= $contaAtiva ? "conta-status-button" : "conta-activate-button" ?>" type="submit">
                                    <?= $contaAtiva ? "Arquivar" : "Reativar" ?>
                                </button>
                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <?php if ($mostrarFormulario): ?>

        <section class="contas-form-section" id="formulario-conta">

            <div class="contas-section-heading">
                <div>
                    <h3><?= $contaEdicao ? "Editar conta" : "Nova conta" ?></h3>
                    <p>Preencha os dados da conta para manter seus saldos organizados.</p>
                </div>

                <span class="contas-counter">
                    <?= $contaEdicao ? "Edição" : "Cadastro" ?>
                </span>
            </div>

            <form method="post" class="contas-form" id="form-conta">

                <?= jaboo_tela_csrf_input() ?>

                <input type="hidden" name="acao" value="salvar_conta">
                <input type="hidden" name="id" value="<?= (int) $dadosFormulario["id"] ?>">

                <div class="contas-form-grid">

                    <div class="contas-input-group">
                        <label for="nome">Nome da conta</label>

                        <input
                            id="nome"
                            name="nome"
                            type="text"
                            maxlength="150"
                            minlength="2"
                            pattern="[A-Za-zÀ-ÿ0-9][A-Za-zÀ-ÿ0-9 .,'()&amp;/-]{0,149}"
                            title="Use letras, números, espaços e pontuação simples."
                            required
                            value="<?= jaboo_tela_escape($dadosFormulario["nome"]) ?>"
                            placeholder="Ex.: Conta principal"
                            autocomplete="off"
                        >
                    </div>

                    <div class="contas-input-group">
                        <label for="tipo">Tipo de conta</label>

                        <select id="tipo" name="tipo" required>

                            <?php if (!$tipoFormularioValido): ?>
                                <option value="" selected disabled>Selecione um tipo válido</option>
                            <?php endif; ?>

                            <?php foreach ($tiposConta as $valorTipo => $nomeTipo): ?>

                                <option
                                    value="<?= jaboo_tela_escape($valorTipo) ?>"
                                    <?= $dadosFormulario["tipo"] === $valorTipo ? "selected" : "" ?>
                                >
                                    <?= jaboo_tela_escape($nomeTipo) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="contas-input-group">
                        <label for="instituicao">Banco ou instituição</label>

                        <input
                            id="instituicao"
                            name="instituicao"
                            type="text"
                            maxlength="150"
                            pattern="[A-Za-zÀ-ÿ0-9][A-Za-zÀ-ÿ0-9 .,'()&amp;/-]{0,149}"
                            title="Use letras, números, espaços e pontuação simples."
                            value="<?= jaboo_tela_escape($dadosFormulario["instituicao"] ?? "") ?>"
                            placeholder="Ex.: Banco do Brasil"
                            autocomplete="off"
                        >
                    </div>

                    <div class="contas-input-group">
                        <label for="saldo_inicial">Saldo inicial</label>

                        <input
                            id="saldo_inicial"
                            name="saldo_inicial"
                            type="text"
                            inputmode="numeric"
                            maxlength="19"
                            required
                            value="<?= jaboo_tela_escape($saldoInicialExibicao) ?>"
                            placeholder="0,00"
                            autocomplete="off"
                        >

                        <span class="contas-input-hint">
                            Digite somente números. Os centavos serão preenchidos automaticamente.
                        </span>
                    </div>

                    <div class="contas-input-group">
                        <label for="cor">Cor de identificação</label>

                        <div class="contas-color-wrapper">
                            <input
                                id="cor"
                                name="cor"
                                type="color"
                                value="<?= jaboo_tela_escape($dadosFormulario["cor"] ?: "#245B40") ?>"
                            >

                            <span>Escolha uma cor para identificar esta conta.</span>
                        </div>
                    </div>

                </div>

                <div class="contas-checkbox-group">

                    <input
                        id="incluir_no_patrimonio"
                        name="incluir_no_patrimonio"
                        type="checkbox"
                        value="1"
                        <?= (int) $dadosFormulario["incluir_no_patrimonio"] === 1 ? "checked" : "" ?>
                    >

                    <label for="incluir_no_patrimonio">
                        Incluir esta conta no cálculo do meu patrimônio.
                    </label>

                </div>

                <div class="contas-form-actions">

                    <a class="contas-cancel-button" href="index.php?pagina=contas">
                        Cancelar
                    </a>

                    <button class="contas-submit-button" type="submit">
                        <?= $contaEdicao ? "Salvar alterações" : "Cadastrar conta" ?>
                    </button>

                </div>

            </form>

        </section>

    <?php endif; ?>

</div>

<script>
document.addEventListener("DOMContentLoaded", function () {

    const nome = document.getElementById("nome");
    const instituicao = document.getElementById("instituicao");
    const saldo = document.getElementById("saldo_inicial");
    const formulario = document.getElementById("form-conta");

    function filtrarTexto(campo) {

        if (!campo) return;

        campo.addEventListener("input", function () {

            this.value = this.value
                .replace(/[^\p{L}\p{N}\s.,'()&\/-]/gu, "")
                .replace(/\s{2,}/g, " ")
                .slice(0, 150);

        });

    }

    function formatarSaldo(valor) {

        const digitos = valor.replace(/\D/g, "").slice(0, 15);

        if (digitos === "") return "";

        const centavos = digitos.slice(-2).padStart(2, "0");

        let inteiros = digitos.slice(0, -2) || "0";

        inteiros = inteiros.replace(/^0+(?=\d)/, "");

        inteiros = inteiros.replace(/\B(?=(\d{3})+(?!\d))/g, ".");

        return inteiros + "," + centavos;

    }

    filtrarTexto(nome);
    filtrarTexto(instituicao);

    if (saldo) {

        saldo.addEventListener("input", function () {
            this.value = formatarSaldo(this.value);
        });

    }

    if (formulario) {

        formulario.addEventListener("submit", function (event) {

            if (saldo) {
                saldo.value = formatarSaldo(saldo.value);
            }

            if (!formulario.checkValidity()) {
                event.preventDefault();
                formulario.reportValidity();
            }

        });

    }

});
</script>

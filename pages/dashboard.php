
<?php

require_once __DIR__ . "/../includes/auth.php";
require_once __DIR__ . "/../includes/database.php";

jaboo_exigir_login();

$usuarioId = (int) $_SESSION["usuario_id"];

$codigoMoedaDashboard = isset($jabooPreferencias["moeda_padrao"])
    ? (string) $jabooPreferencias["moeda_padrao"]
    : "BRL";

$simboloMoedaDashboard = match ($codigoMoedaDashboard) {
    "USD" => "US$",
    "EUR" => "€",
    default => "R$"
};

$formatarMoedaDashboard = static function (float|int|string $valor) use ($codigoMoedaDashboard): string {
    return number_format(
        (float) $valor,
        2,
        $codigoMoedaDashboard === "USD" ? "." : ",",
        $codigoMoedaDashboard === "USD" ? "," : "."
    );
};

$nomeUsuario = htmlspecialchars(
    $_SESSION["usuario_nome"] ?? "Usuário",
    ENT_QUOTES,
    "UTF-8"
);

$primeiroDiaMes = date("Y-m-01");
$ultimoDiaMes = date("Y-m-t");

$resumoConsulta = $conexao->prepare("
    SELECT
        COALESCE(
            SUM(
                CASE
                    WHEN tipo = 'receita'
                    AND status = 'efetivada'
                    THEN valor
                    ELSE 0
                END
            ),
            0
        ) AS receitas,
        COALESCE(
            SUM(
                CASE
                    WHEN tipo = 'despesa'
                    AND status = 'efetivada'
                    THEN valor
                    ELSE 0
                END
            ),
            0
        ) AS despesas
    FROM transacoes
    WHERE usuario_id = ?
    AND data_competencia BETWEEN ? AND ?
");

$resumoConsulta->bind_param(
    "iss",
    $usuarioId,
    $primeiroDiaMes,
    $ultimoDiaMes
);

$resumoConsulta->execute();

$resumoMes = $resumoConsulta
    ->get_result()
    ->fetch_assoc();

$resumoConsulta->close();

$receitasMes = $formatarMoedaDashboard(
    $resumoMes["receitas"]
);

$despesasMes = $formatarMoedaDashboard(
    $resumoMes["despesas"]
);

$patrimonioConsulta = $conexao->prepare("
    SELECT
        COALESCE(
            SUM(
                c.saldo_inicial
                + COALESCE(m.total_receitas, 0)
                - COALESCE(m.total_despesas, 0)
            ),
            0
        ) AS patrimonio
    FROM contas c
    LEFT JOIN (
        SELECT
            usuario_id,
            conta_id,
            SUM(
                CASE
                    WHEN tipo = 'receita' THEN valor
                    ELSE 0
                END
            ) AS total_receitas,
            SUM(
                CASE
                    WHEN tipo = 'despesa' THEN valor
                    ELSE 0
                END
            ) AS total_despesas
        FROM transacoes
        WHERE status = 'efetivada'
        GROUP BY usuario_id, conta_id
    ) m
        ON m.usuario_id = c.usuario_id
        AND m.conta_id = c.id
    WHERE c.usuario_id = ?
    AND c.ativo = 1
    AND c.incluir_no_patrimonio = 1
");

$patrimonioConsulta->bind_param(
    "i",
    $usuarioId
);

$patrimonioConsulta->execute();

$patrimonioResultado = $patrimonioConsulta
    ->get_result()
    ->fetch_assoc();

$patrimonioConsulta->close();

$patrimonioContas = $formatarMoedaDashboard(
    $patrimonioResultado["patrimonio"]
);

$inicioGraficoObjeto = (new DateTimeImmutable("first day of this month"))
    ->modify("-5 months");

$inicioGrafico = $inicioGraficoObjeto->format("Y-m-d");
$fimGrafico = date("Y-m-d");

$consultaSaldoInicial = $conexao->prepare("
    SELECT COALESCE(SUM(c.saldo_inicial), 0) AS saldo_inicial
    FROM contas c
    WHERE c.usuario_id = ?
    AND c.ativo = 1
    AND c.incluir_no_patrimonio = 1
");

$consultaSaldoInicial->bind_param(
    "i",
    $usuarioId
);

$consultaSaldoInicial->execute();

$saldoInicialContas = (float) $consultaSaldoInicial
    ->get_result()
    ->fetch_assoc()["saldo_inicial"];

$consultaSaldoInicial->close();

$consultaMovimentosAnteriores = $conexao->prepare("
    SELECT COALESCE(
        SUM(
            CASE
                WHEN t.tipo = 'receita' THEN t.valor
                WHEN t.tipo = 'despesa' THEN -t.valor
                ELSE 0
            END
        ),
        0
    ) AS movimentacao_anterior
    FROM transacoes t
    INNER JOIN contas c
        ON c.id = t.conta_id
        AND c.usuario_id = t.usuario_id
    WHERE t.usuario_id = ?
    AND t.status = 'efetivada'
    AND t.data_competencia < ?
    AND c.ativo = 1
    AND c.incluir_no_patrimonio = 1
");

$consultaMovimentosAnteriores->bind_param(
    "is",
    $usuarioId,
    $inicioGrafico
);

$consultaMovimentosAnteriores->execute();

$movimentacaoAnterior = (float) $consultaMovimentosAnteriores
    ->get_result()
    ->fetch_assoc()["movimentacao_anterior"];

$consultaMovimentosAnteriores->close();

$saldoInicialGrafico = $saldoInicialContas + $movimentacaoAnterior;

$consultaMovimentosMensais = $conexao->prepare("
    SELECT
        DATE_FORMAT(t.data_competencia, '%Y-%m') AS mes,
        COALESCE(
            SUM(
                CASE
                    WHEN t.tipo = 'receita' THEN t.valor
                    ELSE 0
                END
            ),
            0
        ) AS receitas,
        COALESCE(
            SUM(
                CASE
                    WHEN t.tipo = 'despesa' THEN t.valor
                    ELSE 0
                END
            ),
            0
        ) AS despesas
    FROM transacoes t
    INNER JOIN contas c
        ON c.id = t.conta_id
        AND c.usuario_id = t.usuario_id
    WHERE t.usuario_id = ?
    AND t.status = 'efetivada'
    AND t.data_competencia BETWEEN ? AND ?
    AND c.ativo = 1
    AND c.incluir_no_patrimonio = 1
    GROUP BY DATE_FORMAT(t.data_competencia, '%Y-%m')
    ORDER BY mes ASC
");

$consultaMovimentosMensais->bind_param(
    "iss",
    $usuarioId,
    $inicioGrafico,
    $fimGrafico
);

$consultaMovimentosMensais->execute();

$resultadoMovimentosMensais = $consultaMovimentosMensais->get_result();

$movimentosPorMes = [];

while ($linhaMes = $resultadoMovimentosMensais->fetch_assoc()) {
    $movimentosPorMes[$linhaMes["mes"]] = [
        "receitas" => (float) $linhaMes["receitas"],
        "despesas" => (float) $linhaMes["despesas"]
    ];
}

$consultaMovimentosMensais->close();

$mesesAbreviados = [
    1 => "Jan",
    2 => "Fev",
    3 => "Mar",
    4 => "Abr",
    5 => "Mai",
    6 => "Jun",
    7 => "Jul",
    8 => "Ago",
    9 => "Set",
    10 => "Out",
    11 => "Nov",
    12 => "Dez"
];

$dadosEvolucao = [
    [
        "rotulo" => "Inicial",
        "saldo" => $saldoInicialGrafico,
        "movimentacao" => 0
    ]
];

$saldoAcumuladoGrafico = $saldoInicialGrafico;

for ($indiceMes = 0; $indiceMes < 6; $indiceMes++) {
    $mesReferencia = $inicioGraficoObjeto->modify(
        "+{$indiceMes} months"
    );

    $chaveMes = $mesReferencia->format("Y-m");

    $receitasMesGrafico = $movimentosPorMes[$chaveMes]["receitas"] ?? 0;
    $despesasMesGrafico = $movimentosPorMes[$chaveMes]["despesas"] ?? 0;

    $movimentacaoLiquida = $receitasMesGrafico - $despesasMesGrafico;

    $saldoAcumuladoGrafico += $movimentacaoLiquida;

    $dadosEvolucao[] = [
        "rotulo" => $mesesAbreviados[(int) $mesReferencia->format("n")],
        "saldo" => $saldoAcumuladoGrafico,
        "movimentacao" => $movimentacaoLiquida
    ];
}

$variacaoGrafico = $saldoAcumuladoGrafico - $saldoInicialGrafico;

$sinalVariacaoGrafico = $variacaoGrafico > 0
    ? "+"
    : ($variacaoGrafico < 0 ? "−" : "");

$larguraSvg = 760;
$margemEsquerdaSvg = 82;
$margemDireitaSvg = 22;
$margemSuperiorSvg = 22;
$margemInferiorSvg = 232;

$valoresSaldoGrafico = array_column($dadosEvolucao, "saldo");

$menorSaldoGrafico = min($valoresSaldoGrafico);
$maiorSaldoGrafico = max($valoresSaldoGrafico);

$amplitudeGrafico = $maiorSaldoGrafico - $menorSaldoGrafico;

$folgaGrafico = $amplitudeGrafico < 0.01
    ? max(abs($maiorSaldoGrafico) * 0.05, 1)
    : $amplitudeGrafico * 0.15;

$minimoEixoGrafico = $menorSaldoGrafico - $folgaGrafico;
$maximoEixoGrafico = $maiorSaldoGrafico + $folgaGrafico;

$coordenadaYGrafico = static function ($valor) use (
    $minimoEixoGrafico,
    $maximoEixoGrafico,
    $margemSuperiorSvg,
    $margemInferiorSvg
) {
    $proporcao = ($valor - $minimoEixoGrafico)
        / ($maximoEixoGrafico - $minimoEixoGrafico);

    return $margemInferiorSvg
        - ($proporcao * ($margemInferiorSvg - $margemSuperiorSvg));
};

$larguraAreaGrafico = $larguraSvg
    - $margemEsquerdaSvg
    - $margemDireitaSvg;

$intervaloXGrafico = $larguraAreaGrafico / (count($dadosEvolucao) - 1);

$pontosSvgGrafico = [];
$pathSaldoGrafico = "";

foreach ($dadosEvolucao as $indicePonto => $pontoGrafico) {
    $xPonto = $margemEsquerdaSvg + ($intervaloXGrafico * $indicePonto);
    $yPonto = $coordenadaYGrafico($pontoGrafico["saldo"]);

    $xFormatado = number_format($xPonto, 2, ".", "");
    $yFormatado = number_format($yPonto, 2, ".", "");

    $pontosSvgGrafico[] = [
        "x" => $xFormatado,
        "y" => $yFormatado,
        "dados" => $pontoGrafico
    ];

    $pathSaldoGrafico .= ($indicePonto === 0 ? "M " : " L ")
        . $xFormatado . " " . $yFormatado;
}

$primeiroPontoGrafico = $pontosSvgGrafico[0];
$ultimoPontoGrafico = $pontosSvgGrafico[count($pontosSvgGrafico) - 1];

$pathAreaGrafico = $pathSaldoGrafico
    . " L " . $ultimoPontoGrafico["x"] . " " . $margemInferiorSvg
    . " L " . $primeiroPontoGrafico["x"] . " " . $margemInferiorSvg
    . " Z";

$ySaldoInicialSvg = number_format(
    $coordenadaYGrafico($saldoInicialGrafico),
    2,
    ".",
    ""
);

$marcasEixoGrafico = [];

for ($indiceMarca = 0; $indiceMarca <= 4; $indiceMarca++) {
    $valorMarca = $maximoEixoGrafico
        - (($maximoEixoGrafico - $minimoEixoGrafico) * $indiceMarca / 4);

    $textoMarca = ($valorMarca < 0 ? "−" : "")
        . $simboloMoedaDashboard . " "
        . number_format(
            abs($valorMarca),
            0,
            $codigoMoedaDashboard === "USD" ? "." : ",",
            $codigoMoedaDashboard === "USD" ? "," : "."
        );

    $marcasEixoGrafico[] = [
        "y" => number_format(
            $margemSuperiorSvg
                + (($margemInferiorSvg - $margemSuperiorSvg) * $indiceMarca / 4),
            2,
            ".",
            ""
        ),
        "rotulo" => $textoMarca
    ];
}



$mesAtual = (int) date("n");
$anoAtual = (int) date("Y");

$nomeMesAtual = [
    1 => "Janeiro",
    2 => "Fevereiro",
    3 => "Março",
    4 => "Abril",
    5 => "Maio",
    6 => "Junho",
    7 => "Julho",
    8 => "Agosto",
    9 => "Setembro",
    10 => "Outubro",
    11 => "Novembro",
    12 => "Dezembro"
][$mesAtual];

$consultaOrcamentosDashboard = $conexao->prepare("
    SELECT
        o.id,
        o.nome,
        o.valor_limite,
        o.alerta_percentual,
        c.nome AS categoria_nome,
        COALESCE(g.total_gasto, 0) AS total_gasto
    FROM orcamentos o
    INNER JOIN categorias c
        ON c.id = o.categoria_id
        AND c.usuario_id = o.usuario_id
    LEFT JOIN (
        SELECT categoria_id, SUM(valor) AS total_gasto
        FROM transacoes
        WHERE usuario_id = ?
          AND tipo = 'despesa'
          AND status = 'efetivada'
          AND data_competencia BETWEEN ? AND ?
        GROUP BY categoria_id
    ) g ON g.categoria_id = o.categoria_id
    WHERE o.usuario_id = ?
      AND o.ano = ?
      AND o.mes = ?
      AND o.ativo = 1
    ORDER BY o.nome ASC
    LIMIT 4
");

$consultaOrcamentosDashboard->bind_param(
    "issiii",
    $usuarioId,
    $primeiroDiaMes,
    $ultimoDiaMes,
    $usuarioId,
    $anoAtual,
    $mesAtual
);

$consultaOrcamentosDashboard->execute();

$orcamentosDashboard = $consultaOrcamentosDashboard
    ->get_result()
    ->fetch_all(MYSQLI_ASSOC);

$consultaOrcamentosDashboard->close();

$consultaMetasDashboard = $conexao->prepare("
    SELECT
        id,
        nome,
        valor_objetivo,
        valor_atual,
        data_limite,
        cor
    FROM metas_financeiras
    WHERE usuario_id = ?
      AND status = 'ativa'
    ORDER BY data_limite IS NULL, data_limite ASC, criado_em DESC
    LIMIT 3
");

$consultaMetasDashboard->bind_param(
    "i",
    $usuarioId
);

$consultaMetasDashboard->execute();

$metasDashboard = $consultaMetasDashboard
    ->get_result()
    ->fetch_all(MYSQLI_ASSOC);

$consultaMetasDashboard->close();



$consultaRecentes = $conexao->prepare("
    SELECT
        t.id,
        t.descricao,
        t.tipo,
        t.valor,
        t.status,
        t.data_competencia,
        c.nome AS conta_nome,
        cat.nome AS categoria_nome
    FROM transacoes t
    INNER JOIN contas c
        ON c.id = t.conta_id
        AND c.usuario_id = t.usuario_id
    LEFT JOIN categorias cat
        ON cat.id = t.categoria_id
        AND cat.usuario_id = t.usuario_id
    WHERE t.usuario_id = ?
    ORDER BY
        t.data_competencia DESC,
        t.id DESC
    LIMIT 5
");

$consultaRecentes->bind_param(
    "i",
    $usuarioId
);

$consultaRecentes->execute();

$resultadoRecentes = $consultaRecentes->get_result();

$movimentacoesRecentes = [];

while ($movimentacao = $resultadoRecentes->fetch_assoc()) {
    $movimentacoesRecentes[] = $movimentacao;
}

$consultaRecentes->close();

$statusNomes = [
    "efetivada" => "Efetivada",
    "pendente" => "Pendente",
    "cancelada" => "Cancelada"
];

?>

<div class="jaboo-dashboard">

    <section class="jaboo-welcome">

        <div class="jaboo-welcome-content">

            <span class="jaboo-eyebrow">
                SEU ESPAÇO FINANCEIRO
            </span>

            <h2>
                Olá, <?= $nomeUsuario ?>!
            </h2>

            <p>
                Aqui você acompanha e organiza sua vida financeira.
            </p>

        </div>

        <a
            href="index.php?pagina=transacoes"
            class="jaboo-button"
        >
            Ver transações
        </a>

    </section>

    <section class="jaboo-summary">

        <div class="jaboo-section-heading">

            <div>
                <h3>Resumo financeiro</h3>

                <p>
                    Acompanhe os principais indicadores da sua conta.
                </p>
            </div>

        </div>

        <div class="jaboo-summary-grid">

            <article class="jaboo-summary-card">

                <span class="jaboo-card-label">
                    Patrimônio em contas
                </span>

                <strong class="jaboo-card-value">
                    <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?>
                    <?= $patrimonioContas ?>
                </strong>

                <span class="jaboo-card-description">
                    Contas ativas incluídas no patrimônio
                </span>

            </article>

            <article class="jaboo-summary-card">

                <span class="jaboo-card-label">
                    Receitas do mês
                </span>

                <strong class="jaboo-card-value jaboo-green">
                    <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?>
                    <?= $receitasMes ?>
                </strong>

                <span class="jaboo-card-description">
                    Entradas efetivadas neste mês
                </span>

            </article>

            <article class="jaboo-summary-card">

                <span class="jaboo-card-label">
                    Despesas do mês
                </span>

                <strong class="jaboo-card-value jaboo-red">
                    <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?>
                    <?= $despesasMes ?>
                </strong>

                <span class="jaboo-card-description">
                    Saídas efetivadas neste mês
                </span>

            </article>

        </div>

        <p class="jaboo-data-notice">
            Os valores são calculados com base nas transações efetivadas.
            Transações pendentes e canceladas não alteram os saldos.
            O patrimônio apresentado ainda não inclui investimentos.
        </p>

    </section>

    <section class="jaboo-evolucao-card">

        <div class="jaboo-evolucao-header">

            <div>
                <h3>Evolução do saldo</h3>

                <p>
                    Compare o saldo inicial com o efeito das movimentações ao longo dos meses.
                </p>
            </div>

            <span class="jaboo-evolucao-periodo">
                Últimos 6 meses
            </span>

        </div>

        <div class="jaboo-evolucao-indicadores">

            <div class="jaboo-evolucao-indicador">

                <span>Saldo inicial do período</span>

                <strong>
                    <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?>
                    <?= $formatarMoedaDashboard($saldoInicialGrafico) ?>
                </strong>

            </div>

            <div class="jaboo-evolucao-indicador">

                <span>Saldo mais recente</span>

                <strong>
                    <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?>
                    <?= $formatarMoedaDashboard($saldoAcumuladoGrafico) ?>
                </strong>

            </div>

            <div class="jaboo-evolucao-indicador">

                <span>Variação acumulada</span>

                <strong class="<?= $variacaoGrafico >= 0 ? "jaboo-positivo" : "jaboo-negativo" ?>">
                    <?= $sinalVariacaoGrafico ?>
                    <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?>
                    <?= $formatarMoedaDashboard(abs($variacaoGrafico)) ?>
                </strong>

            </div>

        </div>

        <div class="jaboo-evolucao-legenda">

            <span>
                <i class="jaboo-legenda-saldo"></i>
                Saldo acumulado
            </span>

            <span>
                <i class="jaboo-legenda-inicial"></i>
                Saldo inicial
            </span>

        </div>

        <div class="jaboo-evolucao-grafico-wrap">

            <svg
                class="jaboo-evolucao-grafico"
                viewBox="0 0 760 280"
                role="img"
                aria-label="Gráfico da evolução do saldo inicial e do saldo acumulado nos últimos seis meses"
            >

                <defs>

                    <linearGradient
                        id="jabooGraficoGradiente"
                        x1="0"
                        y1="0"
                        x2="0"
                        y2="1"
                    >
                        <stop
                            offset="0%"
                            stop-color="#4D8B63"
                            stop-opacity="0.24"
                        />

                        <stop
                            offset="100%"
                            stop-color="#4D8B63"
                            stop-opacity="0.01"
                        />

                    </linearGradient>

                </defs>

                <?php foreach ($marcasEixoGrafico as $marcaEixo): ?>

                    <line
                        class="jaboo-grafico-grade"
                        x1="<?= $margemEsquerdaSvg ?>"
                        y1="<?= $marcaEixo["y"] ?>"
                        x2="<?= $larguraSvg - $margemDireitaSvg ?>"
                        y2="<?= $marcaEixo["y"] ?>"
                    />

                    <text
                        class="jaboo-grafico-eixo"
                        x="<?= $margemEsquerdaSvg - 12 ?>"
                        y="<?= $marcaEixo["y"] ?>"
                        text-anchor="end"
                        dominant-baseline="middle"
                    ><?= htmlspecialchars($marcaEixo["rotulo"], ENT_QUOTES, "UTF-8") ?></text>

                <?php endforeach; ?>

                <line
                    class="jaboo-grafico-saldo-inicial"
                    x1="<?= $margemEsquerdaSvg ?>"
                    y1="<?= $ySaldoInicialSvg ?>"
                    x2="<?= $larguraSvg - $margemDireitaSvg ?>"
                    y2="<?= $ySaldoInicialSvg ?>"
                />

                <path
                    class="jaboo-grafico-area"
                    d="<?= $pathAreaGrafico ?>"
                    fill="url(#jabooGraficoGradiente)"
                />

                <path
                    class="jaboo-grafico-linha"
                    d="<?= $pathSaldoGrafico ?>"
                />

                <?php foreach ($pontosSvgGrafico as $indicePonto => $pontoSvg): ?>

                    <?php
                    $dadosPonto = $pontoSvg["dados"];

                    $descricaoPonto = $dadosPonto["rotulo"]
                        . " | Saldo: "
                        . $simboloMoedaDashboard . " "
                        . $formatarMoedaDashboard($dadosPonto["saldo"]);

                    if ($indicePonto > 0) {
                        $descricaoPonto .= " | Movimentação líquida: "
                            . ($dadosPonto["movimentacao"] > 0 ? "+" : ($dadosPonto["movimentacao"] < 0 ? "−" : ""))
                            . $simboloMoedaDashboard . " "
                            . $formatarMoedaDashboard(abs($dadosPonto["movimentacao"]));
                    }
                    ?>

                    <circle
                        class="jaboo-grafico-ponto"
                        cx="<?= $pontoSvg["x"] ?>"
                        cy="<?= $pontoSvg["y"] ?>"
                        r="5"
                    >
                        <title>
                            <?= htmlspecialchars($descricaoPonto, ENT_QUOTES, "UTF-8") ?>
                        </title>
                    </circle>

                    <text
                        class="jaboo-grafico-mes"
                        x="<?= $pontoSvg["x"] ?>"
                        y="262"
                        text-anchor="middle"
                    ><?= htmlspecialchars($dadosPonto["rotulo"], ENT_QUOTES, "UTF-8") ?></text>

                <?php endforeach; ?>

            </svg>

        </div>

        <p class="jaboo-evolucao-nota">
            A linha tracejada representa o saldo no início do período.
            A linha verde mostra o saldo acumulado após as receitas e despesas
            efetivadas de cada mês. Passe o mouse sobre os pontos para ver os valores.
            O mês atual considera movimentações até hoje.
        </p>

    </section>

    <div class="jaboo-dashboard-grid">

        <section class="jaboo-panel jaboo-transactions-panel">

            <div class="jaboo-panel-header">

                <div>
                    <h3>Movimentações recentes</h3>

                    <p>
                        Suas últimas receitas e despesas.
                    </p>
                </div>

                <a href="index.php?pagina=transacoes">
                    Ver todas
                </a>

            </div>

            <?php if (count($movimentacoesRecentes) > 0): ?>

                <div class="transaction-list">

                    <?php foreach ($movimentacoesRecentes as $movimentacao): ?>

                        <?php
                        $tipoMovimentacao = $movimentacao["tipo"];

                        $classeMovimentacao = $tipoMovimentacao === "receita"
                            ? "positive"
                            : "negative";

                        $sinal = $tipoMovimentacao === "receita"
                            ? "+"
                            : "−";

                        $icone = $tipoMovimentacao === "receita"
                            ? "↑"
                            : "↓";

                        $valorFormatado = $formatarMoedaDashboard(
                            $movimentacao["valor"]
                        );

                        $dataFormatada = date(
                            "d/m/Y",
                            strtotime($movimentacao["data_competencia"])
                        );

                        $categoriaNome = $movimentacao["categoria_nome"]
                            ?: "Sem categoria";

                        $statusNome = $statusNomes[$movimentacao["status"]]
                            ?? "Desconhecido";
                        ?>

                        <div class="transaction-item">

                            <div class="transaction-icon">
                                <?= $icone ?>
                            </div>

                            <div class="transaction-info">

                                <strong>
                                    <?= htmlspecialchars(
                                        $movimentacao["descricao"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </strong>

                                <span>

                                    <?= htmlspecialchars(
                                        $movimentacao["conta_nome"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>

                                    ·

                                    <?= htmlspecialchars(
                                        $categoriaNome,
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>

                                    ·

                                    <?= $dataFormatada ?>

                                    ·

                                    <?= $statusNome ?>

                                </span>

                            </div>

                            <strong class="<?= $classeMovimentacao ?>">

                                <?= $sinal ?>

                                <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?>

                                <?= $valorFormatado ?>

                            </strong>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="jaboo-empty-state">

                    <div class="jaboo-empty-icon">
                        +
                    </div>

                    <h4>Nenhuma movimentação encontrada</h4>

                    <p>
                        Quando você registrar receitas ou despesas,
                        elas aparecerão aqui.
                    </p>

                    <a href="index.php?pagina=transacoes&novo=1#formulario-transacao">
                        Registrar primeira transação
                    </a>

                </div>

            <?php endif; ?>

        </section>

     
<div class="jaboo-side-panels">

    <section class="jaboo-panel jaboo-dashboard-mini-panel">

        <div class="jaboo-panel-header">
            <div>
                <h3>Orçamentos</h3>
                <p><?= htmlspecialchars($nomeMesAtual, ENT_QUOTES, "UTF-8") ?> de <?= $anoAtual ?></p>
            </div>

            <a href="index.php?pagina=orcamentos">Ver todos</a>
        </div>

        <?php if ($orcamentosDashboard): ?>

            <div class="jaboo-dashboard-mini-list">

                <?php foreach ($orcamentosDashboard as $orcamento): ?>

                    <?php
                    $limiteOrcamento = (float) $orcamento["valor_limite"];
                    $gastoOrcamento = (float) $orcamento["total_gasto"];

                    $percentualOrcamento = $limiteOrcamento > 0
                        ? ($gastoOrcamento / $limiteOrcamento) * 100
                        : 0;

                    $barraOrcamento = min(100, max(0, $percentualOrcamento));

                    $situacaoOrcamento = $percentualOrcamento > 100
                        ? "excedido"
                        : ($percentualOrcamento >= (int) $orcamento["alerta_percentual"] ? "alerta" : "normal");
                    ?>

                    <div class="jaboo-dashboard-mini-item">

                        <div class="jaboo-dashboard-mini-topo">
                            <div>
                                <strong><?= htmlspecialchars($orcamento["nome"], ENT_QUOTES, "UTF-8") ?></strong>
                                <small><?= htmlspecialchars($orcamento["categoria_nome"], ENT_QUOTES, "UTF-8") ?></small>
                            </div>

                            <span><?= number_format($percentualOrcamento, 0, ",", ".") ?>%</span>
                        </div>

                        <div class="jaboo-dashboard-mini-barra">
                            <span
                                class="<?= $situacaoOrcamento ?>"
                                style="width: <?= number_format($barraOrcamento, 2, ".", "") ?>%"
                            ></span>
                        </div>

                        <div class="jaboo-dashboard-mini-valores">
                            <span><?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?> <?= $formatarMoedaDashboard($gastoOrcamento) ?> gastos</span>
                            <span>Limite <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?> <?= $formatarMoedaDashboard($limiteOrcamento) ?></span>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="jaboo-simple-empty">
                <p>Nenhum orçamento ativo cadastrado para <?= htmlspecialchars($nomeMesAtual, ENT_QUOTES, "UTF-8") ?>.</p>
                <a href="index.php?pagina=orcamentos&novo=1">Criar orçamento</a>
            </div>

        <?php endif; ?>

    </section>

    <section class="jaboo-panel jaboo-dashboard-mini-panel">

        <div class="jaboo-panel-header">
            <div>
                <h3>Metas financeiras</h3>
                <p>Seus objetivos em andamento</p>
            </div>

            <a href="index.php?pagina=metas">Ver todas</a>
        </div>

        <?php if ($metasDashboard): ?>

            <div class="jaboo-dashboard-mini-list">

                <?php foreach ($metasDashboard as $meta): ?>

                    <?php
                    $objetivoMeta = (float) $meta["valor_objetivo"];
                    $atualMeta = (float) $meta["valor_atual"];

                    $percentualMeta = $objetivoMeta > 0
                        ? min(100, max(0, ($atualMeta / $objetivoMeta) * 100))
                        : 0;

                    $corMeta = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $meta["cor"])
                        ? $meta["cor"]
                        : "#245B40";

                    $prazoMeta = !empty($meta["data_limite"]) && $meta["data_limite"] !== "0000-00-00"
                        ? "Prazo: " . date("d/m/Y", strtotime($meta["data_limite"]))
                        : "Sem prazo definido";
                    ?>

                    <div class="jaboo-dashboard-mini-item">

                        <div class="jaboo-dashboard-mini-topo">
                            <div>
                                <strong><?= htmlspecialchars($meta["nome"], ENT_QUOTES, "UTF-8") ?></strong>
                                <small><?= $prazoMeta ?></small>
                            </div>

                            <span><?= number_format($percentualMeta, 0, ",", ".") ?>%</span>
                        </div>

                        <div class="jaboo-dashboard-mini-barra">
                            <span
                                class="meta"
                                style="width: <?= number_format($percentualMeta, 2, ".", "") ?>%; --meta-cor: <?= htmlspecialchars($corMeta, ENT_QUOTES, "UTF-8") ?>"
                            ></span>
                        </div>

                        <div class="jaboo-dashboard-mini-valores">
                            <span><?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?> <?= $formatarMoedaDashboard($atualMeta) ?> guardados</span>
                            <span>Meta <?= htmlspecialchars($simboloMoedaDashboard, ENT_QUOTES, "UTF-8") ?> <?= $formatarMoedaDashboard($objetivoMeta) ?></span>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="jaboo-simple-empty">
                <p>Você ainda não tem metas financeiras ativas.</p>
                <a href="index.php?pagina=metas&nova=1">Criar primeira meta</a>
            </div>

        <?php endif; ?>

    </section>

</div>

    </div>

</div>

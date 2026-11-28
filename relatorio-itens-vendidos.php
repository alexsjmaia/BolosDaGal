<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$dataInicial = trim($_GET['data_inicial'] ?? date('Y-m-d'));
$dataFinal = trim($_GET['data_final'] ?? date('Y-m-d'));
$erro = '';
$registros = [];
$registrosPorCategoria = [];
$totaisCategorias = [];
$totais = [
    'quantidade' => 0.0,
    'custo' => 0.0,
    'venda' => 0.0,
    'lucro' => 0.0,
    'despesas' => 0.0,
    'saldo' => 0.0,
    'lucro_periodo' => 0.0,
];

function formatarDataExtenso(string $data): string
{
    $meses = [
        1 => 'janeiro',
        2 => 'fevereiro',
        3 => 'marco',
        4 => 'abril',
        5 => 'maio',
        6 => 'junho',
        7 => 'julho',
        8 => 'agosto',
        9 => 'setembro',
        10 => 'outubro',
        11 => 'novembro',
        12 => 'dezembro',
    ];

    $timestamp = strtotime($data);

    return date('d', $timestamp) . ' de ' . $meses[(int) date('n', $timestamp)] . ' de ' . date('Y', $timestamp);
}

function formatarLucroComPercentual(float $lucro, float $venda): string
{
    $percentual = $venda > 0 ? ($lucro / $venda) * 100 : 0.0;

    return 'R$ ' . number_format($lucro, 2, ',', '.') . ' (' . number_format($percentual, 2, ',', '.') . '%)';
}

if ($dataInicial !== '' || $dataFinal !== '') {
    if ($dataInicial === '' || $dataFinal === '') {
        $erro = 'Informe a data inicial e a data final.';
    } elseif ($dataInicial > $dataFinal) {
        $erro = 'A data inicial nao pode ser maior que a data final.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT
                v.codigo_produto,
                MAX(v.descricao_produto) AS descricao_produto,
                MAX(COALESCE(i.categoria, \'\')) AS categoria,
                SUM(v.quantidade) AS qtd_vendida,
                SUM(v.quantidade * COALESCE(v.preco_custo_unitario, 0)) AS valor_total_custo,
                SUM(v.valor_total - COALESCE(v.cashback_utilizado_item, 0)) AS valor_total_venda,
                SUM((v.valor_total - COALESCE(v.cashback_utilizado_item, 0)) - (v.quantidade * COALESCE(v.preco_custo_unitario, 0))) AS lucro_bruto,
                GROUP_CONCAT(DISTINCT NULLIF(v.observacao, "") SEPARATOR " | ") AS observacao,
                GROUP_CONCAT(DISTINCT NULLIF(vc.clientes, "") SEPARATOR " | ") AS clientes
             FROM vendas v
             LEFT JOIN itens i ON i.id = v.item_id
             LEFT JOIN (
                SELECT
                    comanda_codigo,
                    item_id,
                    GROUP_CONCAT(DISTINCT cliente_nome SEPARATOR " | ") AS clientes
                FROM vendas_clientes
                GROUP BY comanda_codigo, item_id
             ) vc
                ON vc.comanda_codigo = v.comanda_codigo
               AND vc.item_id = v.item_id
             WHERE v.data_hora_venda >= :data_inicial
               AND v.data_hora_venda < DATE_ADD(:data_final, INTERVAL 1 DAY)
               AND v.codigo_produto <> \'0\'
             GROUP BY v.codigo_produto
             ORDER BY qtd_vendida DESC, valor_total_venda DESC, descricao_produto ASC'
        );

        $stmt->execute([
            'data_inicial' => $dataInicial,
            'data_final' => $dataFinal,
        ]);

        $registros = $stmt->fetchAll();

        foreach ($registros as $registro) {
            $categoriaNome = trim((string) ($registro['categoria'] ?? ''));
            if ($categoriaNome === '') {
                $categoriaNome = 'Sem categoria';
            }

            if (!isset($registrosPorCategoria[$categoriaNome])) {
                $registrosPorCategoria[$categoriaNome] = [];
            }
            $registrosPorCategoria[$categoriaNome][] = $registro;

            $totais['quantidade'] += (float) $registro['qtd_vendida'];
            $totais['custo'] += (float) $registro['valor_total_custo'];
            $totais['venda'] += (float) $registro['valor_total_venda'];
            $totais['lucro'] += (float) $registro['lucro_bruto'];
            if (!isset($totaisCategorias[$categoriaNome])) {
                $totaisCategorias[$categoriaNome] = [
                    'quantidade' => 0.0,
                    'custo' => 0.0,
                    'venda' => 0.0,
                    'lucro' => 0.0,
                ];
            }

            $totaisCategorias[$categoriaNome]['quantidade'] += (float) $registro['qtd_vendida'];
            $totaisCategorias[$categoriaNome]['custo'] += (float) $registro['valor_total_custo'];
            $totaisCategorias[$categoriaNome]['venda'] += (float) $registro['valor_total_venda'];
            $totaisCategorias[$categoriaNome]['lucro'] += (float) $registro['lucro_bruto'];
        }

        uasort(
            $totaisCategorias,
            static function (array $a, array $b): int {
                return $b['quantidade'] <=> $a['quantidade'];
            }
        );

        uasort(
            $registrosPorCategoria,
            static function (array $categoriaA, array $categoriaB): int {
                $quantidadeA = array_sum(array_map(static fn(array $item): float => (float) $item['qtd_vendida'], $categoriaA));
                $quantidadeB = array_sum(array_map(static fn(array $item): float => (float) $item['qtd_vendida'], $categoriaB));

                return $quantidadeB <=> $quantidadeA;
            }
        );

        $stmtDespesas = $pdo->prepare(
            'SELECT COALESCE(SUM(valor_despesa), 0) AS total_despesas
             FROM despesas
             WHERE data_despesa >= :data_inicial
               AND data_despesa <= :data_final'
        );

        $stmtDespesas->execute([
            'data_inicial' => $dataInicial,
            'data_final' => $dataFinal,
        ]);

        $totais['despesas'] = (float) $stmtDespesas->fetchColumn();
        $totais['saldo'] = $totais['venda'] - $totais['despesas'];
        $totais['lucro_periodo'] = $totais['lucro'];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatorio de Itens Mais Vendidos</title>
    <style>
        :root {
            --primary: #d99aa5;
            --primary-dark: #c77d89;
            --secondary: #7d635c;
            --text: #4d3e39;
            --muted: #8a7670;
            --border: #f1cfd6;
            --shadow: rgba(125, 99, 92, 0.18);
            --error-bg: #fff0f1;
            --error-text: #9f2d20;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 24px;
            font-family: Georgia, "Times New Roman", serif;
            background:
                radial-gradient(circle at top, #fbe1e7 0%, transparent 34%),
                linear-gradient(135deg, #fffafb 0%, #f8eef1 100%);
            color: var(--text);
        }

        .layout {
            width: min(1200px, 100%);
            margin: 0 auto;
            display: grid;
            gap: 24px;
        }

        .card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 28px;
            padding: 30px;
            box-shadow: 0 24px 60px var(--shadow);
        }

        h1 {
            margin-top: 0;
            color: var(--secondary);
        }

        .lead {
            color: var(--muted);
            margin-bottom: 22px;
        }

        .grid {
            display: grid;
            gap: 18px;
        }

        @media (min-width: 700px) {
            .grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: var(--secondary);
        }

        input,
        select {
            width: 100%;
            padding: 14px 16px;
            border: 1px solid var(--border);
            border-radius: 12px;
            font-size: 1rem;
        }

        .actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 24px;
        }

        .button {
            padding: 14px 18px;
            border: 0;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: #fff;
            text-decoration: none;
            font-size: 1rem;
            font-weight: bold;
            cursor: pointer;
        }

        .button.secondary {
            background: #fff;
            color: var(--secondary);
            border: 1px solid var(--border);
        }

        .erro {
            margin-top: 16px;
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--error-bg);
            color: var(--error-text);
        }

        .negative {
            color: var(--error-text);
            font-weight: bold;
        }

        .subtitle {
            margin: 0 0 20px;
            color: var(--muted);
        }

        .resumo-periodo {
            margin-top: 28px;
            padding-top: 22px;
            border-top: 1px solid var(--border);
        }

        .resumo-periodo h2 {
            margin: 0;
            color: var(--secondary);
            font-size: 1.25rem;
        }

        .resumo-periodo .periodo-resumo {
            margin: 4px 0 14px;
            color: var(--muted);
        }

        .resumo-periodo dl {
            display: grid;
            grid-template-columns: max-content max-content;
            justify-content: start;
            gap: 10px 16px;
            margin: 0;
        }

        .resumo-periodo dt {
            font-weight: bold;
        }

        .resumo-periodo dd {
            margin: 0;
            font-weight: bold;
            white-space: nowrap;
        }

        .resumo-periodo .resultado-final {
            padding-top: 10px;
            border-top: 1px solid var(--border);
        }

        .table-wrap {
            overflow-x: auto;
        }

        .pdf-report {
            display: none;
        }

        .print-category-select {
            min-width: 220px;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 12px;
            color: var(--secondary);
            background: #fff;
            font: inherit;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 12px 10px;
            border-bottom: 1px solid var(--border);
            text-align: left;
            vertical-align: top;
        }

        th {
            color: var(--secondary);
            white-space: nowrap;
        }

        td.money {
            white-space: nowrap;
        }

        tfoot td {
            font-weight: bold;
            color: var(--secondary);
            background: #fff7f8;
        }

        tfoot tr.totais-gerais td {
            background: #dff5df;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 16mm;
            }

            body {
                background: #fff;
                padding: 0;
            }

            .no-print {
                display: none !important;
            }

            .layout,
            .card {
                width: 100%;
                margin: 0;
                box-shadow: none;
                border: 0;
                border-radius: 0;
                padding: 0;
            }

            table {
                font-size: 12px;
            }

            body.modo-pdf .report-standard {
                display: none !important;
            }

            body.modo-pdf .pdf-report {
                display: block;
            }

            body.modo-pdf .pdf-category.pdf-hidden {
                display: none !important;
            }

            body.modo-pdf .pdf-category {
                break-after: page;
                page-break-after: always;
            }

            body.modo-pdf .pdf-category:last-child {
                break-after: auto;
                page-break-after: auto;
            }

            body.modo-pdf .pdf-category h1 {
                margin-bottom: 6px;
            }

            body.modo-pdf .pdf-category .subtitle {
                margin-bottom: 20px;
            }
        }
    </style>
</head>
<body>
    <main class="layout">
        <section class="card no-print">
            <h1>Relatorio de Itens Mais Vendidos</h1>
            <p class="lead">Informe a data inicial e a data final para ver o ranking dos itens mais vendidos no periodo.</p>

            <form method="get">
                <div class="grid">
                    <div>
                        <label for="data_inicial">Data inicial</label>
                        <input type="date" id="data_inicial" name="data_inicial" value="<?= htmlspecialchars($dataInicial, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div>
                        <label for="data_final">Data final</label>
                        <input type="date" id="data_final" name="data_final" value="<?= htmlspecialchars($dataFinal, ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>
                </div>

                <div class="actions">
                    <button class="button" type="submit">Gerar relatorio</button>
                    <a class="button secondary" href="dashboard.php">Voltar ao menu</a>
                </div>
            </form>

            <?php if ($erro !== ''): ?>
                <div class="erro"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
        </section>

        <?php if ($dataInicial !== '' && $dataFinal !== '' && $erro === ''): ?>
            <section class="card report-standard">
                <h1>Relatorio de Itens Mais Vendidos por periodo</h1>
                <p class="subtitle">De <?= htmlspecialchars(formatarDataExtenso($dataInicial), ENT_QUOTES, 'UTF-8') ?> ate <?= htmlspecialchars(formatarDataExtenso($dataFinal), ENT_QUOTES, 'UTF-8') ?></p>

                <div class="actions no-print" style="margin-bottom: 20px;">
                    <button class="button" type="button" onclick="window.print()">Imprimir relatorio</button>
                    <select id="categoria_pdf" class="print-category-select" aria-label="Categoria para imprimir em PDF">
                        <option value="">Todas as categorias</option>
                        <?php foreach ($registrosPorCategoria as $categoriaNome => $itensCategoria): ?>
                            <option value="<?= htmlspecialchars($categoriaNome, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($categoriaNome, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="button secondary" type="button" onclick="imprimirPdfPorCategorias()">ImprimirPDF</button>
                </div>

                <?php if ($registros): ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Codigo do item</th>
                                    <th>Descricao</th>
                                    <th>Cliente(s)</th>
                                    <th>Observacao</th>
                                    <th>Qtd vendida</th>
                                    <th>Valor total do custo</th>
                                    <th>Valor total de venda</th>
                                    <th>Lucro venda - custo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($registros as $registro): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($registro['codigo_produto'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($registro['descricao_produto'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($registro['clientes'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars($registro['observacao'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) (int) round((float) $registro['qtd_vendida']), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="money">R$ <?= htmlspecialchars(number_format((float) $registro['valor_total_custo'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="money">R$ <?= htmlspecialchars(number_format((float) $registro['valor_total_venda'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="money"><?= htmlspecialchars(formatarLucroComPercentual((float) $registro['lucro_bruto'], (float) $registro['valor_total_venda']), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4">Total de itens vendidos</td>
                                    <td><?= htmlspecialchars((string) (int) round($totais['quantidade']), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td colspan="3"></td>
                                </tr>
                                <?php foreach ($totaisCategorias as $categoriaNome => $resumoCategoria): ?>
                                    <tr>
                                        <td colspan="4"><?= htmlspecialchars((string) $categoriaNome, ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) (int) round((float) $resumoCategoria['quantidade']), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="money">R$ <?= htmlspecialchars(number_format((float) $resumoCategoria['custo'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="money">R$ <?= htmlspecialchars(number_format((float) $resumoCategoria['venda'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="money"><?= htmlspecialchars(formatarLucroComPercentual((float) $resumoCategoria['lucro'], (float) $resumoCategoria['venda']), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="totais-gerais">
                                    <td colspan="5">Totais gerais</td>
                                    <td class="money">R$ <?= htmlspecialchars(number_format($totais['custo'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="money">R$ <?= htmlspecialchars(number_format($totais['venda'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="money"><?= htmlspecialchars(formatarLucroComPercentual($totais['lucro'], $totais['venda']), ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                                <tr>
                                    <td colspan="6">Total das despesas do periodo</td>
                                    <td class="money">R$ <?= htmlspecialchars(number_format($totais['despesas'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td colspan="6">Saldo do periodo (faturamento - despesas)</td>
                                    <td class="money<?= $totais['saldo'] < 0 ? ' negative' : '' ?>">R$ <?= htmlspecialchars(number_format($totais['saldo'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="subtitle">Nenhuma venda foi encontrada no periodo informado.</p>
                <?php endif; ?>

                <section class="resumo-periodo">
                    <h2>Resumo do periodo</h2>
                    <p class="periodo-resumo"><?= htmlspecialchars(date('d/m/Y', strtotime($dataInicial)), ENT_QUOTES, 'UTF-8') ?> ate <?= htmlspecialchars(date('d/m/Y', strtotime($dataFinal)), ENT_QUOTES, 'UTF-8') ?></p>
                    <dl>
                        <dt>Total de Venda</dt>
                        <dd>R$ <?= htmlspecialchars(number_format($totais['venda'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></dd>

                        <dt>Total de Despesas</dt>
                        <dd>R$ <?= htmlspecialchars(number_format($totais['despesas'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></dd>

                        <dt>Faturamento - Despesas</dt>
                        <dd class="<?= $totais['saldo'] < 0 ? 'negative' : '' ?>">R$ <?= htmlspecialchars(number_format($totais['saldo'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></dd>

                        <dt class="resultado-final">Lucro do periodo</dt>
                        <dd class="resultado-final<?= $totais['lucro_periodo'] < 0 ? ' negative' : '' ?>">R$ <?= htmlspecialchars(number_format($totais['lucro_periodo'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></dd>
                    </dl>
                </section>
            </section>

            <?php if ($registros): ?>
                <section class="pdf-report">
                    <?php foreach ($registrosPorCategoria as $categoriaNome => $itensCategoria): ?>
                        <article class="pdf-category" data-categoria="<?= htmlspecialchars($categoriaNome, ENT_QUOTES, 'UTF-8') ?>">
                            <h1><?= htmlspecialchars($categoriaNome, ENT_QUOTES, 'UTF-8') ?> mais vendidos</h1>
                            <p class="subtitle">De <?= htmlspecialchars(formatarDataExtenso($dataInicial), ENT_QUOTES, 'UTF-8') ?> ate <?= htmlspecialchars(formatarDataExtenso($dataFinal), ENT_QUOTES, 'UTF-8') ?></p>

                            <table>
                                <thead>
                                    <tr>
                                        <th>Codigo do Item</th>
                                        <th>Descricao</th>
                                        <th>QtdVendida</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($itensCategoria as $registro): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($registro['codigo_produto'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($registro['descricao_produto'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars((string) (int) round((float) $registro['qtd_vendida']), ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
    <script>
        function imprimirPdfPorCategorias() {
            const categoriaSelecionada = document.getElementById('categoria_pdf').value;
            document.querySelectorAll('.pdf-category').forEach(function (categoria) {
                categoria.classList.toggle(
                    'pdf-hidden',
                    categoriaSelecionada !== '' && categoria.dataset.categoria !== categoriaSelecionada
                );
            });
            document.body.classList.add('modo-pdf');
            window.print();
        }

        window.addEventListener('afterprint', function () {
            document.body.classList.remove('modo-pdf');
            document.querySelectorAll('.pdf-category').forEach(function (categoria) {
                categoria.classList.remove('pdf-hidden');
            });
        });
    </script>
</body>
<?php renderIdleLogoutScript(); ?>
</html>



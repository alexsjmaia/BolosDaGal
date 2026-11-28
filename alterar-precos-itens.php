<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$erro = $_SESSION['alterar_precos_itens_erro'] ?? '';
$sucesso = $_SESSION['alterar_precos_itens_sucesso'] ?? '';
unset($_SESSION['alterar_precos_itens_erro'], $_SESSION['alterar_precos_itens_sucesso']);

$stmtItens = $pdo->query(
    "SELECT id, codigo_produto, nome_produto, preco_custo, preco_venda
     FROM itens
     ORDER BY
        CASE
            WHEN codigo_produto REGEXP '^[0-9]+$' THEN 0
            ELSE 1
        END ASC,
        CAST(codigo_produto AS UNSIGNED) ASC,
        codigo_produto ASC"
);
$itens = $stmtItens->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alterar Precos de Itens</title>
    <style>
        :root {
            --primary: #d99aa5;
            --primary-dark: #c77d89;
            --secondary: #7d635c;
            --text: #4d3e39;
            --muted: #8a7670;
            --border: #f1cfd6;
            --shadow: rgba(125, 99, 92, 0.18);
            --success-bg: #eef9f1;
            --success-text: #2b6f44;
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
            width: min(1280px, 100%);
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

        .alert {
            margin-bottom: 18px;
            padding: 12px 14px;
            border-radius: 12px;
        }

        .alert.error {
            background: var(--error-bg);
            color: var(--error-text);
        }

        .alert.success {
            background: var(--success-bg);
            color: var(--success-text);
        }

        .table-wrap {
            overflow-x: auto;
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
            vertical-align: middle;
        }

        th {
            color: var(--secondary);
            white-space: nowrap;
        }

        .price-input {
            width: 140px;
            padding: 12px 14px;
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

        .import-card {
            margin-bottom: 28px;
            padding: 20px;
            border: 1px dashed var(--primary-dark);
            border-radius: 18px;
            background: #fff7f8;
        }

        .import-card h2 {
            margin: 0 0 8px;
            color: var(--secondary);
            font-size: 1.15rem;
        }

        .import-card p {
            margin: 0;
            color: var(--muted);
        }

        .file-input {
            max-width: 440px;
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: #fff;
        }
    </style>
</head>
<body>
    <main class="layout">
        <section class="card">
            <h1>Alterar Precos de Itens</h1>
            <p class="lead">Edite varios precos de custo e venda de uma vez e depois salve tudo em um unico botao.</p>

            <?php if ($erro !== ''): ?>
                <div class="alert error"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <?php if ($sucesso !== ''): ?>
                <div class="alert success"><?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <section class="import-card">
                <h2>Importar precos pelo Excel</h2>
                <p>Envie um arquivo .xlsx com as colunas: Codigo, Descricao, Preco_Custo e Preco_Venda. Os valores podem usar virgula, por exemplo: 12,50. Apenas os itens presentes na planilha terao os precos atualizados.</p>

                <form action="importar-precos-itens.php" method="post" enctype="multipart/form-data">
                    <div class="actions">
                        <input class="file-input" type="file" name="arquivo_precos" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                        <button class="button" type="submit">Importar arquivo Excel</button>
                    </div>
                </form>
            </section>

            <?php if ($itens): ?>
                <form action="salvar-precos-itens.php" method="post">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Codigo</th>
                                    <th>Descricao</th>
                                    <th>Preco de custo</th>
                                    <th>Preco de venda</th>
                                    <th>Markup</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($itens as $item): ?>
                                    <?php
                                    $precoCusto = (float) $item['preco_custo'];
                                    $precoVenda = (float) $item['preco_venda'];
                                    $markup = $precoCusto > 0 ? ($precoVenda / $precoCusto) : 0.0;
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) $item['codigo_produto'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) $item['nome_produto'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <input
                                                class="price-input js-price"
                                                type="text"
                                                name="itens[<?= (int) $item['id'] ?>][preco_custo]"
                                                value="<?= htmlspecialchars(number_format((float) $item['preco_custo'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?>"
                                                inputmode="numeric"
                                                required
                                            >
                                        </td>
                                        <td>
                                            <input
                                                class="price-input js-price"
                                                type="text"
                                                name="itens[<?= (int) $item['id'] ?>][preco_venda]"
                                                value="<?= htmlspecialchars(number_format((float) $item['preco_venda'], 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?>"
                                                inputmode="numeric"
                                                required
                                            >
                                        </td>
                                        <td data-role="markup"><?= htmlspecialchars(number_format($markup, 2, ',', '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="actions">
                        <button class="button" type="submit">Salvar todos os precos</button>
                        <a class="button secondary" href="dashboard.php">Voltar ao menu</a>
                    </div>
                </form>
            <?php else: ?>
                <p class="lead">Nenhum item cadastrado para alterar preco.</p>
            <?php endif; ?>
        </section>
    </main>

    <script>
        function formatPriceField(input) {
            const digits = input.value.replace(/\D+/g, '');

            if (digits === '') {
                input.value = '';
                return;
            }

            const cents = digits.padStart(3, '0');
            const integerPart = cents.slice(0, -2);
            const decimalPart = cents.slice(-2);
            const normalizedInteger = integerPart.replace(/^0+(?=\d)/, '');
            const withThousands = normalizedInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            input.value = withThousands + ',' + decimalPart;
        }

        function parsePrice(value) {
            if (!value) {
                return 0;
            }

            const normalized = value.replace(/\./g, '').replace(',', '.');
            const parsed = Number(normalized);
            return Number.isFinite(parsed) ? parsed : 0;
        }

        function updateMarkup(input) {
            const row = input.closest('tr');
            if (!row) {
                return;
            }

            const inputs = row.querySelectorAll('.js-price');
            if (inputs.length < 2) {
                return;
            }

            const precoCusto = parsePrice(inputs[0].value);
            const precoVenda = parsePrice(inputs[1].value);
            const markupCell = row.querySelector('[data-role="markup"]');
            if (!markupCell) {
                return;
            }

            const markup = precoCusto > 0 ? (precoVenda / precoCusto) : 0;
            markupCell.textContent = markup.toLocaleString('pt-BR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        document.querySelectorAll('.js-price').forEach(function (input) {
            input.addEventListener('input', function () {
                formatPriceField(input);
                updateMarkup(input);
            });
        });
    </script>
</body>
<?php renderIdleLogoutScript(); ?>
</html>

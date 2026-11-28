<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');

$comandaCodigo = trim($_GET['comanda'] ?? '');
$isReimpressao = (string) ($_GET['reimpressao'] ?? '') === '1';

if ($comandaCodigo === '') {
    header('Location: vender-item.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT
        comanda_codigo,
        codigo_produto,
        descricao_produto,
        quantidade,
        preco_unitario,
        valor_total,
        forma_pagamento,
        valor_recebido,
        valor_troco,
        data_hora_venda,
        observacao
     FROM vendas
     WHERE comanda_codigo = :comanda_codigo
     ORDER BY id'
);
$stmt->execute(['comanda_codigo' => $comandaCodigo]);
$vendas = $stmt->fetchAll();

if (!$vendas) {
    $_SESSION['venda_erro'] = 'Comprovante nao encontrado para a comanda informada.';
    header('Location: vender-item.php');
    exit;
}

$primeiraVenda = $vendas[0];
$totalProdutos = 0.0;
$resumoCliente = $_SESSION['ultima_venda_cliente'] ?? null;

if (
    is_array($resumoCliente) &&
    (($resumoCliente['comanda_codigo'] ?? '') !== $comandaCodigo)
) {
    $resumoCliente = null;
}

if (!is_array($resumoCliente)) {
    $stmtResumoCliente = $pdo->prepare(
        'SELECT cliente_nome, cliente_whatsapp
         FROM vendas_clientes
         WHERE comanda_codigo = :comanda_codigo
         ORDER BY id ASC
         LIMIT 1'
    );
    $stmtResumoCliente->execute(['comanda_codigo' => $comandaCodigo]);
    $clienteHistorico = $stmtResumoCliente->fetch();

    if ($clienteHistorico) {
        $resumoCliente = [
            'cliente_nome' => (string) ($clienteHistorico['cliente_nome'] ?? ''),
            'cliente_whatsapp' => (string) ($clienteHistorico['cliente_whatsapp'] ?? ''),
        ];
    }
}

foreach ($vendas as $venda) {
    $totalProdutos += (float) $venda['valor_total'];
}

function cupom_chars(string $text): array
{
    return preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

function cupom_cut(string $text, int $width): string
{
    return implode('', array_slice(cupom_chars(str_replace(["\r", "\n", "\t"], ' ', $text)), 0, max(0, $width)));
}

function cupom_pad(string $text, int $width, bool $left = false): string
{
    $text = cupom_cut($text, $width);
    $padding = str_repeat(' ', max(0, $width - count(cupom_chars($text))));
    return $left ? $padding . $text : $text . $padding;
}

function cupom_wrap_lines(string $text, int $width): array
{
    $lines = [];
    foreach (preg_split('/\R/u', $text) as $paragraph) {
        $words = preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY);
        $line = '';
        foreach ($words as $word) {
            $chars = cupom_chars($word);
            while (count($chars) > $width) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = implode('', array_splice($chars, 0, $width));
            }
            $word = implode('', $chars);
            if ($line !== '' && count(cupom_chars($line)) + 1 + count($chars) > $width) {
                $lines[] = $line;
                $line = '';
            }
            $line .= ($line === '' ? '' : ' ') . $word;
        }
        $lines[] = $line;
    }
    return $lines;
}

function cupom_wrap(string $text, int $width): string
{
    return implode("\n", cupom_wrap_lines($text, $width));
}
function cupom_line(string $left, string $right = '', int $width = 38): string
{
    $right = cupom_cut($right, $width);
    $left = cupom_cut($left, $width - count(cupom_chars($right)) - 1);
    $space = $width - count(cupom_chars($left)) - count(cupom_chars($right));
    return $left . str_repeat(' ', $space) . $right;
}

function cupom_center(string $text, int $width = 38): string
{
    $text = cupom_cut($text, $width);
    $length = count(cupom_chars($text));

    if ($length >= $width) {
        return $text;
    }

    $left = (int) floor(($width - $length) / 2);

    return str_repeat(' ', $left) . $text;
}

function cupom_date(string $datetime): string
{
    $timestamp = strtotime($datetime);
    $dias = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sab'];
    $meses = [1 => 'JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];

    return sprintf(
        '%s %s %s %s %s',
        $dias[(int) date('w', $timestamp)],
        date('d', $timestamp),
        $meses[(int) date('n', $timestamp)],
        date('Y', $timestamp),
        date('H:i:s', $timestamp)
    );
}

function cupom_money(float $value): string
{
    return number_format($value, 2, ',', '.');
}

function cupom_qty(float $value): string
{
    return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
}

function cupom_item_line(array $venda): array
{
    $descricaoLinhas = cupom_wrap_lines((string) $venda['descricao_produto'], 11);
    $descricao = cupom_pad($descricaoLinhas[0] ?? '', 11);
    $qtd = cupom_pad(cupom_qty((float) $venda['quantidade']), 4, true);
    $preco = cupom_pad(cupom_money((float) $venda['preco_unitario']), 8, true);
    $sub = cupom_pad(cupom_money((float) $venda['valor_total']), 8, true);
    $ref = cupom_pad((string) $venda['codigo_produto'], 4);
    $linhas = [
        $ref . ' ' . $descricao . $qtd . ' ' . $preco . ' ' . $sub,
    ];

    foreach (array_slice($descricaoLinhas, 1) as $descricaoContinua) {
        $linhas[] = str_repeat(' ', 5) . cupom_pad($descricaoContinua, 11);
    }

    return $linhas;
}

$linhasItens = [];
foreach ($vendas as $venda) {
    $linhasItens = array_merge($linhasItens, cupom_item_line($venda));
}

$pagamentoRegistrado = (string) $primeiraVenda['forma_pagamento'];
$formaPagamentoLabel = $pagamentoRegistrado === 'Dinheiro'
    ? 'Pagamento em Dinheiro'
    : 'Pagamento ' . $pagamentoRegistrado;
$pagamentoTemDinheiro = strpos($pagamentoRegistrado, 'Dinheiro') !== false;
$observacaoComanda = trim((string) ($primeiraVenda['observacao'] ?? ''));

$larguraCupom = 38;
$blocoCliente = '';

if (is_array($resumoCliente)) {
    $blocoCliente =
        cupom_line('Cliente', cupom_cut((string) $resumoCliente['cliente_nome'], 22), $larguraCupom) . "\n" .
        cupom_line('WhatsApp', cupom_cut((string) $resumoCliente['cliente_whatsapp'], 22), $larguraCupom) . "\n" .
       str_repeat('-', $larguraCupom) . "\n";
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprovante - <?= htmlspecialchars($comandaCodigo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
    <style>
        body {
            margin: 0;
            padding: 24px;
            background: #f4f4f4;
            font-family: Consolas, "Courier New", monospace;
        }

        .actions {
            max-width: 360px;
            margin: 0 auto 16px;
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .button {
            padding: 10px 16px;
            border: 0;
            border-radius: 10px;
            background: #333;
            color: #fff;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
        }

        .receipt {
            box-sizing: border-box;
            width: 75mm;
            max-width: 100%;
            margin: 0 auto;
            padding: 12px 10px;
            background: #fff;
            color: #000;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.12);
            font-size: 13px;
            line-height: 1.35;
        }

        .receipt-header,
        .receipt-body {
            margin: 0;
            white-space: pre;
            overflow-wrap: normal;
            word-break: normal;
            font-family: inherit;
            font-size: inherit;
            line-height: inherit;
        }

        @media print {
            @page {
                size: 75mm auto;
                margin: 0;
            }

            body {
                background: #fff;
                padding: 0;
            }

            .actions {
                display: none;
            }

            .receipt {
                width: 75mm;
                max-width: 75mm;
                margin: 0;
                box-shadow: none;
                padding: 0;
            }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button class="button" type="button" onclick="window.print()">Imprimir</button>
        <a class="button" href="vender-item.php">Nova venda</a>
    </div>

    <div class="receipt">
        <pre class="receipt-body"><?=
htmlspecialchars(
"\n" . str_repeat('*', $larguraCupom) . "\n" .
cupom_center('BOLOS DA GAL', $larguraCupom) . "\n" .
(
    $isReimpressao
        ? cupom_center('REIMPRESSAO', $larguraCupom) . "\n"
        : ''
) .
str_repeat('*', $larguraCupom) . "\n" .
'Cnpj 61.189.063/0001-22' . "\n" .
'Cep 03026-001' . "\n" .
'Rua Silva Teles, 671' . "\n" .
str_repeat('-', $larguraCupom) . "\n" .
cupom_date($primeiraVenda['data_hora_venda']) . "\n" .
cupom_line('Comanda', $comandaCodigo, $larguraCupom) . "\n\n" .
$blocoCliente .
'Ref  Descricao  Qtd  Pre      Sub' . "\n" .
implode("\n", $linhasItens) . "\n\n" .
cupom_line('Total dos produtos', 'R$ ' . cupom_money($totalProdutos), $larguraCupom) . "\n" .
cupom_line($formaPagamentoLabel, 'R$ ' . cupom_money((float) ($pagamentoTemDinheiro ? $primeiraVenda['valor_recebido'] : $totalProdutos)), $larguraCupom) . "\n" .
(
    $pagamentoTemDinheiro
        ? cupom_line('Troco', 'R$ ' . cupom_money((float) $primeiraVenda['valor_troco']), $larguraCupom) . "\n"
        : ''
) .
(
    $observacaoComanda !== ''
        ? str_repeat('-', $larguraCupom) . "\n" .
            'Observacao da comanda' . "\n" .
            cupom_wrap($observacaoComanda, $larguraCupom) . "\n"
        : ''
) .
str_repeat('-', $larguraCupom) . "\n" .
'Chave PIX 11973229865' . "\n" .
'GLAUCIENE FELIX DE SOUSA' . "\n" .
'NUBANK' . "\n" .
str_repeat('-', $larguraCupom) . "\n",
ENT_QUOTES | ENT_SUBSTITUTE,
'UTF-8'
) ?></pre>
    </div>

    <script>
        const originalTitle = document.title;

        window.addEventListener('beforeprint', function () {
            document.title = '';
        });

        window.addEventListener('afterprint', function () {
            document.title = originalTitle;
        });

        window.addEventListener('load', function () {
            document.title = '';
            window.print();
            setTimeout(function () {
                document.title = originalTitle;
            }, 1000);
        });
    </script>
</body>
<?php renderIdleLogoutScript(); ?>
</html>

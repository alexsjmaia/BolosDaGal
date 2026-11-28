<?php
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: alterar-precos-itens.php');
    exit;
}

require __DIR__ . '/db.php';

function importacaoPrecosRedirecionar(string $tipo, string $mensagem): void
{
    $_SESSION['alterar_precos_itens_' . $tipo] = $mensagem;
    header('Location: alterar-precos-itens.php');
    exit;
}

function importacaoPrecosNormalizarCabecalho(string $valor): string
{
    $valor = trim($valor);
    $normalizado = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
    if ($normalizado !== false) {
        $valor = $normalizado;
    }

    return strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $valor));
}

function importacaoPrecosIndiceColuna(string $referencia): int
{
    $letras = preg_replace('/[^A-Z]/i', '', $referencia);
    $indice = 0;

    foreach (str_split(strtoupper((string) $letras)) as $letra) {
        $indice = ($indice * 26) + (ord($letra) - 64);
    }

    return max(0, $indice - 1);
}

function importacaoPrecosTextoElemento(SimpleXMLElement $elemento, string $namespace): string
{
    $texto = '';
    foreach ($elemento->children($namespace) as $filho) {
        if ($filho->getName() === 't') {
            $texto .= (string) $filho;
        }

        if ($filho->getName() === 'r') {
            foreach ($filho->children($namespace)->t as $parteTexto) {
                $texto .= (string) $parteTexto;
            }
        }
    }

    return $texto;
}

function importacaoPrecosLerPlanilha(string $arquivo): array
{
    $zip = new ZipArchive();
    if ($zip->open($arquivo) !== true) {
        throw new RuntimeException('Nao foi possivel abrir o arquivo Excel.');
    }

    try {
        $xmlPlanilha = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($xmlPlanilha === false) {
            throw new RuntimeException('A primeira planilha do arquivo Excel nao foi encontrada.');
        }

        $planilha = simplexml_load_string($xmlPlanilha, SimpleXMLElement::class, LIBXML_NONET);
        if ($planilha === false) {
            throw new RuntimeException('O conteudo da planilha Excel e invalido.');
        }

        $namespaces = $planilha->getNamespaces(true);
        $namespace = $namespaces[''] ?? 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $stringsCompartilhadas = [];
        $xmlStrings = $zip->getFromName('xl/sharedStrings.xml');

        if ($xmlStrings !== false) {
            $arquivoStrings = simplexml_load_string($xmlStrings, SimpleXMLElement::class, LIBXML_NONET);
            if ($arquivoStrings !== false) {
                $namespaceStrings = $arquivoStrings->getNamespaces(true);
                $namespaceStrings = $namespaceStrings[''] ?? $namespace;
                foreach ($arquivoStrings->children($namespaceStrings)->si as $item) {
                    $stringsCompartilhadas[] = importacaoPrecosTextoElemento($item, $namespaceStrings);
                }
            }
        }

        $linhas = [];
        foreach ($planilha->children($namespace)->sheetData->row as $linha) {
            $valores = [];

            foreach ($linha->children($namespace)->c as $celula) {
                $atributosCelula = $celula->attributes();
                $referencia = (string) ($atributosCelula['r'] ?? '');
                $indiceColuna = importacaoPrecosIndiceColuna($referencia);
                $tipo = (string) ($atributosCelula['t'] ?? '');
                $conteudo = $celula->children($namespace);
                $valor = '';

                if ($tipo === 's') {
                    $indiceString = (int) $conteudo->v;
                    $valor = $stringsCompartilhadas[$indiceString] ?? '';
                } elseif ($tipo === 'inlineStr') {
                    $valor = importacaoPrecosTextoElemento($conteudo->is, $namespace);
                } else {
                    $valor = (string) $conteudo->v;
                }

                $valores[$indiceColuna] = trim($valor);
            }

            if ($valores) {
                $linhas[] = $valores;
            }
        }

        return $linhas;
    } finally {
        $zip->close();
    }
}

function importacaoPrecosValorMonetario(string $valor, int $linha): float
{
    $valor = trim(str_ireplace('R$', '', $valor));
    $valor = preg_replace('/\s+/', '', $valor) ?? '';

    if (str_contains($valor, ',')) {
        $valor = str_replace('.', '', $valor);
        $valor = str_replace(',', '.', $valor);
    }

    if ($valor === '' || !is_numeric($valor) || (float) $valor < 0) {
        throw new RuntimeException('Preco invalido na linha ' . $linha . ' da planilha.');
    }

    return round((float) $valor, 2);
}

$arquivo = $_FILES['arquivo_precos'] ?? null;
if (!is_array($arquivo) || (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    importacaoPrecosRedirecionar('erro', 'Selecione um arquivo Excel valido para importar.');
}

$nomeArquivo = (string) ($arquivo['name'] ?? '');
if (strtolower(pathinfo($nomeArquivo, PATHINFO_EXTENSION)) !== 'xlsx') {
    importacaoPrecosRedirecionar('erro', 'Envie um arquivo Excel no formato .xlsx.');
}

try {
    $linhas = importacaoPrecosLerPlanilha((string) $arquivo['tmp_name']);
    if (count($linhas) < 2) {
        throw new RuntimeException('A planilha precisa conter o cabecalho e ao menos um item.');
    }

    $cabecalho = array_shift($linhas);
    $colunas = [];
    $camposEsperados = [
        'codigo' => 'codigo',
        'descricao' => 'descricao',
        'precocusto' => 'preco_custo',
        'precovenda' => 'preco_venda',
    ];

    foreach ($cabecalho as $indice => $titulo) {
        $campo = $camposEsperados[importacaoPrecosNormalizarCabecalho((string) $titulo)] ?? null;
        if ($campo !== null) {
            $colunas[$campo] = $indice;
        }
    }

    foreach (['codigo', 'descricao', 'preco_custo', 'preco_venda'] as $campoObrigatorio) {
        if (!array_key_exists($campoObrigatorio, $colunas)) {
            throw new RuntimeException('O cabecalho deve conter: Codigo, Descricao, Preco_Custo e Preco_Venda.');
        }
    }

    $itensBanco = $pdo->query('SELECT id, codigo_produto FROM itens')->fetchAll();
    $itensPorCodigo = [];
    foreach ($itensBanco as $itemBanco) {
        $itensPorCodigo[trim((string) $itemBanco['codigo_produto'])] = (int) $itemBanco['id'];
    }

    $atualizacoes = [];
    $codigosImportados = [];
    foreach ($linhas as $indiceLinha => $linha) {
        $numeroLinha = $indiceLinha + 2;
        $codigo = trim((string) ($linha[$colunas['codigo']] ?? ''));
        $descricao = trim((string) ($linha[$colunas['descricao']] ?? ''));

        if ($codigo === '' && $descricao === '') {
            continue;
        }

        if ($codigo === '' || $descricao === '') {
            throw new RuntimeException('Preencha Codigo e Descricao na linha ' . $numeroLinha . ' da planilha.');
        }

        if (isset($codigosImportados[$codigo])) {
            throw new RuntimeException('O codigo ' . $codigo . ' esta repetido na planilha.');
        }

        if (!isset($itensPorCodigo[$codigo])) {
            throw new RuntimeException('O codigo ' . $codigo . ' da linha ' . $numeroLinha . ' nao foi encontrado nos itens cadastrados.');
        }

        $codigosImportados[$codigo] = true;
        $atualizacoes[] = [
            'id' => $itensPorCodigo[$codigo],
            'preco_custo' => importacaoPrecosValorMonetario((string) ($linha[$colunas['preco_custo']] ?? ''), $numeroLinha),
            'preco_venda' => importacaoPrecosValorMonetario((string) ($linha[$colunas['preco_venda']] ?? ''), $numeroLinha),
        ];
    }

    if (!$atualizacoes) {
        throw new RuntimeException('Nenhum item valido foi encontrado na planilha.');
    }

    $pdo->beginTransaction();
    $stmtAtualizar = $pdo->prepare(
        'UPDATE itens
         SET preco_custo = :preco_custo,
             preco_venda = :preco_venda
         WHERE id = :id'
    );

    foreach ($atualizacoes as $atualizacao) {
        $stmtAtualizar->execute([
            'id' => $atualizacao['id'],
            'preco_custo' => number_format($atualizacao['preco_custo'], 2, '.', ''),
            'preco_venda' => number_format($atualizacao['preco_venda'], 2, '.', ''),
        ]);
    }

    $pdo->commit();
    importacaoPrecosRedirecionar('sucesso', count($atualizacoes) . ' item(ns) atualizado(s) pela planilha.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    importacaoPrecosRedirecionar(
        'erro',
        $e instanceof RuntimeException ? $e->getMessage() : 'Nao foi possivel importar os precos da planilha.'
    );
}

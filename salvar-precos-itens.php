<?php
require __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: alterar-precos-itens.php');
    exit;
}

require __DIR__ . '/db.php';

$itens = $_POST['itens'] ?? [];
if (!is_array($itens) || $itens === []) {
    $_SESSION['alterar_precos_itens_erro'] = 'Nenhum item foi informado para atualizacao.';
    header('Location: alterar-precos-itens.php');
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'UPDATE itens
         SET preco_custo = :preco_custo,
             preco_venda = :preco_venda
         WHERE id = :id'
    );

    $quantidadeAtualizada = 0;

    foreach ($itens as $id => $dados) {
        $itemId = (int) $id;
        $precoCusto = str_replace(['.', ','], ['', '.'], trim((string) ($dados['preco_custo'] ?? '')));
        $precoVenda = str_replace(['.', ','], ['', '.'], trim((string) ($dados['preco_venda'] ?? '')));

        if ($itemId <= 0 || $precoCusto === '' || $precoVenda === '') {
            throw new RuntimeException('Preencha todos os precos antes de salvar.');
        }

        if (!is_numeric($precoCusto) || !is_numeric($precoVenda)) {
            throw new RuntimeException('Informe apenas valores validos para os precos.');
        }

        $stmt->execute([
            'id' => $itemId,
            'preco_custo' => number_format((float) $precoCusto, 2, '.', ''),
            'preco_venda' => number_format((float) $precoVenda, 2, '.', ''),
        ]);
        $quantidadeAtualizada++;
    }

    $pdo->commit();
    $_SESSION['alterar_precos_itens_sucesso'] = $quantidadeAtualizada . ' item(ns) atualizado(s) com sucesso.';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['alterar_precos_itens_erro'] = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Nao foi possivel salvar os precos dos itens.';
}

header('Location: alterar-precos-itens.php');
exit;

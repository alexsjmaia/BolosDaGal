<?php

/**
 * Retorna e sincroniza a fidelidade com base somente nos bolos da campanha
 * atual. Os brindes entregues ficam registrados separadamente para que uma
 * venda cancelada nao volte a disponibiliza-los.
 */
function calcularFidelidadeCliente(PDO $pdo, int $clienteId): array
{
    $stmtCliente = $pdo->prepare('SELECT id, whatsapp FROM clientes WHERE id = :id LIMIT 1');
    $stmtCliente->execute(['id' => $clienteId]);
    $cliente = $stmtCliente->fetch();

    if (!$cliente) {
        return ['campanha_id' => 0, 'acumulado' => 0.0, 'brindes_disponiveis' => 0];
    }

    $campanha = $pdo->query(
        'SELECT id, quantidade_para_ganhar, criado_em
         FROM campanhas_bolos_gratis
         ORDER BY id DESC
         LIMIT 1'
    )->fetch();

    $quantidadeParaGanhar = (int) ($campanha['quantidade_para_ganhar'] ?? 0);
    $dataInicio = (string) ($campanha['criado_em'] ?? '');
    $campanhaId = (int) ($campanha['id'] ?? 0);

    if ($campanhaId <= 0 || $quantidadeParaGanhar <= 0 || $dataInicio === '') {
        return ['campanha_id' => 0, 'acumulado' => 0.0, 'brindes_disponiveis' => 0];
    }

    $stmtQuantidade = $pdo->prepare(
        'SELECT COALESCE(SUM(vc.quantidade), 0)
         FROM vendas_clientes vc
         INNER JOIN itens i
            ON i.id = vc.item_id
           AND LOWER(TRIM(COALESCE(i.categoria, \'\'))) = \'bolos\'
         WHERE (
                vc.cliente_id = :cliente_id
                OR (
                    vc.cliente_id IS NULL
                    AND :cliente_whatsapp IS NOT NULL
                    AND vc.cliente_whatsapp = :cliente_whatsapp_historico
                )
            )
           AND vc.data_compra >= :data_inicio'
    );
    $stmtQuantidade->execute([
        'cliente_id' => $clienteId,
        'cliente_whatsapp' => $cliente['whatsapp'],
        'cliente_whatsapp_historico' => $cliente['whatsapp'],
        'data_inicio' => $dataInicio,
    ]);
    $quantidadeTotal = (float) $stmtQuantidade->fetchColumn();
    $ciclosCompletos = (int) floor($quantidadeTotal / $quantidadeParaGanhar);

    $stmtEntregues = $pdo->prepare(
        'SELECT COUNT(*)
         FROM campanha_bolos_gratis_brindes_entregues
         WHERE campanha_id = :campanha_id
           AND cliente_id = :cliente_id'
    );
    $stmtEntregues->execute([
        'campanha_id' => $campanhaId,
        'cliente_id' => $clienteId,
    ]);
    $brindesEntregues = (int) $stmtEntregues->fetchColumn();

    return [
        'campanha_id' => $campanhaId,
        'acumulado' => fmod($quantidadeTotal, (float) $quantidadeParaGanhar),
        'brindes_disponiveis' => max(0, $ciclosCompletos - $brindesEntregues),
    ];
}

function sincronizarFidelidadeCliente(PDO $pdo, int $clienteId): array
{
    $fidelidade = calcularFidelidadeCliente($pdo, $clienteId);
    $stmt = $pdo->prepare(
        'UPDATE clientes
         SET fidelidade_quantidade_acumulada = :acumulado,
             bolos_gratis_disponiveis = :brindes_disponiveis
         WHERE id = :id'
    );
    $stmt->execute([
        'acumulado' => number_format((float) $fidelidade['acumulado'], 2, '.', ''),
        'brindes_disponiveis' => (int) $fidelidade['brindes_disponiveis'],
        'id' => $clienteId,
    ]);

    return $fidelidade;
}

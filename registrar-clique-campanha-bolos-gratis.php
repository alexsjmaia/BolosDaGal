<?php
require __DIR__ . '/auth.php';
require __DIR__ . '/db.php';

$campanhaId = (int) ($_GET['campanha_id'] ?? 0);
$clienteId = (int) ($_GET['cliente_id'] ?? 0);
$marcoQuantidade = (int) ($_GET['marco_quantidade'] ?? 0);
$destino = trim((string) ($_GET['destino'] ?? ''));

if (
    $campanhaId <= 0 ||
    $clienteId <= 0 ||
    $destino === '' ||
    !preg_match('#^https://wa\.me/#i', $destino)
) {
    header('Location: campanha-bolos-gratis.php');
    exit;
}

if ($marcoQuantidade > 0) {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO campanha_bolos_gratis_mensagens (
                campanha_id,
                cliente_id,
                marco_quantidade
             ) VALUES (
                :campanha_id,
                :cliente_id,
                :marco_quantidade
             )
             ON DUPLICATE KEY UPDATE clicado_em = clicado_em'
        );
        $stmt->execute([
            'campanha_id' => $campanhaId,
            'cliente_id' => $clienteId,
            'marco_quantidade' => $marcoQuantidade,
        ]);
    } catch (Throwable $e) {
    }
}

header('Location: ' . $destino);
exit;

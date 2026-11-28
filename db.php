<?php

date_default_timezone_set('America/Sao_Paulo');

$config = require __DIR__ . '/config.php';

try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;dbname=%s;charset=utf8mb4',
            $config['db_host'],
            $config['db_name']
        ),
        $config['db_user'],
        $config['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $pdo->exec("SET time_zone = '-03:00'");

    $stmt = $pdo->prepare(
        'INSERT INTO usuarios (usuario, senha)
         SELECT :usuario, :senha
         WHERE NOT EXISTS (
             SELECT 1 FROM usuarios WHERE usuario = :usuario_existente
         )'
    );
    $stmt->execute([
        'usuario' => 'root',
        'senha' => '801973',
        'usuario_existente' => 'root',
    ]);

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS despesas (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            data_despesa DATE NOT NULL,
            valor_despesa DECIMAL(10,2) NOT NULL,
            descricao_despesa VARCHAR(255) NOT NULL,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_despesas_data (data_despesa)
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS clientes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(150) NOT NULL,
            whatsapp VARCHAR(20) DEFAULT NULL,
            senha_hash VARCHAR(255) DEFAULT NULL,
            saldo_cashback DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            bonus_expira_em DATETIME DEFAULT NULL,
            fidelidade_quantidade_acumulada DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            bolos_gratis_disponiveis INT UNSIGNED NOT NULL DEFAULT 0,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_clientes_nome (nome),
            UNIQUE KEY uk_clientes_whatsapp (whatsapp)
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS vendas_clientes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            comanda_codigo VARCHAR(40) NOT NULL,
            cliente_id INT UNSIGNED DEFAULT NULL,
            item_id INT UNSIGNED DEFAULT NULL,
            cliente_nome VARCHAR(150) NOT NULL,
            cliente_whatsapp VARCHAR(20) DEFAULT NULL,
            sabor_bolo VARCHAR(150) NOT NULL,
            quantidade DECIMAL(10,2) NOT NULL,
            data_compra DATETIME NOT NULL,
            cashback_acumulado DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_vendas_clientes_comanda (comanda_codigo),
            INDEX idx_vendas_clientes_cliente (cliente_id),
            INDEX idx_vendas_clientes_whatsapp (cliente_whatsapp),
            INDEX idx_vendas_clientes_data_compra (data_compra)
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS campanhas_cashback (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            percentual_cashback DECIMAL(5,2) NOT NULL,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS campanhas_bolos_gratis (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            quantidade_para_ganhar INT UNSIGNED NOT NULL,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS campanha_bolos_gratis_mensagens (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            campanha_id INT UNSIGNED NOT NULL,
            cliente_id INT UNSIGNED NOT NULL,
            marco_quantidade INT UNSIGNED NOT NULL,
            clicado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_campanha_bolos_gratis_mensagens (campanha_id, cliente_id, marco_quantidade),
            INDEX idx_campanha_bolos_gratis_mensagens_cliente (cliente_id),
            CONSTRAINT fk_campanha_bolos_gratis_mensagens_campanha
                FOREIGN KEY (campanha_id) REFERENCES campanhas_bolos_gratis(id)
                ON UPDATE CASCADE
                ON DELETE CASCADE,
            CONSTRAINT fk_campanha_bolos_gratis_mensagens_cliente
                FOREIGN KEY (cliente_id) REFERENCES clientes(id)
                ON UPDATE CASCADE
                ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS campanha_bolos_gratis_brindes_entregues (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            campanha_id INT UNSIGNED NOT NULL,
            cliente_id INT UNSIGNED NOT NULL,
            entregue_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_brindes_entregues_cliente (campanha_id, cliente_id),
            CONSTRAINT fk_brindes_entregues_campanha
                FOREIGN KEY (campanha_id) REFERENCES campanhas_bolos_gratis(id)
                ON UPDATE CASCADE ON DELETE CASCADE,
            CONSTRAINT fk_brindes_entregues_cliente
                FOREIGN KEY (cliente_id) REFERENCES clientes(id)
                ON UPDATE CASCADE ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS campanha_bolos_gratis_migracoes (
            campanha_id INT UNSIGNED NOT NULL PRIMARY KEY,
            migrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_migracoes_campanha
                FOREIGN KEY (campanha_id) REFERENCES campanhas_bolos_gratis(id)
                ON UPDATE CASCADE ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS pedidos_clientes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            cliente_id INT UNSIGNED NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            sabor_bolo VARCHAR(150) NOT NULL,
            quantidade INT UNSIGNED NOT NULL,
            preco_unitario DECIMAL(10,2) NOT NULL,
            valor_total DECIMAL(10,2) NOT NULL,
            data_hora_entrega DATETIME NOT NULL,
            status_pedido VARCHAR(30) NOT NULL DEFAULT \'Pendente\',
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_pedidos_cliente
                FOREIGN KEY (cliente_id) REFERENCES clientes(id)
                ON UPDATE CASCADE
                ON DELETE RESTRICT,
            CONSTRAINT fk_pedidos_item
                FOREIGN KEY (item_id) REFERENCES itens(id)
                ON UPDATE CASCADE
                ON DELETE RESTRICT,
            INDEX idx_pedidos_clientes_cliente (cliente_id),
            INDEX idx_pedidos_clientes_entrega (data_hora_entrega)
        )'
    );

    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmt->execute([
        'schema' => $config['db_name'],
        'tabela' => 'despesas',
        'coluna' => 'valor_despesa',
    ]);

    if ((int) $stmt->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE despesas
             ADD COLUMN valor_despesa DECIMAL(10,2) NOT NULL DEFAULT 0.00
             AFTER data_despesa'
        );
    }

    $stmtTabelaVendas = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela'
    );
    $stmtTabelaVendas->execute([
        'schema' => $config['db_name'],
        'tabela' => 'vendas',
    ]);

    if ((int) $stmtTabelaVendas->fetchColumn() > 0) {
        $stmtColunaCashback = $pdo->prepare(
            'SELECT COUNT(*)
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = :schema
               AND TABLE_NAME = :tabela
               AND COLUMN_NAME = :coluna'
        );
        $stmtColunaCashback->execute([
            'schema' => $config['db_name'],
            'tabela' => 'vendas',
            'coluna' => 'cashback_utilizado_item',
        ]);

        if ((int) $stmtColunaCashback->fetchColumn() === 0) {
            $pdo->exec(
                'ALTER TABLE vendas
                 ADD COLUMN cashback_utilizado_item DECIMAL(10,2) NOT NULL DEFAULT 0.00
                 AFTER valor_total'
            );
        }
    }

    $stmtColunaSenhaHash = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaSenhaHash->execute([
        'schema' => $config['db_name'],
        'tabela' => 'clientes',
        'coluna' => 'senha_hash',
    ]);

    if ((int) $stmtColunaSenhaHash->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE clientes
             ADD COLUMN senha_hash VARCHAR(255) DEFAULT NULL
            AFTER whatsapp'
        );
    }

    $stmtWhatsappNullable = $pdo->prepare(
        'SELECT IS_NULLABLE
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtWhatsappNullable->execute([
        'schema' => $config['db_name'],
        'tabela' => 'clientes',
        'coluna' => 'whatsapp',
    ]);

    if ($stmtWhatsappNullable->fetchColumn() === 'NO') {
        $pdo->exec('ALTER TABLE clientes MODIFY COLUMN whatsapp VARCHAR(20) DEFAULT NULL');
    }

    $stmtHistoricoWhatsappNullable = $pdo->prepare(
        'SELECT IS_NULLABLE
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtHistoricoWhatsappNullable->execute([
        'schema' => $config['db_name'],
        'tabela' => 'vendas_clientes',
        'coluna' => 'cliente_whatsapp',
    ]);

    if ($stmtHistoricoWhatsappNullable->fetchColumn() === 'NO') {
        $pdo->exec('ALTER TABLE vendas_clientes MODIFY COLUMN cliente_whatsapp VARCHAR(20) DEFAULT NULL');
    }

    $stmtColunaBonusExpiraEm = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaBonusExpiraEm->execute([
        'schema' => $config['db_name'],
        'tabela' => 'clientes',
        'coluna' => 'bonus_expira_em',
    ]);

    if ((int) $stmtColunaBonusExpiraEm->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE clientes
             ADD COLUMN bonus_expira_em DATETIME DEFAULT NULL
            AFTER saldo_cashback'
        );
    }

    $stmtColunaFidelidadeAcumulada = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaFidelidadeAcumulada->execute([
        'schema' => $config['db_name'],
        'tabela' => 'clientes',
        'coluna' => 'fidelidade_quantidade_acumulada',
    ]);

    if ((int) $stmtColunaFidelidadeAcumulada->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE clientes
             ADD COLUMN fidelidade_quantidade_acumulada DECIMAL(10,2) NOT NULL DEFAULT 0.00
            AFTER bonus_expira_em'
        );
    }

    $stmtColunaBolosGratis = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaBolosGratis->execute([
        'schema' => $config['db_name'],
        'tabela' => 'clientes',
        'coluna' => 'bolos_gratis_disponiveis',
    ]);

    if ((int) $stmtColunaBolosGratis->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE clientes
             ADD COLUMN bolos_gratis_disponiveis INT UNSIGNED NOT NULL DEFAULT 0
            AFTER fidelidade_quantidade_acumulada'
        );
    }

    $stmtColunaItemIdVendasClientes = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaItemIdVendasClientes->execute([
        'schema' => $config['db_name'],
        'tabela' => 'vendas_clientes',
        'coluna' => 'item_id',
    ]);

    if ((int) $stmtColunaItemIdVendasClientes->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE vendas_clientes
             ADD COLUMN item_id INT UNSIGNED DEFAULT NULL
             AFTER comanda_codigo'
        );
    }

    $stmtColunaClienteIdVendasClientes = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaClienteIdVendasClientes->execute([
        'schema' => $config['db_name'],
        'tabela' => 'vendas_clientes',
        'coluna' => 'cliente_id',
    ]);

    if ((int) $stmtColunaClienteIdVendasClientes->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE vendas_clientes
             ADD COLUMN cliente_id INT UNSIGNED DEFAULT NULL
             AFTER comanda_codigo,
             ADD INDEX idx_vendas_clientes_cliente (cliente_id)'
        );
    }

    $pdo->exec(
        'UPDATE vendas_clientes vc
         INNER JOIN clientes c
            ON c.whatsapp = vc.cliente_whatsapp
         SET vc.cliente_id = c.id
         WHERE vc.cliente_id IS NULL
           AND vc.cliente_whatsapp IS NOT NULL'
    );

    $pdo->exec(
        'UPDATE vendas_clientes vc
         INNER JOIN clientes c
            ON c.nome = vc.cliente_nome
           AND c.whatsapp IS NULL
         LEFT JOIN clientes outro_cliente
            ON outro_cliente.nome = c.nome
           AND outro_cliente.whatsapp IS NULL
           AND outro_cliente.id <> c.id
         SET vc.cliente_id = c.id
         WHERE vc.cliente_id IS NULL
           AND vc.cliente_whatsapp IS NULL
           AND outro_cliente.id IS NULL'
    );

    $pdo->exec(
        'UPDATE vendas_clientes vc
         INNER JOIN vendas v
            ON v.comanda_codigo = vc.comanda_codigo
           AND v.descricao_produto = vc.sabor_bolo
           AND ABS(v.quantidade - vc.quantidade) < 0.0001
         SET vc.item_id = v.item_id
         WHERE vc.item_id IS NULL'
    );

    $stmtColunaFotoItem = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaFotoItem->execute([
        'schema' => $config['db_name'],
        'tabela' => 'itens',
        'coluna' => 'foto_produto',
    ]);

    if ((int) $stmtColunaFotoItem->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE itens
             ADD COLUMN foto_produto VARCHAR(255) DEFAULT NULL
            AFTER ncm'
        );
    }

    $stmtColunaMostrarCatalogo = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaMostrarCatalogo->execute([
        'schema' => $config['db_name'],
        'tabela' => 'itens',
        'coluna' => 'mostrar_catalogo',
    ]);

    if ((int) $stmtColunaMostrarCatalogo->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE itens
             ADD COLUMN mostrar_catalogo TINYINT(1) NOT NULL DEFAULT 1
            AFTER foto_produto'
        );
    }

    $stmtColunaCategoriaItem = $pdo->prepare(
        'SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = :schema
           AND TABLE_NAME = :tabela
           AND COLUMN_NAME = :coluna'
    );
    $stmtColunaCategoriaItem->execute([
        'schema' => $config['db_name'],
        'tabela' => 'itens',
        'coluna' => 'categoria',
    ]);

    if ((int) $stmtColunaCategoriaItem->fetchColumn() === 0) {
        $pdo->exec(
            'ALTER TABLE itens
             ADD COLUMN categoria VARCHAR(100) DEFAULT NULL
             AFTER nome_produto'
        );
    }

    // Migra uma unica vez os saldos existentes para o historico de entregas.
    // Isso conserva os brindes pendentes que ja eram exibidos antes da mudanca.
    $campanhaAtual = $pdo->query(
        'SELECT id, quantidade_para_ganhar, criado_em
         FROM campanhas_bolos_gratis
         ORDER BY id DESC
         LIMIT 1'
    )->fetch();
    $campanhaAtualId = (int) ($campanhaAtual['id'] ?? 0);
    $quantidadeParaGanhar = (int) ($campanhaAtual['quantidade_para_ganhar'] ?? 0);

    if ($campanhaAtualId > 0 && $quantidadeParaGanhar > 0) {
        $stmtMarcaMigracao = $pdo->prepare(
            'INSERT IGNORE INTO campanha_bolos_gratis_migracoes (campanha_id)
             VALUES (:campanha_id)'
        );
        $stmtMarcaMigracao->execute(['campanha_id' => $campanhaAtualId]);

        if ($stmtMarcaMigracao->rowCount() > 0) {
            $stmtClientes = $pdo->prepare(
                'SELECT c.id, c.bolos_gratis_disponiveis,
                        COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(i.categoria, \'\'))) = \'bolos\' THEN vc.quantidade ELSE 0 END), 0) AS quantidade_bolos
                 FROM clientes c
                 LEFT JOIN vendas_clientes vc
                    ON vc.cliente_id = c.id
                   AND vc.data_compra >= :data_inicio
                 LEFT JOIN itens i ON i.id = vc.item_id
                 GROUP BY c.id, c.bolos_gratis_disponiveis'
            );
            $stmtClientes->execute(['data_inicio' => $campanhaAtual['criado_em']]);
            $stmtInsereEntregaMigrada = $pdo->prepare(
                'INSERT INTO campanha_bolos_gratis_brindes_entregues (campanha_id, cliente_id)
                 VALUES (:campanha_id, :cliente_id)'
            );

            foreach ($stmtClientes as $clienteMigracao) {
                $ciclos = (int) floor((float) $clienteMigracao['quantidade_bolos'] / $quantidadeParaGanhar);
                $entregues = max(0, $ciclos - (int) $clienteMigracao['bolos_gratis_disponiveis']);
                for ($indiceEntrega = 0; $indiceEntrega < $entregues; $indiceEntrega++) {
                    $stmtInsereEntregaMigrada->execute([
                        'campanha_id' => $campanhaAtualId,
                        'cliente_id' => (int) $clienteMigracao['id'],
                    ]);
                }
            }
        }
    }
} catch (PDOException $e) {
    die('Erro ao conectar no MySQL. Verifique o arquivo config.php e se o banco foi criado.');
}

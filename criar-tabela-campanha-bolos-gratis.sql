USE bolosdagal;

CREATE TABLE IF NOT EXISTS campanhas_bolos_gratis (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quantidade_para_ganhar INT UNSIGNED NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS campanha_bolos_gratis_brindes_entregues (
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
);

CREATE TABLE IF NOT EXISTS campanha_bolos_gratis_migracoes (
    campanha_id INT UNSIGNED NOT NULL PRIMARY KEY,
    migrado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_migracoes_campanha
        FOREIGN KEY (campanha_id) REFERENCES campanhas_bolos_gratis(id)
        ON UPDATE CASCADE ON DELETE CASCADE
);

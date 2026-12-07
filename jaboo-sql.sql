
CREATE DATABASE IF NOT EXISTS Jaboo
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE Jaboo;

CREATE TABLE usuarios (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    foto_perfil VARCHAR(500) NULL,
    moeda_padrao CHAR(3) NOT NULL DEFAULT 'BRL',
    tema ENUM('claro','escuro','sistema') NOT NULL DEFAULT 'sistema',
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE contas (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    nome VARCHAR(100) NOT NULL,
    tipo ENUM('banco','dinheiro','carteira_digital','outros') NOT NULL DEFAULT 'banco',
    instituicao VARCHAR(100) NULL,
    saldo_inicial DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    cor VARCHAR(20) NOT NULL DEFAULT '#2E7D32',
    icone VARCHAR(50) NULL,
    incluir_no_patrimonio BOOLEAN NOT NULL DEFAULT TRUE,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_contas_usuario_id (usuario_id, id),
    CONSTRAINT fk_contas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX idx_contas_usuario (usuario_id),
    INDEX idx_contas_ativas (usuario_id, ativo)
) ENGINE=InnoDB;

CREATE TABLE categorias (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    categoria_pai_id BIGINT UNSIGNED NULL,
    nome VARCHAR(100) NOT NULL,
    tipo ENUM('receita','despesa') NOT NULL,
    icone VARCHAR(50) NULL,
    cor VARCHAR(20) NOT NULL DEFAULT '#2E7D32',
    categoria_padrao BOOLEAN NOT NULL DEFAULT FALSE,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_categorias_usuario_id (usuario_id, id),
    CONSTRAINT fk_categorias_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_categorias_pai FOREIGN KEY (categoria_pai_id) REFERENCES categorias(id) ON DELETE SET NULL,
    INDEX idx_categorias_usuario_tipo (usuario_id, tipo),
    INDEX idx_categorias_pai (categoria_pai_id)
) ENGINE=InnoDB;

CREATE TABLE parcelamentos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    descricao VARCHAR(200) NOT NULL,
    valor_total DECIMAL(15,2) NOT NULL,
    quantidade_parcelas SMALLINT UNSIGNED NOT NULL,
    data_compra DATE NOT NULL,
    primeira_data_vencimento DATE NOT NULL,
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_parcelamentos_usuario_id (usuario_id, id),
    CONSTRAINT fk_parcelamentos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CHECK (valor_total > 0),
    CHECK (quantidade_parcelas > 0),
    INDEX idx_parcelamentos_usuario (usuario_id)
) ENGINE=InnoDB;

CREATE TABLE transacoes_recorrentes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    conta_id BIGINT UNSIGNED NOT NULL,
    categoria_id BIGINT UNSIGNED NULL,
    descricao VARCHAR(200) NOT NULL,
    tipo ENUM('receita','despesa') NOT NULL,
    valor DECIMAL(15,2) NOT NULL,
    frequencia ENUM('diaria','semanal','mensal','anual') NOT NULL DEFAULT 'mensal',
    intervalo SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    dia_semana TINYINT UNSIGNED NULL,
    dia_mes TINYINT UNSIGNED NULL,
    data_inicio DATE NOT NULL,
    data_fim DATE NULL,
    proxima_execucao DATE NULL,
    gerar_automaticamente BOOLEAN NOT NULL DEFAULT TRUE,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_recorrentes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_recorrentes_conta FOREIGN KEY (usuario_id, conta_id) REFERENCES contas(usuario_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_recorrentes_categoria FOREIGN KEY (usuario_id, categoria_id) REFERENCES categorias(usuario_id, id) ON DELETE RESTRICT,
    CHECK (valor > 0),
    CHECK (intervalo > 0),
    CHECK (dia_mes IS NULL OR dia_mes BETWEEN 1 AND 31),
    CHECK (dia_semana IS NULL OR dia_semana BETWEEN 1 AND 7),
    INDEX idx_recorrentes_execucao (ativo, proxima_execucao),
    INDEX idx_recorrentes_usuario (usuario_id)
) ENGINE=InnoDB;

CREATE TABLE transacoes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    conta_id BIGINT UNSIGNED NOT NULL,
    categoria_id BIGINT UNSIGNED NULL,
    recorrente_id BIGINT UNSIGNED NULL,
    parcelamento_id BIGINT UNSIGNED NULL,
    descricao VARCHAR(200) NOT NULL,
    tipo ENUM('receita','despesa') NOT NULL,
    valor DECIMAL(15,2) NOT NULL,
    status ENUM('pendente','efetivada','cancelada') NOT NULL DEFAULT 'pendente',
    data_competencia DATE NOT NULL,
    data_vencimento DATE NULL,
    data_pagamento DATE NULL,
    numero_parcela SMALLINT UNSIGNED NULL,
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_transacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_transacoes_conta FOREIGN KEY (usuario_id, conta_id) REFERENCES contas(usuario_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_transacoes_categoria FOREIGN KEY (usuario_id, categoria_id) REFERENCES categorias(usuario_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_transacoes_recorrente FOREIGN KEY (usuario_id, recorrente_id) REFERENCES transacoes_recorrentes(usuario_id, id) ON DELETE RESTRICT,
    CONSTRAINT fk_transacoes_parcelamento FOREIGN KEY (usuario_id, parcelamento_id) REFERENCES parcelamentos(usuario_id, id) ON DELETE RESTRICT,
    CHECK (valor > 0),
    INDEX idx_transacoes_usuario (usuario_id),
    INDEX idx_transacoes_data (usuario_id, data_competencia),
    INDEX idx_transacoes_vencimento (usuario_id, data_vencimento),
    INDEX idx_transacoes_status (usuario_id, status),
    INDEX idx_transacoes_conta (usuario_id, conta_id),
    INDEX idx_transacoes_categoria (usuario_id, categoria_id),
    INDEX idx_transacoes_recorrente (recorrente_id),
    INDEX idx_transacoes_parcelamento (parcelamento_id)
) ENGINE=InnoDB;

CREATE TABLE comprovantes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    transacao_id BIGINT UNSIGNED NOT NULL,
    nome_original VARCHAR(255) NOT NULL,
    caminho_arquivo VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    tamanho_bytes BIGINT UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comprovantes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_comprovantes_transacao FOREIGN KEY (usuario_id, transacao_id) REFERENCES transacoes(usuario_id, id) ON DELETE CASCADE,
    INDEX idx_comprovantes_transacao (usuario_id, transacao_id)
) ENGINE=InnoDB;

CREATE TABLE metas_financeiras (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    nome VARCHAR(150) NOT NULL,
    descricao TEXT NULL,
    valor_objetivo DECIMAL(15,2) NOT NULL,
    valor_atual DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    data_inicio DATE NOT NULL,
    data_limite DATE NULL,
    icone VARCHAR(50) NULL,
    cor VARCHAR(20) NOT NULL DEFAULT '#2E7D32',
    status ENUM('ativa','concluida','pausada','cancelada') NOT NULL DEFAULT 'ativa',
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_metas_usuario_id (usuario_id, id),
    CONSTRAINT fk_metas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CHECK (valor_objetivo > 0),
    CHECK (valor_atual >= 0),
    INDEX idx_metas_usuario_status (usuario_id, status)
) ENGINE=InnoDB;

CREATE TABLE aportes_meta (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    meta_id BIGINT UNSIGNED NOT NULL,
    valor DECIMAL(15,2) NOT NULL,
    data_aporte DATE NOT NULL,
    descricao VARCHAR(200) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_aportes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_aportes_meta FOREIGN KEY (usuario_id, meta_id) REFERENCES metas_financeiras(usuario_id, id) ON DELETE CASCADE,
    CHECK (valor > 0),
    INDEX idx_aportes_meta (usuario_id, meta_id, data_aporte)
) ENGINE=InnoDB;

CREATE TABLE orcamentos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    categoria_id BIGINT UNSIGNED NOT NULL,
    nome VARCHAR(150) NOT NULL,
    valor_limite DECIMAL(15,2) NOT NULL,
    ano SMALLINT UNSIGNED NOT NULL,
    mes TINYINT UNSIGNED NOT NULL,
    alerta_percentual TINYINT UNSIGNED NOT NULL DEFAULT 80,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orcamentos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_orcamentos_categoria FOREIGN KEY (usuario_id, categoria_id) REFERENCES categorias(usuario_id, id) ON DELETE RESTRICT,
    UNIQUE KEY uk_orcamento_categoria_mes (usuario_id, categoria_id, ano, mes),
    CHECK (valor_limite > 0),
    CHECK (mes BETWEEN 1 AND 12),
    CHECK (alerta_percentual BETWEEN 1 AND 100),
    INDEX idx_orcamentos_periodo (usuario_id, ano, mes)
) ENGINE=InnoDB;

CREATE TABLE investimentos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    nome VARCHAR(150) NOT NULL,
    tipo ENUM('renda_fixa','acao','fii','fundo','cripto','tesouro','outro') NOT NULL,
    instituicao VARCHAR(150) NULL,
    ticker VARCHAR(30) NULL,
    quantidade DECIMAL(20,8) NOT NULL DEFAULT 0,
    preco_medio DECIMAL(20,8) NOT NULL DEFAULT 0,
    valor_investido DECIMAL(15,2) NOT NULL DEFAULT 0,
    valor_atual DECIMAL(15,2) NOT NULL DEFAULT 0,
    data_inicio DATE NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_investimentos_usuario_id (usuario_id, id),
    CONSTRAINT fk_investimentos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CHECK (quantidade >= 0),
    CHECK (preco_medio >= 0),
    CHECK (valor_investido >= 0),
    CHECK (valor_atual >= 0),
    INDEX idx_investimentos_usuario (usuario_id, ativo),
    INDEX idx_investimentos_tipo (usuario_id, tipo)
) ENGINE=InnoDB;

CREATE TABLE movimentacoes_investimento (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    investimento_id BIGINT UNSIGNED NOT NULL,
    tipo ENUM('aporte','resgate','dividendo','juros','taxa','outro') NOT NULL,
    quantidade DECIMAL(20,8) NOT NULL DEFAULT 0,
    valor DECIMAL(15,2) NOT NULL,
    data_movimentacao DATE NOT NULL,
    descricao VARCHAR(200) NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_movinvest_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_movinvest_investimento FOREIGN KEY (usuario_id, investimento_id) REFERENCES investimentos(usuario_id, id) ON DELETE CASCADE,
    CHECK (quantidade >= 0),
    CHECK (valor > 0),
    INDEX idx_movinvest_data (usuario_id, investimento_id, data_movimentacao)
) ENGINE=InnoDB;

CREATE TABLE avaliacoes_investimento (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    investimento_id BIGINT UNSIGNED NOT NULL,
    valor_total DECIMAL(15,2) NOT NULL,
    quantidade DECIMAL(20,8) NOT NULL DEFAULT 0,
    preco_unitario DECIMAL(20,8) NOT NULL DEFAULT 0,
    data_avaliacao DATE NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_avaliacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_avaliacoes_investimento FOREIGN KEY (usuario_id, investimento_id) REFERENCES investimentos(usuario_id, id) ON DELETE CASCADE,
    CHECK (valor_total >= 0),
    CHECK (quantidade >= 0),
    CHECK (preco_unitario >= 0),
    INDEX idx_avaliacoes_historico (usuario_id, investimento_id, data_avaliacao)
) ENGINE=InnoDB;

CREATE TABLE simulacoes_investimento (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    nome VARCHAR(150) NOT NULL,
    valor_inicial DECIMAL(15,2) NOT NULL DEFAULT 0,
    aporte_mensal DECIMAL(15,2) NOT NULL DEFAULT 0,
    taxa_juros_mensal DECIMAL(10,6) NOT NULL,
    periodo_meses SMALLINT UNSIGNED NOT NULL,
    tipo_taxa ENUM('fixa','estimada') NOT NULL DEFAULT 'estimada',
    valor_final_estimado DECIMAL(15,2) NULL,
    total_aportado DECIMAL(15,2) NULL,
    rendimento_estimado DECIMAL(15,2) NULL,
    observacoes TEXT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_simulacoes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CHECK (valor_inicial >= 0),
    CHECK (aporte_mensal >= 0),
    CHECK (taxa_juros_mensal >= -100),
    CHECK (periodo_meses > 0),
    INDEX idx_simulacoes_usuario (usuario_id, criado_em)
) ENGINE=InnoDB;

SHOW CREATE TABLE contas;
SHOW CREATE TABLE transacoes;
SHOW CREATE TABLE categorias;
SHOW CREATE TABLE orcamentos;
SHOW CREATE TABLE metas_financeiras;
SHOW CREATE TABLE aportes_meta;


SHOW CREATE TABLE investimentos;
SHOW CREATE TABLE movimentacoes_investimento;
SHOW CREATE TABLE avaliacoes_investimento;
SHOW CREATE TABLE simulacoes_investimento;
SHOW CREATE TABLE usuarios;
SHOW CREATE TABLE categorias;


ALTER TABLE usuarios
    ADD COLUMN pergunta_seguranca VARCHAR(40) NULL AFTER senha_hash,
    ADD COLUMN resposta_seguranca_hash VARCHAR(255) NULL AFTER pergunta_seguranca;

CREATE TABLE IF NOT EXISTS recuperacao_tentativas (
    chave_hash CHAR(64) PRIMARY KEY,
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado_ate DATETIME NULL,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
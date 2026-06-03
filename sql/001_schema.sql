-- =============================================================================
-- Susuerte - Schema base (Parte 2.1)
-- Motor: MySQL 8 / MariaDB 10.5+ con InnoDB
-- =============================================================================
--
-- Decisiones de diseno:
--
--  * InnoDB: unico motor con soporte real de transacciones ACID y FK.
--  * utf8mb4: soporta emojis y caracteres no-BMP (nombres con tildes, n).
--  * DECIMAL(12,2): jamas FLOAT para dinero — los errores de precision binaria
--    causan diferencias de centavos que en un sistema de apuestas son inaceptables.
--    12,2 permite hasta 9 999 999 999.99 (suficiente para el dominio).
--  * ENUM para estado: limita valores a nivel de motor, mas barato que CHECK + FK
--    en MySQL y se autoindexa por defecto en filtros de igualdad.
--  * Indice compuesto (usuario_id, estado): acelera "tiquetes ganadores del
--    usuario X", el patron mas comun en este dominio.
--  * CHECK (saldo >= 0) y (monto > 0): defensa adicional a nivel BD por si la
--    aplicacion fallara en validar. "Trust no input — incluso el del backend".
--
-- =============================================================================

CREATE DATABASE IF NOT EXISTS susuerte
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE susuerte;

-- -----------------------------------------------------------------------------
-- Tabla: usuarios
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre      VARCHAR(120)    NOT NULL,
    saldo       DECIMAL(12, 2)  NOT NULL DEFAULT 0.00,
    creado_en   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    CONSTRAINT chk_usuarios_saldo_no_negativo CHECK (saldo >= 0),
    INDEX idx_usuarios_nombre (nombre)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Tabla: tiquetes
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tiquetes (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id  BIGINT UNSIGNED NOT NULL,
    monto       DECIMAL(12, 2)  NOT NULL,
    estado      ENUM('pendiente', 'ganador', 'perdedor') NOT NULL DEFAULT 'pendiente',
    creado_en   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    -- FK: si borramos un usuario, NO permitimos huerfanos (RESTRICT).
    -- En produccion lo ideal es soft-delete sobre usuarios, pero para esta
    -- prueba mantenemos integridad estricta.
    CONSTRAINT fk_tiquetes_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_tiquetes_monto_positivo CHECK (monto > 0),

    -- Indice por usuario_id (FK ya lo crea, pero lo dejamos explicito).
    INDEX idx_tiquetes_usuario (usuario_id),

    -- Indice compuesto: acelera consultas tipo "ganadores del usuario X" o
    -- "todos los pendientes" (el patron de consulta dominante del dominio).
    INDEX idx_tiquetes_usuario_estado (usuario_id, estado),

    -- Indice por fecha: utilidad para reportes "tiquetes del dia".
    INDEX idx_tiquetes_creado_en (creado_en)
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Tabla: idempotency_keys (Parte 6 - Reto de Creatividad)
-- -----------------------------------------------------------------------------
-- Permite reintentos seguros: si el cliente reenvia el mismo Idempotency-Key,
-- devolvemos la respuesta cacheada sin volver a cobrar al usuario.
-- UNIQUE en la clave garantiza que solo un request ejecute realmente la logica.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS idempotency_keys (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave         VARCHAR(80)     NOT NULL,
    tiquete_id    BIGINT UNSIGNED NOT NULL,
    response_body JSON            NOT NULL,
    creado_en     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_idempotency_clave (clave),

    CONSTRAINT fk_idempotency_tiquete
        FOREIGN KEY (tiquete_id) REFERENCES tiquetes (id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE = InnoDB
  DEFAULT CHARSET = utf8mb4
  COLLATE = utf8mb4_unicode_ci;

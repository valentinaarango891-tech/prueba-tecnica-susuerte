-- =============================================================================
-- Susuerte - Datos de prueba
-- =============================================================================

USE susuerte;

-- Usuarios
INSERT INTO usuarios (id, nombre, saldo) VALUES
    (1, 'Ana Maria Gomez',  150000.00),
    (2, 'Juan Pablo Rios',   50000.00),
    (3, 'Carolina Mejia',   300000.00),
    (4, 'Luis Fernando Paz',    500.00),
    (5, 'Sofia Restrepo',         0.00); -- usuario sin tiquetes para probar 2.3

-- Tiquetes (mezcla de estados para probar 2.2)
INSERT INTO tiquetes (usuario_id, monto, estado) VALUES
    -- Ana Maria: 2 ganadores (suma 80 000) + 1 perdedor
    (1, 50000.00, 'ganador'),
    (1, 30000.00, 'ganador'),
    (1, 10000.00, 'perdedor'),

    -- Juan Pablo: 1 ganador (10 000) + 1 pendiente
    (2, 10000.00, 'ganador'),
    (2,  5000.00, 'pendiente'),

    -- Carolina: 3 ganadores (suma 200 000) - la "mayor apostadora ganadora"
    (3, 100000.00, 'ganador'),
    (3,  70000.00, 'ganador'),
    (3,  30000.00, 'ganador'),

    -- Luis Fernando: solo pendientes y perdedores (no aparece en top ganadores)
    (4,   500.00, 'perdedor'),
    (4,   200.00, 'pendiente');

-- Sofia (id=5) intencionalmente sin tiquetes para validar query 2.3.

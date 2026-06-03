-- =============================================================================
-- Susuerte - Consultas solicitadas (Parte 2.2, 2.3 y 2.4)
-- =============================================================================

USE susuerte;

-- -----------------------------------------------------------------------------
-- 2.2  Top 3 usuarios con mayor monto total apostado en tiquetes GANADORES
-- -----------------------------------------------------------------------------
--
-- INNER JOIN: queremos solo usuarios que SI tienen tiquetes ganadores.
-- Filtro 'ganador' va en el JOIN (no en WHERE) para mantener simetria
-- semantica con consultas que necesiten LEFT JOIN — buena costumbre.
-- GROUP BY id + nombre: id basta como clave funcional, pero MySQL en modo
-- ONLY_FULL_GROUP_BY exige incluir todas las columnas no agregadas.
-- ORDER BY total DESC LIMIT 3: top-N estandar.
-- -----------------------------------------------------------------------------
SELECT
    u.nombre,
    SUM(t.monto) AS total_apostado_ganador
FROM usuarios u
INNER JOIN tiquetes t
    ON t.usuario_id = u.id
   AND t.estado = 'ganador'
GROUP BY u.id, u.nombre
ORDER BY total_apostado_ganador DESC
LIMIT 3;

-- Resultado esperado con el seed:
--  Carolina Mejia    200000.00
--  Ana Maria Gomez    80000.00
--  Juan Pablo Rios    10000.00


-- -----------------------------------------------------------------------------
-- 2.3  Usuarios SIN ningun tiquete registrado
-- -----------------------------------------------------------------------------
--
-- Dos formas validas; ambas correctas en MySQL 8:
--
--   (a) LEFT JOIN + WHERE NULL  → clasico, generalmente igual de eficiente.
--   (b) NOT EXISTS              → mas legible y suele optimizar mejor
--                                 cuando hay muchos tiquetes por usuario.
--
-- Usamos NOT EXISTS por claridad semantica.
-- -----------------------------------------------------------------------------
SELECT u.id, u.nombre, u.saldo
FROM usuarios u
WHERE NOT EXISTS (
    SELECT 1
    FROM tiquetes t
    WHERE t.usuario_id = u.id
);

-- Resultado esperado con el seed:
--  5  Sofia Restrepo  0.00


-- -----------------------------------------------------------------------------
-- 2.4  Justificacion de uso de TRANSACCION al registrar un tiquete
-- -----------------------------------------------------------------------------
--
-- Al crear un tiquete ocurren DOS operaciones que deben ser indivisibles:
--
--   1) UPDATE usuarios SET saldo = saldo - :monto WHERE id = :uid
--   2) INSERT INTO tiquetes (usuario_id, monto, estado) VALUES (:uid, :monto, 'pendiente')
--
-- Sin transaccion, los modos de falla son catastroficos:
--
--   * Si (1) ejecuta pero (2) falla → al usuario se le cobro pero NO hay tiquete.
--     Perdimos dinero del cliente y rompimos su confianza.
--
--   * Si (2) ejecuta pero (1) falla → el tiquete existe pero no se cobro.
--     El cliente apuesta gratis y la casa pierde dinero.
--
-- La transaccion ACID garantiza:
--   - Atomicidad (A): ambas o ninguna.
--   - Consistencia (C): el saldo nunca queda inconsistente con los tiquetes.
--   - Aislamiento  (I): otra peticion concurrente no ve estados intermedios.
--   - Durabilidad  (D): tras COMMIT, los cambios sobreviven a cualquier crash.
--
-- Ademas, en concurrencia (cliente con dos pestañas, doble click, retry), el
-- riesgo es una RACE CONDITION: dos requests leen saldo=100, ambos creen tener
-- saldo para apostar 80, ambos descuentan → saldo final = -60.
-- Solucion: SELECT ... FOR UPDATE dentro de la transaccion bloquea la fila del
-- usuario hasta el COMMIT, serializando las apuestas del mismo usuario.
--
-- Esquema implementado en el codigo (TiqueteService::crearTiquete):
--
--   BEGIN;
--     SELECT saldo FROM usuarios WHERE id = :uid FOR UPDATE;  -- bloqueo
--     -- validar saldo >= monto, sino → ROLLBACK y 422
--     UPDATE usuarios SET saldo = saldo - :monto WHERE id = :uid;
--     INSERT INTO tiquetes (...);
--   COMMIT;
--
-- Si cualquier paso falla → ROLLBACK y nada queda aplicado.
-- -----------------------------------------------------------------------------

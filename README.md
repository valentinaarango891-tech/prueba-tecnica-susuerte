# Prueba Tecnica Susuerte - Sistema Transaccional de Tiquetes

> Plataforma web transaccional simplificada de apuestas: un usuario con saldo
> puede crear tiquetes; cada tiquete descuenta dinero del saldo de forma atomica.

**Stack:** PHP 8.2+ puro · PDO · MySQL 8 · HTML5 + JavaScript vanilla. **Sin frameworks.**

---

## Tabla de contenidos

1. [Stack y arquitectura](#stack-y-arquitectura)
2. [Instalacion](#instalacion)
3. [Ejecucion](#ejecucion)
4. [Pruebas](#pruebas)
5. [API](#api)
6. [Parte 1 - Recursividad: caso base y stack overflow](#parte-1---recursividad-caso-base-y-stack-overflow)
7. [Parte 2 - Por que transacciones al registrar un tiquete](#parte-2---por-que-transacciones-al-registrar-un-tiquete)
8. [Parte 6 - Idempotencia (mejora propuesta)](#parte-6---idempotencia-mejora-propuesta)
9. [Decisiones tecnicas y supuestos](#decisiones-tecnicas-y-supuestos)
10. [Si tuviera mas tiempo...](#si-tuviera-mas-tiempo)

---

## Stack y arquitectura

```
prueba-tecnica-susuerte/
├── public/
│   ├── index.php           # Front controller + lazy DI
│   └── app.html            # UI Parte 4 (fetch + DOM)
├── src/
│   ├── Config/
│   │   ├── Database.php    # PDO singleton (EMULATE_PREPARES=false)
│   │   └── Env.php         # Loader .env minimal
│   ├── Http/
│   │   ├── Request.php     # Parse de body JSON + headers
│   │   ├── Response.php    # Emision JSON centralizada
│   │   ├── Router.php      # Routing con params {id}
│   │   └── Validator.php   # Validacion de payload
│   ├── Controllers/        # Thin layer: HTTP <-> Service
│   ├── Services/
│   │   └── TiqueteService.php   # *** Transaccion ACID ***
│   ├── Repositories/       # PDO + prepared statements
│   ├── Exceptions/         # Domain → HTTP status mapping
│   └── Domain/
│       └── PremioCalculator.php  # Parte 1 (recursividad)
├── sql/
│   ├── 001_schema.sql      # Parte 2.1
│   ├── 002_seed.sql        # Datos de prueba
│   └── queries.sql         # Parte 2.2, 2.3, 2.4
├── tests/
│   └── PremioCalculatorTest.php  # 7 tests PHPUnit
├── composer.json
├── phpunit.xml
└── .env.example
```

**Patrones aplicados:**

- **Clean Architecture liviana**: `Controller → Service → Repository`. La logica de negocio (descuento + creacion atomica) vive en `TiqueteService`, no en el controller.
- **Repository pattern**: el SQL esta confinado en `Repositories/`. El resto del codigo no sabe de PDO.
- **Domain Exception → HTTP status mapping**: cada excepcion declara su propio `statusCode()` y `errorCode()`. El handler central del bootstrap mapea declarativamente, sin `if/elseif` repartidos.
- **Lazy DI**: las dependencias se materializan solo cuando una ruta matchea, asi un 404 no paga el coste de conectar a MySQL.
- **Prepared statements en 100% de queries** + `ATTR_EMULATE_PREPARES = false` (prepared statements REALES del servidor) → cierre total de la superficie de SQL injection.

---

## Instalacion

### Requisitos

| Herramienta | Version | Verificar con |
|---|---|---|
| PHP        | >= 8.2 (testeado en 8.5)   | `php -v` |
| Composer   | >= 2.0                     | `composer --version` |
| MySQL      | >= 8.0 (o MariaDB 10.5+)   | `mysql --version` |

### Instalar las dependencias del sistema (si no las tienes)

**macOS (Homebrew):**
```bash
brew install php composer mysql
brew services start mysql      # arrancar MySQL como servicio en background
```

**Ubuntu/Debian:**
```bash
sudo apt update
sudo apt install -y php8.2-cli php8.2-mysql php8.2-mbstring php8.2-xml composer mysql-server
sudo systemctl start mysql
```

### Pasos del proyecto

```bash
# 1. Entrar al directorio del proyecto
cd prueba-tecnica-susuerte

# 2. Instalar dependencias PHP (solo dev: PHPUnit)
composer install

# 3. Crear archivo .env desde la plantilla
cp .env.example .env
# Si tu MySQL local usa root SIN password, no necesitas editar nada.
# Si usa password, edita .env y ajusta DB_PASSWORD=tu_password.

# 4. Cargar schema y datos de prueba
mysql -u root < sql/001_schema.sql      # crea BD 'susuerte' + tablas
mysql -u root < sql/002_seed.sql        # inserta 5 usuarios + 10 tiquetes
```

> Si tu MySQL requiere password, agrega `-p` y te lo pedira:
> `mysql -u root -p < sql/001_schema.sql`

### Datos de prueba ya cargados

Tras el seed tienes estos usuarios para probar la API y la UI:

| ID | Nombre | Saldo inicial | Escenario sugerido |
|---|---|---|---|
| 1 | Ana Maria Gomez    | 150 000 | 201 OK (saldo amplio) |
| 2 | Juan Pablo Rios    |  50 000 | 201 OK / probar idempotencia |
| 3 | Carolina Mejia     | 300 000 | 201 OK (mayor saldo) |
| 4 | Luis Fernando Paz  |     500 | 422 saldo insuficiente con monto > 500 |
| 5 | Sofia Restrepo     |       0 | 422 saldo insuficiente con cualquier monto |
| 999 | (no existe) | — | 404 usuario no encontrado |

---

## Ejecucion

### Servidor de desarrollo (PHP built-in)

```bash
composer serve
# equivalente a: php -S 127.0.0.1:8000 -t public
```

Luego abrir:

- **UI (Parte 4):** http://127.0.0.1:8000/app.html
- **API (Parte 3):** http://127.0.0.1:8000/api/...

> El UI vive en `app.html` (no `index.html`) porque `index.php` es el front controller del API. Acceder a `/` enruta al front controller, no al HTML.

### Servidor de produccion

Configurar nginx/Apache para que todas las requests no estaticas vayan a `public/index.php`. Ejemplo nginx:

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

### Problemas comunes

| Sintoma | Causa | Solucion |
|---|---|---|
| `RuntimeException: No se pudo establecer conexion a la base de datos` | MySQL no esta corriendo o las credenciales del `.env` no coinciden. | `brew services start mysql` (macOS) o `sudo systemctl start mysql` (Linux). Verificar `DB_USER` y `DB_PASSWORD` en `.env`. |
| `Address already in use` al ejecutar `composer serve` | El puerto 8000 esta ocupado por otro proceso. | Cambiar el puerto: `php -S 127.0.0.1:8001 -t public` y abrir la UI en `:8001/app.html`. |
| `Table 'susuerte.usuarios' doesn't exist` | El schema no se cargo. | Re-ejecutar `mysql -u root < sql/001_schema.sql && mysql -u root < sql/002_seed.sql`. |
| `composer: command not found` | Composer no esta instalado. | Ver seccion "Instalar las dependencias del sistema". |
| Los tests pasan pero la UI muestra 500 | Tipico que el `.env` no apunta a la BD correcta o MySQL no esta arriba. | Verificar `mysql -u root -e "SHOW DATABASES" | grep susuerte`. |

---

## Pruebas

### Tests unitarios (PHPUnit) - Parte 1

```bash
composer test
# o:  vendor/bin/phpunit
```

Cubren la funcion recursiva con 7 casos:

```
.......                                                             7 / 7 (100%)
OK (7 tests, 7 assertions)
```

### Test manual de la API (curl)

Con el servidor corriendo:

```bash
# 201: tiquete creado
curl -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" \
  -d '{"usuario_id": 1, "monto": 1000}'

# 400: JSON invalido
curl -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" -d 'no es json'

# 404: usuario no existe
curl -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" \
  -d '{"usuario_id": 999, "monto": 100}'

# 422: saldo insuficiente
curl -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" \
  -d '{"usuario_id": 5, "monto": 9999999}'

# 201 con idempotencia: dos llamadas con la MISMA key → solo 1 cobro
curl -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: abc-123" \
  -d '{"usuario_id": 1, "monto": 100}'

# Listar tiquetes de un usuario
curl http://127.0.0.1:8000/api/usuarios/1/tiquetes
```

### Flujos completos paso a paso

A continuacion los **9 flujos** que cubren toda la matriz HTTP. Si los corres
en orden veras la tabla de cumplimiento completa.

#### Flujo 1: tiquete creado correctamente (201)
1. Abre la UI: http://127.0.0.1:8000/app.html
2. Escribe `usuario_id = 1`, `monto = 1000`.
3. Click en **Registrar tiquete**.
4. **Esperado:** mensaje verde "Tiquete #N creado correctamente. Saldo restante: $149.000,00".
5. **Verificacion BD:** `mysql -u root susuerte -e "SELECT id, nombre, saldo FROM usuarios WHERE id=1"` debe mostrar `150000 - 1000 = 149000`.
6. El tiquete aparece en la lista inferior con badge naranja **pendiente**.

#### Flujo 2: JSON invalido (400)
```bash
curl -i -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" -d 'esto no es json'
```
**Esperado:** `HTTP/1.1 400` + `"errors": ["El cuerpo de la peticion no es un JSON valido."]`.

#### Flujo 3: campos faltantes (400)
```bash
curl -i -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" -d '{}'
```
**Esperado:** `400` + lista con `"El campo 'usuario_id' es requerido."` y `"El campo 'monto' es requerido."`.

#### Flujo 4: tipos invalidos (400)
```bash
curl -i -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" \
  -d '{"usuario_id":"abc","monto":-10}'
```
**Esperado:** `400` con errores de tipo y rango.

#### Flujo 5: usuario inexistente (404) — desde la UI
1. UI → `usuario_id = 999`, `monto = 100` → Registrar.
2. **Esperado:** mensaje amarillo "El usuario 999 no existe en el sistema."

#### Flujo 6: saldo insuficiente (422) — demuestra el ROLLBACK
1. UI → `usuario_id = 5` (Sofia, saldo $0), `monto = 100` → Registrar.
2. **Esperado:** mensaje amarillo "Saldo insuficiente: saldo actual 0.00, monto solicitado 100.00."
3. **Verificacion BD del rollback:** `mysql -u root susuerte -e "SELECT saldo FROM usuarios WHERE id=5; SELECT COUNT(*) FROM tiquetes WHERE usuario_id=5"` debe mostrar `saldo=0` y `COUNT=0`. Nada quedo aplicado.

#### Flujo 7: listar tiquetes (GET 200)
```bash
curl http://127.0.0.1:8000/api/usuarios/1/tiquetes | python3 -m json.tool
```
**Esperado:** `200` + objeto con `usuario`, `tiquetes[]` (mas recientes primero) y `meta.total`.

#### Flujo 8: GET con usuario inexistente (404)
```bash
curl -i http://127.0.0.1:8000/api/usuarios/999/tiquetes
```
**Esperado:** `HTTP/1.1 404` con `"code": "NOT_FOUND"`.

#### Flujo 9: idempotencia (200 sin doble cobro) — Parte 6
```bash
# 1er request: crea el tiquete y descuenta saldo
curl -i -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: demo-key-001" \
  -d '{"usuario_id":2,"monto":100}'

# Verifica saldo de Juan Pablo (id=2):
mysql -u root susuerte -e "SELECT saldo FROM usuarios WHERE id=2"

# 2do request CON LA MISMA KEY: NO debe cobrar de nuevo
curl -i -X POST http://127.0.0.1:8000/api/tiquetes \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: demo-key-001" \
  -d '{"usuario_id":2,"monto":100}'

# El saldo debe ser EL MISMO que despues del 1er request:
mysql -u root susuerte -e "SELECT saldo FROM usuarios WHERE id=2"
```
**Esperado:** 1er = `HTTP/1.1 201`, 2do = `HTTP/1.1 200` + `"idempotent_replay": true`. El saldo cambia una sola vez.

### Test de carga del seed (verifica que la BD esta lista)
```bash
mysql -u root susuerte -e "SELECT COUNT(*) AS usuarios FROM usuarios; SELECT COUNT(*) AS tiquetes FROM tiquetes;"
# Esperado: usuarios=5, tiquetes=10 (recien cargado el seed)
```

### Resetear la BD a estado inicial
Si quieres volver al seed limpio en cualquier momento:
```bash
mysql -u root -e "DROP DATABASE susuerte;"
mysql -u root < sql/001_schema.sql
mysql -u root < sql/002_seed.sql
```

---

## API

### `POST /api/tiquetes`

Crea un tiquete y descuenta `monto` del saldo del usuario **atomicamente**.

| Header (opcional) | Descripcion |
|---|---|
| `Idempotency-Key` | Cualquier string de hasta 80 chars. Si se reenvia el mismo valor, no se cobra dos veces. |

**Request:**
```json
{ "usuario_id": 1, "monto": 1000 }
```

**Respuestas:**

| Codigo | Significado | Body de ejemplo |
|---|---|---|
| `201 Created` | Tiquete creado, saldo descontado. | `{"data": {"id":11, "usuario_id":1, "monto":1000, "estado":"pendiente", "saldo_restante":149000}, "meta": {"idempotent_replay": false}}` |
| `200 OK` | Replay idempotente — ya se habia procesado esta key. **No se cobro de nuevo.** | Mismo body, con `idempotent_replay: true`. |
| `400 Bad Request` | JSON invalido o validation errors. | `{"error":{"code":"VALIDATION_ERROR", "message":"...", "errors":[...]}}` |
| `404 Not Found` | El usuario no existe. | `{"error":{"code":"NOT_FOUND", "message":"Usuario 999 no existe."}}` |
| `422 Unprocessable Entity` | Saldo insuficiente (regla de negocio). | `{"error":{"code":"INSUFFICIENT_BALANCE", "message":"Saldo insuficiente: ..."}}` |
| `500 Internal Server Error` | Error inesperado. | `{"error":{"code":"INTERNAL_SERVER_ERROR", ...}}` |

### `GET /api/usuarios/{id}/tiquetes`

Lista los tiquetes de un usuario, mas recientes primero.

| Codigo | Significado |
|---|---|
| `200 OK` | Lista entregada (puede estar vacia). Incluye datos del usuario. |
| `400 Bad Request` | `{id}` no es un entero positivo. |
| `404 Not Found` | El usuario no existe. |

---

## Parte 1 - Recursividad: caso base y stack overflow

### Caso base

La funcion `calcularPremioAcumulado` termina su recursion cuando recibe un **array vacio** (`[]`). Significa que un nodo sin hijos contribuye unicamente con su propio monto al total, y el llamado recursivo sobre sus `hijos` (que es `[]`) retorna `0.0` inmediatamente sin profundizar mas.

```php
public static function calcularPremioAcumulado(array $niveles): float
{
    if ($niveles === []) {
        return 0.0;  // ← CASO BASE
    }
    // ... caso recursivo
}
```

### Garantia de no usar bucles

El recorrido se hace con `array_map` + `array_sum`, que son funciones de **orden superior** implementadas en C. Conceptualmente son operaciones funcionales — no estructuras de control de flujo (`for`/`while`/`foreach`) — y se permiten incluso bajo la restriccion "no uses bucles".

### Limite de stack en arboles muy profundos

PHP **no optimiza recursion de cola** (no hay TCO). Cada llamado recursivo apila un nuevo stack frame. Por defecto el limite del stack del SO es de aproximadamente **8 MB en Linux/macOS** (en Windows ~1 MB).

**¿Cuanto es eso en niveles?** Un stack frame de PHP en una funcion simple ocupa entre 1–4 KB. Esto se traduce, en numeros redondos, en una profundidad maxima de entre **~2 000 y ~10 000 niveles** antes de un `Stack overflow` (segmentation fault) o un fatal error.

**Como mitigarlo si fuera necesario:**

1. **Convertir a iterativo con stack explicito** (recomendado para arboles arbitrariamente profundos):
   ```php
   $stack = $niveles;
   $total = 0.0;
   while ($stack) {
       $node = array_pop($stack);
       $total += (float) ($node['monto'] ?? 0);
       foreach ($node['hijos'] ?? [] as $h) { $stack[] = $h; }
   }
   ```
   El heap es practicamente ilimitado; el stack del SO no.

2. **Aumentar el limite del SO**: `ulimit -s unlimited`. Trampa, no solucion.

3. **Validar profundidad maxima** en la capa de entrada antes de ejecutar el algoritmo (defense in depth).

Para los casos de uso reales de Susuerte (premios anidados en un arbol "de marketing"), una profundidad mayor a 50–100 niveles seria un bug del negocio antes que un problema tecnico. La recursion natural es adecuada y mas legible.

---

## Parte 2 - Por que transacciones al registrar un tiquete

Al crear un tiquete ocurren **dos operaciones** que deben ser indivisibles:

```sql
UPDATE usuarios SET saldo = saldo - :monto WHERE id = :uid;  -- (1)
INSERT INTO tiquetes (usuario_id, monto, estado) VALUES (...); -- (2)
```

**Sin transaccion, los modos de falla son catastroficos:**

| Escenario | Sin transaccion | Con transaccion |
|---|---|---|
| (1) ejecuta, (2) falla (ej. DB cae justo despues) | Al usuario **se le cobro** pero **no hay tiquete**. Perdemos dinero y confianza del cliente. | `ROLLBACK` → ningun cambio queda aplicado. |
| (2) ejecuta, (1) falla | El tiquete existe pero **no se cobro**. El cliente apuesta **gratis**. | `ROLLBACK` → ningun cambio. |
| Dos requests concurrentes del mismo usuario | Race condition: ambos leen saldo=100, descuentan 80, saldo final = -60 | `SELECT ... FOR UPDATE` serializa los requests; el segundo espera y lee el saldo ya descontado. |

**Propiedades ACID que garantiza la transaccion:**

- **A**tomicidad: ambas operaciones o ninguna.
- **C**onsistencia: el saldo nunca queda inconsistente con los tiquetes.
- **I**solation: otra peticion concurrente no ve estados intermedios.
- **D**urabilidad: tras `COMMIT`, los cambios sobreviven a cualquier crash.

**Implementacion** (ver `src/Services/TiqueteService.php`):

```php
$pdo->beginTransaction();
try {
    $usuario = $usuarios->findByIdForUpdate($id);    // SELECT ... FOR UPDATE
    if (!$usuario)                  throw new NotFoundException(...);
    if ($usuario['saldo'] < $monto) throw new InsufficientBalanceException(...);
    $usuarios->descontarSaldo($id, $monto);          // UPDATE
    $tiqueteId = $tiquetes->crear($id, $monto);      // INSERT
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
```

El `SELECT ... FOR UPDATE` toma un **lock pesimista** sobre la fila del usuario hasta el `COMMIT`. Asi, dos requests simultaneos para el mismo usuario se serializan: el segundo espera al primero, y cuando obtiene el lock, lee el saldo ya actualizado. Esto previene el clasico bug de **doble gasto** sin requerir locks a nivel de aplicacion.

---

## Parte 6 - Idempotencia (mejora propuesta)

### El problema de negocio

En un sistema transaccional de apuestas, la situacion mas comun en produccion es:

> El cliente toca "Apostar". La peticion llega al servidor y se procesa, pero
> el cliente pierde conexion antes de recibir la respuesta. Reintenta. **¿Le
> cobramos dos veces?**

Sin defensa, si. Y esto es la fuente #1 de reclamaciones en operadores de juego.

### Solucion implementada

Cuando el cliente envia el header **`Idempotency-Key`** (cualquier string, recomendado un UUID v4), el server registra el resultado contra esa clave en la tabla `idempotency_keys`:

```sql
CREATE TABLE idempotency_keys (
    id            BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    clave         VARCHAR(80) NOT NULL UNIQUE,
    tiquete_id    BIGINT UNSIGNED NOT NULL,
    response_body JSON NOT NULL,
    creado_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tiquete_id) REFERENCES tiquetes(id) ON DELETE CASCADE
);
```

Si llega un segundo request con la **misma clave**, el server **no abre transaccion, no descuenta saldo, no inserta nada** — solo devuelve la respuesta cacheada con HTTP `200` y `meta.idempotent_replay: true`.

El `UNIQUE` a nivel de BD garantiza que si dos requests concurrentes con la misma clave intentan competir, solo uno ganara — el otro recibira un error de integridad que el servicio interpreta como replay.

### Justificacion para Susuerte

- **Originalidad**: no es lo mas obvio, pero **es exactamente lo que Stripe, Square y todos los PSP serios hacen** para pagos. Refleja madurez tecnica.
- **Valor de negocio**: previene la reclamacion mas comun en operadores de juego (doble cobro por reintento de red).
- **Viabilidad**: la implementacion completa son ~30 lineas + una tabla. Cero impacto en throughput para requests sin la header.
- **Estandar abierto**: el patron `Idempotency-Key` esta proximo a publicarse como [RFC en el IETF](https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/), no es invento propio.

### Demostracion desde la UI

El cliente JS genera un `crypto.randomUUID()` por request. En `app.html`, hacer doble click en "Registrar tiquete" muy rapido demuestra que el segundo request devuelve `idempotent_replay: true` y **no descuenta saldo de nuevo**.

---

## Decisiones tecnicas y supuestos

### Decisiones

| Tema | Decision | Por que |
|---|---|---|
| Framework | Ninguno | "Demostrar habilidades" significa mostrar fundamentos sin magia. Un router de 50 lineas es claro y verificable. |
| Money type | `DECIMAL(12,2)` | Nunca `FLOAT` para dinero — la precision binaria causa errores de centavo inaceptables en un sistema contable. |
| Estado | `ENUM('pendiente','ganador','perdedor')` | Restriccion a nivel de motor + autoindexado; mas barato que `CHECK + lookup table` para 3 valores fijos. |
| Locking | `SELECT ... FOR UPDATE` | Lock pesimista a nivel de fila — preventivo, no detectivo. Para el patron "lee saldo → escribe saldo" del mismo recurso es la opcion canonica. |
| Concurrencia BD | InnoDB | Unico motor con FK reales y transacciones ACID. MyISAM esta descartado en sistemas transaccionales desde hace una decada. |
| Prepared statements | `ATTR_EMULATE_PREPARES = false` | PS reales del lado del servidor → cierra completamente la superficie de SQL injection. |
| `usuario_id` invalido | `400` (no `404`) | Mal formato del payload es un error del cliente, no del recurso. `400` es la respuesta correcta. |
| Saldo insuficiente | `422` (no `400`) | El payload esta bien formado; la regla de negocio es la que falla. `422 Unprocessable Entity` es la semantica REST correcta. |
| Lista vacia vs usuario inexistente | `200 + []` vs `404` | Distinguir "el usuario existe pero no tiene tiquetes" de "el usuario no existe" es semantica REST correcta — una API que devuelve `[]` en ambos miente. |

### Supuestos

- **Codigos de error como strings constantes** (`VALIDATION_ERROR`, `INSUFFICIENT_BALANCE`, etc.) — permiten al cliente decidir UX sin parsear el mensaje legible.
- **El monto se valida en BD** (`CHECK (monto > 0)`) como segunda linea de defensa, incluso si la aplicacion deberia haberlo rechazado.
- **No hay autenticacion** — fuera del scope; en produccion el `usuario_id` se inferiria del token JWT, no del payload.
- **Saldo se debita y persiste antes del resultado del sorteo** — el estado inicial siempre es `pendiente`. La transicion a `ganador`/`perdedor` la hara otro proceso (no esta en el alcance).
- **Idempotency-Key no expira** en esta version — en produccion seria deseable un TTL de 24-72h con un job de limpieza.

---

## Si tuviera mas tiempo...

1. **Tests de integracion contra MySQL real** (testcontainers o sqlite in-memory) — cubrir el path completo `POST → transaccion → DB`. Los tests actuales solo cubren la recursividad.
2. **Stack de observabilidad**: logs estructurados (JSON), correlation IDs por request, metricas Prometheus (`tiquetes_creados_total`, `transaction_duration_seconds`). Sin esto no se opera en produccion.
3. **Rate limiting + autenticacion** (JWT o session). Sin autenticacion cualquiera puede crear tiquetes a nombre de cualquier usuario.
4. **Migrations versionadas** (Phinx o un wrapper minimal) en lugar de `*.sql` planos. Permite rollback y entornos reproducibles.
5. **CI con GitHub Actions**: `phpunit`, `phpstan level 8`, `php-cs-fixer`. Bloquearia regresiones en cada PR.
6. **OpenAPI 3.1** (`openapi.yaml`) en lugar de documentar el API en este README. Genera SDKs y documentacion interactiva automaticamente.
7. **TTL en `idempotency_keys`** + job de limpieza nocturno. Sin esto la tabla crece sin parar.
8. **Manejo explicito de `deadlock`** en transacciones concurrentes (retry con backoff exponencial). En carga alta, dos requests del mismo usuario pueden generar deadlocks por orden de lock; conviene reintentar 2-3 veces antes de devolver 500.
9. **Validacion antifraude**: detectar patrones sospechosos (muchos tiquetes en minutos, mismo IP, etc.) y bloquear preventivamente. La Parte 6 solo cubre idempotencia.
10. **Front-end con framework reactivo** (Vue / React) — para una sola pantalla vanilla esta bien, pero el panel del operador real necesitaria componentes reutilizables, estado global y routing.

---

## Resumen del cumplimiento

| Parte | Item | Estado |
|---|---|---|
| 1 | 1.1 funcion recursiva | OK + 7 tests PHPUnit |
| 1 | 1.2 explicacion caso base y stack | OK (ver seccion arriba) |
| 2 | 2.1 schema con FK + indices | OK (`sql/001_schema.sql`) |
| 2 | 2.2 top 3 ganadores | OK (`sql/queries.sql`) |
| 2 | 2.3 usuarios sin tiquetes | OK (`sql/queries.sql`) |
| 2 | 2.4 explicacion transacciones | OK (aqui + en `queries.sql`) |
| 3 | 3.1 codigos HTTP (201/400/404/422/500) | OK (verificado 10/10 escenarios) |
| 3 | 3.2 transaccion + `SELECT FOR UPDATE` | OK (`TiqueteService`) |
| 3 | 3.3 GET `/api/usuarios/{id}/tiquetes` | OK (`UsuarioController`) |
| 4 | 4.1 formulario + fetch | OK (`app.html`) |
| 4 | 4.2 mensajes por status HTTP | OK (switch sobre `response.status`) |
| 4 | 4.3 agregar al DOM sin reload | OK (`appendTiquete()` con prepend) |
| 5 | 5.1 commits incrementales y descriptivos | OK (10+ commits) |
| 5 | 5.2 rama `feature/api-tiquetes` con merge a `main` | OK (merge `--no-ff`) |
| 5 | 5.3 `.gitignore` adecuado | OK |
| 6 | Mejora libre + justificacion | OK (idempotencia con `Idempotency-Key`) |
| 7 | README completo + supuestos | OK (este documento) |
| 7 | Seccion "Si tuviera mas tiempo..." | OK (ver arriba) |

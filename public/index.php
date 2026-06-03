<?php

declare(strict_types=1);

/**
 * Front controller — punto de entrada unico de la aplicacion.
 *
 * Responsabilidades:
 *  1. Cargar autoload y variables de entorno.
 *  2. Configurar el handler central de errores (mapea excepciones → HTTP).
 *  3. Registrar rutas como CLOSURES que construyen el controller bajo demanda.
 *  4. Dispatch.
 *
 * Decision: lazy bootstrapping. La conexion PDO no se establece hasta que
 * una ruta que la necesita es matcheada. Asi una ruta inexistente (404) o
 * un payload mal formado (400) no fallan con 500 si la BD esta caida.
 *
 * Para iniciar el servidor de desarrollo:
 *    composer serve
 * o:  php -S 127.0.0.1:8000 -t public
 */

use Susuerte\Config\Database;
use Susuerte\Config\Env;
use Susuerte\Controllers\TiqueteController;
use Susuerte\Controllers\UsuarioController;
use Susuerte\Exceptions\DomainException;
use Susuerte\Exceptions\ValidationException;
use Susuerte\Http\Request;
use Susuerte\Http\Response;
use Susuerte\Http\Router;
use Susuerte\Repositories\IdempotencyRepository;
use Susuerte\Repositories\TiqueteRepository;
use Susuerte\Repositories\UsuarioRepository;
use Susuerte\Services\TiqueteService;

require __DIR__ . '/../vendor/autoload.php';

// -----------------------------------------------------------------------------
// 1) Configuracion.
// -----------------------------------------------------------------------------
Env::load(__DIR__ . '/../.env');

$isDev = Env::get('APP_ENV', 'development') === 'development';
ini_set('display_errors', $isDev ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// -----------------------------------------------------------------------------
// 2) Handler central de errores.
// -----------------------------------------------------------------------------
set_exception_handler(function (Throwable $e) use ($isDev): void {

    // 2.1) Excepciones de dominio → mapeo declarativo a HTTP.
    if ($e instanceof DomainException) {
        $extra = $e instanceof ValidationException ? ['errors' => $e->errors] : [];
        Response::error($e->statusCode(), $e->errorCode(), $e->getMessage(), $extra);
    }

    // 2.2) Cualquier otra excepcion = 500. No filtramos stack al cliente en prod.
    error_log(sprintf(
        '[500] %s: %s in %s:%d',
        $e::class,
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
    ));

    $extra = $isDev ? [
        'exception' => $e::class,
        'file'      => $e->getFile(),
        'line'      => $e->getLine(),
    ] : [];

    Response::error(500, 'INTERNAL_SERVER_ERROR', 'Error inesperado del servidor.', $extra);
});

// -----------------------------------------------------------------------------
// 3) Factories de controllers — lazy DI.
//
// Las dependencias se materializan solo cuando la ruta matchea. PHP-FPM crea
// un proceso por request, asi que no hay riesgo de "estado compartido"; la
// preocupacion es que un 404/400 no tenga que pagar el coste de conectar a BD.
// -----------------------------------------------------------------------------
$tiqueteControllerFactory = function (): TiqueteController {
    $pdo = Database::getConnection();
    return new TiqueteController(
        new TiqueteService(
            pdo:          $pdo,
            usuarios:     new UsuarioRepository($pdo),
            tiquetes:     new TiqueteRepository($pdo),
            idempotency:  new IdempotencyRepository($pdo),
        ),
    );
};

$usuarioControllerFactory = function (): UsuarioController {
    $pdo = Database::getConnection();
    return new UsuarioController(
        new UsuarioRepository($pdo),
        new TiqueteRepository($pdo),
    );
};

// -----------------------------------------------------------------------------
// 4) Rutas.
// -----------------------------------------------------------------------------
$router = new Router();

$router->add('POST', '/api/tiquetes',
    fn(Request $r) => $tiqueteControllerFactory()->crear($r),
);

$router->add('GET', '/api/usuarios/{id}/tiquetes',
    fn(Request $r) => $usuarioControllerFactory()->listarTiquetes($r),
);

// -----------------------------------------------------------------------------
// 5) Dispatch.
// -----------------------------------------------------------------------------
$router->dispatch(Request::fromGlobals());

<?php

declare(strict_types=1);

/**
 * Front controller — punto de entrada unico de la aplicacion.
 *
 * Responsabilidades:
 *  1. Cargar autoload y variables de entorno.
 *  2. Construir el container manual (DI por composicion explicita).
 *  3. Registrar rutas.
 *  4. Dispatch + manejo central de errores (mapea excepciones → HTTP).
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
// 1) Configuracion: cargar .env (si existe) y silenciar warnings al cliente.
// -----------------------------------------------------------------------------
Env::load(__DIR__ . '/../.env');

// En desarrollo mostramos errores; en produccion solo loggeamos.
$isDev = Env::get('APP_ENV', 'development') === 'development';
ini_set('display_errors', $isDev ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// -----------------------------------------------------------------------------
// 2) Handler central de errores: garantia de que NUNCA enviamos al cliente
//    una respuesta sin Content-Type JSON correcto, ni un HTML feo de PHP.
// -----------------------------------------------------------------------------
set_exception_handler(function (Throwable $e) use ($isDev): void {

    // 2.1) Excepciones de dominio → mapeo declarativo a HTTP.
    if ($e instanceof DomainException) {
        // Las ValidationException llevan la lista completa de errores.
        $extra = $e instanceof ValidationException ? ['errors' => $e->errors] : [];
        Response::error($e->statusCode(), $e->errorCode(), $e->getMessage(), $extra);
    }

    // 2.2) Cualquier otra excepcion = 500. No filtramos detalles al cliente
    //      en produccion para no exponer stack traces.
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
// 3) Container manual: construccion explicita de dependencias.
//    En un proyecto mayor usariamos un DI container (PHP-DI, Symfony), pero
//    para 2 endpoints, "new X(...)" es mas legible y zero-magic.
// -----------------------------------------------------------------------------
$pdo                  = Database::getConnection();
$usuarioRepo          = new UsuarioRepository($pdo);
$tiqueteRepo          = new TiqueteRepository($pdo);
$idempotencyRepo      = new IdempotencyRepository($pdo);
$tiqueteService       = new TiqueteService($pdo, $usuarioRepo, $tiqueteRepo, $idempotencyRepo);
$tiqueteController    = new TiqueteController($tiqueteService);
$usuarioController    = new UsuarioController($usuarioRepo, $tiqueteRepo);

// -----------------------------------------------------------------------------
// 4) Rutas.
// -----------------------------------------------------------------------------
$router = new Router();

$router->add('POST', '/api/tiquetes',
    fn(Request $r) => $tiqueteController->crear($r),
);

$router->add('GET', '/api/usuarios/{id}/tiquetes',
    fn(Request $r) => $usuarioController->listarTiquetes($r),
);

// -----------------------------------------------------------------------------
// 5) Dispatch.
// -----------------------------------------------------------------------------
$router->dispatch(Request::fromGlobals());

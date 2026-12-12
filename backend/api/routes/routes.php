<?php

use App\Controllers\CategoriaController;
use App\Controllers\ClienteController;
use App\Controllers\ProductoController;
use App\Controllers\UsuarioController;
use App\Controllers\PedidoController;
use App\Controllers\DetallePedidoController;

// INICIAR SESIÓN PHP
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =====================================
// CARGAR AUTOLOAD Y CONFIGURACIÓN
// =====================================

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/database.php';

// Cargar variables del archivo .env
try {
    $dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2));
    $dotenv->load();
} catch (Throwable $e) {
    error_log('Error al cargar .env: ' . $e->getMessage());
}

// =====================================
// CONFIGURACIÓN JSON
// =====================================

header('Content-Type: application/json; charset=utf-8');

// =====================================
// CONEXIÓN A LA BASE DE DATOS
// =====================================

try {
    $database = new Database();
    $conexion = $database->conectar();

} catch (Throwable $e) {

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Error de conexión con la base de datos.'
    ]);

    exit;
}

// =====================================
// OBTENER PARÁMETROS
// =====================================

$metodo = $_SERVER['REQUEST_METHOD'];
$recurso = $_GET['recurso'] ?? '';
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$accion = $_GET['accion'] ?? '';
$vista = $_GET['vista'] ?? '';

// =====================================
// CONTROL DE ACCESO POR ROLES
// =====================================

$autorizar = function (array $rolesPermitidos): bool {

    // VERIFICAR SESIÓN
    if (!isset($_SESSION['usuario'])) {

        http_response_code(401);

        echo json_encode([
            'success' => false,
            'message' => 'Debe iniciar sesión para acceder.'
        ]);

        return false;
    }

    // VERIFICAR ROL
    $rol = $_SESSION['usuario']['Rol'] ?? '';

    if (!in_array($rol, $rolesPermitidos, true)) {

        http_response_code(403);

        echo json_encode([
            'success' => false,
            'message' => 'No tiene permisos para realizar esta operación.'
        ]);

        return false;
    }

    return true;
};

// =====================================
// LOGIN
// =====================================

if ($recurso === 'login' && $metodo === 'POST') {

    try {

        $controlador = new UsuarioController($conexion);
        $controlador->login();

    } catch (Throwable $e) {

        error_log($e->getMessage());

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Error al iniciar sesión.'
        ]);
    }

    exit;
}

// =====================================
// LOGOUT - CERRAR SESIÓN
// =====================================

if ($accion === 'logout' && $metodo === 'POST') {

    session_unset();
    session_destroy();

    http_response_code(200);

    echo json_encode([
        'success' => true,
        'message' => 'Sesión cerrada correctamente'
    ]);

    exit;
}

// =====================================
// SELECCIONAR RECURSO
// =====================================

switch ($recurso) {


// =====================================
// CATEGORÍAS
// =====================================

case 'categorias':

    $controlador = new CategoriaController($conexion);

    switch ($metodo) {

        // TODOS LOS ROLES PUEDEN CONSULTAR
        case 'GET':

            if (!$autorizar([
                'Administrador',
                'Encargado',
                'Vendedor'
            ])) {
                exit;
            }

            if ($id !== null) {
                $controlador->obtener($id);
            } else {
                $controlador->listar();
            }

            break;

        // SOLO ADMINISTRADOR Y ENCARGADO PUEDEN REGISTRAR
        case 'POST':

            if (!$autorizar(['Administrador', 'Encargado'])) {
                exit;
            }

            $controlador->crear();
            break;

        // SOLO ADMINISTRADOR Y ENCARGADO PUEDEN ACTUALIZAR
        case 'PUT':

            if (!$autorizar(['Administrador', 'Encargado'])) {
                exit;
            }

            if ($id === null) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Se requiere el ID de la categoría.'
                ]);
                break;
            }

            $controlador->actualizar($id);
            break;

        // SOLO ADMINISTRADOR Y ENCARGADO PUEDEN ELIMINAR
        case 'DELETE':

            if (!$autorizar(['Administrador', 'Encargado'])) {
                exit;
            }

            if ($id === null) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Se requiere el ID de la categoría.'
                ]);
                break;
            }

            $controlador->eliminar($id);
            break;

        default:

            http_response_code(405);
            echo json_encode([
                'success' => false,
                'message' => 'Método no permitido para categorías.'
            ]);
            break;
    }

    break;


    // =====================================
    // PRODUCTOS
    // =====================================

        case 'productos':

    // PROTEGER ADMINISTRACIÓN DE PRODUCTOS
    $esCatalogoPublico = (
        $metodo === 'GET' &&
        $vista === 'catalogo'
    );

    if (!$esCatalogoPublico) {

        if ($metodo === 'GET') {

            // LOS TRES ROLES PUEDEN CONSULTAR PRODUCTOS
            if (!$autorizar([
                'Administrador',
                'Encargado',
                'Vendedor'
            ])) {
                exit;
            }

        } elseif ($metodo === 'DELETE') {

            // SOLO ADMINISTRADOR PUEDE ELIMINAR
            if (!$autorizar([
                'Administrador'
            ])) {
                exit;
            }

        } else {

            // ADMINISTRADOR Y ENCARGADO PUEDEN GESTIONAR
            if (!$autorizar([
                'Administrador',
                'Encargado'
            ])) {
                exit;
            }
        }
    }

    $controlador = new ProductoController($conexion);

    switch ($metodo) {

            case 'GET':

                if ($vista === 'catalogo') {
                    $controlador->listarActivos();
                } elseif ($id !== null) {
                    $controlador->obtener($id);
                } else {
                    $controlador->listar();
                }

                break;

            case 'POST':

                $controlador->crear();

                break;

            case 'PUT':

                if ($id === null) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Se requiere el ID del producto.'
                    ]);
                    break;
                }

                if ($accion === 'estado') {
                    $controlador->cambiarEstado($id);
                } else {
                    $controlador->actualizar($id);
                }

                break;

            case 'DELETE':

                if ($id === null) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Se requiere el ID del producto.'
                    ]);
                    break;
                }

                $controlador->eliminar($id);

                break;

            default:

                http_response_code(405);
                echo json_encode([
                    'success' => false,
                    'message' => 'Método no permitido para productos.'
                ]);

                break;
        }

        break;

    // =====================================
    // CLIENTES
    // =====================================

    case 'clientes':

    // PROTEGER ADMINISTRACIÓN DE CLIENTES
    if (!$autorizar([
        'Administrador',
        'Encargado',
        'Vendedor'
    ])) {
        exit;
    }

    $controlador = new ClienteController($conexion);

        switch ($metodo) {

            case 'GET':

                if ($id !== null) {
                    $controlador->obtener($id);
                } else {
                    $controlador->listar();
                }

                break;

            case 'POST':

                $controlador->crear();

                break;

            case 'PUT':

                if ($id === null) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Se requiere el ID del cliente.'
                    ]);
                    break;
                }

                $controlador->actualizar($id);

                break;

            case 'DELETE':

                if ($id === null) {
                    http_response_code(400);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Se requiere el ID del cliente.'
                    ]);
                    break;
                }

                $controlador->eliminar($id);

                break;

            default:

                http_response_code(405);
                echo json_encode([
                    'success' => false,
                    'message' => 'Método no permitido para clientes.'
                ]);

                break;
        }

        break;

    // =====================================
    // USUARIOS
    // =====================================


case 'usuarios':

    // PROTEGER ADMINISTRACIÓN DE USUARIOS

    // VERIFICAR SI INICIÓ SESIÓN
    if (!isset($_SESSION['usuario'])) {

        http_response_code(401);

        echo json_encode([
            'success' => false,
            'message' => 'Debe iniciar sesión para acceder.'
        ]);

        exit;
    }

    // VERIFICAR SI ES ADMINISTRADOR
    if ($_SESSION['usuario']['Rol'] !== 'Administrador') {

        http_response_code(403);

        echo json_encode([
            'success' => false,
            'message' => 'No autorizado. Se requieren permisos de administrador.'
        ]);

        exit;
    }


    $controlador = new UsuarioController($conexion);

    switch ($metodo) {

        case 'GET':

            if ($id !== null) {
                $controlador->obtener($id);
            } else {
                $controlador->listar();
            }

            break;

        case 'POST':

            $controlador->crear();

            break;

        case 'PUT':

            if ($id === null) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Se requiere el ID del usuario.'
                ]);
                break;
            }

            if ($accion === 'contrasena') {
                $controlador->actualizarContrasena($id);
            } else {
                $controlador->actualizar($id);
            }

            break;

        case 'DELETE':

            if ($id === null) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'message' => 'Se requiere el ID del usuario.'
                ]);
                break;
            }

            $controlador->eliminar($id);

            break;

        default:

            http_response_code(405);
            echo json_encode([
                'success' => false,
                'message' => 'Método no permitido para usuarios.'
            ]);

            break;
    }

    break;


    // =====================================
    // PEDIDOS
    // =====================================

    case 'pedidos':

        // PROTEGER ADMINISTRACIÓN DE PEDIDOS
        if (!$autorizar([
            'Administrador',
            'Encargado',
            'Vendedor'
        ])) {
            exit;
        }

        $controlador = new PedidoController($conexion);

        switch ($metodo) {

            // LISTAR Y CONSULTAR PEDIDOS
            case 'GET':

                if ($id !== null) {
                    $controlador->obtenerPorId($id);
                } else {
                    $controlador->listar();
                }

                break;

            // REGISTRAR PEDIDO CON SUS DETALLES
            case 'POST':

                $controlador->crear();

                break;

            // BLOQUEAR ACTUALIZACIÓN DIRECTA
            case 'PUT':

                http_response_code(405);

                echo json_encode([
                    'success' => false,
                    'message' => 'Los pedidos no se pueden actualizar directamente. El total se calcula mediante sus detalles.'
                ]);

                break;

            // ELIMINAR PEDIDO
            case 'DELETE':

                if ($id === null) {
                    http_response_code(400);

                    echo json_encode([
                        'success' => false,
                        'message' => 'Se requiere el ID del pedido.'
                    ]);

                    break;
                }

                $controlador->eliminar($id);

                break;

            default:

                http_response_code(405);

                echo json_encode([
                    'success' => false,
                    'message' => 'Método no permitido para pedidos.'
                ]);

                break;
        }

        break;

// =====================================
// DETALLES DE PEDIDO
// =====================================

case 'detalles':

    // PROTEGER DETALLES DE PEDIDOS
    if (!$autorizar([
        'Administrador',
        'Encargado',
        'Vendedor'
    ])) {
        exit;
    }

    $controlador = new DetallePedidoController($conexion);

    switch ($metodo) {

        // CONSULTAR DETALLES
        case 'GET':

            if ($id !== null) {
                $controlador->obtenerPorId($id);
            } else {
                $controlador->listar();
            }

            break;

        // BLOQUEAR REGISTRO, ACTUALIZACIÓN Y ELIMINACIÓN
        default:

            http_response_code(405);

            echo json_encode([
                'success' => false,
                'message' => 'Los detalles solo pueden consultarse. Para modificarlos, gestione el pedido correspondiente.'
            ]);

            break;
    }

    break;


    // =====================================
    // RECURSO NO ENCONTRADO
    // =====================================

    default:

        http_response_code(404);

        echo json_encode([
            'success' => false,
            'message' => 'Recurso no encontrado.'
        ]);

        break;
}

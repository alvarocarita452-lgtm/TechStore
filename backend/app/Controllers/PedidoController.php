<?php

namespace App\Controllers;

use App\Models\Pedido;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

class PedidoController
{
    private Pedido $modelo;

    public function __construct(PDO $conexion)
    {
        $this->modelo = new Pedido($conexion);
    }

    // LISTAR PEDIDOS
    public function listar(): void
    {
        try {
            $pedidos = $this->modelo->listar();

            http_response_code(200);

            echo json_encode([
                "success" => true,
                "data" => $pedidos
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                "success" => false,
                "mensaje" => "Error al listar los pedidos."
            ]);
        }
    }

    // OBTENER PEDIDO POR ID
    public function obtenerPorId(int $id): void
    {
        try {
            if ($id <= 0) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "El ID del pedido no es válido."
                ]);

                return;
            }

            $pedido = $this->modelo->obtenerPorId($id);

            if (!$pedido) {
                http_response_code(404);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "Pedido no encontrado."
                ]);

                return;
            }

            http_response_code(200);

            echo json_encode([
                "success" => true,
                "data" => $pedido
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                "success" => false,
                "mensaje" => "Error al obtener el pedido."
            ]);
        }
    }

    // REGISTRAR PEDIDO CON DETALLES
    public function crear(): void
    {
        try {
            // VERIFICAR SESIÓN
            if (!isset($_SESSION['usuario']['IdUsuario'])) {
                http_response_code(401);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "Debe iniciar sesión."
                ]);

                return;
            }

            // LEER DATOS
            $datos = json_decode(
                file_get_contents("php://input"),
                true
            );

            if (!is_array($datos)) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "Los datos enviados no son válidos."
                ]);

                return;
            }

            $idCliente = $datos["IdCliente"] ?? null;
            $estado = trim($datos["Estado"] ?? "");
            $detalles = $datos["Detalles"] ?? null;

            // VALIDAR CLIENTE
            if (
                filter_var($idCliente, FILTER_VALIDATE_INT) === false ||
                (int)$idCliente <= 0
            ) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "Selecciona un cliente válido."
                ]);

                return;
            }

            // VALIDAR ESTADO
            if (
                $estado === "" ||
                strlen($estado) > 30
            ) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "El estado del pedido no es válido."
                ]);

                return;
            }

            // VALIDAR DETALLES
            if (
                !is_array($detalles) ||
                count($detalles) === 0
            ) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "El pedido debe contener al menos un producto."
                ]);

                return;
            }

            foreach ($detalles as $detalle) {
                if (
                    !is_array($detalle) ||
                    filter_var(
                        $detalle["IdProducto"] ?? null,
                        FILTER_VALIDATE_INT
                    ) === false ||
                    (int)$detalle["IdProducto"] <= 0 ||
                    filter_var(
                        $detalle["Cantidad"] ?? null,
                        FILTER_VALIDATE_INT
                    ) === false ||
                    (int)$detalle["Cantidad"] <= 0
                ) {
                    http_response_code(400);

                    echo json_encode([
                        "success" => false,
                        "mensaje" => "Verifica los productos y cantidades del pedido."
                    ]);

                    return;
                }
            }

            // OBTENER USUARIO DESDE LA SESIÓN
            $idUsuario = (int)$_SESSION['usuario']['IdUsuario'];

            // REGISTRAR PEDIDO Y DETALLES
            $idPedido = $this->modelo->crearConDetalles(
                (int)$idCliente,
                $idUsuario,
                $estado,
                $detalles
            );

            http_response_code(201);

            echo json_encode([
                "success" => true,
                "mensaje" => "Pedido registrado correctamente.",
                "data" => [
                    "IdPedido" => $idPedido
                ]
            ]);

        } catch (RuntimeException $e) {
            http_response_code(409);

            echo json_encode([
                "success" => false,
                "mensaje" => $e->getMessage()
            ]);

        } catch (PDOException $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                "success" => false,
                "mensaje" => "Error al registrar el pedido."
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                "success" => false,
                "mensaje" => "Error inesperado al registrar el pedido."
            ]);
        }
    }

    // ACTUALIZAR PEDIDO
    public function actualizar(int $id): void
    {
        try {
            if ($id <= 0) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "El ID del pedido no es válido."
                ]);

                return;
            }

            $pedido = $this->modelo->obtenerPorId($id);

            if (!$pedido) {
                http_response_code(404);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "Pedido no encontrado."
                ]);

                return;
            }

            $datos = json_decode(
                file_get_contents("php://input"),
                true
            );

            if (!is_array($datos)) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "Los datos enviados no son válidos."
                ]);

                return;
            }

            $total = $datos["Total"] ?? null;
            $estado = trim($datos["Estado"] ?? "");
            $idCliente = $datos["IdCliente"] ?? null;
            $idUsuario = $datos["IdUsuario"] ?? null;

            if (
                !is_numeric($total) ||
                !is_finite((float)$total) ||
                (float)$total < 0 ||
                $estado === "" ||
                strlen($estado) > 30 ||
                filter_var($idCliente, FILTER_VALIDATE_INT) === false ||
                (int)$idCliente <= 0 ||
                filter_var($idUsuario, FILTER_VALIDATE_INT) === false ||
                (int)$idUsuario <= 0
            ) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "Verifica los datos del pedido."
                ]);

                return;
            }

            $resultado = $this->modelo->actualizar(
                $id,
                (float)$total,
                $estado,
                (int)$idCliente,
                (int)$idUsuario
            );

            if ($resultado) {
                http_response_code(200);

                echo json_encode([
                    "success" => true,
                    "mensaje" => "Pedido actualizado correctamente."
                ]);
            }

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                "success" => false,
                "mensaje" => "No se pudo actualizar el pedido."
            ]);
        }
    }

    
    // ELIMINAR PEDIDO
    public function eliminar(int $id): void
    {
        try {
            if ($id <= 0) {
                http_response_code(400);

                echo json_encode([
                    "success" => false,
                    "mensaje" => "El ID del pedido no es válido."
                ]);

                return;
            }

            $resultado = $this->modelo->eliminar($id);

            if ($resultado) {
                http_response_code(200);

                echo json_encode([
                    "success" => true,
                    "mensaje" => "Pedido eliminado correctamente y stock devuelto."
                ]);

                return;
            }

            http_response_code(404);

            echo json_encode([
                "success" => false,
                "mensaje" => "No se pudo eliminar el pedido."
            ]);

        } catch (RuntimeException $e) {
            http_response_code(404);

            echo json_encode([
                "success" => false,
                "mensaje" => $e->getMessage()
            ]);

        } catch (PDOException $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                "success" => false,
                "mensaje" => "Error de base de datos al eliminar el pedido."
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                "success" => false,
                "mensaje" => "Error inesperado al eliminar el pedido."
            ]);
        }
    }

}

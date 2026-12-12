<?php

namespace App\Models;

use PDO;
use Throwable;
use RuntimeException;

class Pedido
{
    private PDO $conexion;
    private string $tabla = "Pedido";

    public function __construct(PDO $conexion)
    {
        $this->conexion = $conexion;
    }

    // LISTAR TODOS LOS PEDIDOS
    public function listar(): array
    {
        $sql = "SELECT
                    P.IdPedido,
                    P.FechaPedido,
                    P.Total,
                    P.Estado,
                    P.IdCliente,
                    P.IdUsuario,
                    C.Nombres + ' ' + C.Apellidos AS Cliente,
                    U.Nombres + ' ' + U.Apellidos AS Usuario
                FROM Pedido P
                INNER JOIN Cliente C
                    ON P.IdCliente = C.IdCliente
                INNER JOIN Usuario U
                    ON P.IdUsuario = U.IdUsuario
                ORDER BY P.IdPedido DESC";

        $consulta = $this->conexion->prepare($sql);
        $consulta->execute();

        return $consulta->fetchAll(PDO::FETCH_ASSOC);
    }

    // OBTENER UN PEDIDO POR ID
    public function obtenerPorId(int $id): array|false
    {
        $sql = "SELECT
                    P.IdPedido,
                    P.FechaPedido,
                    P.Total,
                    P.Estado,
                    P.IdCliente,
                    P.IdUsuario,
                    C.Nombres + ' ' + C.Apellidos AS Cliente,
                    U.Nombres + ' ' + U.Apellidos AS Usuario
                FROM Pedido P
                INNER JOIN Cliente C
                    ON P.IdCliente = C.IdCliente
                INNER JOIN Usuario U
                    ON P.IdUsuario = U.IdUsuario
                WHERE P.IdPedido = :id";

        $consulta = $this->conexion->prepare($sql);

        $consulta->bindValue(':id', $id, PDO::PARAM_INT);
        $consulta->execute();

        return $consulta->fetch(PDO::FETCH_ASSOC);
    }

    // REGISTRAR PEDIDO CON TODOS SUS DETALLES
    public function crearConDetalles(
        int $idCliente,
        int $idUsuario,
        string $estado,
        array $detalles
    ): int {

        try {
            // INICIAR TRANSACCIÓN
            $this->conexion->beginTransaction();

            // VERIFICAR CLIENTE
            $sqlCliente = "SELECT IdCliente
                           FROM Cliente
                           WHERE IdCliente = :idCliente";

            $consultaCliente = $this->conexion->prepare($sqlCliente);

            $consultaCliente->execute([
                ':idCliente' => $idCliente
            ]);

            if (!$consultaCliente->fetch(PDO::FETCH_ASSOC)) {
                throw new RuntimeException(
                    "El cliente seleccionado no existe."
                );
            }

            // REGISTRAR PEDIDO INICIAL
            $sqlPedido = "INSERT INTO Pedido
                            (Total, Estado, IdCliente, IdUsuario)
                          OUTPUT INSERTED.IdPedido
                          VALUES
                            (0, :estado, :idCliente, :idUsuario)";

            $consultaPedido = $this->conexion->prepare($sqlPedido);

            $consultaPedido->execute([
                ':estado' => $estado,
                ':idCliente' => $idCliente,
                ':idUsuario' => $idUsuario
            ]);

            $idPedido = (int)$consultaPedido->fetchColumn();

            if ($idPedido <= 0) {
                throw new RuntimeException(
                    "No se pudo generar el pedido."
                );
            }

            // PREPARAR CONSULTA DE PRODUCTOS
            $sqlProducto = "SELECT
                                IdProducto,
                                Nombre,
                                Precio,
                                Stock,
                                Estado
                            FROM Producto WITH (UPDLOCK, HOLDLOCK)
                            WHERE IdProducto = :idProducto";

            $consultaProducto = $this->conexion->prepare($sqlProducto);

            // PREPARAR REGISTRO DE DETALLES
            $sqlDetalle = "INSERT INTO DetallePedido
                            (IdPedido, IdProducto, Cantidad, PrecioUnitario)
                           VALUES
                            (:idPedido, :idProducto, :cantidad, :precio)";

            $consultaDetalle = $this->conexion->prepare($sqlDetalle);

            // PREPARAR DESCUENTO DE STOCK
            $sqlStock = "UPDATE Producto
                         SET Stock = Stock - :cantidad
                         WHERE IdProducto = :idProducto
                           AND Stock >= :cantidadValidacion
                           AND Estado = 1";

            $consultaStock = $this->conexion->prepare($sqlStock);

            // ACUMULAR TOTAL EN CÉNTIMOS
            $totalCentimos = 0;

            // RECORRER LOS PRODUCTOS
            foreach ($detalles as $detalle) {

                $idProducto = (int)$detalle['IdProducto'];
                $cantidad = (int)$detalle['Cantidad'];

                // CONSULTAR PRODUCTO Y PRECIO REAL
                $consultaProducto->execute([
                    ':idProducto' => $idProducto
                ]);

                $producto = $consultaProducto->fetch(PDO::FETCH_ASSOC);

                if (!$producto) {
                    throw new RuntimeException(
                        "Uno de los productos seleccionados no existe."
                    );
                }

                // VERIFICAR PRODUCTO ACTIVO
                if ((int)$producto['Estado'] !== 1) {
                    throw new RuntimeException(
                        "El producto " . $producto['Nombre'] .
                        " no está disponible."
                    );
                }

                // VERIFICAR STOCK
                if ((int)$producto['Stock'] < $cantidad) {
                    throw new RuntimeException(
                        "Stock insuficiente para el producto: " .
                        $producto['Nombre'] .
                        ". Stock disponible: " .
                        $producto['Stock']
                    );
                }

                // OBTENER PRECIO DESDE LA BASE DE DATOS
                $precioUnitario = (int)round(
                    (float)$producto['Precio'] * 100
                );

                $subtotalCentimos = $precioUnitario * $cantidad;

                $totalCentimos += $subtotalCentimos;

                // REGISTRAR DETALLE
                $consultaDetalle->execute([
                    ':idPedido' => $idPedido,
                    ':idProducto' => $idProducto,
                    ':cantidad' => $cantidad,
                    ':precio' => $precioUnitario / 100
                ]);

                // DESCONTAR STOCK
                $consultaStock->execute([
                    ':cantidad' => $cantidad,
                    ':idProducto' => $idProducto,
                    ':cantidadValidacion' => $cantidad
                ]);

                if ($consultaStock->rowCount() !== 1) {
                    throw new RuntimeException(
                        "No se pudo actualizar el inventario de " .
                        $producto['Nombre'] . "."
                    );
                }
            }

            // CALCULAR TOTAL DEL PEDIDO
            $total = $totalCentimos / 100;

            // ACTUALIZAR TOTAL EN PEDIDO
            $sqlTotal = "UPDATE Pedido
                         SET Total = :total
                         WHERE IdPedido = :idPedido";

            $consultaTotal = $this->conexion->prepare($sqlTotal);

            $consultaTotal->execute([
                ':total' => $total,
                ':idPedido' => $idPedido
            ]);

            // CONFIRMAR TODAS LAS OPERACIONES
            $this->conexion->commit();

            return $idPedido;

        } catch (Throwable $e) {

            // DESHACER CAMBIOS SI ALGO FALLA
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $e;
        }
    }

    // REGISTRAR UN PEDIDO SIMPLE (COMPATIBILIDAD)
    public function crear(
        float $total,
        string $estado,
        int $idCliente,
        int $idUsuario
    ): bool {

        $sql = "INSERT INTO Pedido
                    (Total, Estado, IdCliente, IdUsuario)
                VALUES
                    (:total, :estado, :idCliente, :idUsuario)";

        $consulta = $this->conexion->prepare($sql);

        return $consulta->execute([
            ':total' => $total,
            ':estado' => $estado,
            ':idCliente' => $idCliente,
            ':idUsuario' => $idUsuario
        ]);
    }

    // ACTUALIZAR UN PEDIDO
    public function actualizar(
        int $id,
        float $total,
        string $estado,
        int $idCliente,
        int $idUsuario
    ): bool {

        $sql = "UPDATE Pedido
                SET Total = :total,
                    Estado = :estado,
                    IdCliente = :idCliente,
                    IdUsuario = :idUsuario
                WHERE IdPedido = :id";

        $consulta = $this->conexion->prepare($sql);

        return $consulta->execute([
            ':id' => $id,
            ':total' => $total,
            ':estado' => $estado,
            ':idCliente' => $idCliente,
            ':idUsuario' => $idUsuario
        ]);
    }

    
// ELIMINAR UN PEDIDO Y DEVOLVER EL STOCK
public function eliminar(int $id): bool
{
    try {
        // INICIAR TRANSACCIÓN
        $this->conexion->beginTransaction();

        // VERIFICAR QUE EL PEDIDO EXISTA Y BLOQUEARLO
        $sqlPedido = "SELECT IdPedido
                      FROM Pedido WITH (UPDLOCK, HOLDLOCK)
                      WHERE IdPedido = :id";

        $consultaPedido = $this->conexion->prepare($sqlPedido);
        $consultaPedido->execute([':id' => $id]);

        if (!$consultaPedido->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException("El pedido no existe.");
        }

        // OBTENER LAS CANTIDADES AGRUPADAS POR PRODUCTO
        $sqlDetalles = "SELECT
                            IdProducto,
                            SUM(Cantidad) AS CantidadTotal
                        FROM DetallePedido WITH (UPDLOCK, HOLDLOCK)
                        WHERE IdPedido = :id
                        GROUP BY IdProducto";

        $consultaDetalles = $this->conexion->prepare($sqlDetalles);
        $consultaDetalles->execute([':id' => $id]);

        $detalles = $consultaDetalles->fetchAll(PDO::FETCH_ASSOC);

        // DEVOLVER LAS CANTIDADES AL INVENTARIO
        $sqlStock = "UPDATE Producto
                     SET Stock = Stock + :cantidad
                     WHERE IdProducto = :idProducto";

        $consultaStock = $this->conexion->prepare($sqlStock);

        foreach ($detalles as $detalle) {
            $consultaStock->execute([
                ':cantidad' => (int)$detalle['CantidadTotal'],
                ':idProducto' => (int)$detalle['IdProducto']
            ]);

            if ($consultaStock->rowCount() !== 1) {
                throw new RuntimeException(
                    "No se pudo devolver el stock de uno de los productos."
                );
            }
        }

            // ELIMINAR LOS DETALLES DEL PEDIDO
            $sqlEliminarDetalles = "DELETE FROM DetallePedido
                                    WHERE IdPedido = :id";

            $consultaEliminarDetalles = $this->conexion->prepare(
                $sqlEliminarDetalles
            );

            $consultaEliminarDetalles->execute([':id' => $id]);

            // ELIMINAR EL PEDIDO
            $sqlEliminarPedido = "DELETE FROM Pedido
                                WHERE IdPedido = :id";

            $consultaEliminarPedido = $this->conexion->prepare(
                $sqlEliminarPedido
            );

            $consultaEliminarPedido->execute([':id' => $id]);

            if ($consultaEliminarPedido->rowCount() !== 1) {
                throw new RuntimeException(
                    "No se pudo eliminar el pedido."
                );
            }

            // CONFIRMAR TRANSACCIÓN
            $this->conexion->commit();

            return true;

        } catch (Throwable $e) {

            // REVERTIR CAMBIOS SI OCURRE UN ERROR
            if ($this->conexion->inTransaction()) {
                $this->conexion->rollBack();
            }

            throw $e;
        }
    }

}

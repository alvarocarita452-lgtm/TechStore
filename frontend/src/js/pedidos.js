
const API_PEDIDOS = "../../backend/api/routes/routes.php?recurso=pedidos";
const API_CLIENTES = "../../backend/api/routes/routes.php?recurso=clientes";
const API_PRODUCTOS = "../../backend/api/routes/routes.php?recurso=productos";

// ELEMENTOS HTML
const formulario = document.getElementById("formPedido");
const selectCliente = document.getElementById("idCliente");
const selectProducto = document.getElementById("idProducto");
const inputCantidad = document.getElementById("cantidad");

const tablaDetalles = document.getElementById("tablaDetalles");
const tablaPedidos = document.getElementById("tablaPedidos");

const totalPedido = document.getElementById("totalPedido");
const mensaje = document.getElementById("mensaje");
const infoProducto = document.getElementById("infoProducto");

const botonAgregar = document.getElementById("btnAgregarProducto");
const botonRegistrar = document.getElementById("btnRegistrarPedido");
const botonActualizar = document.getElementById("btnActualizar");

// DATOS
let productosDisponibles = [];
let carrito = [];

// FORMATO DE MONEDA
function formatoMoneda(valor) {
    return `S/ ${Number(valor).toFixed(2)}`;
}

// MOSTRAR MENSAJES
function mostrarMensaje(texto, tipo = "success") {
    mensaje.textContent = texto;

    mensaje.className = tipo === "success"
        ? "mb-4 text-sm font-semibold text-green-600"
        : "mb-4 text-sm font-semibold text-red-600";
}

// CONSUMIR API
async function consumirAPI(url, opciones = {}) {
    const respuesta = await fetch(url, {
        credentials: "same-origin",
        ...opciones
    });

    const resultado = await respuesta.json();

    if (!respuesta.ok || !resultado.success) {
        throw new Error(
            resultado.message ||
            resultado.mensaje ||
            "No se pudo completar la operación."
        );
    }

    return resultado;
}

// CARGAR CLIENTES
async function cargarClientes() {
    try {
        const resultado = await consumirAPI(API_CLIENTES);

        selectCliente.innerHTML =
            '<option value="">Selecciona un cliente</option>';

        resultado.data.forEach(cliente => {
            const opcion = document.createElement("option");

            opcion.value = cliente.IdCliente;
            opcion.textContent =
                `${cliente.Nombres} ${cliente.Apellidos}`;

            selectCliente.appendChild(opcion);
        });

    } catch (error) {
        mostrarMensaje(error.message, "error");
        console.error("Error al cargar clientes:", error);
    }
}

// CARGAR PRODUCTOS ACTIVOS
async function cargarProductos() {
    try {
        const resultado = await consumirAPI(API_PRODUCTOS);

        productosDisponibles = resultado.data.filter(producto =>
            Number(producto.Estado) === 1
        );

        selectProducto.innerHTML =
            '<option value="">Selecciona un producto</option>';

        productosDisponibles.forEach(producto => {
            const opcion = document.createElement("option");

            opcion.value = producto.IdProducto;
            opcion.textContent =
                `${producto.Nombre} - ${formatoMoneda(producto.Precio)} - Stock: ${producto.Stock}`;

            selectProducto.appendChild(opcion);
        });

    } catch (error) {
        mostrarMensaje(error.message, "error");
        console.error("Error al cargar productos:", error);
    }
}

// MOSTRAR INFORMACIÓN DEL PRODUCTO SELECCIONADO
function mostrarInformacionProducto() {
    const idProducto = Number(selectProducto.value);

    const producto = productosDisponibles.find(p =>
        Number(p.IdProducto) === idProducto
    );

    if (!producto) {
        infoProducto.textContent =
            "Selecciona un producto para consultar su precio y stock.";
        return;
    }

    infoProducto.textContent =
        `Precio: ${formatoMoneda(producto.Precio)} | Stock disponible: ${producto.Stock}`;
}

// AGREGAR PRODUCTO AL CARRITO
function agregarProducto() {
    const idProducto = Number(selectProducto.value);
    const cantidad = Number(inputCantidad.value);

    if (!idProducto || !Number.isInteger(cantidad) || cantidad <= 0) {
        mostrarMensaje("Selecciona un producto y una cantidad válida.", "error");
        return;
    }

    const producto = productosDisponibles.find(p =>
        Number(p.IdProducto) === idProducto
    );

    if (!producto) {
        mostrarMensaje("El producto seleccionado no está disponible.", "error");
        return;
    }

    const existente = carrito.find(item =>
        item.IdProducto === idProducto
    );

    const cantidadActual = existente ? existente.Cantidad : 0;
    const cantidadNueva = cantidadActual + cantidad;

    if (cantidadNueva > Number(producto.Stock)) {
        mostrarMensaje(
            `Stock insuficiente. Disponible: ${producto.Stock} unidades.`,
            "error"
        );
        return;
    }

    if (existente) {
        existente.Cantidad = cantidadNueva;
    } else {
        carrito.push({
            IdProducto: idProducto,
            Nombre: producto.Nombre,
            Precio: Number(producto.Precio),
            Cantidad: cantidad
        });
    }

    dibujarDetalles();
    mostrarMensaje("Producto agregado al pedido.", "success");

    selectProducto.value = "";
    inputCantidad.value = 1;
    mostrarInformacionProducto();
}

// MOSTRAR DETALLES DEL PEDIDO
function dibujarDetalles() {
    tablaDetalles.innerHTML = "";

    if (carrito.length === 0) {
        tablaDetalles.innerHTML = `
            <tr>
                <td colspan="5" class="text-center py-6 text-slate-500">
                    Todavía no agregaste productos.
                </td>
            </tr>
        `;

        totalPedido.textContent = formatoMoneda(0);
        return;
    }

    let total = 0;

    carrito.forEach(item => {
        const subtotal = item.Precio * item.Cantidad;
        total += subtotal;

        const fila = document.createElement("tr");
        fila.className = "border-t border-slate-200";

        const valores = [
            item.Nombre,
            formatoMoneda(item.Precio),
            item.Cantidad,
            formatoMoneda(subtotal)
        ];

        valores.forEach((valor, indice) => {
            const celda = document.createElement("td");

            celda.className = "px-4 py-4";
            celda.textContent = valor;

            if (indice === 0) {
                celda.classList.add("font-semibold");
            }

            fila.appendChild(celda);
        });

        const celdaAccion = document.createElement("td");
        celdaAccion.className = "px-4 py-4 text-center";

        const botonEliminar = document.createElement("button");
        botonEliminar.type = "button";
        botonEliminar.textContent = "Quitar";

        botonEliminar.className =
            "bg-red-500 hover:bg-red-600 text-white px-3 py-2 rounded-lg text-sm font-semibold";

        botonEliminar.addEventListener("click", () => {
            quitarProducto(item.IdProducto);
        });

        celdaAccion.appendChild(botonEliminar);
        fila.appendChild(celdaAccion);

        tablaDetalles.appendChild(fila);
    });

    totalPedido.textContent = formatoMoneda(total);
}

// QUITAR PRODUCTO
function quitarProducto(idProducto) {
    carrito = carrito.filter(item =>
        item.IdProducto !== idProducto
    );

    dibujarDetalles();
    mostrarMensaje("Producto retirado del pedido.", "success");
}

// REGISTRAR PEDIDO
formulario.addEventListener("submit", async (event) => {
    event.preventDefault();

    const idCliente = Number(selectCliente.value);
    const estado = document.getElementById("estado").value;

    if (!idCliente) {
        mostrarMensaje("Selecciona un cliente.", "error");
        return;
    }

    if (carrito.length === 0) {
        mostrarMensaje("Agrega al menos un producto al pedido.", "error");
        return;
    }

    const pedido = {
        IdCliente: idCliente,
        Estado: estado,
        Detalles: carrito.map(item => ({
            IdProducto: item.IdProducto,
            Cantidad: item.Cantidad
        }))
    };

    try {
        botonRegistrar.disabled = true;
        botonRegistrar.textContent = "Registrando pedido...";

        const resultado = await consumirAPI(API_PEDIDOS, {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(pedido)
        });

        carrito = [];

        formulario.reset();
        inputCantidad.value = 1;

        dibujarDetalles();
        mostrarInformacionProducto();

        await Promise.all([
            cargarProductos(),
            listarPedidos()
        ]);

        mostrarMensaje(
            resultado.message ||
            resultado.mensaje ||
            "Pedido registrado correctamente.",
            "success"
        );

    } catch (error) {
        mostrarMensaje(error.message, "error");
        console.error("Error al registrar pedido:", error);

    } finally {
        botonRegistrar.disabled = false;
        botonRegistrar.textContent = "Registrar pedido";
    }
});

// LISTAR PEDIDOS
async function listarPedidos() {
    tablaPedidos.innerHTML = `
        <tr>
            <td colspan="7" class="text-center py-8 text-slate-500">
                Cargando pedidos...
            </td>
        </tr>
    `;

    try {
        const resultado = await consumirAPI(API_PEDIDOS);

        const pedidos = resultado.data;

        if (!pedidos || pedidos.length === 0) {
            tablaPedidos.innerHTML = `
                <tr>
                    <td colspan="7" class="text-center py-8 text-slate-500">
                        No hay pedidos registrados.
                    </td>
                </tr>
            `;
            return;
        }

        tablaPedidos.innerHTML = "";

        pedidos.forEach(pedido => {
            const fila = document.createElement("tr");

            fila.className =
                "border-t border-slate-200 hover:bg-slate-50";

            const fecha = pedido.FechaPedido
                ? new Date(
                    String(pedido.FechaPedido).replace(" ", "T")
                  ).toLocaleDateString("es-PE")
                : "-";

            const valores = [
                pedido.IdPedido,
                fecha,
                pedido.Cliente,
                pedido.Usuario,
                formatoMoneda(pedido.Total)
            ];

            valores.forEach(valor => {
                const celda = document.createElement("td");

                celda.className = "px-5 py-4";
                celda.textContent = valor ?? "-";

                fila.appendChild(celda);
            });

            // ESTADO
            const celdaEstado = document.createElement("td");
            celdaEstado.className = "px-5 py-4";

            const etiqueta = document.createElement("span");
            etiqueta.textContent = pedido.Estado;

            const estado = String(pedido.Estado).toLowerCase();

            etiqueta.className =
                "px-3 py-1 rounded-full text-xs font-semibold";

            if (estado === "entregado") {
                etiqueta.classList.add(
                    "bg-green-100",
                    "text-green-700"
                );
            } else if (estado === "procesando") {
                etiqueta.classList.add(
                    "bg-blue-100",
                    "text-blue-700"
                );
            } else {
                etiqueta.classList.add(
                    "bg-amber-100",
                    "text-amber-700"
                );
            }

            celdaEstado.appendChild(etiqueta);
            fila.appendChild(celdaEstado);

            // ACCIONES
            const celdaAcciones = document.createElement("td");
            celdaAcciones.className = "px-5 py-4 text-center";

            // No permitir eliminar pedidos entregados desde la interfaz.
            if (estado !== "entregado") {
                const botonEliminar = document.createElement("button");

                botonEliminar.type = "button";
                botonEliminar.textContent = "Eliminar";

                botonEliminar.className =
                    "bg-red-500 hover:bg-red-600 text-white px-3 py-2 rounded-lg text-sm font-semibold";

                botonEliminar.addEventListener("click", () => {
                    eliminarPedido(pedido.IdPedido);
                });

                celdaAcciones.appendChild(botonEliminar);
            } else {
                celdaAcciones.textContent = "Finalizado";
                celdaAcciones.classList.add("text-slate-400");
            }

            fila.appendChild(celdaAcciones);
            tablaPedidos.appendChild(fila);
        });

    } catch (error) {
        tablaPedidos.innerHTML = `
            <tr>
                <td colspan="7" class="text-center py-8 text-red-600">
                    No se pudieron cargar los pedidos.
                </td>
            </tr>
        `;

        mostrarMensaje(error.message, "error");
        console.error("Error al listar pedidos:", error);
    }
}

// ELIMINAR PEDIDO
async function eliminarPedido(idPedido) {
    const confirmar = confirm(
        "¿Estás seguro de eliminar este pedido?\n\n" +
        "Los productos del pedido serán devueltos al inventario."
    );

    if (!confirmar) {
        return;
    }

    try {
        const resultado = await consumirAPI(
            `${API_PEDIDOS}&id=${idPedido}`,
            {
                method: "DELETE"
            }
        );

        mostrarMensaje(
            resultado.message ||
            resultado.mensaje ||
            "Pedido eliminado correctamente.",
            "success"
        );

        await Promise.all([
            listarPedidos(),
            cargarProductos()
        ]);

    } catch (error) {
        mostrarMensaje(error.message, "error");
        console.error("Error al eliminar pedido:", error);
    }
}

// EVENTOS
botonAgregar.addEventListener("click", agregarProducto);

selectProducto.addEventListener(
    "change",
    mostrarInformacionProducto
);

botonActualizar.addEventListener("click", async () => {
    await listarPedidos();
    await cargarProductos();
    mostrarMensaje("Listado actualizado.", "success");
});

// INICIALIZAR MÓDULO
async function inicializarPedidos() {
    await Promise.all([
        cargarClientes(),
        cargarProductos(),
        listarPedidos()
    ]);

    dibujarDetalles();
}

inicializarPedidos();

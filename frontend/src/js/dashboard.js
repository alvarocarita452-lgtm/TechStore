
const usuarioGuardado = sessionStorage.getItem("usuario");

// Verificar sesión del navegador
if (!usuarioGuardado) {
    window.location.href = "./login.html";
} else {

    let usuario;

    try {
        usuario = JSON.parse(usuarioGuardado);
    } catch (error) {
        sessionStorage.removeItem("usuario");
        window.location.href = "./login.html";
    }

    if (usuario) {

        // MOSTRAR DATOS DEL USUARIO
        const nombreUsuario = document.getElementById("nombreUsuario");
        const rolUsuario = document.getElementById("rolUsuario");

        if (nombreUsuario) {
            nombreUsuario.textContent =
                `${usuario.Nombres} ${usuario.Apellidos}`;
        }

        if (rolUsuario) {
            rolUsuario.textContent = usuario.Rol;
        }

        // CONTROLAR OPCIONES SEGÚN EL ROL
        const menuCategorias = document.getElementById("menuCategorias");
        const menuUsuarios = document.getElementById("menuUsuarios");
        const tarjetaUsuarios = document.getElementById("tarjetaUsuarios");

        // ENCARGADO Y VENDEDOR NO ADMINISTRAN USUARIOS
        if (usuario.Rol !== "Administrador") {

            if (menuUsuarios) {
                menuUsuarios.style.display = "none";
            }

            if (tarjetaUsuarios) {
                tarjetaUsuarios.style.display = "none";
            }
        }

        // VENDEDOR NO ADMINISTRA CATEGORÍAS
        if (usuario.Rol === "Vendedor") {

            if (menuCategorias) {
                menuCategorias.style.display = "none";
            }
        }
    }
}

// CERRAR SESIÓN
const btnCerrarSesion = document.getElementById("btnCerrarSesion");

if (btnCerrarSesion) {

    btnCerrarSesion.addEventListener("click", async () => {

        try {
            await fetch("../../backend/api/routes/routes.php?accion=logout", {
                method: "POST",
                credentials: "same-origin"
            });

        } catch (error) {
            console.error("Error al cerrar la sesión:", error);

        } finally {
            sessionStorage.removeItem("usuario");
            window.location.href = "./login.html";
        }
    });
}

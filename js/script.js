// JS DEL PROYECTO
// Lo cargan todas las vistas; cada parte mira antes si su elemento existe en la página.
// Las validaciones de aquí son para avisar rápido: el PHP las vuelve a hacer todas.

// Colores oscuros que usamos en todos los SweetAlert
const FONDO_MODAL = "#161b22";
const TEXTO_MODAL = "#e6edf3";
const COLOR_CANCELAR = "#30363d";
const COLOR_PELIGRO = "#ff4655";
const COLOR_NORMAL = "#00d2ff";

// Horario del local (el mismo que HORA_APERTURA y HORA_CIERRE de funciones.php)
const HORA_APERTURA = "09:00";
const HORA_CIERRE = "23:00";


// ===================================================================
// LOGIN: no dejamos enviar el formulario con campos vacíos
// ===================================================================
const formularioLogin = document.getElementById("formulario-login");
if (formularioLogin != null) {
    formularioLogin.onsubmit = validarLogin;
    document.getElementById("usuario").onblur = validarUsuario;
    document.getElementById("contrasena").onblur = validarContrasena;
}

// Si devolvemos false, el formulario no se envía
function validarLogin() {
    // Validamos los dos campos para que salgan los dos avisos a la vez
    const usuarioValido = validarUsuario();
    const contrasenaValida = validarContrasena();

    if (!usuarioValido) {
        document.getElementById("usuario").focus();
        avisoCampoVacio("el usuario");
        return false;
    }

    if (!contrasenaValida) {
        document.getElementById("contrasena").focus();
        avisoCampoVacio("la contraseña");
        return false;
    }

    return true;
}

function validarUsuario() {
    const valor = document.getElementById("usuario").value;
    const error = document.getElementById("usuario-error");

    // Vacío o solo con espacios
    if (valor == null || valor.length == 0 || /^\s+$/.test(valor)) {
        error.textContent = "Falta escribir el usuario.";
        return false;
    }

    error.textContent = "";
    return true;
}

function validarContrasena() {
    const valor = document.getElementById("contrasena").value;
    const error = document.getElementById("contrasena-error");

    if (valor == null || valor.length == 0 || /^\s+$/.test(valor)) {
        error.textContent = "Falta escribir la contraseña.";
        return false;
    }

    error.textContent = "";
    return true;
}

function avisoCampoVacio(nombreCampo) {
    Swal.fire({
        icon: "warning",
        title: "¡Ups! Falta un dato",
        text: "Falta escribir " + nombreCampo + ".",
        confirmButtonText: "Vale, lo corrijo",
        background: FONDO_MODAL,
        color: TEXTO_MODAL,
        confirmButtonColor: COLOR_NORMAL
    });
}


// ===================================================================
// SALA: al cambiar el desplegable cargamos la otra sala
// ===================================================================
const formularioSala = document.getElementById("formulario-sala");
if (formularioSala != null) {
    document.getElementById("id_sala").onchange = cambiarSala;
}

function cambiarSala() {
    document.getElementById("formulario-sala").submit();
}


// ===================================================================
// OCUPADOS: los desplegables con la clase filtro-auto filtran al cambiarlos
// ===================================================================
const filtrosAutomaticos = document.querySelectorAll(".filtro-auto");
filtrosAutomaticos.forEach(function (desplegable) {
    desplegable.onchange = enviarFiltros;
});

function enviarFiltros() {
    // "this" es el desplegable que ha cambiado; .form es su formulario
    this.form.submit();
}


// ===================================================================
// TARJETAS DE PUESTO: confirmación antes de ocupar o liberar
// ===================================================================

// Color del botón según la zona: azul PC, morado consolas y dorado VIP
function colorSala(tipo) {
    let color;
    if (tipo == "vip") {
        color = "#f59e0b";
    } else if (tipo == "consola") {
        color = "#a855f7";
    } else {
        color = COLOR_NORMAL;
    }
    return color;
}

// La tarjeta llega por parámetro (onclick="return confirmarCambio(this)") y devolvemos false
// para que el enlace solo se abra si se confirma en el SweetAlert
function confirmarCambio(enlace) {
    const tipo = enlace.getAttribute("data-tipo");
    let texto = "El cambio quedará guardado en el histórico.";

    // Si el puesto tiene una reserva más tarde, lo avisamos antes de ocuparlo
    if (enlace.getAttribute("data-aviso") !== "") {
        texto = enlace.getAttribute("data-aviso") + " " + texto;
    }

    Swal.fire({
        icon: "question",
        title: "¿" + enlace.title + "?",
        text: texto,
        showCancelButton: true,
        confirmButtonText: "Sí, confirmar",
        cancelButtonText: "Cancelar",
        background: FONDO_MODAL,
        color: TEXTO_MODAL,
        confirmButtonColor: colorSala(tipo),
        cancelButtonColor: COLOR_CANCELAR,
        // Borde del color de la zona (swal-sala-pc, swal-sala-consola o swal-sala-vip)
        customClass: {
            popup: "swal-sala-" + tipo
        },
        // Sin esto SweetAlert cambia la altura de la página
        heightAuto: false
    }).then(function (resultado) {
        if (resultado.isConfirmed) {
            window.location.href = enlace.href;
        }
    });

    return false;
}


// ===================================================================
// MENSAJES DEL SERVIDOR: PHP deja el texto en un div oculto (aviso-error o aviso-exito)
// ===================================================================
const avisoError = document.getElementById("aviso-error");
if (avisoError != null) {
    Swal.fire({
        icon: "error",
        title: "No se ha podido hacer",
        text: avisoError.textContent,
        confirmButtonText: "Entendido",
        background: FONDO_MODAL,
        color: TEXTO_MODAL,
        confirmButtonColor: COLOR_PELIGRO,
        customClass: {
            popup: "swal-peligro"
        },
        heightAuto: false
    });
}

const avisoExito = document.getElementById("aviso-exito");
if (avisoExito != null) {
    Swal.fire({
        icon: "success",
        title: "Hecho",
        text: avisoExito.textContent,
        confirmButtonText: "Vale",
        background: FONDO_MODAL,
        color: TEXTO_MODAL,
        confirmButtonColor: "#00ff88",
        customClass: {
            popup: "swal-exito"
        },
        heightAuto: false
    });
}


// ===================================================================
// FORMULARIOS DE GESTIÓN (usuarios, salas, módulos, puestos y reservas)
// - Los que tienen data-confirmacion: primero se validan y luego se pide confirmación con
//   SweetAlert (todas las modificaciones, eliminaciones, averías, cancelaciones...).
// - Los demás que tienen validación (los de crear): solo se validan.
// ===================================================================
const formularios = document.querySelectorAll("form");
formularios.forEach(function (formulario) {
    if (formulario.hasAttribute("data-confirmacion")) {
        formulario.onsubmit = function (evento) {
            // Paramos el envío: lo hará el SweetAlert si se confirma
            evento.preventDefault();
            if (validarFormulario(formulario)) {
                pedirConfirmacion(formulario);
            }
        };
    } else if (formulario.id != "formulario-login") {
        formulario.onsubmit = function () {
            return validarFormulario(formulario);
        };
    }
});

// Elige la validación según el formulario. Devuelve true si todo está bien
function validarFormulario(formulario) {
    let valido = true;

    if (formulario.id == "formulario-usuario") {
        valido = validarFormUsuario();
    } else if (formulario.id == "formulario-sala-admin") {
        valido = validarFormSala();
    } else if (formulario.id == "formulario-modulo") {
        valido = validarFormModulo();
    } else if (formulario.id == "formulario-puesto") {
        valido = validarFormPuesto();
    } else if (formulario.id == "formulario-reserva") {
        valido = validarFormReserva();
    } else if (formulario.id == "formulario-editar-reserva") {
        valido = validarFormEditarReserva();
    } else if (formulario.classList.contains("formulario-asignar")) {
        // Asignar un puesto a un módulo: hay que elegir el módulo
        if (formulario.elements["id_modulo"].value === "") {
            Swal.fire({
                icon: "warning",
                title: "Falta el módulo",
                text: "Elige a qué módulo quieres añadir el puesto.",
                background: FONDO_MODAL,
                color: TEXTO_MODAL,
                confirmButtonColor: COLOR_NORMAL,
                heightAuto: false
            });
            valido = false;
        }
    }

    // Además del texto rojo bajo cada campo, avisamos con un SweetAlert
    // (el de asignar ya tiene el suyo)
    if (!valido && !formulario.classList.contains("formulario-asignar")) {
        Swal.fire({
            icon: "error",
            title: "Revisa el formulario",
            text: "Hay campos vacíos o con datos incorrectos.",
            background: FONDO_MODAL,
            color: TEXTO_MODAL,
            confirmButtonColor: COLOR_NORMAL,
            heightAuto: false
        });
    }

    return valido;
}

// Escribe (o borra, si el mensaje está vacío) el aviso de un campo.
// Devuelve true si no hay error, para poder usarla así: valido = ponerError(...) && valido
function ponerError(idCampo, mensaje) {
    document.getElementById(idCampo + "-error").textContent = mensaje;
    return mensaje === "";
}

// Texto vacío o solo con espacios
function estaVacio(texto) {
    return texto.trim().length === 0;
}

function validarFormUsuario() {
    const username = document.getElementById("usuario-username").value.trim();
    const nombre = document.getElementById("usuario-nombre").value;
    const apellido = document.getElementById("usuario-apellido").value;
    const campoPassword = document.getElementById("usuario-password");
    const password = campoPassword.value;
    // Al editar, la contraseña puede quedarse vacía (entonces no se cambia)
    const opcional = campoPassword.getAttribute("data-opcional") === "si";
    let valido = true;

    if (!/^[a-zA-Z0-9]{3,30}$/.test(username)) {
        valido = ponerError("usuario-username", "De 3 a 30 letras o números, sin espacios.") && valido;
    } else {
        ponerError("usuario-username", "");
    }

    if (estaVacio(nombre)) {
        valido = ponerError("usuario-nombre", "Escribe el nombre real.") && valido;
    } else {
        ponerError("usuario-nombre", "");
    }

    if (estaVacio(apellido)) {
        valido = ponerError("usuario-apellido", "Escribe el apellido real.") && valido;
    } else {
        ponerError("usuario-apellido", "");
    }

    if (opcional && password.length === 0) {
        ponerError("usuario-password", "");
    } else if (password.length < 4) {
        valido = ponerError("usuario-password", "La contraseña debe tener al menos 4 caracteres.") && valido;
    } else {
        ponerError("usuario-password", "");
    }

    return valido;
}

function validarFormSala() {
    const nombre = document.getElementById("sala-nombre").value;
    const campoImagen = document.getElementById("sala-imagen");
    const opcional = campoImagen.getAttribute("data-opcional") === "si";
    let valido = true;

    if (estaVacio(nombre)) {
        valido = ponerError("sala-nombre", "Escribe el nombre de la sala.") && valido;
    } else {
        ponerError("sala-nombre", "");
    }

    // files es la lista de ficheros elegidos en el input type="file"
    if (campoImagen.files.length === 0) {
        if (opcional) {
            ponerError("sala-imagen", "");
        } else {
            valido = ponerError("sala-imagen", "Elige una imagen para la sala.") && valido;
        }
    } else {
        const fichero = campoImagen.files[0];
        if (!/\.(jpe?g|png|webp)$/i.test(fichero.name)) {
            valido = ponerError("sala-imagen", "Solo imágenes jpg, png o webp.") && valido;
        } else if (fichero.size > 2 * 1024 * 1024) {
            valido = ponerError("sala-imagen", "La imagen no puede pasar de 2 MB.") && valido;
        } else {
            ponerError("sala-imagen", "");
        }
    }

    return valido;
}

function validarFormModulo() {
    const sala = document.getElementById("modulo-sala").value;
    const nombre = document.getElementById("modulo-nombre").value;
    const capacidad = document.getElementById("modulo-capacidad").value;
    let valido = true;

    if (sala === "") {
        valido = ponerError("modulo-sala", "Elige la sala.") && valido;
    } else {
        ponerError("modulo-sala", "");
    }

    if (estaVacio(nombre)) {
        valido = ponerError("modulo-nombre", "Escribe el nombre del módulo.") && valido;
    } else {
        ponerError("modulo-nombre", "");
    }

    // Ojo: isNaN("") es false, por eso comprobamos también que no esté vacío
    if (capacidad === "" || isNaN(capacidad) || !Number.isInteger(Number(capacidad)) || capacidad < 1 || capacidad > 10) {
        valido = ponerError("modulo-capacidad", "Un número entero de 1 a 10.") && valido;
    } else {
        ponerError("modulo-capacidad", "");
    }

    return valido;
}

function validarFormPuesto() {
    const codigo = document.getElementById("puesto-codigo").value.trim();

    if (!/^[A-Za-z0-9-]{2,20}$/.test(codigo)) {
        return ponerError("puesto-codigo", "Letras, números y guiones (2 a 20). Ej: PC-43");
    }
    return ponerError("puesto-codigo", "");
}

// Fecha de hoy como texto "AAAA-MM-DD" (el mismo formato que el input type="date")
function hoyTexto() {
    const hoy = new Date();
    const mes = String(hoy.getMonth() + 1).padStart(2, "0");   // getMonth() empieza en 0
    const dia = String(hoy.getDate()).padStart(2, "0");
    return hoy.getFullYear() + "-" + mes + "-" + dia;
}

// Hora actual como texto "HH:MM"
function horaTexto() {
    const ahora = new Date();
    return String(ahora.getHours()).padStart(2, "0") + ":" + String(ahora.getMinutes()).padStart(2, "0");
}

function validarFormReserva() {
    const puesto = document.getElementById("reserva-puesto").value;
    const cliente = document.getElementById("reserva-cliente").value.trim();
    let valido = true;

    if (puesto === "") {
        valido = ponerError("reserva-puesto", "Elige un puesto.") && valido;
    } else {
        ponerError("reserva-puesto", "");
    }

    if (cliente.length < 2) {
        valido = ponerError("reserva-cliente", "Escribe el nombre del cliente.") && valido;
    } else {
        ponerError("reserva-cliente", "");
    }

    // El día y las horas se validan igual al crear (prefijo "reserva") que al modificar (prefijo "editar")
    return validarFranjaReserva("reserva") && valido;
}

function validarFormEditarReserva() {
    return validarFranjaReserva("editar");
}

// Valida el día y la franja horaria. El prefijo es el de los ids de los campos:
// prefijo-fecha, prefijo-inicio y prefijo-fin (y sus -error)
function validarFranjaReserva(prefijo) {
    const fecha = document.getElementById(prefijo + "-fecha").value;
    const inicio = document.getElementById(prefijo + "-inicio").value;
    const fin = document.getElementById(prefijo + "-fin").value;
    let valido = true;

    // Las fechas "AAAA-MM-DD" y las horas "HH:MM" se pueden comparar como texto
    if (fecha === "") {
        valido = ponerError(prefijo + "-fecha", "Elige el día.") && valido;
    } else if (fecha < hoyTexto()) {
        valido = ponerError(prefijo + "-fecha", "No se puede elegir un día que ya ha pasado.") && valido;
    } else {
        ponerError(prefijo + "-fecha", "");
    }

    if (inicio === "") {
        valido = ponerError(prefijo + "-inicio", "Elige la hora de inicio.") && valido;
    } else if (inicio < HORA_APERTURA) {
        valido = ponerError(prefijo + "-inicio", "El local abre a las " + HORA_APERTURA + ".") && valido;
    } else if (fecha === hoyTexto() && inicio < horaTexto()) {
        valido = ponerError(prefijo + "-inicio", "Esa hora de hoy ya ha pasado.") && valido;
    } else {
        ponerError(prefijo + "-inicio", "");
    }

    if (fin === "") {
        valido = ponerError(prefijo + "-fin", "Elige la hora de fin.") && valido;
    } else if (fin > HORA_CIERRE) {
        valido = ponerError(prefijo + "-fin", "El local cierra a las " + HORA_CIERRE + ".") && valido;
    } else if (inicio !== "" && fin <= inicio) {
        valido = ponerError(prefijo + "-fin", "Tiene que ser después de la hora de inicio.") && valido;
    } else {
        ponerError(prefijo + "-fin", "");
    }

    return valido;
}


// ===================================================================
// CONFIRMACIÓN CON SWEETALERT
// El formulario lleva data-confirmacion (tipo de acción), data-titulo y data-texto
// ===================================================================
function pedirConfirmacion(formulario) {
    const accion = formulario.getAttribute("data-confirmacion");
    const titulo = formulario.getAttribute("data-titulo") || "¿Confirmas esta acción?";
    const texto = formulario.getAttribute("data-texto") || "El cambio se guardará en el sistema.";

    // Las acciones que quitan algo van en rojo; las demás en azul
    const peligrosas = ["eliminar", "cancelar", "averia", "cierre", "liberar", "retirar"];
    let color = COLOR_NORMAL;
    let icono = "question";
    if (peligrosas.includes(accion)) {
        color = COLOR_PELIGRO;
        icono = "warning";
    }

    // Opciones comunes de todos los SweetAlert de confirmación
    const opciones = {
        icon: icono,
        title: titulo,
        text: texto,
        showCancelButton: true,
        confirmButtonText: "Sí, continuar",
        cancelButtonText: "Cancelar",
        background: FONDO_MODAL,
        color: TEXTO_MODAL,
        confirmButtonColor: color,
        cancelButtonColor: COLOR_CANCELAR,
        heightAuto: false
    };

    // En una avería pedimos además el motivo, con un campo de texto dentro del SweetAlert
    if (accion === "averia") {
        opciones.input = "text";
        opciones.inputPlaceholder = "Ej: no enciende la pantalla";
        opciones.confirmButtonText = "Retirar de producción";
        opciones.inputValidator = function (valor) {
            if (estaVacio(valor)) {
                return "Escribe el motivo de la avería.";
            }
            if (valor.length > 150) {
                return "Máximo 150 caracteres.";
            }
        };
    }

    Swal.fire(opciones).then(function (resultado) {
        if (resultado.isConfirmed) {
            if (accion === "averia") {
                formulario.elements["motivo"].value = resultado.value;
            }
            // submit() envía el formulario sin volver a lanzar onsubmit
            formulario.submit();
        }
    });
}


// ===================================================================
// TABLAS EN PANTALLAS PEQUEÑAS: cada fila se ve como una tarjeta
// En styles.css, por debajo de 1024px, se esconde la fila de títulos (thead) y cada
// celda enseña delante el título de su columna con content: attr(data-label).
// Para no escribir data-label a mano en todas las vistas, aquí copiamos el texto de cada
// <th> en las celdas de su misma columna (la celda 0 con el título 0, la 1 con el 1...).
// ===================================================================
const tablas = document.querySelectorAll(".tabla-historico");
tablas.forEach(function (tabla) {
    const titulos = tabla.querySelectorAll("thead th");
    const filas = tabla.querySelectorAll("tbody tr");

    filas.forEach(function (fila) {
        const celdas = fila.querySelectorAll("td");
        // forEach nos da también la posición de la celda dentro de la fila
        celdas.forEach(function (celda, posicion) {
            if (titulos[posicion] != null) {
                celda.setAttribute("data-label", titulos[posicion].textContent.trim());
            }
        });
    });
});

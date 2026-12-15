<?php
// FUNCIONES
// Funciones sencillas que usamos en varias páginas. Solo registrarHistorial() toca la BD.

// Horario del local: las reservas tienen que caber dentro de esta franja
const HORA_APERTURA = '09:00';
const HORA_CIERRE = '23:00';

// Nombres "bonitos" de los valores de la BD, para pintarlos en pantalla
const NOMBRES_ROL = [
    'admin' => 'Administrador',
    'gerente' => 'Gerente',
    'gamemaster' => 'Gamemaster',
    'mantenimiento' => 'Mantenimiento'
];

const NOMBRES_TIPO_MODULO = [
    'squad' => 'Squad',
    'party' => 'Party',
    'duo' => 'Dúo',
    'solo' => 'Solo'
];

const NOMBRES_EQUIPO = [
    'pc' => 'PC',
    'consola' => 'Consola',
    'vr' => 'Gafas VR',
    'simulador' => 'Simulador'
];

const NOMBRES_TIPO_SALA = [
    'pc' => 'PC Standard',
    'consola' => 'Consolas y simuladores',
    'vip' => 'VIP'
];

// Quitamos espacios y convertimos < > " ' & en texto normal para evitar XSS
function limpiarDato($dato) {
    $dato = trim($dato);
    $dato = htmlspecialchars($dato);
    return $dato;
}

// Atajo para escapar lo que pintamos en el HTML (igual que escapar() de los apuntes)
function escapar($dato) {
    return htmlspecialchars($dato ?? '');
}

// Devuelve true si alguno de los dos campos está vacío
function camposVacios($campo1, $campo2) {
    if (empty($campo1) || empty($campo2)) {
        $error = true;
    } else {
        $error = false;
    }
    return $error;
}

// Devuelve true si el texto es un número entero positivo ("12" sí, "1a" o "-3" no)
function esId($valor) {
    return is_string($valor) && preg_match('/^[0-9]+$/', $valor) && $valor > 0;
}

// Elegimos la imagen del puesto por el tipo de equipo y, si es un PC, por el tipo de sala
function imagenPuesto($tipo_equipo, $tipo_sala) {
    if ($tipo_equipo == 'simulador') {
        $imagen = '../img/simulador-coche.png';
    } elseif ($tipo_equipo == 'vr') {
        $imagen = '../img/gafasrv.webp';
    } elseif ($tipo_equipo == 'consola') {
        $imagen = '../img/consola-sala.png';
    } elseif ($tipo_sala == 'vip') {
        $imagen = '../img/ordenador-salavip.jpg';
    } else {
        $imagen = '../img/ordenador-estandar.png';
    }
    return $imagen;
}

// Ruta de la imagen de una sala (si no tiene, ponemos el logo)
function imagenSala($imagen) {
    if (empty($imagen)) {
        $ruta = '../img/logo-hidden-mini.png';
    } else {
        $ruta = '../img/salas/' . $imagen;
    }
    return $ruta;
}

// Dos columnas que añadimos al SELECT de puestos (con alias p) para saber sus reservas de HOY:
// - reserva_ahora: el cliente de la reserva que está en curso ahora mismo (o NULL)
// - reserva_luego: la hora de la próxima reserva de hoy que aún no ha empezado (o NULL)
// Es texto fijo, sin datos del usuario, así que se puede pegar en el SQL sin peligro
const SQL_COLUMNAS_RESERVA = "
    (SELECT r.cliente FROM reservas r
     WHERE r.id_puesto = p.id_puesto AND r.estado = 'activa' AND r.fecha = CURDATE()
       AND r.hora_inicio <= CURTIME() AND r.hora_fin > CURTIME()
     LIMIT 1) AS reserva_ahora,
    (SELECT MIN(r.hora_inicio) FROM reservas r
     WHERE r.id_puesto = p.id_puesto AND r.estado = 'activa' AND r.fecha = CURDATE()
       AND r.hora_inicio > CURTIME()) AS reserva_luego";

// Estado que ve el personal. Necesita los campos operativo, estado, reserva_ahora y reserva_luego.
// Una reserva que está dentro de su franja horaria cuenta como OCUPACIÓN
function estadoPuesto($puesto) {
    if ($puesto['operativo'] == 'averiat') {
        $estado = 'averiat';
    } elseif ($puesto['estado'] == 'ocupat' || !empty($puesto['reserva_ahora'])) {
        $estado = 'ocupat';
    } elseif (!empty($puesto['reserva_luego'])) {
        $estado = 'reservat';
    } else {
        $estado = 'lliure';
    }
    return $estado;
}

// Prepara los datos que pinta includes/tarjeta_puesto.php.
// $puesto necesita: id_puesto, codigo, tipo_equipo, estado, operativo, reserva_ahora,
// reserva_luego, ocupado_por e ocupado_id. Solo los gamemasters pueden ocupar y liberar
function prepararTarjeta($puesto, $tipo_sala, $mi_id, $mi_rol, $desde) {
    $puesto['estado_visible'] = estadoPuesto($puesto);
    $puesto['tipo_sala'] = $tipo_sala;
    $puesto['imagen'] = imagenPuesto($puesto['tipo_equipo'], $tipo_sala);
    $puesto['enlace'] = '';
    $puesto['accion'] = '';
    $puesto['detalle'] = '';
    $puesto['aviso'] = '';
    $enlace = '../procs/cambiar_estado_proc.php?id_puesto=' . $puesto['id_puesto'] . '&desde=' . $desde;
    $es_gamemaster = $mi_rol == 'gamemaster';

    if ($puesto['estado_visible'] == 'lliure') {
        $puesto['clase_estado'] = 'estado-libre';
        $puesto['texto_estado'] = 'LIBRE';
        if ($es_gamemaster) {
            $puesto['enlace'] = $enlace;
            $puesto['accion'] = 'Ocupar';
        }
    } elseif ($puesto['estado_visible'] == 'reservat') {
        // Libre ahora, pero con una reserva más tarde: se puede ocupar avisando de la hora
        $puesto['clase_estado'] = 'estado-reservado';
        $puesto['texto_estado'] = 'RESERVADO';
        $puesto['detalle'] = 'Reserva a las ' . horaCorta($puesto['reserva_luego']);
        if ($es_gamemaster) {
            $puesto['enlace'] = $enlace;
            $puesto['accion'] = 'Ocupar';
            $puesto['aviso'] = 'Ojo: este puesto tiene una reserva hoy a las ' . horaCorta($puesto['reserva_luego']) . '.';
        }
    } elseif ($puesto['estado'] == 'ocupat') {
        // Ocupado a mano: solo lo puede liberar el gamemaster que lo ocupó
        $puesto['clase_estado'] = 'estado-ocupado';
        $puesto['texto_estado'] = 'OCUPADO';
        if (!empty($puesto['ocupado_por'])) {
            $puesto['detalle'] = 'Ocupado por ' . $puesto['ocupado_por'];
        }
        if ($es_gamemaster && $puesto['ocupado_id'] == $mi_id) {
            $puesto['enlace'] = $enlace;
            $puesto['accion'] = 'Liberar';
        }
    } elseif ($puesto['estado_visible'] == 'ocupat') {
        // Ocupado por una reserva en curso: se libera solo cuando acaba la franja
        $puesto['clase_estado'] = 'estado-ocupado';
        $puesto['texto_estado'] = 'OCUPADO';
        $puesto['detalle'] = 'Reserva: ' . $puesto['reserva_ahora'];
    } else {
        $puesto['clase_estado'] = 'estado-averiado';
        $puesto['texto_estado'] = 'AVERIADO';
    }

    return $puesto;
}

// Contamos cuántos puestos hay en una lista y cuántos están libres
// (cada puesto ya tiene calculado su 'estado_visible' con estadoPuesto)
function resumenPuestos($lista) {
    $resumen = ['puestos' => 0, 'libres' => 0];
    foreach ($lista as $puesto) {
        $resumen['puestos'] = $resumen['puestos'] + 1;
        if ($puesto['estado_visible'] == 'lliure' || $puesto['estado_visible'] == 'reservat') {
            $resumen['libres'] = $resumen['libres'] + 1;
        }
    }
    return $resumen;
}

// Número con la palabra en singular o plural ("1 ocupado", "3 ocupados")
function textoCantidad($numero, $singular, $plural) {
    if ($numero == 1) {
        $texto = $numero . ' ' . $singular;
    } else {
        $texto = $numero . ' ' . $plural;
    }
    return $texto;
}

// Pasa "2026-12-09" a "09/12/2026"
function fechaBonita($fecha) {
    return date('d/m/Y', strtotime($fecha));
}

// Pasa "18:00:00" a "18:00"
function horaCorta($hora) {
    return substr($hora, 0, 5);
}

// Apunta una acción en la tabla historial. La llamamos desde los procesos,
// normalmente dentro de la misma transacción que el cambio que registra.
// Si es de una reserva, se pasa su id para poder borrar el registro al eliminar la reserva
function registrarHistorial($conexion, $id_usuario, $tipo, $descripcion, $id_reserva = null) {
    $stmt = $conexion->prepare("INSERT INTO historial (id_usuario, tipo, descripcion, fecha, id_reserva) VALUES (?, ?, ?, NOW(), ?)");
    $stmt->execute([$id_usuario, $tipo, $descripcion, $id_reserva]);
}
?>

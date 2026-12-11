<?php
// PROCESO: CREAR Y CANCELAR RESERVAS (gamemaster, gerente y admin)

require_once '../includes/proteger.php';

$volver = '../vistas/reservas.php';

comprobarPost($volver);
permitirRoles(['admin', 'gerente', 'gamemaster'], $mi_rol, '../vistas/dashboard.php');

$accion = $_POST['accion'] ?? '';

// ---------------------------------------------------------------------
// CANCELAR: es un UPDATE del estado (la reserva no se borra, queda en el historial)
// ---------------------------------------------------------------------
if ($accion == 'cancelar') {
    $id_reserva = $_POST['id_reserva'] ?? '';

    try {
        $sql = "SELECT r.cliente, r.fecha, r.hora_inicio, r.hora_fin, r.estado, r.id_usuario, p.codigo
                FROM reservas r JOIN puestos p ON r.id_puesto = p.id_puesto
                WHERE r.id_reserva = ?";
        $stmt = $conexion->prepare($sql);
        $stmt->execute([$id_reserva]);
        $reserva = $stmt->fetch(PDO::FETCH_ASSOC);

        $fin = '';
        if ($reserva) {
            $fin = $reserva['fecha'] . ' ' . $reserva['hora_fin'];
        }

        if (!$reserva || $reserva['estado'] != 'activa') {
            $_SESSION['error'] = 'Esa reserva no existe o ya estaba cancelada.';
        } elseif ($fin <= date('Y-m-d H:i:s')) {
            $_SESSION['error'] = 'Esa reserva ya ha terminado: no se puede cancelar.';
        } elseif ($mi_rol == 'gamemaster' && $reserva['id_usuario'] != $mi_id) {
            $_SESSION['error'] = 'Solo puedes cancelar las reservas que has hecho tú.';
        } else {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("UPDATE reservas SET estado = 'cancelada' WHERE id_reserva = ? AND estado = 'activa'");
            $stmt->execute([$id_reserva]);
            registrarHistorial($conexion, $mi_id, 'cancelacion', 'Reserva cancelada de ' . $reserva['codigo'] . ' para ' . $reserva['cliente'] . ' (' . fechaBonita($reserva['fecha']) . ' ' . horaCorta($reserva['hora_inicio']) . '-' . horaCorta($reserva['hora_fin']) . ')');
            $conexion->commit();
            $_SESSION['exito'] = 'Reserva cancelada.';
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo 'No se ha podido cancelar la reserva: ' . $e->getMessage();
        die();
    }

    header('Location: ' . $volver);
    exit();
}

if ($accion != 'crear') {
    $_SESSION['error'] = 'La acción solicitada no es válida.';
    header('Location: ' . $volver);
    exit();
}

// ---------------------------------------------------------------------
// CREAR: validamos los datos y después comprobamos que la reserva sea viable
// ---------------------------------------------------------------------
$id_puesto = $_POST['id_puesto'] ?? '';
$cliente = trim($_POST['cliente'] ?? '');
$fecha = $_POST['fecha'] ?? '';
$hora_inicio = $_POST['hora_inicio'] ?? '';
$hora_fin = $_POST['hora_fin'] ?? '';

// Guardamos lo escrito para no tener que repetirlo si hay un error
$_SESSION['form_reserva'] = [
    'id_puesto' => $id_puesto,
    'cliente' => $cliente,
    'fecha' => $fecha,
    'hora_inicio' => $hora_inicio,
    'hora_fin' => $hora_fin
];

// La fecha llega como "2026-12-09": la partimos para comprobarla con checkdate
$partes_fecha = explode('-', $fecha);

$error = '';
if (!esId($id_puesto)) {
    $error = 'Elige el puesto que quieres reservar.';
} elseif (mb_strlen($cliente) < 2 || mb_strlen($cliente) > 80) {
    $error = 'Escribe el nombre del cliente (de 2 a 80 caracteres).';
} elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !checkdate($partes_fecha[1], $partes_fecha[2], $partes_fecha[0])) {
    $error = 'La fecha no es válida.';
} elseif (!preg_match('/^\d{2}:\d{2}$/', $hora_inicio) || !preg_match('/^\d{2}:\d{2}$/', $hora_fin)) {
    $error = 'Las horas no son válidas.';
} elseif ($hora_inicio >= $hora_fin) {
    // Las horas en formato HH:MM se pueden comparar como texto ("09:30" < "18:00")
    $error = 'La hora de fin tiene que ser posterior a la de inicio.';
} elseif ($hora_inicio < HORA_APERTURA || $hora_fin > HORA_CIERRE) {
    $error = 'La reserva tiene que estar dentro del horario del local (' . HORA_APERTURA . ' a ' . HORA_CIERRE . ').';
} elseif ($fecha . ' ' . $hora_inicio < date('Y-m-d H:i')) {
    $error = 'No se puede reservar en una fecha u hora que ya ha pasado.';
}

if ($error != '') {
    $_SESSION['error'] = $error;
    header('Location: ' . $volver);
    exit();
}

try {
    $conexion->beginTransaction();

    // 1. El puesto tiene que existir, estar en producción (en un módulo) y funcionar.
    //    FOR UPDATE bloquea el puesto hasta el commit: si dos personas reservan el mismo
    //    puesto a la vez, la segunda espera y su comprobación ya ve la primera reserva
    $sql = "SELECT p.codigo, p.estado, p.operativo, p.id_modulo
            FROM puestos p WHERE p.id_puesto = ? FOR UPDATE";
    $stmt = $conexion->prepare($sql);
    $stmt->execute([$id_puesto]);
    $puesto = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$puesto || $puesto['id_modulo'] === null) {
        $error = 'Ese puesto no existe o no está en ninguna sala.';
    } elseif ($puesto['operativo'] == 'averiat') {
        $error = 'El puesto ' . $puesto['codigo'] . ' está averiado y fuera de producción.';
    } elseif ($fecha == date('Y-m-d') && $hora_inicio <= date('H:i', strtotime('+1 hour')) && $puesto['estado'] == 'ocupat') {
        // Si ahora mismo hay alguien jugando, no dejamos reservarlo para la próxima hora
        $error = 'El puesto ' . $puesto['codigo'] . ' está ocupado ahora mismo. Elige otra hora u otro puesto.';
    }

    // 2. Que no se solape con otra reserva activa del mismo puesto ese día.
    //    Dos franjas se pisan si una empieza antes de que acabe la otra y acaba después de que empiece
    if ($error == '') {
        $sql = "SELECT cliente, hora_inicio, hora_fin FROM reservas
                WHERE id_puesto = ? AND estado = 'activa' AND fecha = ?
                  AND hora_inicio < ? AND hora_fin > ?
                LIMIT 1";
        $stmt = $conexion->prepare($sql);
        $stmt->execute([$id_puesto, $fecha, $hora_fin, $hora_inicio]);
        $choque = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($choque) {
            $error = 'No es viable: ' . $puesto['codigo'] . ' ya está reservado de ' . horaCorta($choque['hora_inicio']) . ' a ' . horaCorta($choque['hora_fin']) . ' (' . $choque['cliente'] . ').';
        }
    }

    if ($error != '') {
        $conexion->rollBack();
        $_SESSION['error'] = $error;
        header('Location: ' . $volver);
        exit();
    }

    // 3. Todo correcto: guardamos la reserva y la apuntamos en el historial
    $sql = "INSERT INTO reservas (id_puesto, id_usuario, cliente, fecha, hora_inicio, hora_fin, estado, fecha_creacion)
            VALUES (?, ?, ?, ?, ?, ?, 'activa', NOW())";
    $stmt = $conexion->prepare($sql);
    $stmt->execute([$id_puesto, $mi_id, $cliente, $fecha, $hora_inicio, $hora_fin]);

    registrarHistorial($conexion, $mi_id, 'reserva', 'Reserva de ' . $puesto['codigo'] . ' para ' . $cliente . ' el ' . fechaBonita($fecha) . ' de ' . $hora_inicio . ' a ' . $hora_fin);

    $conexion->commit();
} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    echo 'No se ha podido guardar la reserva: ' . $e->getMessage();
    die();
}

unset($_SESSION['form_reserva']);
$_SESSION['exito'] = 'Reserva guardada: ' . $puesto['codigo'] . ' el ' . fechaBonita($fecha) . ' de ' . $hora_inicio . ' a ' . $hora_fin . '.';
header('Location: ' . $volver);
exit();
?>

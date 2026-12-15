<?php
// PROCESO: CREAR, CANCELAR, MODIFICAR Y ELIMINAR RESERVAS (gamemaster, gerente y admin)

require_once '../includes/proteger.php';

$volver = '../vistas/reservas.php';

$accion = $_POST['accion'] ?? '';

// Crear y cancelar comprueban el token; modificar y eliminar solo que lleguen por POST
if ($accion == 'crear' || $accion == 'cancelar') {
    comprobarPost($volver);
} elseif ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header('Location: ' . $volver);
    exit();
}
permitirRoles(['admin', 'gerente', 'gamemaster'], $mi_rol, '../vistas/dashboard.php');

// ---------------------------------------------------------------------
// ELIMINAR: borra la reserva y también sus registros del historial
// ---------------------------------------------------------------------
if ($accion == 'eliminar') {
    $id_reserva = $_POST['id_reserva'] ?? '';

    try {
        $sql = "SELECT r.id_usuario FROM reservas r WHERE r.id_reserva = ?";
        $stmt = $conexion->prepare($sql);
        $stmt->execute([$id_reserva]);
        $reserva = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reserva) {
            $_SESSION['error'] = 'Esa reserva no existe.';
        } elseif ($mi_rol == 'gamemaster' && $reserva['id_usuario'] != $mi_id) {
            $_SESSION['error'] = 'Solo puedes eliminar las reservas que has hecho tú.';
        } else {
            $conexion->beginTransaction();
            // Primero el historial y después la reserva
            $stmt = $conexion->prepare("DELETE FROM historial WHERE id_reserva = ?");
            $stmt->execute([$id_reserva]);
            $stmt = $conexion->prepare("DELETE FROM reservas WHERE id_reserva = ?");
            $stmt->execute([$id_reserva]);
            $conexion->commit();
            $_SESSION['exito'] = 'Reserva eliminada. También se ha quitado del historial.';
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo 'No se ha podido eliminar la reserva: ' . $e->getMessage();
        die();
    }

    header('Location: ' . $volver);
    exit();
}

// ---------------------------------------------------------------------
// MODIFICAR: cambia el día y la franja horaria de una reserva que aún no ha empezado
// ---------------------------------------------------------------------
if ($accion == 'modificar') {
    $id_reserva = $_POST['id_reserva'] ?? '';
    $fecha = $_POST['fecha'] ?? '';
    $hora_inicio = $_POST['hora_inicio'] ?? '';
    $hora_fin = $_POST['hora_fin'] ?? '';

    // Si el error es de los datos escritos volvemos al formulario de modificar;
    // si es de la reserva (no existe, ya empezó...) volvemos al listado
    $volver_editar = $volver . '?editar=' . urlencode($id_reserva);
    $destino = $volver_editar;

    $partes_fecha = explode('-', $fecha);

    $error = '';
    if (!esId($id_reserva)) {
        $error = 'Esa reserva no existe.';
        $destino = $volver;
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !checkdate($partes_fecha[1], $partes_fecha[2], $partes_fecha[0])) {
        $error = 'La fecha no es válida.';
    } elseif (!preg_match('/^\d{2}:\d{2}$/', $hora_inicio) || !preg_match('/^\d{2}:\d{2}$/', $hora_fin)) {
        $error = 'Las horas no son válidas.';
    } elseif ($hora_inicio >= $hora_fin) {
        $error = 'La hora de fin tiene que ser posterior a la de inicio.';
    } elseif ($hora_inicio < HORA_APERTURA || $hora_fin > HORA_CIERRE) {
        $error = 'La reserva tiene que estar dentro del horario del local (' . HORA_APERTURA . ' a ' . HORA_CIERRE . ').';
    } elseif ($fecha . ' ' . $hora_inicio < date('Y-m-d H:i')) {
        $error = 'La nueva fecha y hora no puede ser anterior a la actual.';
    }

    if ($error == '') {
        try {
            $conexion->beginTransaction();

            // FOR UPDATE bloquea la reserva y su puesto hasta el commit, igual que al crear
            $sql = "SELECT r.id_puesto, r.cliente, r.fecha, r.hora_inicio, r.hora_fin, r.estado, r.id_usuario,
                           p.codigo, p.estado AS estado_puesto
                    FROM reservas r JOIN puestos p ON r.id_puesto = p.id_puesto
                    WHERE r.id_reserva = ? FOR UPDATE";
            $stmt = $conexion->prepare($sql);
            $stmt->execute([$id_reserva]);
            $reserva = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$reserva || $reserva['estado'] != 'activa') {
                $error = 'Esa reserva no existe o está cancelada.';
                $destino = $volver;
            } elseif ($mi_rol == 'gamemaster' && $reserva['id_usuario'] != $mi_id) {
                $error = 'Solo puedes modificar las reservas que has hecho tú.';
                $destino = $volver;
            } elseif ($reserva['fecha'] . ' ' . $reserva['hora_inicio'] < date('Y-m-d H:i:s')) {
                // La reserva ya ha empezado o ha terminado
                $error = 'Las reservas con fecha y hora anteriores a la actual no se pueden modificar.';
                $destino = $volver;
            } elseif ($fecha == $reserva['fecha'] && $hora_inicio == horaCorta($reserva['hora_inicio']) && $hora_fin == horaCorta($reserva['hora_fin'])) {
                $error = 'No has cambiado ni el día ni la franja horaria.';
            } elseif ($fecha == date('Y-m-d') && $hora_inicio <= date('H:i', strtotime('+1 hour')) && $reserva['estado_puesto'] == 'ocupat') {
                // Si ahora mismo hay alguien jugando, no dejamos moverla a la próxima hora
                $error = 'El puesto ' . $reserva['codigo'] . ' está ocupado ahora mismo. Elige otra hora.';
            }

            // Que no se solape con otra reserva activa del mismo puesto (sin contar esta misma)
            if ($error == '') {
                $sql = "SELECT cliente, hora_inicio, hora_fin FROM reservas
                        WHERE id_puesto = ? AND estado = 'activa' AND fecha = ? AND id_reserva != ?
                          AND hora_inicio < ? AND hora_fin > ?
                        LIMIT 1";
                $stmt = $conexion->prepare($sql);
                $stmt->execute([$reserva['id_puesto'], $fecha, $id_reserva, $hora_fin, $hora_inicio]);
                $choque = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($choque) {
                    $error = 'No es viable: ' . $reserva['codigo'] . ' ya está reservado de ' . horaCorta($choque['hora_inicio']) . ' a ' . horaCorta($choque['hora_fin']) . ' (' . $choque['cliente'] . ').';
                }
            }

            if ($error != '') {
                $conexion->rollBack();
                $_SESSION['error'] = $error;
                header('Location: ' . $destino);
                exit();
            }

            $stmt = $conexion->prepare("UPDATE reservas SET fecha = ?, hora_inicio = ?, hora_fin = ? WHERE id_reserva = ? AND estado = 'activa'");
            $stmt->execute([$fecha, $hora_inicio, $hora_fin, $id_reserva]);

            registrarHistorial($conexion, $mi_id, 'reserva', 'Reserva modificada de ' . $reserva['codigo'] . ' para ' . $reserva['cliente'] . ': del ' . fechaBonita($reserva['fecha']) . ' ' . horaCorta($reserva['hora_inicio']) . '-' . horaCorta($reserva['hora_fin']) . ' al ' . fechaBonita($fecha) . ' ' . $hora_inicio . '-' . $hora_fin, $id_reserva);

            $conexion->commit();
        } catch (PDOException $e) {
            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }
            echo 'No se ha podido modificar la reserva: ' . $e->getMessage();
            die();
        }

        $_SESSION['exito'] = 'Reserva modificada: ' . $reserva['codigo'] . ' el ' . fechaBonita($fecha) . ' de ' . $hora_inicio . ' a ' . $hora_fin . '.';
        header('Location: ' . $volver);
        exit();
    }

    $_SESSION['error'] = $error;
    header('Location: ' . $destino);
    exit();
}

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
            registrarHistorial($conexion, $mi_id, 'cancelacion', 'Reserva cancelada de ' . $reserva['codigo'] . ' para ' . $reserva['cliente'] . ' (' . fechaBonita($reserva['fecha']) . ' ' . horaCorta($reserva['hora_inicio']) . '-' . horaCorta($reserva['hora_fin']) . ')', $id_reserva);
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
    $id_reserva_nueva = $conexion->lastInsertId();

    registrarHistorial($conexion, $mi_id, 'reserva', 'Reserva de ' . $puesto['codigo'] . ' para ' . $cliente . ' el ' . fechaBonita($fecha) . ' de ' . $hora_inicio . ' a ' . $hora_fin, $id_reserva_nueva);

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

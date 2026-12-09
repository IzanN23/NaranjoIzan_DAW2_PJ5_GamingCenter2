<?php
// PROCESO: OCUPAR O LIBERAR EN BLOQUE LOS PUESTOS DE UNA SALA
// Se llama desde los dos botones de "Acciones de sala" de vistas/sala.php (solo gamemasters).

require_once '../includes/proteger.php';

$volver = '../vistas/dashboard.php';

comprobarPost($volver);
permitirRoles(['gamemaster'], $mi_rol, $volver);

$id_sala = $_POST['id_sala'] ?? '';
$accion = $_POST['accion'] ?? '';

if (!esId($id_sala) || ($accion != 'ocupar' && $accion != 'liberar')) {
    $_SESSION['error'] = 'La acción o la sala indicadas no son válidas.';
    header('Location: ' . $volver);
    exit();
}

try {
    $stmt = $conexion->prepare("SELECT tipo FROM salas WHERE id_sala = ?");
    $stmt->execute([$id_sala]);
    $sala = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo 'No se ha podido comprobar la sala.';
    die();
}

if (!$sala) {
    $_SESSION['error'] = 'La sala indicada no existe.';
    header('Location: ' . $volver);
    exit();
}

$volver = '../vistas/sala.php?tipo=' . $sala['tipo'] . '&id_sala=' . $id_sala;
$total = 0;

try {
    $conexion->beginTransaction();

    if ($accion == 'ocupar') {
        // Puestos de la sala libres, operativos y SIN reservas hoy: ni en curso (esa franja ya cuenta
        // como ocupada) ni más tarde (en bloque no queremos quitarle el sitio a un cliente con reserva)
        $sql = "SELECT p.id_puesto, " . SQL_COLUMNAS_RESERVA . "
                FROM puestos p
                JOIN modulos m ON p.id_modulo = m.id_modulo
                WHERE m.id_sala = ? AND p.estado = 'lliure' AND p.operativo = 'operatiu'";
        $stmt = $conexion->prepare($sql);
        $stmt->execute([$id_sala]);
        $libres = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Preparamos una vez y ejecutamos dentro del foreach
        $stmt_ocupar = $conexion->prepare("UPDATE puestos SET estado = 'ocupat' WHERE id_puesto = ? AND estado = 'lliure'");
        $stmt_ocupacion = $conexion->prepare("INSERT INTO ocupaciones (id_puesto, id_usuario, fecha_inicio) VALUES (?, ?, NOW())");

        foreach ($libres as $puesto) {
            if (empty($puesto['reserva_ahora']) && empty($puesto['reserva_luego'])) {
                $stmt_ocupar->execute([$puesto['id_puesto']]);
                // Si otro gamemaster lo ha ocupado justo ahora, rowCount es 0 y lo saltamos
                if ($stmt_ocupar->rowCount() == 1) {
                    $stmt_ocupacion->execute([$puesto['id_puesto'], $mi_id]);
                    $total++;
                }
            }
        }
    } else {
        // Liberar: solo las ocupaciones abiertas que son MÍAS dentro de esta sala
        $sql = "SELECT o.id_ocupacion, o.id_puesto
                FROM ocupaciones o
                JOIN puestos p ON o.id_puesto = p.id_puesto
                JOIN modulos m ON p.id_modulo = m.id_modulo
                WHERE m.id_sala = ? AND o.id_usuario = ? AND o.fecha_fin IS NULL";
        $stmt = $conexion->prepare($sql);
        $stmt->execute([$id_sala, $mi_id]);
        $mias = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt_cerrar = $conexion->prepare("UPDATE ocupaciones SET fecha_fin = NOW() WHERE id_ocupacion = ?");
        $stmt_liberar = $conexion->prepare("UPDATE puestos SET estado = 'lliure' WHERE id_puesto = ?");

        foreach ($mias as $ocupacion) {
            $stmt_cerrar->execute([$ocupacion['id_ocupacion']]);
            $stmt_liberar->execute([$ocupacion['id_puesto']]);
            $total++;
        }
    }

    $conexion->commit();
} catch (PDOException $e) {
    $conexion->rollBack();
    echo 'No se ha podido cambiar el estado de los puestos: ' . $e->getMessage();
    die();
}

if ($total == 0) {
    if ($accion == 'ocupar') {
        $_SESSION['error'] = 'No hay puestos libres para ocupar en esta sala.';
    } else {
        $_SESSION['error'] = 'No tienes puestos ocupados en esta sala para liberar.';
    }
} elseif ($accion == 'ocupar') {
    $_SESSION['exito'] = 'Se han ocupado ' . $total . ' puestos libres.';
} else {
    $_SESSION['exito'] = 'Se han liberado ' . $total . ' puestos que estaban a tu nombre.';
}

header('Location: ' . $volver);
exit();
?>

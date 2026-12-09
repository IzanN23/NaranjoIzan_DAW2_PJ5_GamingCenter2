<?php
// PROCESO: OCUPAR / LIBERAR UN PUESTO
// Se llama desde las tarjetas de sala.php y ocupados.php (cambiar_estado_proc.php?id_puesto=5&desde=sala).

require_once '../includes/proteger.php';

if (!isset($_GET['id_puesto']) || !esId($_GET['id_puesto'])) {
    header('Location: ../vistas/dashboard.php');
    exit();
}

$id_puesto = $_GET['id_puesto'];

// Miramos el puesto, su sala (para volver a ella) y si tiene una reserva en curso
try {
    $sql = "SELECT p.codigo, p.estado, p.operativo, s.id_sala, s.tipo, " . SQL_COLUMNAS_RESERVA . "
            FROM puestos p
            JOIN modulos m ON p.id_modulo = m.id_modulo
            JOIN salas s ON m.id_sala = s.id_sala
            WHERE p.id_puesto = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->execute([$id_puesto]);
    $puesto = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al buscar el puesto: " . $e->getMessage();
    die();
}

// Si no existe o no está en ningún módulo (está en el almacén), volvemos al panel
if (!$puesto) {
    $_SESSION['error'] = 'Ese puesto no existe o no está en ninguna sala.';
    header('Location: ../vistas/dashboard.php');
    exit();
}

// Decidimos a dónde volver: ocupados.php manda &desde=ocupados, si no volvemos a la sala
if (isset($_GET['desde']) && $_GET['desde'] == 'ocupados') {
    $volver = '../vistas/ocupados.php';
} else {
    $volver = '../vistas/sala.php?tipo=' . $puesto['tipo'] . '&id_sala=' . $puesto['id_sala'];
}

// Solo los gamemasters ocupan y liberan puestos
permitirRoles(['gamemaster'], $mi_rol, $volver);

if ($puesto['operativo'] == 'averiat') {
    $_SESSION['error'] = 'El puesto ' . $puesto['codigo'] . ' está averiado y fuera de producción.';
    header('Location: ' . $volver);
    exit();
}

if ($puesto['estado'] == 'lliure' && !empty($puesto['reserva_ahora'])) {
    $_SESSION['error'] = 'El puesto ' . $puesto['codigo'] . ' está ocupado por una reserva de ' . $puesto['reserva_ahora'] . '.';
    header('Location: ' . $volver);
    exit();
}

// Si el puesto está ocupado, solo puede liberarlo el gamemaster que lo ocupó
if ($puesto['estado'] == 'ocupat') {
    try {
        $stmt = $conexion->prepare("SELECT id_usuario FROM ocupaciones WHERE id_puesto = ? AND fecha_fin IS NULL");
        $stmt->execute([$id_puesto]);
        $ocupacion = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        echo "Error al comprobar la ocupación: " . $e->getMessage();
        die();
    }

    if ($ocupacion && $ocupacion['id_usuario'] != $mi_id) {
        $_SESSION['error'] = 'Acceso denegado: solo el gamemaster que ocupó este puesto puede liberarlo.';
        header('Location: ' . $volver);
        exit();
    }
}

// Cambiamos dos tablas (puestos y ocupaciones) que tienen que ir a la par,
// así que usamos una transacción: o se hacen los dos cambios o ninguno
try {
    $conexion->beginTransaction();

    if ($puesto['estado'] == 'lliure') {
        // Ocupar: con "AND estado = 'lliure'", si dos gamemasters pulsan el mismo puesto
        // a la vez solo el primero lo cambia; al segundo rowCount() le devuelve 0
        $stmt1 = $conexion->prepare("UPDATE puestos SET estado = 'ocupat' WHERE id_puesto = ? AND estado = 'lliure' AND operativo = 'operatiu'");
        $stmt1->execute([$id_puesto]);

        if ($stmt1->rowCount() === 1) {
            $stmt2 = $conexion->prepare("INSERT INTO ocupaciones (id_puesto, id_usuario, fecha_inicio) VALUES (?, ?, NOW())");
            $stmt2->execute([$id_puesto, $mi_id]);
        } else {
            $conexion->rollBack();
            $_SESSION['error'] = 'Este puesto lo acaba de ocupar otro gamemaster.';
            header('Location: ' . $volver);
            exit();
        }
    } else {
        // Liberar: cerramos su ocupación abierta y el puesto vuelve a libre
        $stmt1 = $conexion->prepare("UPDATE ocupaciones SET fecha_fin = NOW() WHERE id_puesto = ? AND fecha_fin IS NULL");
        $stmt1->execute([$id_puesto]);

        $stmt2 = $conexion->prepare("UPDATE puestos SET estado = 'lliure' WHERE id_puesto = ?");
        $stmt2->execute([$id_puesto]);
    }

    $conexion->commit();
} catch (PDOException $e) {
    $conexion->rollBack();
    echo "Error al cambiar el estado del puesto: " . $e->getMessage();
    die();
}

// Volvemos a la vista: así, al recargar, no se cambia el estado otra vez
header('Location: ' . $volver);
exit();
?>

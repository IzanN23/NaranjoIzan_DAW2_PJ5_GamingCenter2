<?php
// PROCESO: OCUPAR O LIBERAR EN BLOQUE LOS PUESTOS DE UNA SALA

session_start();

if (!isset($_SESSION['usuario'])) {
    header('Location: ../vistas/login.php');
    exit();
}

require_once '../bd/conexion.php';

$id_sala = isset($_POST['id_sala']) && is_string($_POST['id_sala']) && ctype_digit($_POST['id_sala'])
    ? (int) $_POST['id_sala']
    : 0;
$accion = isset($_POST['accion']) ? $_POST['accion'] : '';
$volver = '../vistas/dashboard.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST' || $id_sala < 1 || !in_array($accion, ['ocupar', 'liberar'], true)) {
    $_SESSION['error'] = 'La acción o la sala indicadas no son válidas.';
    header('Location: ' . $volver);
    exit();
}

if (!isset($_POST['token'], $_SESSION['token']) || !is_string($_POST['token']) ||
    !is_string($_SESSION['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
    $_SESSION['error'] = 'La solicitud no es válida. Vuelve a intentarlo.';
    header('Location: ' . $volver);
    exit();
}

$mi_id = $_SESSION['usuario'];

try {
    $stmt = $conexion->prepare("SELECT rol FROM usuarios WHERE id_usuario = ?");
    $stmt->execute([$mi_id]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo 'No se ha podido comprobar el permiso para gestionar la sala.';
    die();
}

if (!$usuario || $usuario['rol'] != 'gamemaster') {
    $_SESSION['error'] = 'Solo un gamemaster puede ocupar o liberar puestos de una sala.';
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
    header('Location: ../vistas/dashboard.php');
    exit();
}

$volver = '../vistas/sala.php?tipo=' . urlencode($sala['tipo']) . '&id_sala=' . $id_sala;

try {
    $conexion->beginTransaction();

    $stmt = $conexion->prepare("SELECT id_modulo, estado FROM modulos WHERE id_sala = ? ORDER BY id_modulo FOR UPDATE");
    $stmt->execute([$id_sala]);
    $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($modulos)) {
        $conexion->rollBack();
        $_SESSION['error'] = 'La sala no tiene puestos para gestionar.';
        header('Location: ' . $volver);
        exit();
    }

    $total = 0;

    if ($accion == 'ocupar') {
        $stmt_actualizar = $conexion->prepare(
            "UPDATE modulos SET estado = 'ocupat' WHERE id_modulo = ? AND estado = 'lliure'"
        );
        $stmt_historial = $conexion->prepare(
            "INSERT INTO ocupaciones (id_modulo, id_usuario, fecha_inicio) VALUES (?, ?, NOW())"
        );

        foreach ($modulos as $modulo) {
            if ($modulo['estado'] == 'lliure') {
                $stmt_actualizar->execute([$modulo['id_modulo']]);
                if ($stmt_actualizar->rowCount() != 1) {
                    throw new RuntimeException('No se pudo ocupar uno de los puestos.');
                }
                $stmt_historial->execute([$modulo['id_modulo'], $mi_id]);
                $total++;
            }
        }
    } else {
        $stmt_propios = $conexion->prepare(
            "SELECT ocupaciones.id_ocupacion
             FROM ocupaciones
             WHERE ocupaciones.id_modulo = ? AND ocupaciones.id_usuario = ?
               AND ocupaciones.fecha_fin IS NULL
             ORDER BY ocupaciones.id_ocupacion DESC
             LIMIT 1 FOR UPDATE"
        );
        $stmt_cerrar = $conexion->prepare(
            "UPDATE ocupaciones SET fecha_fin = NOW()
             WHERE id_ocupacion = ? AND fecha_fin IS NULL"
        );
        $stmt_liberar = $conexion->prepare(
            "UPDATE modulos SET estado = 'lliure' WHERE id_modulo = ? AND estado = 'ocupat'"
        );

        foreach ($modulos as $modulo) {
            if ($modulo['estado'] == 'ocupat') {
                $stmt_propios->execute([$modulo['id_modulo'], $mi_id]);
                $ocupacion = $stmt_propios->fetch(PDO::FETCH_ASSOC);
                if ($ocupacion) {
                    $stmt_cerrar->execute([$ocupacion['id_ocupacion']]);
                    $stmt_liberar->execute([$modulo['id_modulo']]);
                    if ($stmt_liberar->rowCount() != 1) {
                        throw new RuntimeException('No se pudo liberar uno de los puestos.');
                    }
                    $total++;
                }
            }
        }
    }

    $conexion->commit();
} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    echo 'No se ha podido cambiar el estado de los puestos. Inténtalo de nuevo más tarde.';
    die();
} catch (RuntimeException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    $_SESSION['error'] = 'No se ha podido completar la acción. No se modificó ningún puesto.';
    header('Location: ' . $volver);
    exit();
}

if ($total == 0) {
    $_SESSION['error'] = $accion == 'ocupar'
        ? 'No hay puestos libres para ocupar en esta sala.'
        : 'No tienes puestos ocupados en esta sala para liberar.';
} elseif ($accion == 'ocupar') {
    $_SESSION['exito'] = 'Se han ocupado ' . $total . ' puestos libres. Los puestos ocupados por otros gamemasters no se han modificado.';
} else {
    $_SESSION['exito'] = 'Se han liberado ' . $total . ' puestos que estaban a tu nombre.';
}

header('Location: ' . $volver);
exit();
?>

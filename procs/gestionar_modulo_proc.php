<?php
// PROCESO: RENOMBRAR, AÑADIR O ELIMINAR UN PUESTO DE UNA SALA

session_start();

if (!isset($_SESSION['usuario'])) {
    header('Location: ../vistas/login.php');
    exit();
}

require_once '../bd/conexion.php';

$id_sala = isset($_POST['id_sala']) && is_string($_POST['id_sala']) && ctype_digit($_POST['id_sala'])
    ? (int) $_POST['id_sala']
    : 0;
$volver = '../vistas/dashboard.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST' || $id_sala < 1) {
    $_SESSION['error'] = 'La sala indicada no es válida.';
    header('Location: ' . $volver);
    exit();
}

if (!isset($_POST['token'], $_SESSION['token']) || !is_string($_POST['token']) ||
    !is_string($_SESSION['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
    $_SESSION['error'] = 'La solicitud no es válida. Vuelve a intentarlo.';
    header('Location: ' . $volver);
    exit();
}

try {
    $stmt = $conexion->prepare("SELECT rol FROM usuarios WHERE id_usuario = ?");
    $stmt->execute([$_SESSION['usuario']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo 'No se ha podido comprobar el permiso para modificar los puestos.';
    die();
}

if (!$usuario || $usuario['rol'] != 'gamemaster') {
    $_SESSION['error'] = 'Solo un gamemaster puede gestionar los puestos de una sala.';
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

$accion = isset($_POST['accion']) ? $_POST['accion'] : '';
$nombre = isset($_POST['nombre']) && is_string($_POST['nombre']) ? trim($_POST['nombre']) : '';
$tipos = ['solo', 'duo', 'squad', 'party'];

try {
    if ($accion == 'anadir') {
        $tipo = isset($_POST['tipo']) && is_string($_POST['tipo']) ? $_POST['tipo'] : '';

        if (!preg_match('/^.{1,50}$/us', $nombre) || !in_array($tipo, $tipos, true)) {
            $_SESSION['error'] = 'Indica un nombre válido (máximo 50 caracteres) y un tipo de puesto.';
        } else {
            $stmt = $conexion->prepare("SELECT id_modulo FROM modulos WHERE id_sala = ? AND nombre = ?");
            $stmt->execute([$id_sala, $nombre]);
            if ($stmt->fetch(PDO::FETCH_ASSOC)) {
                $_SESSION['error'] = 'Ya existe un puesto con ese nombre en la sala.';
            } else {
                $stmt = $conexion->prepare(
                    "INSERT INTO modulos (id_sala, nombre, tipo, capacidad, estado)
                     VALUES (?, ?, ?, 1, 'lliure')"
                );
                $stmt->execute([$id_sala, $nombre, $tipo]);
                $_SESSION['exito'] = 'Puesto añadido a la sala.';
            }
        }
    } elseif ($accion == 'renombrar') {
        $id_modulo = isset($_POST['id_modulo']) && is_string($_POST['id_modulo']) && ctype_digit($_POST['id_modulo'])
            ? (int) $_POST['id_modulo']
            : 0;

        if ($id_modulo < 1 || !preg_match('/^.{1,50}$/us', $nombre)) {
            $_SESSION['error'] = 'El nombre del puesto no es válido.';
        } else {
            $stmt = $conexion->prepare("SELECT id_modulo FROM modulos WHERE id_modulo = ? AND id_sala = ?");
            $stmt->execute([$id_modulo, $id_sala]);
            if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                $_SESSION['error'] = 'El puesto indicado no existe en esta sala.';
            } else {
                $stmt = $conexion->prepare(
                    "SELECT id_modulo FROM modulos
                     WHERE id_sala = ? AND nombre = ? AND id_modulo != ?"
                );
                $stmt->execute([$id_sala, $nombre, $id_modulo]);
                if ($stmt->fetch(PDO::FETCH_ASSOC)) {
                    $_SESSION['error'] = 'Ya existe un puesto con ese nombre en la sala.';
                } else {
                    $stmt = $conexion->prepare("UPDATE modulos SET nombre = ? WHERE id_modulo = ? AND id_sala = ?");
                    $stmt->execute([$nombre, $id_modulo, $id_sala]);
                    $_SESSION['exito'] = 'Nombre del puesto actualizado.';
                }
            }
        }
    } elseif ($accion == 'eliminar') {
        $id_modulo = isset($_POST['id_modulo']) && is_string($_POST['id_modulo']) && ctype_digit($_POST['id_modulo'])
            ? (int) $_POST['id_modulo']
            : 0;

        $conexion->beginTransaction();
        $stmt = $conexion->prepare("SELECT estado FROM modulos WHERE id_modulo = ? AND id_sala = ? FOR UPDATE");
        $stmt->execute([$id_modulo, $id_sala]);
        $modulo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$modulo || $modulo['estado'] != 'lliure') {
            $conexion->rollBack();
            $_SESSION['error'] = 'Solo se pueden eliminar puestos existentes y libres.';
        } else {
            $stmt = $conexion->prepare("SELECT id_ocupacion FROM ocupaciones WHERE id_modulo = ? LIMIT 1");
            $stmt->execute([$id_modulo]);
            if ($stmt->fetch(PDO::FETCH_ASSOC)) {
                $conexion->rollBack();
                $_SESSION['error'] = 'No se puede eliminar un puesto que ya aparece en el historial.';
            } else {
                $stmt = $conexion->prepare("DELETE FROM modulos WHERE id_modulo = ? AND id_sala = ?");
                $stmt->execute([$id_modulo, $id_sala]);
                $conexion->commit();
                $_SESSION['exito'] = 'Puesto eliminado de la sala.';
            }
        }
    } else {
        $_SESSION['error'] = 'La acción solicitada no es válida.';
    }
} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    echo 'No se ha podido actualizar la sala. Inténtalo de nuevo más tarde.';
    die();
}

header('Location: ' . $volver);
exit();
?>

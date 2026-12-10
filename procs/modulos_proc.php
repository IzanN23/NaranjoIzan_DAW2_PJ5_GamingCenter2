<?php
// PROCESO: CREAR, EDITAR Y ELIMINAR MÓDULOS (solo admin)

require_once '../includes/proteger.php';

$volver = '../vistas/gestion_modulos.php';

comprobarPost($volver);
permitirRoles(['admin'], $mi_rol, '../vistas/dashboard.php');

$accion = $_POST['accion'] ?? '';
$id_modulo = $_POST['id_modulo'] ?? '';

// ---------------------------------------------------------------------
// ELIMINAR: sus puestos vuelven al almacén (no se borran del inventario)
// ---------------------------------------------------------------------
if ($accion == 'eliminar') {
    try {
        $stmt = $conexion->prepare("SELECT m.nombre, s.nombre AS sala FROM modulos m JOIN salas s ON m.id_sala = s.id_sala WHERE m.id_modulo = ?");
        $stmt->execute([$id_modulo]);
        $modulo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$modulo) {
            $_SESSION['error'] = 'Ese módulo no existe.';
            header('Location: ' . $volver);
            exit();
        }

        // No se puede vaciar un módulo con gente jugando
        $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM puestos WHERE id_modulo = ? AND estado = 'ocupat'");
        $stmt->execute([$id_modulo]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fila['total'] > 0) {
            $_SESSION['error'] = 'El módulo tiene puestos ocupados ahora mismo. Libéralos antes de eliminarlo.';
            header('Location: ' . $volver);
            exit();
        }

        // Ni con reservas pendientes (de hoy en adelante): esos clientes se quedarían sin puesto
        $sql = "SELECT COUNT(*) AS total FROM reservas r
                JOIN puestos p ON r.id_puesto = p.id_puesto
                WHERE p.id_modulo = ? AND r.estado = 'activa' AND r.fecha >= CURDATE()";
        $stmt = $conexion->prepare($sql);
        $stmt->execute([$id_modulo]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fila['total'] > 0) {
            $_SESSION['error'] = 'El módulo tiene reservas pendientes. Cancélalas antes de eliminarlo.';
            header('Location: ' . $volver);
            exit();
        }

        // Primero "soltamos" los puestos (hijos) y después borramos el módulo (padre)
        $conexion->beginTransaction();

        $stmt = $conexion->prepare("UPDATE puestos SET id_modulo = NULL WHERE id_modulo = ?");
        $stmt->execute([$id_modulo]);
        $devueltos = $stmt->rowCount();

        $stmt = $conexion->prepare("DELETE FROM modulos WHERE id_modulo = ?");
        $stmt->execute([$id_modulo]);

        registrarHistorial($conexion, $mi_id, 'modulo', 'Módulo eliminado: ' . $modulo['nombre'] . ' (' . $modulo['sala'] . '). ' . $devueltos . ' puestos vuelven al almacén');

        $conexion->commit();
        $_SESSION['exito'] = 'Módulo eliminado. ' . textoCantidad($devueltos, 'puesto ha vuelto', 'puestos han vuelto') . ' al almacén.';
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo 'No se ha podido eliminar el módulo: ' . $e->getMessage();
        die();
    }

    header('Location: ' . $volver);
    exit();
}

// ---------------------------------------------------------------------
// CREAR y EDITAR
// ---------------------------------------------------------------------
if ($accion != 'crear' && $accion != 'editar') {
    $_SESSION['error'] = 'La acción solicitada no es válida.';
    header('Location: ' . $volver);
    exit();
}

if ($accion == 'editar') {
    $volver = '../vistas/gestion_modulos.php?editar=' . urlencode($id_modulo);
}

$id_sala = $_POST['id_sala'] ?? '';
$nombre = trim($_POST['nombre'] ?? '');
$tipo = $_POST['tipo'] ?? '';
$capacidad = $_POST['capacidad'] ?? '';

$error = '';
if (!esId($id_sala)) {
    $error = 'Elige la sala del módulo.';
} elseif ($nombre == '' || mb_strlen($nombre) > 50) {
    $error = 'Escribe un nombre de módulo (máximo 50 caracteres).';
} elseif (!array_key_exists($tipo, NOMBRES_TIPO_MODULO)) {
    $error = 'El tipo de módulo no es válido.';
} elseif (!esId($capacidad) || $capacidad > 10) {
    $error = 'La capacidad tiene que ser un número entre 1 y 10.';
} elseif ($accion == 'editar' && !esId($id_modulo)) {
    $error = 'El módulo indicado no es válido.';
}

if ($error != '') {
    $_SESSION['error'] = $error;
    header('Location: ' . $volver);
    exit();
}

try {
    $stmt = $conexion->prepare("SELECT nombre FROM salas WHERE id_sala = ?");
    $stmt->execute([$id_sala]);
    $sala = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$sala) {
        $_SESSION['error'] = 'La sala elegida no existe.';
        header('Location: ' . $volver);
        exit();
    }

    // En una misma sala no puede haber dos módulos con el mismo nombre
    if ($accion == 'crear') {
        $stmt = $conexion->prepare("SELECT id_modulo FROM modulos WHERE id_sala = ? AND nombre = ?");
        $stmt->execute([$id_sala, $nombre]);
    } else {
        $stmt = $conexion->prepare("SELECT id_modulo FROM modulos WHERE id_sala = ? AND nombre = ? AND id_modulo != ?");
        $stmt->execute([$id_sala, $nombre, $id_modulo]);
    }
    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION['error'] = 'Ya hay un módulo con ese nombre en ' . $sala['nombre'] . '.';
        header('Location: ' . $volver);
        exit();
    }

    if ($accion == 'crear') {
        $conexion->beginTransaction();
        $stmt = $conexion->prepare("INSERT INTO modulos (id_sala, nombre, tipo, capacidad) VALUES (?, ?, ?, ?)");
        $stmt->execute([$id_sala, $nombre, $tipo, $capacidad]);
        registrarHistorial($conexion, $mi_id, 'modulo', 'Módulo creado: ' . $nombre . ' (' . $sala['nombre'] . ', capacidad ' . $capacidad . ')');
        $conexion->commit();
        $_SESSION['exito'] = 'Módulo creado. Ahora añade sus puestos desde el Inventario.';
    } else {
        // La capacidad no puede quedar por debajo de los puestos que ya tiene dentro
        $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM puestos WHERE id_modulo = ?");
        $stmt->execute([$id_modulo]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($capacidad < $fila['total']) {
            $_SESSION['error'] = 'El módulo ya tiene ' . $fila['total'] . ' puestos: la capacidad no puede ser menor.';
            header('Location: ' . $volver);
            exit();
        }

        $conexion->beginTransaction();
        $stmt = $conexion->prepare("UPDATE modulos SET id_sala = ?, nombre = ?, tipo = ?, capacidad = ? WHERE id_modulo = ?");
        $stmt->execute([$id_sala, $nombre, $tipo, $capacidad, $id_modulo]);
        registrarHistorial($conexion, $mi_id, 'modulo', 'Módulo modificado: ' . $nombre . ' (' . $sala['nombre'] . ', capacidad ' . $capacidad . ')');
        $conexion->commit();
        $_SESSION['exito'] = 'Módulo actualizado.';
        $volver = '../vistas/gestion_modulos.php';
    }
} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    echo 'No se ha podido guardar el módulo: ' . $e->getMessage();
    die();
}

header('Location: ' . $volver);
exit();
?>

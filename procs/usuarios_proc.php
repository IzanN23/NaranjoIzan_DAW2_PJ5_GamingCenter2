<?php
// PROCESO: CREAR, EDITAR Y ELIMINAR USUARIOS (solo admin)
// Recibe por POST el campo "accion" (crear, editar o eliminar) desde vistas/usuarios.php.

require_once '../includes/proteger.php';

$volver = '../vistas/usuarios.php';

comprobarPost($volver);
permitirRoles(['admin'], $mi_rol, '../vistas/dashboard.php');

$accion = $_POST['accion'] ?? '';
$id_usuario = $_POST['id_usuario'] ?? '';

// ---------------------------------------------------------------------
// ELIMINAR: borrado definitivo (los usuarios no se deshabilitan)
// ---------------------------------------------------------------------
if ($accion == 'eliminar') {
    if (!esId($id_usuario)) {
        $_SESSION['error'] = 'El usuario indicado no es válido.';
        header('Location: ' . $volver);
        exit();
    }

    // Un admin no se puede borrar a sí mismo (se quedaría fuera de la aplicación)
    if ($id_usuario == $mi_id) {
        $_SESSION['error'] = 'No puedes eliminar tu propia cuenta.';
        header('Location: ' . $volver);
        exit();
    }

    try {
        $stmt = $conexion->prepare("SELECT username, rol FROM usuarios WHERE id_usuario = ?");
        $stmt->execute([$id_usuario]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario) {
            $_SESSION['error'] = 'Ese usuario ya no existe.';
            header('Location: ' . $volver);
            exit();
        }

        // Si tiene puestos ocupados ahora mismo, primero hay que liberarlos
        $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM ocupaciones WHERE id_usuario = ? AND fecha_fin IS NULL");
        $stmt->execute([$id_usuario]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($fila['total'] > 0) {
            $_SESSION['error'] = 'No se puede eliminar a ' . $usuario['username'] . ': tiene puestos ocupados ahora mismo.';
            header('Location: ' . $volver);
            exit();
        }

        // Varias tablas apuntan al usuario con una clave foránea. Como en los apuntes:
        // primero los "hijos" y después el padre, todo dentro de una transacción.
        // No borramos su historial: lo dejamos sin autor (NULL) para no perder la información
        $conexion->beginTransaction();

        $stmt = $conexion->prepare("UPDATE ocupaciones SET id_usuario = NULL WHERE id_usuario = ?");
        $stmt->execute([$id_usuario]);

        $stmt = $conexion->prepare("UPDATE reservas SET id_usuario = NULL WHERE id_usuario = ?");
        $stmt->execute([$id_usuario]);

        $stmt = $conexion->prepare("UPDATE historial SET id_usuario = NULL WHERE id_usuario = ?");
        $stmt->execute([$id_usuario]);

        $stmt = $conexion->prepare("DELETE FROM usuarios WHERE id_usuario = ?");
        $stmt->execute([$id_usuario]);

        registrarHistorial($conexion, $mi_id, 'usuario', 'Usuario eliminado: ' . $usuario['username'] . ' (' . $usuario['rol'] . ')');

        $conexion->commit();
        $_SESSION['exito'] = 'Usuario ' . $usuario['username'] . ' eliminado definitivamente.';
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo 'No se ha podido eliminar el usuario: ' . $e->getMessage();
        die();
    }

    header('Location: ' . $volver);
    exit();
}

// ---------------------------------------------------------------------
// CREAR y EDITAR: comparten la validación de los campos
// ---------------------------------------------------------------------
if ($accion != 'crear' && $accion != 'editar') {
    $_SESSION['error'] = 'La acción solicitada no es válida.';
    header('Location: ' . $volver);
    exit();
}

$username = trim($_POST['username'] ?? '');
$nombre = trim($_POST['nom_real'] ?? '');
$apellido = trim($_POST['cognom_real'] ?? '');
$rol = $_POST['rol'] ?? '';
// La contraseña no se recorta ni se limpia: tiene que llegar tal cual para el hash
$password = $_POST['password'] ?? '';

// Si estamos editando, si falla volvemos al mismo formulario de edición
if ($accion == 'editar') {
    $volver = '../vistas/usuarios.php?editar=' . urlencode($id_usuario);
}

// Validaciones en el servidor (las de JavaScript se pueden saltar)
$error = '';
if ($username == '' || $nombre == '' || $apellido == '') {
    $error = 'Tienes que rellenar usuario, nombre y apellido.';
} elseif (!preg_match('/^[a-zA-Z0-9]{3,30}$/', $username)) {
    $error = 'El usuario solo puede tener letras y números (de 3 a 30).';
} elseif (mb_strlen($nombre) > 50 || mb_strlen($apellido) > 80) {
    $error = 'El nombre admite hasta 50 caracteres y el apellido hasta 80.';
} elseif (!array_key_exists($rol, NOMBRES_ROL)) {
    $error = 'El rol elegido no existe.';
} elseif ($accion == 'crear' && strlen($password) < 4) {
    $error = 'La contraseña debe tener al menos 4 caracteres.';
} elseif ($accion == 'editar' && $password != '' && strlen($password) < 4) {
    $error = 'La nueva contraseña debe tener al menos 4 caracteres.';
} elseif ($accion == 'editar' && !esId($id_usuario)) {
    $error = 'El usuario indicado no es válido.';
} elseif ($accion == 'editar' && $id_usuario == $mi_id && $rol != 'admin') {
    // Si el admin se quita a sí mismo el rol, nadie podría volver a gestionar usuarios
    $error = 'No puedes quitarte a ti mismo el rol de administrador.';
}

if ($error != '') {
    $_SESSION['error'] = $error;
    header('Location: ' . $volver);
    exit();
}

try {
    // El nombre de usuario es único: buscamos si otro (que no sea él mismo) ya lo usa
    if ($accion == 'crear') {
        $stmt = $conexion->prepare("SELECT id_usuario FROM usuarios WHERE username = ?");
        $stmt->execute([$username]);
    } else {
        $stmt = $conexion->prepare("SELECT id_usuario FROM usuarios WHERE username = ? AND id_usuario != ?");
        $stmt->execute([$username, $id_usuario]);
    }

    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION['error'] = 'Ese nombre de usuario ya existe. Elige otro.';
        header('Location: ' . $volver);
        exit();
    }

    if ($accion == 'crear') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conexion->prepare("INSERT INTO usuarios (username, password, nom_real, cognom_real, rol) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$username, $hash, $nombre, $apellido, $rol]);

        registrarHistorial($conexion, $mi_id, 'usuario', 'Alta del usuario ' . $username . ' (' . $rol . ')');
        $_SESSION['exito'] = 'Usuario ' . $username . ' creado correctamente.';
    } else {
        // Si escribe una contraseña nueva la cambiamos; si la deja vacía, se queda la de antes
        if ($password != '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conexion->prepare("UPDATE usuarios SET username = ?, nom_real = ?, cognom_real = ?, rol = ?, password = ? WHERE id_usuario = ?");
            $stmt->execute([$username, $nombre, $apellido, $rol, $hash, $id_usuario]);
        } else {
            $stmt = $conexion->prepare("UPDATE usuarios SET username = ?, nom_real = ?, cognom_real = ?, rol = ? WHERE id_usuario = ?");
            $stmt->execute([$username, $nombre, $apellido, $rol, $id_usuario]);
        }

        registrarHistorial($conexion, $mi_id, 'usuario', 'Datos modificados del usuario ' . $username . ' (' . $rol . ')');
        $_SESSION['exito'] = 'Usuario ' . $username . ' actualizado.';
        $volver = '../vistas/usuarios.php';
    }
} catch (PDOException $e) {
    echo 'No se ha podido guardar el usuario: ' . $e->getMessage();
    die();
}

header('Location: ' . $volver);
exit();
?>

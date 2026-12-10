<?php
// PROCESO: CREAR, EDITAR Y ELIMINAR SALAS (solo admin)
// La imagen se sube con $_FILES y move_uploaded_file a img/salas/ y en la BD solo guardamos su nombre.

require_once '../includes/proteger.php';

$volver = '../vistas/gestion_salas.php';
$carpeta_imagenes = '../img/salas/';

comprobarPost($volver);
permitirRoles(['admin'], $mi_rol, '../vistas/dashboard.php');

$accion = $_POST['accion'] ?? '';
$id_sala = $_POST['id_sala'] ?? '';


// Valida y mueve la imagen subida. Devuelve el nombre nuevo del fichero, o un texto
// que empieza por "ERROR:" si algo falla (así sabemos qué mensaje enseñar)
function subirImagenSala($fichero, $carpeta) {
    $error = $fichero['error'];

    if ($error != UPLOAD_ERR_OK) {
        switch ($error) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'ERROR: La imagen supera el tamaño máximo (2 MB).';
            case UPLOAD_ERR_PARTIAL:
                return 'ERROR: La imagen no se subió completa.';
            case UPLOAD_ERR_NO_FILE:
                return 'ERROR: No se ha seleccionado ninguna imagen.';
            default:
                return 'ERROR: No se ha podido subir la imagen.';
        }
    }

    // Comprobamos el tamaño también aquí: MAX_FILE_SIZE del formulario se puede cambiar
    if ($fichero['size'] > 2 * 1024 * 1024) {
        return 'ERROR: La imagen supera el tamaño máximo (2 MB).';
    }

    // Extensión: lo que hay después del último punto, en minúsculas
    $extension = strtolower(pathinfo($fichero['name'], PATHINFO_EXTENSION));
    $permitidas = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($extension, $permitidas)) {
        return 'ERROR: Solo se permiten imágenes jpg, png o webp.';
    }

    // ['type'] lo manda el navegador y se puede falsificar: getimagesize mira el contenido real
    if (getimagesize($fichero['tmp_name']) === false) {
        return 'ERROR: El fichero no es una imagen válida.';
    }

    // Nombre único para no pisar otras imágenes (y sin usar el nombre que puso el usuario)
    $nombre_nuevo = 'sala_' . uniqid() . '.' . $extension;

    if (!move_uploaded_file($fichero['tmp_name'], $carpeta . $nombre_nuevo)) {
        return 'ERROR: No se ha podido guardar la imagen en el servidor.';
    }

    return $nombre_nuevo;
}

// Borra el fichero de la imagen si ninguna otra sala la está usando
function borrarImagenSala($conexion, $imagen, $id_sala, $carpeta) {
    if (empty($imagen)) {
        return;
    }
    $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM salas WHERE imagen = ? AND id_sala != ?");
    $stmt->execute([$imagen, $id_sala]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);

    // basename() se queda solo con el nombre del fichero: así nunca borramos nada fuera de img/salas/
    $ruta = $carpeta . basename($imagen);
    if ($fila['total'] == 0 && file_exists($ruta)) {
        unlink($ruta);
    }
}


// ---------------------------------------------------------------------
// ELIMINAR: solo salas sin módulos (primero se vacían desde Módulos)
// ---------------------------------------------------------------------
if ($accion == 'eliminar') {
    try {
        $stmt = $conexion->prepare("SELECT nombre, imagen FROM salas WHERE id_sala = ?");
        $stmt->execute([$id_sala]);
        $sala = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sala) {
            $_SESSION['error'] = 'Esa sala no existe.';
            header('Location: ' . $volver);
            exit();
        }

        $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM modulos WHERE id_sala = ?");
        $stmt->execute([$id_sala]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($fila['total'] > 0) {
            $_SESSION['error'] = 'La sala ' . $sala['nombre'] . ' todavía tiene módulos. Elimínalos primero.';
            header('Location: ' . $volver);
            exit();
        }

        $conexion->beginTransaction();
        $stmt = $conexion->prepare("DELETE FROM salas WHERE id_sala = ?");
        $stmt->execute([$id_sala]);
        registrarHistorial($conexion, $mi_id, 'sala', 'Sala eliminada: ' . $sala['nombre']);
        $conexion->commit();

        // El fichero lo borramos después del commit: si la BD fallara, la imagen seguiría ahí
        borrarImagenSala($conexion, $sala['imagen'], $id_sala, $carpeta_imagenes);
        $_SESSION['exito'] = 'Sala ' . $sala['nombre'] . ' eliminada.';
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo 'No se ha podido eliminar la sala: ' . $e->getMessage();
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
    $volver = '../vistas/gestion_salas.php?editar=' . urlencode($id_sala);
}

$nombre = trim($_POST['nombre'] ?? '');
$tipo = $_POST['tipo'] ?? '';

$error = '';
if ($nombre == '' || mb_strlen($nombre) > 50) {
    $error = 'Escribe un nombre de sala (máximo 50 caracteres).';
} elseif (!array_key_exists($tipo, NOMBRES_TIPO_SALA)) {
    $error = 'El tipo de sala no es válido.';
} elseif ($accion == 'editar' && !esId($id_sala)) {
    $error = 'La sala indicada no es válida.';
}

if ($error != '') {
    $_SESSION['error'] = $error;
    header('Location: ' . $volver);
    exit();
}

try {
    // Nombre único: miramos que no lo tenga otra sala
    if ($accion == 'crear') {
        $stmt = $conexion->prepare("SELECT id_sala FROM salas WHERE nombre = ?");
        $stmt->execute([$nombre]);
    } else {
        $stmt = $conexion->prepare("SELECT id_sala FROM salas WHERE nombre = ? AND id_sala != ?");
        $stmt->execute([$nombre, $id_sala]);
    }
    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION['error'] = 'Ya existe una sala con ese nombre.';
        header('Location: ' . $volver);
        exit();
    }

    if ($accion == 'crear') {
        // Al crear, la imagen es obligatoria
        $imagen = subirImagenSala($_FILES['imagen'] ?? ['error' => UPLOAD_ERR_NO_FILE], $carpeta_imagenes);
        if (str_starts_with($imagen, 'ERROR:')) {
            $_SESSION['error'] = substr($imagen, 7);
            header('Location: ' . $volver);
            exit();
        }

        $conexion->beginTransaction();
        $stmt = $conexion->prepare("INSERT INTO salas (nombre, tipo, imagen) VALUES (?, ?, ?)");
        $stmt->execute([$nombre, $tipo, $imagen]);
        registrarHistorial($conexion, $mi_id, 'sala', 'Sala creada: ' . $nombre);
        $conexion->commit();

        $_SESSION['exito'] = 'Sala ' . $nombre . ' creada. Ahora puedes añadirle módulos.';
    } else {
        $stmt = $conexion->prepare("SELECT imagen FROM salas WHERE id_sala = ?");
        $stmt->execute([$id_sala]);
        $sala = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sala) {
            $_SESSION['error'] = 'Esa sala no existe.';
            header('Location: ../vistas/gestion_salas.php');
            exit();
        }

        // Al editar, la imagen es opcional: si no se elige ninguna, se queda la actual
        $imagen = $sala['imagen'];
        $cambia_imagen = isset($_FILES['imagen']) && $_FILES['imagen']['error'] != UPLOAD_ERR_NO_FILE;

        if ($cambia_imagen) {
            $imagen = subirImagenSala($_FILES['imagen'], $carpeta_imagenes);
            if (str_starts_with($imagen, 'ERROR:')) {
                $_SESSION['error'] = substr($imagen, 7);
                header('Location: ' . $volver);
                exit();
            }
        }

        $conexion->beginTransaction();
        $stmt = $conexion->prepare("UPDATE salas SET nombre = ?, tipo = ?, imagen = ? WHERE id_sala = ?");
        $stmt->execute([$nombre, $tipo, $imagen, $id_sala]);
        if ($cambia_imagen) {
            registrarHistorial($conexion, $mi_id, 'sala', 'Sala ' . $nombre . ' modificada (imagen cambiada)');
        } else {
            registrarHistorial($conexion, $mi_id, 'sala', 'Sala ' . $nombre . ' modificada');
        }
        $conexion->commit();

        // La imagen vieja ya no hace falta (si no la usa otra sala)
        if ($cambia_imagen) {
            borrarImagenSala($conexion, $sala['imagen'], $id_sala, $carpeta_imagenes);
        }

        $_SESSION['exito'] = 'Sala ' . $nombre . ' actualizada.';
        $volver = '../vistas/gestion_salas.php';
    }
} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    echo 'No se ha podido guardar la sala: ' . $e->getMessage();
    die();
}

header('Location: ' . $volver);
exit();
?>

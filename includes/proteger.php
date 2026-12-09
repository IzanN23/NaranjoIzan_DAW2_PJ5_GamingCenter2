<?php
// PROTEGER PÁGINAS
// Lo incluyen con require_once todas las vistas y procesos privados, en la primera línea.
// Comprueba la sesión, carga el usuario desde la BD y deja preparadas $mi_id y $mi_rol.

session_start();

// Sin sesión no se entra
if (!isset($_SESSION['usuario'])) {
    header('Location: ../vistas/login.php');
    exit();
}

// Que el botón "Atrás" del navegador no enseñe páginas privadas desde la caché
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once '../bd/conexion.php';
require_once '../includes/funciones.php';

// El rol lo miramos en la BD en cada página y no solo en la sesión:
// si el admin cambia el rol de alguien o lo elimina, se nota al momento
try {
    $stmt = $conexion->prepare("SELECT id_usuario, nom_real, rol FROM usuarios WHERE id_usuario = ?");
    $stmt->execute([$_SESSION['usuario']]);
    $usuario_activo = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al comprobar el usuario.";
    die();
}

// Si el usuario ya no existe (lo han eliminado), cerramos su sesión
if (!$usuario_activo) {
    session_unset();
    session_destroy();
    header('Location: ../vistas/login.php');
    exit();
}

$mi_id = $usuario_activo['id_usuario'];
$mi_rol = $usuario_activo['rol'];
$_SESSION['rol'] = $mi_rol;
$_SESSION['nom_real'] = $usuario_activo['nom_real'];

// Token para los formularios POST: cada formulario lo manda en un campo oculto y el
// proceso comprueba que coincide con el de la sesión (así nadie puede lanzar acciones
// desde otra web aprovechando que tenemos la sesión abierta)
if (!isset($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

// Si el rol del usuario no está en la lista, lo devolvemos con un aviso
function permitirRoles($roles, $mi_rol, $volver) {
    if (!in_array($mi_rol, $roles)) {
        $_SESSION['error'] = 'No tienes permiso para hacer esto con tu rol.';
        header('Location: ' . $volver);
        exit();
    }
}

// Los procesos que modifican datos solo aceptan POST con el token correcto
function comprobarPost($volver) {
    if ($_SERVER['REQUEST_METHOD'] != 'POST' || !isset($_POST['token']) || !is_string($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        $_SESSION['error'] = 'La solicitud no es válida. Vuelve a intentarlo.';
        header('Location: ' . $volver);
        exit();
    }
}
?>

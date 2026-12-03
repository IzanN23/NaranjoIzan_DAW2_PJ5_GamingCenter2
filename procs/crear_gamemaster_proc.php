<?php
// PROCESO: CREAR UNA CUENTA DE GAMEMASTER

session_start();

if (!isset($_SESSION['usuario'])) {
    header('Location: ../vistas/login.php');
    exit();
}

require_once '../bd/conexion.php';

$volver = '../vistas/gamemaster.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST' || !isset($_POST['token'], $_SESSION['token']) ||
    !is_string($_POST['token']) || !is_string($_SESSION['token']) ||
    !hash_equals($_SESSION['token'], $_POST['token'])) {
    $_SESSION['error'] = 'La solicitud no es válida. Vuelve a intentarlo.';
    header('Location: ' . $volver);
    exit();
}

try {
    $stmt = $conexion->prepare("SELECT rol FROM usuarios WHERE id_usuario = ?");
    $stmt->execute([$_SESSION['usuario']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo 'No se ha podido comprobar el permiso para crear el gamemaster.';
    die();
}

if (!$usuario || $usuario['rol'] != 'admin') {
    $_SESSION['error'] = 'Solo el administrador puede crear gamemasters.';
    header('Location: ../vistas/dashboard.php');
    exit();
}

$username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
$nombre = isset($_POST['nom_real']) && is_string($_POST['nom_real']) ? trim($_POST['nom_real']) : '';
$apellido = isset($_POST['cognom_real']) && is_string($_POST['cognom_real']) ? trim($_POST['cognom_real']) : '';
$password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

if ($username == '' || $nombre == '' || $apellido == '' || trim($password) == '') {
    $_SESSION['error'] = 'Tienes que rellenar todos los campos.';
} elseif (!preg_match('/^[a-zA-Z0-9]{1,30}$/', $username)) {
    $_SESSION['error'] = 'El usuario solo puede tener letras y números (máximo 30).';
} elseif (!preg_match('/^.{1,50}$/us', $nombre) || !preg_match('/^.{1,80}$/us', $apellido)) {
    $_SESSION['error'] = 'El nombre admite hasta 50 caracteres y el apellido hasta 80.';
} elseif (!preg_match('/^.{4,255}$/us', $password)) {
    $_SESSION['error'] = 'La contraseña debe tener entre 4 y 255 caracteres.';
} else {
    try {
        $stmt = $conexion->prepare("SELECT id_usuario FROM usuarios WHERE username = ?");
        $stmt->execute([$username]);

        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['error'] = 'Ese nombre de usuario ya existe. Elige otro.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conexion->prepare(
                "INSERT INTO usuarios (username, password, nom_real, cognom_real, rol)
                 VALUES (?, ?, ?, ?, 'gamemaster')"
            );
            $stmt->execute([$username, $hash, $nombre, $apellido]);
            $_SESSION['exito'] = 'Gamemaster creado correctamente.';
        }
    } catch (PDOException $e) {
        if ($e->getCode() == '23000') {
            $_SESSION['error'] = 'Ese nombre de usuario ya existe. Elige otro.';
        } else {
            echo 'No se ha podido guardar el gamemaster. Inténtalo de nuevo más tarde.';
            die();
        }
    }
}

header('Location: ' . $volver);
exit();
?>

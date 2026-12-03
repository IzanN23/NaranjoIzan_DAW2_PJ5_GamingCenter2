<?php
// VISTA: GAMEMASTERS
// El admin puede consultar, filtrar y crear cuentas de gamemaster.

session_start();

if (!isset($_SESSION['usuario'])) {
    header('Location: login.php');
    exit();
}

require_once '../bd/conexion.php';

$filtro_nombre = isset($_GET['nombre']) && is_string($_GET['nombre']) ? trim($_GET['nombre']) : '';
$filtro_apellido = isset($_GET['apellido']) && is_string($_GET['apellido']) ? trim($_GET['apellido']) : '';
$orden = isset($_GET['orden']) && is_string($_GET['orden']) && $_GET['orden'] == 'desc' ? 'DESC' : 'ASC';

if (!isset($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

try {
    $stmt = $conexion->prepare("SELECT rol FROM usuarios WHERE id_usuario = ?");
    $stmt->execute([$_SESSION['usuario']]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario || $usuario['rol'] != 'admin') {
        $_SESSION['error'] = 'Solo el administrador puede gestionar los gamemasters.';
        header('Location: dashboard.php');
        exit();
    }

    $sql = "SELECT id_usuario, username, nom_real, cognom_real
            FROM usuarios
            WHERE rol = 'gamemaster'";
    $datos = [];

    if ($filtro_nombre != '') {
        $sql .= " AND nom_real LIKE ?";
        $datos[] = '%' . $filtro_nombre . '%';
    }
    if ($filtro_apellido != '') {
        $sql .= " AND cognom_real LIKE ?";
        $datos[] = '%' . $filtro_apellido . '%';
    }

    $sql .= " ORDER BY cognom_real " . $orden . ", nom_real ASC";
    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $gamemasters = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo 'Error al cargar los gamemasters. Inténtalo de nuevo más tarde.';
    die();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gamemasters - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<body class="pagina-historico">
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo">Gestión de gamemasters</h1>
        <div class="cabecera-acciones">
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo htmlspecialchars($_SESSION['nom_real']); ?> (admin)</div>
        </div>
    </header>

    <?php
    if (isset($_SESSION['error'])) {
        echo "<div id='aviso-error' class='oculto'>" . htmlspecialchars($_SESSION['error']) . "</div>";
        unset($_SESSION['error']);
    }
    if (isset($_SESSION['exito'])) {
        echo "<div id='aviso-exito' class='oculto'>" . htmlspecialchars($_SESSION['exito']) . "</div>";
        unset($_SESSION['exito']);
    }
    ?>

    <main class="contenido-historico">
        <section class="panel-historico panel-gamemasters">
            <div class="cabecera-historico-tabla">
                <h2>Añadir gamemaster</h2>
            </div>
            <form method="POST" action="../procs/crear_gamemaster_proc.php" id="formulario-gamemaster" class="formulario-gamemaster" novalidate>
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION['token']); ?>">
                <div class="filtro">
                    <label for="nuevo-username">Usuario</label>
                    <input type="text" id="nuevo-username" name="username" maxlength="30" pattern="[a-zA-Z0-9]+" required>
                    <small id="username-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="nuevo-nombre">Nombre real</label>
                    <input type="text" id="nuevo-nombre" name="nom_real" maxlength="50" required>
                    <small id="nombre-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="nuevo-apellido">Apellido real</label>
                    <input type="text" id="nuevo-apellido" name="cognom_real" maxlength="80" required>
                    <small id="apellido-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="nueva-contrasena">Contraseña (mínimo 4 caracteres)</label>
                    <input type="password" id="nueva-contrasena" name="password" minlength="4" maxlength="255" required>
                    <small id="password-error" class="error-campo"></small>
                </div>
                <button type="submit" class="boton-filtrar">Crear gamemaster</button>
            </form>
        </section>

        <form method="GET" action="gamemaster.php" class="caja-filtros">
            <div class="filtro">
                <label for="filtro-nombre">Nombre real</label>
                <input type="text" name="nombre" id="filtro-nombre" maxlength="50" value="<?php echo htmlspecialchars($filtro_nombre); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-apellido">Apellido real</label>
                <input type="text" name="apellido" id="filtro-apellido" maxlength="80" value="<?php echo htmlspecialchars($filtro_apellido); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-orden">Orden por apellido</label>
                <select name="orden" id="filtro-orden">
                    <option value="asc" <?php echo $orden == 'ASC' ? 'selected' : ''; ?>>Ascendente</option>
                    <option value="desc" <?php echo $orden == 'DESC' ? 'selected' : ''; ?>>Descendente</option>
                </select>
            </div>
            <div class="filtro-botones">
                <button type="submit" class="boton-filtrar">Filtrar</button>
                <a href="gamemaster.php" class="boton-limpiar">Limpiar</a>
            </div>
        </form>

        <section class="panel-historico">
            <div class="cabecera-historico-tabla">
                <h2>Gamemasters</h2>
                <span><?php echo count($gamemasters); ?> registros</span>
            </div>
            <?php if (empty($gamemasters)) { ?>
                <p class="mensaje-vacio">No hay gamemasters que coincidan con los filtros.</p>
            <?php } else { ?>
                <div class="tabla-historico-contenedor">
                    <table class="tabla-historico">
                        <thead>
                            <tr>
                                <th>Usuario</th>
                                <th>Nombre real</th>
                                <th>Apellido real</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($gamemasters as $gamemaster) { ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($gamemaster['username']); ?></td>
                                    <td><?php echo htmlspecialchars($gamemaster['nom_real']); ?></td>
                                    <td><?php echo htmlspecialchars($gamemaster['cognom_real']); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </section>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
    <script src="../js/script.js"></script>
</body>
</html>

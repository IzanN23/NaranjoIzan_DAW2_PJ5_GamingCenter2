<?php
// VISTA: PUESTOS OCUPADOS
// Todos los puestos ocupados del local (a mano o por una reserva en curso), con filtros
// sumativos por sala, gamemaster y origen de la ocupación, y el cierre de local.

require_once '../includes/proteger.php';

// Leemos los filtros de la URL; si llegan vacíos, no se filtra
$filtro_sala = '';
$filtro_usuario = '';
$filtro_origen = '';

if (isset($_GET['id_sala'])) {
    $filtro_sala = limpiarDato($_GET['id_sala']);
}
if (isset($_GET['id_usuario'])) {
    $filtro_usuario = limpiarDato($_GET['id_usuario']);
}
if (isset($_GET['origen'])) {
    $filtro_origen = limpiarDato($_GET['origen']);
}

try {
    // 1. Opciones de los desplegables
    $stmt = $conexion->prepare("SELECT id_sala, nombre FROM salas ORDER BY id_sala");
    $stmt->execute();
    $salas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $conexion->prepare("SELECT id_usuario, nom_real, cognom_real FROM usuarios WHERE rol = 'gamemaster' ORDER BY nom_real");
    $stmt->execute();
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Puestos en producción con quién los ocupa y sus reservas de hoy.
    //    WHERE 1=1 siempre se cumple: cada filtro elegido solo añade "AND ... = ?"
    $sql = "SELECT p.id_puesto, p.codigo, p.tipo_equipo, p.estado, p.operativo,
                   s.nombre AS sala, s.tipo AS tipo_sala,
                   u.nom_real AS ocupado_por, u.id_usuario AS ocupado_id, " . SQL_COLUMNAS_RESERVA . "
            FROM puestos p
            JOIN modulos m ON p.id_modulo = m.id_modulo
            JOIN salas s ON m.id_sala = s.id_sala
            LEFT JOIN ocupaciones o ON o.id_puesto = p.id_puesto AND o.fecha_fin IS NULL
            LEFT JOIN usuarios u ON o.id_usuario = u.id_usuario
            WHERE 1=1";
    $datos = [];

    if (!empty($filtro_sala)) {
        $sql = $sql . " AND s.id_sala = ?";
        $datos[] = $filtro_sala;
    }
    if (!empty($filtro_usuario)) {
        $sql = $sql . " AND u.id_usuario = ?";
        $datos[] = $filtro_usuario;
    }

    $sql = $sql . " ORDER BY s.id_sala, p.codigo";

    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $lista = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al cargar los puestos ocupados: " . $e->getMessage();
    die();
}

// Nos quedamos con los ocupados y, si se ha elegido, solo los de ese origen
$puestos = [];
foreach ($lista as $puesto) {
    $puesto = prepararTarjeta($puesto, $puesto['tipo_sala'], $mi_id, $mi_rol, 'ocupados');

    if ($puesto['estado_visible'] == 'ocupat') {
        if ($puesto['estado'] == 'ocupat') {
            $origen = 'manual';
        } else {
            $origen = 'reserva';
        }

        if (empty($filtro_origen) || $filtro_origen == $origen) {
            $puestos[] = $puesto;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Puestos ocupados - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<body>
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo">Puestos ocupados (<?php echo count($puestos); ?>)</h1>
        <div class="cabecera-acciones">
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>
            <a href="historico.php" class="boton-cabecera">Historial</a>
            <!-- Cierre de Local: solo admin y gerente -->
            <?php if ($mi_rol == 'admin' || $mi_rol == 'gerente') { ?>
                <form method="POST" action="../procs/cierre_local_proc.php" data-confirmacion="cierre" data-titulo="¿Hacer el cierre de local?" data-texto="Se liberarán todos los puestos ocupados a mano y se cerrarán sus ocupaciones.">
                    <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                    <button type="submit" class="boton-cierre">Cierre de Local</button>
                </form>
            <?php } ?>
        </div>
    </header>

    <?php include '../includes/avisos.php'; ?>

    <main class="vista-ocupados">
        <!-- Filtros sumativos: al cambiar un desplegable, script.js envía el formulario -->
        <form method="GET" action="ocupados.php" id="formulario-filtros" class="caja-filtros">
            <div class="filtro">
                <label for="filtro-sala">Sala</label>
                <select name="id_sala" id="filtro-sala" class="filtro-auto">
                    <option value="">Todas</option>
                    <?php foreach ($salas as $sala) { ?>
                        <option value="<?php echo $sala['id_sala']; ?>" <?php if ($sala['id_sala'] == $filtro_sala) { echo 'selected'; } ?>><?php echo escapar($sala['nombre']); ?></option>
                    <?php } ?>
                </select>
            </div>

            <div class="filtro">
                <label for="filtro-gamemaster">Gamemaster</label>
                <select name="id_usuario" id="filtro-gamemaster" class="filtro-auto">
                    <option value="">Todos</option>
                    <?php foreach ($usuarios as $gamemaster) { ?>
                        <option value="<?php echo $gamemaster['id_usuario']; ?>" <?php if ($gamemaster['id_usuario'] == $filtro_usuario) { echo 'selected'; } ?>><?php echo escapar($gamemaster['nom_real'] . ' ' . $gamemaster['cognom_real']); ?></option>
                    <?php } ?>
                </select>
            </div>

            <div class="filtro">
                <label for="filtro-origen">Ocupado por</label>
                <select name="origen" id="filtro-origen" class="filtro-auto">
                    <option value="">Todo</option>
                    <option value="manual" <?php if ($filtro_origen == 'manual') { echo 'selected'; } ?>>Gamemaster</option>
                    <option value="reserva" <?php if ($filtro_origen == 'reserva') { echo 'selected'; } ?>>Reserva en curso</option>
                </select>
            </div>

            <div class="filtro-botones">
                <a href="ocupados.php" class="boton-limpiar">Quitar filtros</a>
            </div>
        </form>

        <?php if (empty($puestos)) { ?>
            <p class="mensaje-vacio">No hay puestos ocupados con estos filtros.</p>
        <?php } ?>

        <div class="lista-ocupados">
            <?php foreach ($puestos as $puesto) { ?>
                <?php include '../includes/tarjeta_puesto.php'; ?>
            <?php } ?>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
    <script src="../js/script.js"></script>
</body>
</html>

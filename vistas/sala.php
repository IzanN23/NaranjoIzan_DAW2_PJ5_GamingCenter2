<?php
// VISTA: SALA
// Puestos de una sala por GET (sala.php?tipo=pc&id_sala=3), agrupados por sus módulos reales
// (Squad, Party, Dúo y Solo). Cada puesto sale Libre, Reservado, Ocupado o Averiado.

require_once '../includes/proteger.php';

// Sin zona en la URL no sabemos qué sala enseñar, así que volvemos al panel
if (!isset($_GET['tipo'])) {
    header('Location: dashboard.php');
    exit();
}

$tipo = limpiarDato($_GET['tipo']);

try {
    // 1. Salas de esta zona para el desplegable
    $stmt = $conexion->prepare("SELECT id_sala, nombre, tipo, imagen FROM salas WHERE tipo = ? ORDER BY id_sala");
    $stmt->execute([$tipo]);
    $salas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Si la zona no tiene salas (o el tipo es inventado), volvemos al panel con un aviso
    if (empty($salas)) {
        $_SESSION['error'] = 'Esta zona todavía no tiene salas.';
        header('Location: dashboard.php');
        exit();
    }

    // Por defecto enseñamos la primera sala; si llega otra, la buscamos entre las de esta zona
    $sala_activa = $salas[0];
    if (isset($_GET['id_sala'])) {
        $id_elegido = limpiarDato($_GET['id_sala']);
        foreach ($salas as $sala) {
            if ($sala['id_sala'] == $id_elegido) {
                $sala_activa = $sala;
            }
        }
    }

    // 2. Módulos de la sala, en el orden en que los pintamos
    $sql = "SELECT id_modulo, nombre, tipo, capacidad FROM modulos
            WHERE id_sala = ?
            ORDER BY FIELD(tipo, 'squad', 'party', 'duo', 'solo'), nombre";
    $stmt = $conexion->prepare($sql);
    $stmt->execute([$sala_activa['id_sala']]);
    $lista_modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Puestos de esos módulos y quién los tiene ocupados (ocupación con fecha_fin IS NULL).
    //    LEFT JOIN para que salgan también los libres, que no tienen ocupación abierta
    $sql = "SELECT p.id_puesto, p.codigo, p.tipo_equipo, p.estado, p.operativo, p.id_modulo,
                   u.nom_real AS ocupado_por, u.id_usuario AS ocupado_id, " . SQL_COLUMNAS_RESERVA . "
            FROM puestos p
            JOIN modulos m ON p.id_modulo = m.id_modulo
            LEFT JOIN ocupaciones o ON o.id_puesto = p.id_puesto AND o.fecha_fin IS NULL
            LEFT JOIN usuarios u ON o.id_usuario = u.id_usuario
            WHERE m.id_sala = ?
            ORDER BY p.codigo";
    $stmt = $conexion->prepare($sql);
    $stmt->execute([$sala_activa['id_sala']]);
    $lista_puestos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al cargar la sala: " . $e->getMessage();
    die();
}

// Metemos cada puesto (ya preparado para la tarjeta) dentro de su módulo
$modulos = [];
foreach ($lista_modulos as $modulo) {
    $modulo['puestos'] = [];
    $modulos[$modulo['id_modulo']] = $modulo;
}

$todos_puestos = [];
foreach ($lista_puestos as $puesto) {
    $puesto = prepararTarjeta($puesto, $sala_activa['tipo'], $mi_id, $mi_rol, 'sala');
    $modulos[$puesto['id_modulo']]['puestos'][] = $puesto;
    $todos_puestos[] = $puesto;
}

// Separamos los módulos por tipo para pintar una sección por cada tipo
$secciones = ['squad' => [], 'party' => [], 'duo' => [], 'solo' => []];
foreach ($modulos as $modulo) {
    $modulo['resumen'] = resumenPuestos($modulo['puestos']);
    $secciones[$modulo['tipo']][] = $modulo;
}

$titulos_seccion = [
    'squad' => 'Arena Squad',
    'party' => 'Zona Party',
    'duo' => 'Zona Dúo',
    'solo' => 'Zona Solo'
];

$total_sala = resumenPuestos($todos_puestos);

// Contamos las filas (Squad/Party, Dúo y Solo) para que el CSS reparta el alto de las tarjetas
$filas = 0;
if (!empty($secciones['squad']) || !empty($secciones['party'])) {
    $filas++;
}
if (!empty($secciones['duo'])) {
    $filas++;
}
if (!empty($secciones['solo'])) {
    $filas++;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escapar($sala_activa['nombre']); ?> - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<body class="pagina-sala">
    <!-- Cabecera: volver, imagen y nombre de la sala, capacidad y selector -->
    <header class="cabecera cabecera-<?php echo $sala_activa['tipo']; ?>">
        <a href="dashboard.php" class="boton-volver">&lt; Volver</a>

        <div class="titulo-sala">
            <div class="titulo-sala-imagen">
                <img src="<?php echo escapar(imagenSala($sala_activa['imagen'])); ?>" alt="" class="imagen-cabecera-sala">
                <h1 class="cabecera-titulo"><?php echo escapar($sala_activa['nombre']); ?></h1>
            </div>
            <span class="badge-capacidad">
                Capacidad: <?php echo $total_sala['puestos']; ?> puestos
                | <span class="estado-libre"><?php echo textoCantidad($total_sala['libres'], 'libre', 'libres'); ?></span>
                · <span class="estado-ocupado"><?php echo textoCantidad($total_sala['puestos'] - $total_sala['libres'], 'no disponible', 'no disponibles'); ?></span>
            </span>
        </div>

        <div class="cabecera-acciones">
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>

            <a href="historico.php?id_sala=<?php echo $sala_activa['id_sala']; ?>" class="boton-cabecera">Historial de Sala</a>

            <!-- Selector de sala: script.js envía el formulario al cambiarlo -->
            <form method="GET" action="sala.php" id="formulario-sala" class="selector-sala">
                <input type="hidden" name="tipo" value="<?php echo $sala_activa['tipo']; ?>">
                <label for="id_sala">Sala:</label>
                <select name="id_sala" id="id_sala">
                    <?php foreach ($salas as $sala) { ?>
                        <?php if ($sala['id_sala'] == $sala_activa['id_sala']) { ?>
                            <option value="<?php echo $sala['id_sala']; ?>" selected><?php echo escapar($sala['nombre']); ?></option>
                        <?php } else { ?>
                            <option value="<?php echo $sala['id_sala']; ?>"><?php echo escapar($sala['nombre']); ?></option>
                        <?php } ?>
                    <?php } ?>
                </select>
            </form>
        </div>
    </header>

    <?php include '../includes/avisos.php'; ?>

    <?php if ($mi_rol == 'gamemaster') { ?>
        <!-- Acciones en bloque: solo para gamemasters -->
        <section class="gestion-sala">
            <div class="acciones-sala">
                <form method="POST" action="../procs/gestionar_sala_proc.php" data-confirmacion="ocupar" data-titulo="¿Ocupar todos los puestos libres?" data-texto="Se registrará una ocupación para cada puesto libre de esta sala. Los que tienen una reserva hoy (en curso o más tarde) no se tocan.">
                    <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                    <input type="hidden" name="id_sala" value="<?php echo $sala_activa['id_sala']; ?>">
                    <input type="hidden" name="accion" value="ocupar">
                    <button type="submit" class="boton-accion-sala">Ocupar todos los puestos libres</button>
                </form>
                <form method="POST" action="../procs/gestionar_sala_proc.php" data-confirmacion="liberar" data-titulo="¿Liberar tus puestos de esta sala?" data-texto="Los puestos ocupados por otros gamemasters no se modificarán.">
                    <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                    <input type="hidden" name="id_sala" value="<?php echo $sala_activa['id_sala']; ?>">
                    <input type="hidden" name="accion" value="liberar">
                    <button type="submit" class="boton-accion-sala boton-liberar-sala">Liberar mis puestos de esta sala</button>
                </form>
                <a href="reservas.php?id_sala=<?php echo $sala_activa['id_sala']; ?>" class="boton-accion-sala">Reservas de esta sala</a>
                <a href="inventario.php?id_sala=almacen" class="boton-accion-sala">Añadir un puesto del almacén</a>
            </div>
        </section>
    <?php } elseif ($mi_rol == 'admin' || $mi_rol == 'mantenimiento') { ?>
        <section class="gestion-sala">
            <div class="acciones-sala">
                <a href="inventario.php?id_sala=<?php echo $sala_activa['id_sala']; ?>" class="boton-accion-sala">Añadir o retirar puestos de esta sala</a>
            </div>
        </section>
    <?php } ?>

    <!-- Leyenda de colores -->
    <div class="leyenda-estados">
        <span class="estado-libre">● Libre</span>
        <span class="estado-reservado">● Reservado más tarde</span>
        <span class="estado-ocupado">● Ocupado (también por reserva en curso)</span>
    </div>

    <!-- Puestos por módulos; filas-N sirve al CSS para el alto de las tarjetas -->
    <main class="vista-puestos filas-<?php echo $filas; ?>">
        <?php if (empty($modulos)) { ?>
            <p class="mensaje-vacio">Esta sala todavía no tiene módulos.</p>
        <?php } ?>

        <?php foreach ($secciones as $tipo_modulo => $modulos_seccion) { ?>
            <?php if (!empty($modulos_seccion)) { ?>
                <section class="grupo-formato">
                    <h3 class="titulo-formato"><?php echo $titulos_seccion[$tipo_modulo]; ?></h3>
                    <div class="lista-modulos">
                        <!-- Una caja por módulo: arriba su nombre, capacidad y libres; dentro sus puestos -->
                        <?php foreach ($modulos_seccion as $modulo) { ?>
                            <div class="caja-modulo">
                                <p class="titulo-modulo">
                                    <?php echo escapar($modulo['nombre']); ?>
                                    (<?php echo count($modulo['puestos']); ?>/<?php echo $modulo['capacidad']; ?> puestos)
                                    — <?php echo $modulo['resumen']['libres']; ?> libres
                                </p>
                                <?php if (empty($modulo['puestos'])) { ?>
                                    <p class="mensaje-vacio">Sin puestos asignados</p>
                                <?php } ?>
                                <?php foreach ($modulo['puestos'] as $puesto) { ?>
                                    <?php include '../includes/tarjeta_puesto.php'; ?>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                </section>
            <?php } ?>
        <?php } ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
    <script src="../js/script.js"></script>
</body>
</html>

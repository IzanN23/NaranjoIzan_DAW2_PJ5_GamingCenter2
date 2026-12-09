<?php
// VISTA: PANEL DE CONTROL
// Página principal después del login: una tarjeta por zona con sus puestos libres y ocupados,
// y una barra con las secciones de gestión que permite el rol del usuario.

require_once '../includes/proteger.php';

try {
    // 1. Todos los puestos que están en producción (dentro de un módulo) con su sala.
    //    Con SQL_COLUMNAS_RESERVA sabemos si tienen una reserva ahora o más tarde
    $sql = "SELECT p.id_puesto, p.estado, p.operativo, s.id_sala, s.tipo AS tipo_sala, " . SQL_COLUMNAS_RESERVA . "
            FROM puestos p
            JOIN modulos m ON p.id_modulo = m.id_modulo
            JOIN salas s ON m.id_sala = s.id_sala";
    $stmt = $conexion->prepare($sql);
    $stmt->execute();
    $puestos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Salas del local, para la lista de cada tarjeta
    $stmt = $conexion->prepare("SELECT id_sala, nombre, tipo, imagen FROM salas ORDER BY id_sala");
    $stmt->execute();
    $lista_salas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al cargar el panel: " . $e->getMessage();
    die();
}

// Contamos libres y ocupados por zona y por sala. Un puesto "reservado" para más tarde
// sigue contando como libre, y una reserva en curso cuenta como ocupado
$resumen = [
    'pc' => ['libres' => 0, 'ocupados' => 0],
    'consola' => ['libres' => 0, 'ocupados' => 0],
    'vip' => ['libres' => 0, 'ocupados' => 0]
];
$por_sala = [];

foreach ($puestos as $puesto) {
    $estado = estadoPuesto($puesto);
    $id_sala = $puesto['id_sala'];

    if (!isset($por_sala[$id_sala])) {
        $por_sala[$id_sala] = ['puestos' => 0, 'libres' => 0];
    }
    $por_sala[$id_sala]['puestos']++;

    if ($estado == 'lliure' || $estado == 'reservat') {
        $resumen[$puesto['tipo_sala']]['libres']++;
        $por_sala[$id_sala]['libres']++;
    } elseif ($estado == 'ocupat') {
        $resumen[$puesto['tipo_sala']]['ocupados']++;
    }
}

// Repartimos las salas por zona: $salas_zona['pc'], $salas_zona['consola']...
$salas_zona = ['pc' => [], 'consola' => [], 'vip' => []];
foreach ($lista_salas as $sala) {
    if (isset($por_sala[$sala['id_sala']])) {
        $sala['puestos'] = $por_sala[$sala['id_sala']]['puestos'];
        $sala['libres'] = $por_sala[$sala['id_sala']]['libres'];
    } else {
        $sala['puestos'] = 0;
        $sala['libres'] = 0;
    }
    $salas_zona[$sala['tipo']][] = $sala;
}

// Datos de cada tarjeta de zona, para pintarlas con un solo foreach
$zonas = [
    'pc' => ['titulo' => 'PC Standard', 'texto' => 'Ordenadores para jugar solo, en dúo o en squad', 'icono' => 'fa-computer'],
    'consola' => ['titulo' => 'Consolas y Simuladores', 'texto' => 'PS5, simuladores y VR', 'icono' => 'fa-gamepad'],
    'vip' => ['titulo' => 'Salas VIP', 'texto' => 'Equipos Pro para grupos', 'icono' => 'fa-crown']
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Control - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<body class="pagina-panel">
    <!-- Vídeo de fondo -->
    <video id="bg-video" class="video-fondo" autoplay loop muted playsinline>
        <source src="../img/video-fondo-gamingcenter.mp4" type="video/mp4">
    </video>

    <!-- Cabecera: logo, bienvenida y botones -->
    <header class="cabecera">
        <div class="cabecera-marca">
            <img src="../img/logo-hidden-mini.png" alt="Hidden Arena" class="logo-cabecera">
            <div>
                <h1 class="cabecera-titulo">Panel de Control</h1>
                <p class="cabecera-bienvenida">Bienvenido, <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>). Selecciona una zona para ver la ocupación de las salas.</p>
            </div>
        </div>
        <div class="cabecera-acciones">
            <a href="../procs/logout.php" class="boton-salir">Cerrar sesión</a>
        </div>
    </header>

    <!-- Secciones de gestión: cada rol ve solo las suyas (y el servidor lo vuelve a comprobar) -->
    <nav class="barra-gestion">
        <a href="ocupados.php" class="boton-cabecera"><i class="fa-solid fa-user-clock"></i> Ocupados</a>
        <?php if ($mi_rol != 'mantenimiento') { ?>
            <a href="reservas.php" class="boton-cabecera"><i class="fa-solid fa-calendar-check"></i> Reservas</a>
        <?php } ?>
        <?php if ($mi_rol == 'admin' || $mi_rol == 'mantenimiento') { ?>
            <a href="inventario.php" class="boton-cabecera"><i class="fa-solid fa-screwdriver-wrench"></i> Inventario y mantenimiento</a>
        <?php } ?>
        <?php if ($mi_rol == 'admin') { ?>
            <a href="gestion_salas.php" class="boton-cabecera"><i class="fa-solid fa-door-open"></i> Salas</a>
            <a href="gestion_modulos.php" class="boton-cabecera"><i class="fa-solid fa-table-cells-large"></i> Módulos</a>
            <a href="usuarios.php" class="boton-cabecera"><i class="fa-solid fa-users"></i> Usuarios</a>
        <?php } ?>
    </nav>

    <?php include '../includes/avisos.php'; ?>

    <main class="zonas">
        <!-- Tarjetas de zona: arriba el enlace a la zona y debajo la lista de sus salas.
             Son div y no a porque un enlace no puede ir dentro de otro enlace -->
        <?php foreach ($zonas as $tipo => $zona) { ?>
            <div class="tarjeta-zona tarjeta-<?php echo $tipo; ?>">
                <a href="sala.php?tipo=<?php echo $tipo; ?>" class="enlace-zona">
                    <i class="fa-solid <?php echo $zona['icono']; ?> icono-dashboard <?php echo $tipo; ?>-neon"></i>
                    <h2><?php echo $zona['titulo']; ?></h2>
                    <p class="zona-descripcion"><?php echo $zona['texto']; ?></p>
                    <div class="zona-estados">
                        <span class="estado-libre"><?php echo textoCantidad($resumen[$tipo]['libres'], 'libre', 'libres'); ?></span>
                        <span class="estado-ocupado"><?php echo textoCantidad($resumen[$tipo]['ocupados'], 'ocupado', 'ocupados'); ?></span>
                    </div>
                </a>
                <ul class="lista-salas">
                    <?php foreach ($salas_zona[$tipo] as $sala) { ?>
                        <li>
                            <a href="sala.php?tipo=<?php echo $tipo; ?>&id_sala=<?php echo $sala['id_sala']; ?>">
                                <img src="<?php echo escapar(imagenSala($sala['imagen'])); ?>" alt="" class="miniatura-sala">
                                <span class="nombre-sala"><?php echo escapar($sala['nombre']); ?></span>
                                <span class="datos-sala"><?php echo $sala['libres']; ?>/<?php echo $sala['puestos']; ?> libres</span>
                            </a>
                        </li>
                    <?php } ?>
                </ul>
            </div>
        <?php } ?>

        <!-- Tarjeta del histórico -->
        <a href="historico.php" class="tarjeta-zona tarjeta-historico">
            <i class="fa-solid fa-clock-rotate-left icono-dashboard historico-neon"></i>
            <h2>Histórico</h2>
            <p class="zona-descripcion">Ocupaciones, reservas, averías y movimientos de puestos</p>
        </a>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
    <script src="../js/script.js"></script>
</body>
</html>

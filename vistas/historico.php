<?php
// VISTA: HISTÓRICO
// Dos pestañas (?ver=ocupaciones o ?ver=actividad):
// - Ocupaciones: quién ocupó cada puesto y cuándo, con 5 filtros sumativos.
// - Actividad: reservas, cancelaciones, averías, reparaciones, movimientos de puestos
//   y cambios de usuarios, salas y módulos, con 4 filtros sumativos.

require_once '../includes/proteger.php';

$ver = 'ocupaciones';
if (isset($_GET['ver']) && $_GET['ver'] == 'actividad') {
    $ver = 'actividad';
}

// Filtros (los que no lleguen se quedan vacíos y no filtran)
$filtro_sala = '';
$filtro_usuario = '';
$filtro_tipo = '';
$filtro_puesto = '';
$filtro_fecha = '';
$filtro_evento = '';
$filtro_texto = '';

if (isset($_GET['id_sala'])) {
    $filtro_sala = limpiarDato($_GET['id_sala']);
}
if (isset($_GET['id_usuario'])) {
    $filtro_usuario = limpiarDato($_GET['id_usuario']);
}
if (isset($_GET['tipo_modulo'])) {
    $filtro_tipo = limpiarDato($_GET['tipo_modulo']);
}
if (isset($_GET['puesto'])) {
    $filtro_puesto = limpiarDato($_GET['puesto']);
}
if (isset($_GET['fecha'])) {
    $filtro_fecha = limpiarDato($_GET['fecha']);
}
if (isset($_GET['evento'])) {
    $filtro_evento = limpiarDato($_GET['evento']);
}
if (isset($_GET['texto'])) {
    $filtro_texto = trim($_GET['texto']);
}

// Tipos de evento de la tabla historial y cómo los escribimos
$nombres_evento = [
    'reserva' => 'Reserva',
    'cancelacion' => 'Cancelación',
    'averia' => 'Avería',
    'reparacion' => 'Reparación',
    'asignacion' => 'Puesto añadido a módulo',
    'retirada' => 'Puesto retirado al almacén',
    'inventario' => 'Inventario',
    'usuario' => 'Usuarios',
    'sala' => 'Salas',
    'modulo' => 'Módulos',
    'cierre' => 'Cierre de local'
];

try {
    $stmt = $conexion->prepare("SELECT id_sala, nombre FROM salas ORDER BY id_sala");
    $stmt->execute();
    $salas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $conexion->prepare("SELECT id_usuario, nom_real, cognom_real, rol FROM usuarios ORDER BY nom_real");
    $stmt->execute();
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($ver == 'ocupaciones') {
        // Resumen de arriba: ocupaciones de cada sala (GROUP BY + COUNT)
        $sql = "SELECT s.nombre, COUNT(*) AS total
                FROM ocupaciones o
                JOIN puestos p ON o.id_puesto = p.id_puesto
                JOIN modulos m ON p.id_modulo = m.id_modulo
                JOIN salas s ON m.id_sala = s.id_sala
                GROUP BY s.id_sala, s.nombre
                ORDER BY s.id_sala";
        $stmt = $conexion->prepare($sql);
        $stmt->execute();
        $resumen = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Ocupaciones con los filtros. LEFT JOIN en módulo/sala porque el puesto puede estar
        // ahora en el almacén (averiado o retirado), y en usuarios por si lo han eliminado
        $sql = "SELECT s.nombre AS sala, m.tipo AS tipo_modulo, p.codigo,
                       u.nom_real, u.cognom_real, o.fecha_inicio, o.fecha_fin
                FROM ocupaciones o
                JOIN puestos p ON o.id_puesto = p.id_puesto
                LEFT JOIN modulos m ON p.id_modulo = m.id_modulo
                LEFT JOIN salas s ON m.id_sala = s.id_sala
                LEFT JOIN usuarios u ON o.id_usuario = u.id_usuario
                WHERE 1=1";
        $datos = [];

        if (!empty($filtro_sala)) {
            $sql = $sql . " AND s.id_sala = ?";
            $datos[] = $filtro_sala;
        }
        if (!empty($filtro_usuario)) {
            $sql = $sql . " AND o.id_usuario = ?";
            $datos[] = $filtro_usuario;
        }
        if (!empty($filtro_tipo)) {
            $sql = $sql . " AND m.tipo = ?";
            $datos[] = $filtro_tipo;
        }
        if (!empty($filtro_puesto)) {
            $sql = $sql . " AND p.codigo LIKE ?";
            $datos[] = '%' . $filtro_puesto . '%';
        }
        if (!empty($filtro_fecha)) {
            // DATE() quita la hora para comparar solo el día
            $sql = $sql . " AND DATE(o.fecha_inicio) = ?";
            $datos[] = $filtro_fecha;
        }

        $sql = $sql . " ORDER BY o.fecha_inicio DESC";
    } else {
        // Resumen de arriba: cuántos eventos hay de cada tipo
        $stmt = $conexion->prepare("SELECT tipo, COUNT(*) AS total FROM historial GROUP BY tipo ORDER BY total DESC");
        $stmt->execute();
        $resumen = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sql = "SELECT h.tipo, h.descripcion, h.fecha, u.nom_real, u.cognom_real, u.rol
                FROM historial h
                LEFT JOIN usuarios u ON h.id_usuario = u.id_usuario
                WHERE 1=1";
        $datos = [];

        if (!empty($filtro_evento)) {
            $sql = $sql . " AND h.tipo = ?";
            $datos[] = $filtro_evento;
        }
        if (!empty($filtro_usuario)) {
            $sql = $sql . " AND h.id_usuario = ?";
            $datos[] = $filtro_usuario;
        }
        if (!empty($filtro_fecha)) {
            $sql = $sql . " AND DATE(h.fecha) = ?";
            $datos[] = $filtro_fecha;
        }
        if ($filtro_texto != '') {
            // Buscar un puesto, una sala o un cliente dentro de la descripción
            $sql = $sql . " AND h.descripcion LIKE ?";
            $datos[] = '%' . $filtro_texto . '%';
        }

        $sql = $sql . " ORDER BY h.fecha DESC, h.id_historial DESC";
    }

    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al cargar el histórico: " . $e->getMessage();
    die();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<!-- pagina-gestion + seccion-historico: estilo neón de las pantallas de gestión, en azul (styles.css) -->
<body class="pagina-historico pagina-gestion seccion-historico">
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo"><i class="fa-solid fa-clock-rotate-left"></i>Histórico</h1>
        <div class="cabecera-acciones">
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>
            <a href="ocupados.php" class="boton-cabecera">Ver Ocupados</a>
        </div>
    </header>

    <main class="contenido-historico">
        <!-- Pestañas -->
        <nav class="pestanas">
            <a href="historico.php?ver=ocupaciones" class="pestana <?php if ($ver == 'ocupaciones') { echo 'pestana-activa'; } ?>">Ocupaciones</a>
            <a href="historico.php?ver=actividad" class="pestana <?php if ($ver == 'actividad') { echo 'pestana-activa'; } ?>">Reservas, averías y cambios</a>
        </nav>

        <!-- Resumen de arriba -->
        <?php if (!empty($resumen)) { ?>
            <div class="resumen-salas">
                <?php foreach ($resumen as $fila) { ?>
                    <div class="resumen-sala">
                        <?php if ($ver == 'ocupaciones') { ?>
                            <span class="resumen-nombre"><?php echo escapar($fila['nombre']); ?></span>
                        <?php } else { ?>
                            <span class="resumen-nombre"><?php echo $nombres_evento[$fila['tipo']]; ?></span>
                        <?php } ?>
                        <span class="resumen-total"><?php echo $fila['total']; ?></span>
                    </div>
                <?php } ?>
            </div>
        <?php } ?>

        <!-- Filtros sumativos: se combinan todos los que se rellenen -->
        <form method="GET" action="historico.php" class="caja-filtros">
            <input type="hidden" name="ver" value="<?php echo $ver; ?>">

            <?php if ($ver == 'ocupaciones') { ?>
                <div class="filtro">
                    <label for="id_sala">Sala</label>
                    <select name="id_sala" id="id_sala">
                        <option value="">Todas</option>
                        <?php foreach ($salas as $sala) { ?>
                            <option value="<?php echo $sala['id_sala']; ?>" <?php if ($sala['id_sala'] == $filtro_sala) { echo 'selected'; } ?>><?php echo escapar($sala['nombre']); ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="filtro">
                    <label for="tipo_modulo">Módulo</label>
                    <select name="tipo_modulo" id="tipo_modulo">
                        <option value="">Todos</option>
                        <?php foreach (NOMBRES_TIPO_MODULO as $valor => $texto) { ?>
                            <option value="<?php echo $valor; ?>" <?php if ($valor == $filtro_tipo) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="filtro">
                    <label for="puesto">Puesto</label>
                    <input type="text" name="puesto" id="puesto" placeholder="Ej: PC-01, SIM, VR..." value="<?php echo $filtro_puesto; ?>">
                </div>
            <?php } else { ?>
                <div class="filtro">
                    <label for="evento">Tipo de evento</label>
                    <select name="evento" id="evento">
                        <option value="">Todos</option>
                        <?php foreach ($nombres_evento as $valor => $texto) { ?>
                            <option value="<?php echo $valor; ?>" <?php if ($valor == $filtro_evento) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="filtro">
                    <label for="texto">Buscar</label>
                    <input type="text" name="texto" id="texto" placeholder="Puesto, sala, cliente..." value="<?php echo escapar($filtro_texto); ?>">
                </div>
            <?php } ?>

            <div class="filtro">
                <label for="id_usuario">Usuario</label>
                <select name="id_usuario" id="id_usuario">
                    <option value="">Todos</option>
                    <?php foreach ($usuarios as $usuario) { ?>
                        <option value="<?php echo $usuario['id_usuario']; ?>" <?php if ($usuario['id_usuario'] == $filtro_usuario) { echo 'selected'; } ?>><?php echo escapar($usuario['nom_real'] . ' ' . $usuario['cognom_real']); ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro">
                <label for="fecha">Día</label>
                <input type="date" name="fecha" id="fecha" value="<?php echo $filtro_fecha; ?>">
            </div>

            <div class="filtro-botones">
                <button type="submit" class="boton-filtrar">Filtrar</button>
                <a href="historico.php?ver=<?php echo $ver; ?>" class="boton-limpiar">Limpiar</a>
            </div>
        </form>

        <section class="panel-historico">
            <div class="cabecera-historico-tabla">
                <h2><?php echo $ver == 'ocupaciones' ? 'Ocupaciones' : 'Registro de actividad'; ?></h2>
                <span><?php echo count($registros); ?> registros</span>
            </div>

            <?php if (empty($registros)) { ?>
                <p class="mensaje-vacio">No hay registros con estos filtros.</p>
            <?php } elseif ($ver == 'ocupaciones') { ?>
                <div class="tabla-historico-contenedor">
                    <table class="tabla-historico">
                        <thead>
                            <tr>
                                <th>Sala</th>
                                <th>Módulo</th>
                                <th>Puesto</th>
                                <th>Gamemaster</th>
                                <th>Inicio</th>
                                <th>Fin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($registros as $ocupacion) { ?>
                                <tr>
                                    <td>
                                        <?php if ($ocupacion['sala'] === null) { ?>
                                            <span class="texto-secundario">Ahora en almacén</span>
                                        <?php } else { ?>
                                            <?php echo escapar($ocupacion['sala']); ?>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo $ocupacion['tipo_modulo'] === null ? '—' : NOMBRES_TIPO_MODULO[$ocupacion['tipo_modulo']]; ?></td>
                                    <td><?php echo escapar($ocupacion['codigo']); ?></td>
                                    <td>
                                        <?php if ($ocupacion['nom_real'] === null) { ?>
                                            <span class="texto-secundario">Usuario eliminado</span>
                                        <?php } else { ?>
                                            <?php echo escapar($ocupacion['nom_real'] . ' ' . $ocupacion['cognom_real']); ?>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($ocupacion['fecha_inicio'])); ?></td>
                                    <td>
                                        <?php if (empty($ocupacion['fecha_fin'])) { ?>
                                            <span class="estado-ocupado">En curso</span>
                                        <?php } else { ?>
                                            <?php echo date('d/m/Y H:i', strtotime($ocupacion['fecha_fin'])); ?>
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } else { ?>
                <div class="tabla-historico-contenedor">
                    <table class="tabla-historico">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Evento</th>
                                <th>Descripción</th>
                                <th>Usuario</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($registros as $evento) { ?>
                                <tr>
                                    <td><?php echo date('d/m/Y H:i', strtotime($evento['fecha'])); ?></td>
                                    <td><span class="etiqueta-rol evento-<?php echo $evento['tipo']; ?>"><?php echo $nombres_evento[$evento['tipo']]; ?></span></td>
                                    <td><?php echo escapar($evento['descripcion']); ?></td>
                                    <td>
                                        <?php if ($evento['nom_real'] === null) { ?>
                                            <span class="texto-secundario">Usuario eliminado</span>
                                        <?php } else { ?>
                                            <?php echo escapar($evento['nom_real'] . ' ' . $evento['cognom_real']); ?>
                                            <small class="texto-secundario">(<?php echo NOMBRES_ROL[$evento['rol']]; ?>)</small>
                                        <?php } ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </section>
    </main>
</body>
</html>

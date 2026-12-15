<?php
// VISTA: RESERVAS ANTICIPADAS (gamemaster, gerente y admin)
// Arriba el formulario para reservar un puesto un día y una franja horaria; abajo el listado
// con filtros sumativos. Mientras una reserva está en su franja, el puesto sale OCUPADO en la sala.
// Cada reserva se puede cancelar, eliminar (también se quita del histórico) y, si aún no ha
// empezado, modificar (reservas.php?editar=id rellena el formulario de modificar).

require_once '../includes/proteger.php';

permitirRoles(['admin', 'gerente', 'gamemaster'], $mi_rol, 'dashboard.php');

// Filtros sumativos
$filtro_fecha = '';
$filtro_sala = '';
$filtro_usuario = '';
$filtro_estado = '';
$filtro_cliente = '';

if (isset($_GET['fecha'])) {
    $filtro_fecha = trim($_GET['fecha']);
}
if (isset($_GET['id_sala'])) {
    $filtro_sala = trim($_GET['id_sala']);
}
if (isset($_GET['id_usuario'])) {
    $filtro_usuario = trim($_GET['id_usuario']);
}
if (isset($_GET['estado'])) {
    $filtro_estado = trim($_GET['estado']);
}
if (isset($_GET['cliente'])) {
    $filtro_cliente = trim($_GET['cliente']);
}

// Si el proceso nos devuelve con un error, recuperamos lo que se había escrito
$form = ['id_puesto' => '', 'cliente' => '', 'fecha' => date('Y-m-d'), 'hora_inicio' => '', 'hora_fin' => ''];
if (isset($_SESSION['form_reserva'])) {
    $form = $_SESSION['form_reserva'];
    unset($_SESSION['form_reserva']);
}

try {
    $stmt = $conexion->prepare("SELECT id_sala, nombre FROM salas ORDER BY id_sala");
    $stmt->execute();
    $salas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $conexion->prepare("SELECT id_usuario, nom_real, cognom_real FROM usuarios WHERE rol != 'mantenimiento' ORDER BY nom_real");
    $stmt->execute();
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 1. Puestos que se pueden reservar: en producción (en un módulo) y operativos
    $sql = "SELECT p.id_puesto, p.codigo, m.nombre AS modulo, s.nombre AS sala
            FROM puestos p
            JOIN modulos m ON p.id_modulo = m.id_modulo
            JOIN salas s ON m.id_sala = s.id_sala
            WHERE p.operativo = 'operatiu'
            ORDER BY s.id_sala, m.nombre, p.codigo";
    $stmt = $conexion->prepare($sql);
    $stmt->execute();
    $puestos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Los agrupamos por sala para pintar un <optgroup> por sala en el desplegable
    $puestos_por_sala = [];
    foreach ($puestos as $puesto) {
        $puestos_por_sala[$puesto['sala']][] = $puesto;
    }

    // 2. Listado de reservas. LEFT JOIN en módulo y sala porque un puesto averiado ya no tiene módulo,
    //    y en usuarios porque el usuario que reservó puede haberse eliminado
    $sql = "SELECT r.id_reserva, r.cliente, r.fecha, r.hora_inicio, r.hora_fin, r.estado, r.id_usuario,
                   p.codigo, m.nombre AS modulo, s.nombre AS sala,
                   u.nom_real, u.cognom_real
            FROM reservas r
            JOIN puestos p ON r.id_puesto = p.id_puesto
            LEFT JOIN modulos m ON p.id_modulo = m.id_modulo
            LEFT JOIN salas s ON m.id_sala = s.id_sala
            LEFT JOIN usuarios u ON r.id_usuario = u.id_usuario
            WHERE 1=1";
    $datos = [];

    if ($filtro_fecha != '') {
        $sql = $sql . " AND r.fecha = ?";
        $datos[] = $filtro_fecha;
    }
    if ($filtro_sala != '') {
        $sql = $sql . " AND s.id_sala = ?";
        $datos[] = $filtro_sala;
    }
    if ($filtro_usuario != '') {
        $sql = $sql . " AND r.id_usuario = ?";
        $datos[] = $filtro_usuario;
    }
    if ($filtro_cliente != '') {
        $sql = $sql . " AND r.cliente LIKE ?";
        $datos[] = '%' . $filtro_cliente . '%';
    }
    // "Pendientes" son las activas que aún no han terminado; "pasadas", las activas que ya terminaron
    if ($filtro_estado == 'pendiente') {
        $sql = $sql . " AND r.estado = 'activa' AND (r.fecha > CURDATE() OR (r.fecha = CURDATE() AND r.hora_fin > CURTIME()))";
    } elseif ($filtro_estado == 'finalizada') {
        $sql = $sql . " AND r.estado = 'activa' AND (r.fecha < CURDATE() OR (r.fecha = CURDATE() AND r.hora_fin <= CURTIME()))";
    } elseif ($filtro_estado == 'cancelada') {
        $sql = $sql . " AND r.estado = 'cancelada'";
    }

    $sql = $sql . " ORDER BY r.fecha DESC, r.hora_inicio, p.codigo";

    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $reservas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Si nos piden modificar una reserva (?editar=id), la cargamos para rellenar el formulario
    $reserva_editar = false;
    if (isset($_GET['editar']) && esId($_GET['editar'])) {
        $sql = "SELECT r.id_reserva, r.cliente, r.fecha, r.hora_inicio, r.hora_fin, r.estado, r.id_usuario, p.codigo
                FROM reservas r JOIN puestos p ON r.id_puesto = p.id_puesto
                WHERE r.id_reserva = ?";
        $stmt = $conexion->prepare($sql);
        $stmt->execute([$_GET['editar']]);
        $reserva_editar = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    echo "Error al cargar las reservas: " . $e->getMessage();
    die();
}

// Comprobamos que la reserva se pueda modificar: existe, está activa, es del usuario (si es gamemaster)
// y todavía no ha empezado. Si no, volvemos al listado con el aviso
$editando = false;
if (isset($_GET['editar'])) {
    $error_editar = '';
    if (!$reserva_editar || $reserva_editar['estado'] != 'activa') {
        $error_editar = 'Esa reserva no existe o está cancelada.';
    } elseif ($mi_rol == 'gamemaster' && $reserva_editar['id_usuario'] != $mi_id) {
        $error_editar = 'Solo puedes modificar las reservas que has hecho tú.';
    } elseif ($reserva_editar['fecha'] . ' ' . $reserva_editar['hora_inicio'] < date('Y-m-d H:i:s')) {
        $error_editar = 'Las reservas con fecha y hora anteriores a la actual no se pueden modificar.';
    }

    if ($error_editar != '') {
        $_SESSION['error'] = $error_editar;
        header('Location: reservas.php');
        exit();
    }
    $editando = true;
}

// Calculamos en PHP cómo está cada reserva ahora mismo (comparando texto "fecha hora")
// "clase" es la clase CSS de la etiqueta de color de cada estado (reserva-pendiente, reserva-en-curso...)
$ahora = date('Y-m-d H:i:s');
$hoy = date('Y-m-d');

// Contadores para los recuadros de arriba (cuentan solo las reservas que salen con los filtros)
$total_hoy = 0;
$total_en_curso = 0;
$total_pendientes = 0;

foreach ($reservas as $i => $reserva) {
    $inicio = $reserva['fecha'] . ' ' . $reserva['hora_inicio'];
    $fin = $reserva['fecha'] . ' ' . $reserva['hora_fin'];

    if ($reserva['estado'] == 'cancelada') {
        $reservas[$i]['situacion'] = 'Cancelada';
        $reservas[$i]['clase'] = 'reserva-cancelada';
    } elseif ($fin <= $ahora) {
        $reservas[$i]['situacion'] = 'Finalizada';
        $reservas[$i]['clase'] = 'reserva-finalizada';
    } elseif ($inicio <= $ahora) {
        $reservas[$i]['situacion'] = 'En curso (ocupado)';
        $reservas[$i]['clase'] = 'reserva-en-curso';
        $total_en_curso++;
    } else {
        $reservas[$i]['situacion'] = 'Pendiente';
        $reservas[$i]['clase'] = 'reserva-pendiente';
        $total_pendientes++;
    }

    // Las reservas de hoy que no están canceladas se resaltan en la tabla
    $reservas[$i]['es_hoy'] = $reserva['fecha'] == $hoy && $reserva['estado'] != 'cancelada';
    if ($reservas[$i]['es_hoy']) {
        $total_hoy++;
    }

    // Un gamemaster solo toca las reservas suyas; el gerente y el admin, cualquiera
    $es_mia = $mi_rol != 'gamemaster' || $reserva['id_usuario'] == $mi_id;

    // Se puede cancelar si no ha terminado
    $reservas[$i]['cancelable'] = $reserva['estado'] == 'activa' && $fin > $ahora && $es_mia;

    // Se puede modificar si está activa y todavía no ha empezado
    $reservas[$i]['modificable'] = $reserva['estado'] == 'activa' && $inicio >= $ahora && $es_mia;

    // Se puede eliminar en cualquier estado (se borra también del historial)
    $reservas[$i]['eliminable'] = $es_mia;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservas - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
</head>
<!-- pagina-gestion + seccion-reservas: estilo neón de las pantallas de gestión, en amarillo (styles.css) -->
<body class="pagina-historico pagina-gestion seccion-reservas">
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo"><i class="fa-solid fa-calendar-check"></i>Reservas</h1>
        <div class="cabecera-acciones">
            <a href="ocupados.php" class="boton-cabecera">Ver Ocupados</a>
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>
        </div>
    </header>

    <?php include '../includes/avisos.php'; ?>

    <main class="contenido-historico">
        <!-- Resumen rápido (mismos recuadros que en inventario e histórico) -->
        <div class="resumen-salas">
            <div class="resumen-sala"><span class="resumen-nombre">Hoy</span><span class="resumen-total"><?php echo $total_hoy; ?></span></div>
            <div class="resumen-sala"><span class="resumen-nombre">En curso ahora</span><span class="resumen-total estado-ocupado"><?php echo $total_en_curso; ?></span></div>
            <div class="resumen-sala"><span class="resumen-nombre">Pendientes</span><span class="resumen-total"><?php echo $total_pendientes; ?></span></div>
        </div>

        <?php if ($editando) { ?>
        <!-- Formulario de modificar: solo cambia el día y la franja horaria. El servidor vuelve a comprobar que sea viable -->
        <section class="panel-historico panel-gamemasters panel-modificar">
            <div class="cabecera-historico-tabla">
                <h2>Modificar reserva: <?php echo escapar($reserva_editar['codigo']); ?> · <?php echo escapar($reserva_editar['cliente']); ?></h2>
                <a href="reservas.php" class="boton-limpiar">Cancelar edición</a>
            </div>
            <form method="POST" action="../procs/reservas_proc.php" id="formulario-editar-reserva" class="formulario-gamemaster" novalidate data-confirmacion="modificar" data-titulo="¿Guardar los cambios de la reserva?" data-texto="La reserva de <?php echo escapar($reserva_editar['cliente']); ?> pasará a la nueva fecha y franja horaria.">
                <input type="hidden" name="id_reserva" value="<?php echo $reserva_editar['id_reserva']; ?>">
                <input type="hidden" name="accion" value="modificar">

                <div class="filtro">
                    <label for="editar-fecha">Día</label>
                    <input type="date" id="editar-fecha" name="fecha" min="<?php echo date('Y-m-d'); ?>" value="<?php echo escapar($reserva_editar['fecha']); ?>">
                    <small id="editar-fecha-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="editar-inicio">Desde</label>
                    <input type="time" id="editar-inicio" name="hora_inicio" min="<?php echo HORA_APERTURA; ?>" max="<?php echo HORA_CIERRE; ?>" value="<?php echo horaCorta($reserva_editar['hora_inicio']); ?>">
                    <small id="editar-inicio-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="editar-fin">Hasta</label>
                    <input type="time" id="editar-fin" name="hora_fin" min="<?php echo HORA_APERTURA; ?>" max="<?php echo HORA_CIERRE; ?>" value="<?php echo horaCorta($reserva_editar['hora_fin']); ?>">
                    <small id="editar-fin-error" class="error-campo"></small>
                </div>
                <button type="submit" class="boton-filtrar">Guardar cambios</button>
            </form>
        </section>
        <?php } ?>

        <section class="panel-historico panel-gamemasters">
            <div class="cabecera-historico-tabla">
                <h2>Nueva reserva</h2>
                <span>Horario del local: <?php echo HORA_APERTURA; ?> a <?php echo HORA_CIERRE; ?></span>
            </div>
            <!-- Antes de guardar, el servidor comprueba que no se solape con otra reserva del mismo puesto -->
            <form method="POST" action="../procs/reservas_proc.php" id="formulario-reserva" class="formulario-gamemaster" novalidate>
                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                <input type="hidden" name="accion" value="crear">

                <div class="filtro">
                    <label for="reserva-puesto">Puesto</label>
                    <select id="reserva-puesto" name="id_puesto">
                        <option value="">Elige un puesto</option>
                        <?php foreach ($puestos_por_sala as $nombre_sala => $lista) { ?>
                            <optgroup label="<?php echo escapar($nombre_sala); ?>">
                                <?php foreach ($lista as $puesto) { ?>
                                    <option value="<?php echo $puesto['id_puesto']; ?>" <?php if ($puesto['id_puesto'] == $form['id_puesto']) { echo 'selected'; } ?>><?php echo escapar($puesto['codigo'] . ' · ' . $puesto['modulo']); ?></option>
                                <?php } ?>
                            </optgroup>
                        <?php } ?>
                    </select>
                    <small id="reserva-puesto-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="reserva-cliente">Cliente</label>
                    <input type="text" id="reserva-cliente" name="cliente" maxlength="80" placeholder="Nombre o grupo" value="<?php echo escapar($form['cliente']); ?>">
                    <small id="reserva-cliente-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="reserva-fecha">Día</label>
                    <input type="date" id="reserva-fecha" name="fecha" min="<?php echo date('Y-m-d'); ?>" value="<?php echo escapar($form['fecha']); ?>">
                    <small id="reserva-fecha-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="reserva-inicio">Desde</label>
                    <input type="time" id="reserva-inicio" name="hora_inicio" min="<?php echo HORA_APERTURA; ?>" max="<?php echo HORA_CIERRE; ?>" value="<?php echo escapar($form['hora_inicio']); ?>">
                    <small id="reserva-inicio-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="reserva-fin">Hasta</label>
                    <input type="time" id="reserva-fin" name="hora_fin" min="<?php echo HORA_APERTURA; ?>" max="<?php echo HORA_CIERRE; ?>" value="<?php echo escapar($form['hora_fin']); ?>">
                    <small id="reserva-fin-error" class="error-campo"></small>
                </div>
                <button type="submit" class="boton-filtrar">Reservar</button>
            </form>
        </section>

        <!-- Filtros sumativos -->
        <form method="GET" action="reservas.php" class="caja-filtros">
            <div class="filtro">
                <label for="filtro-fecha">Día</label>
                <input type="date" name="fecha" id="filtro-fecha" value="<?php echo escapar($filtro_fecha); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-sala">Sala</label>
                <select name="id_sala" id="filtro-sala">
                    <option value="">Todas</option>
                    <?php foreach ($salas as $sala) { ?>
                        <option value="<?php echo $sala['id_sala']; ?>" <?php if ($sala['id_sala'] == $filtro_sala) { echo 'selected'; } ?>><?php echo escapar($sala['nombre']); ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro">
                <label for="filtro-usuario">Reservado por</label>
                <select name="id_usuario" id="filtro-usuario">
                    <option value="">Todos</option>
                    <?php foreach ($usuarios as $usuario) { ?>
                        <option value="<?php echo $usuario['id_usuario']; ?>" <?php if ($usuario['id_usuario'] == $filtro_usuario) { echo 'selected'; } ?>><?php echo escapar($usuario['nom_real'] . ' ' . $usuario['cognom_real']); ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro">
                <label for="filtro-estado">Estado</label>
                <select name="estado" id="filtro-estado">
                    <option value="">Todas</option>
                    <option value="pendiente" <?php if ($filtro_estado == 'pendiente') { echo 'selected'; } ?>>Pendientes y en curso</option>
                    <option value="finalizada" <?php if ($filtro_estado == 'finalizada') { echo 'selected'; } ?>>Finalizadas</option>
                    <option value="cancelada" <?php if ($filtro_estado == 'cancelada') { echo 'selected'; } ?>>Canceladas</option>
                </select>
            </div>
            <div class="filtro">
                <label for="filtro-cliente">Cliente</label>
                <input type="text" name="cliente" id="filtro-cliente" maxlength="80" value="<?php echo escapar($filtro_cliente); ?>">
            </div>
            <div class="filtro-botones">
                <button type="submit" class="boton-filtrar">Filtrar</button>
                <a href="reservas.php" class="boton-limpiar">Limpiar</a>
            </div>
        </form>

        <section class="panel-historico">
            <div class="cabecera-historico-tabla">
                <h2>Reservas</h2>
                <span><?php echo count($reservas); ?> registros</span>
            </div>
            <?php if (empty($reservas)) { ?>
                <p class="mensaje-vacio">No hay reservas con estos filtros.</p>
            <?php } else { ?>
                <div class="tabla-historico-contenedor">
                    <table class="tabla-historico">
                        <thead>
                            <tr>
                                <th>Día</th>
                                <th>Franja</th>
                                <th>Puesto</th>
                                <th>Sala · Módulo</th>
                                <th>Cliente</th>
                                <th>Reservado por</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reservas as $reserva) { ?>
                                <!-- Si la reserva es de hoy, la fila lleva la clase fila-hoy y la etiqueta "Hoy" -->
                                <tr class="<?php if ($reserva['es_hoy']) { echo 'fila-hoy '; } if ($editando && $reserva['id_reserva'] == $reserva_editar['id_reserva']) { echo 'fila-editando'; } ?>">
                                    <td>
                                        <?php echo fechaBonita($reserva['fecha']); ?>
                                        <?php if ($reserva['es_hoy']) { ?><span class="etiqueta-hoy">Hoy</span><?php } ?>
                                    </td>
                                    <td><?php echo horaCorta($reserva['hora_inicio']); ?> - <?php echo horaCorta($reserva['hora_fin']); ?></td>
                                    <td><strong><?php echo escapar($reserva['codigo']); ?></strong></td>
                                    <td>
                                        <?php if ($reserva['sala'] === null) { ?>
                                            <span class="texto-secundario">Fuera de producción</span>
                                        <?php } else { ?>
                                            <?php echo escapar($reserva['sala'] . ' · ' . $reserva['modulo']); ?>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo escapar($reserva['cliente']); ?></td>
                                    <td>
                                        <?php if ($reserva['nom_real'] === null) { ?>
                                            <span class="texto-secundario">Usuario eliminado</span>
                                        <?php } else { ?>
                                            <?php echo escapar($reserva['nom_real'] . ' ' . $reserva['cognom_real']); ?>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <span class="etiqueta-rol <?php echo $reserva['clase']; ?>">
                                            <?php if ($reserva['clase'] == 'reserva-en-curso') { ?><span class="punto-directo"></span><?php } ?>
                                            <?php echo $reserva['situacion']; ?>
                                        </span>
                                    </td>
                                    <td class="celda-acciones">
                                        <div class="grupo-acciones">
                                        <?php if ($reserva['modificable']) { ?>
                                            <a href="reservas.php?editar=<?php echo $reserva['id_reserva']; ?>" class="boton-accion-sala"><i class="fa-solid fa-pen"></i>Modificar</a>
                                        <?php } ?>
                                        <?php if ($reserva['cancelable']) { ?>
                                            <form method="POST" action="../procs/reservas_proc.php" data-confirmacion="cancelar" data-titulo="¿Cancelar la reserva de <?php echo escapar($reserva['cliente']); ?>?" data-texto="<?php echo escapar($reserva['codigo']); ?> el <?php echo fechaBonita($reserva['fecha']); ?> de <?php echo horaCorta($reserva['hora_inicio']); ?> a <?php echo horaCorta($reserva['hora_fin']); ?>. El puesto quedará libre en esa franja.">
                                                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                                <input type="hidden" name="id_reserva" value="<?php echo $reserva['id_reserva']; ?>">
                                                <input type="hidden" name="accion" value="cancelar">
                                                <button type="submit" class="boton-accion-sala boton-liberar-sala"><i class="fa-solid fa-xmark"></i>Cancelar</button>
                                            </form>
                                        <?php } ?>
                                        <?php if ($reserva['eliminable']) { ?>
                                            <form method="POST" action="../procs/reservas_proc.php" data-confirmacion="eliminar" data-titulo="¿Eliminar la reserva de <?php echo escapar($reserva['cliente']); ?>?" data-texto="<?php echo escapar($reserva['codigo']); ?> el <?php echo fechaBonita($reserva['fecha']); ?> de <?php echo horaCorta($reserva['hora_inicio']); ?> a <?php echo horaCorta($reserva['hora_fin']); ?>. Se borrará definitivamente y también desaparecerá del histórico.">
                                                <input type="hidden" name="id_reserva" value="<?php echo $reserva['id_reserva']; ?>">
                                                <input type="hidden" name="accion" value="eliminar">
                                                <button type="submit" class="boton-accion-sala boton-liberar-sala"><i class="fa-solid fa-trash"></i>Eliminar</button>
                                            </form>
                                        <?php } ?>
                                        </div>
                                    </td>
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

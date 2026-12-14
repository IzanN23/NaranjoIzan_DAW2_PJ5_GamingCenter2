<?php
// VISTA: INVENTARIO Y MANTENIMIENTO (admin, mantenimiento y gamemaster)
// Todos los puestos (llocs de joc) del local, estén en una sala o en el almacén.
// - Admin: da de alta, edita y elimina puestos del inventario.
// - Admin, mantenimiento y gamemaster: meten puestos en módulos y los retiran al almacén.
// - Admin y gamemaster: pueden ampliar un módulo lleno al añadirle un puesto.
// - Admin y mantenimiento: marcan averías (fuera de producción) y reparaciones.

require_once '../includes/proteger.php';

permitirRoles(['admin', 'mantenimiento', 'gamemaster'], $mi_rol, 'dashboard.php');

$es_admin = $mi_rol == 'admin';
$puede_averiar = $mi_rol == 'admin' || $mi_rol == 'mantenimiento';
$puede_ampliar = $mi_rol == 'admin' || $mi_rol == 'gamemaster';

// Filtros sumativos (vacíos = no filtran)
$filtro_codigo = '';
$filtro_equipo = '';
$filtro_ubicacion = '';
$filtro_operativo = '';
$filtro_estado = '';

if (isset($_GET['codigo'])) {
    $filtro_codigo = trim($_GET['codigo']);
}
if (isset($_GET['tipo_equipo'])) {
    $filtro_equipo = trim($_GET['tipo_equipo']);
}
// La sala llega como "id_sala" cuando venimos desde sala.php
if (isset($_GET['id_sala'])) {
    $filtro_ubicacion = trim($_GET['id_sala']);
}
if (isset($_GET['operativo'])) {
    $filtro_operativo = trim($_GET['operativo']);
}
if (isset($_GET['estado'])) {
    $filtro_estado = trim($_GET['estado']);
}

try {
    $stmt = $conexion->prepare("SELECT id_sala, nombre FROM salas ORDER BY id_sala");
    $stmt->execute();
    $salas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 1. Puesto a editar (solo admin)
    $editando = false;
    $puesto_form = ['id_puesto' => '', 'codigo' => '', 'tipo_equipo' => 'pc'];

    if ($es_admin && isset($_GET['editar']) && esId($_GET['editar'])) {
        $stmt = $conexion->prepare("SELECT id_puesto, codigo, tipo_equipo FROM puestos WHERE id_puesto = ?");
        $stmt->execute([$_GET['editar']]);
        $encontrado = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($encontrado) {
            $editando = true;
            $puesto_form = $encontrado;
        }
    }

    // 2. Módulos para el desplegable de "Asignar a módulo": los que tienen hueco y,
    //    si el rol puede ampliar, también los llenos (hasta el máximo de 10 puestos)
    $limite = $puede_ampliar ? "10" : "m.capacidad";
    $sql ="SELECT m.id_modulo, m.nombre, m.capacidad, s.nombre AS sala, COUNT(p.id_puesto) AS total
            FROM modulos m
            JOIN salas s ON m.id_sala = s.id_sala
            LEFT JOIN puestos p ON p.id_modulo = m.id_modulo
            GROUP BY m.id_modulo, m.nombre, m.capacidad, s.nombre, s.id_sala
            HAVING total < $limite
            ORDER BY s.id_sala, m.nombre";
    $stmt = $conexion->prepare($sql);
    $stmt->execute();
    $modulos_con_hueco = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Inventario con los filtros. LEFT JOIN porque los del almacén no tienen módulo ni sala
    $sql = "SELECT p.id_puesto, p.codigo, p.tipo_equipo, p.estado, p.operativo, p.id_modulo,
                   m.nombre AS modulo, s.nombre AS sala
            FROM puestos p
            LEFT JOIN modulos m ON p.id_modulo = m.id_modulo
            LEFT JOIN salas s ON m.id_sala = s.id_sala
            WHERE 1=1";
    $datos = [];

    if ($filtro_codigo != '') {
        $sql = $sql . " AND p.codigo LIKE ?";
        $datos[] = '%' . $filtro_codigo . '%';
    }
    if ($filtro_equipo != '') {
        $sql = $sql . " AND p.tipo_equipo = ?";
        $datos[] = $filtro_equipo;
    }
    if ($filtro_ubicacion == 'almacen') {
        $sql = $sql . " AND p.id_modulo IS NULL";
    } elseif ($filtro_ubicacion != '') {
        $sql = $sql . " AND s.id_sala = ?";
        $datos[] = $filtro_ubicacion;
    }
    if ($filtro_operativo != '') {
        $sql = $sql . " AND p.operativo = ?";
        $datos[] = $filtro_operativo;
    }
    if ($filtro_estado != '') {
        $sql = $sql . " AND p.estado = ?";
        $datos[] = $filtro_estado;
    }

    // Primero los del almacén (id_modulo NULL) y después por sala y código
    $sql = $sql . " ORDER BY p.id_modulo IS NOT NULL, s.id_sala, p.codigo";

    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $puestos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Pequeño resumen para la barra de arriba
    $sql = "SELECT
                SUM(id_modulo IS NOT NULL) AS en_produccion,
                SUM(id_modulo IS NULL AND operativo = 'operatiu') AS en_almacen,
                SUM(operativo = 'averiat') AS averiados
            FROM puestos";
    $stmt = $conexion->prepare($sql);
    $stmt->execute();
    $resumen = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al cargar el inventario: " . $e->getMessage();
    die();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventario - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<!-- pagina-gestion + seccion-inventario: estilo neón de las pantallas de gestión, en verde (styles.css) -->
<body class="pagina-historico pagina-gestion seccion-inventario">
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo"><i class="fa-solid fa-screwdriver-wrench"></i>Inventario y mantenimiento</h1>
        <div class="cabecera-acciones">
            <?php if ($es_admin) { ?>
                <a href="gestion_modulos.php" class="boton-cabecera">Módulos</a>
            <?php } ?>
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>
        </div>
    </header>

    <?php include '../includes/avisos.php'; ?>

    <main class="contenido-historico">
        <!-- Resumen del inventario -->
        <div class="resumen-salas">
            <div class="resumen-sala"><span class="resumen-nombre">En producción</span><span class="resumen-total"><?php echo $resumen['en_produccion']; ?></span></div>
            <div class="resumen-sala"><span class="resumen-nombre">En almacén y operativos</span><span class="resumen-total"><?php echo $resumen['en_almacen']; ?></span></div>
            <div class="resumen-sala"><span class="resumen-nombre">Averiados</span><span class="resumen-total estado-ocupado"><?php echo $resumen['averiados']; ?></span></div>
        </div>

        <?php if ($es_admin) { ?>
            <!-- Alta / edición de puestos: un puesto nuevo siempre entra en el almacén -->
            <section class="panel-historico panel-gamemasters">
                <div class="cabecera-historico-tabla">
                    <?php if ($editando) { ?>
                        <h2>Editar puesto: <?php echo escapar($puesto_form['codigo']); ?></h2>
                        <a href="inventario.php" class="boton-limpiar">Cancelar edición</a>
                    <?php } else { ?>
                        <h2>Dar de alta un puesto en el inventario</h2>
                    <?php } ?>
                </div>
                <form method="POST" action="../procs/puestos_proc.php" id="formulario-puesto" class="formulario-gamemaster" novalidate
                    <?php if ($editando) { ?>data-confirmacion="editar" data-titulo="¿Guardar los cambios del puesto?" data-texto="Se cambiará el código o el tipo de equipo."<?php } ?>>
                    <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                    <input type="hidden" name="id_puesto" value="<?php echo $puesto_form['id_puesto']; ?>">
                    <input type="hidden" name="accion" value="<?php echo $editando ? 'editar' : 'crear'; ?>">
                    <div class="filtro">
                        <label for="puesto-codigo">Código</label>
                        <input type="text" id="puesto-codigo" name="codigo" maxlength="20" placeholder="Ej: PC-43" value="<?php echo escapar($puesto_form['codigo']); ?>">
                        <small id="puesto-codigo-error" class="error-campo"></small>
                    </div>
                    <div class="filtro">
                        <label for="puesto-equipo">Tipo de equipo</label>
                        <select id="puesto-equipo" name="tipo_equipo">
                            <?php foreach (NOMBRES_EQUIPO as $valor => $texto) { ?>
                                <option value="<?php echo $valor; ?>" <?php if ($valor == $puesto_form['tipo_equipo']) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <button type="submit" class="boton-filtrar"><?php echo $editando ? 'Guardar cambios' : 'Dar de alta'; ?></button>
                </form>
            </section>
        <?php } ?>

        <!-- Filtros sumativos -->
        <form method="GET" action="inventario.php" class="caja-filtros">
            <div class="filtro">
                <label for="filtro-codigo">Código</label>
                <input type="text" name="codigo" id="filtro-codigo" maxlength="20" placeholder="PC, VR-0..." value="<?php echo escapar($filtro_codigo); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-equipo">Equipo</label>
                <select name="tipo_equipo" id="filtro-equipo">
                    <option value="">Todos</option>
                    <?php foreach (NOMBRES_EQUIPO as $valor => $texto) { ?>
                        <option value="<?php echo $valor; ?>" <?php if ($valor == $filtro_equipo) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro">
                <label for="filtro-ubicacion">Ubicación</label>
                <select name="id_sala" id="filtro-ubicacion">
                    <option value="">Todas</option>
                    <option value="almacen" <?php if ($filtro_ubicacion == 'almacen') { echo 'selected'; } ?>>Almacén</option>
                    <?php foreach ($salas as $sala) { ?>
                        <option value="<?php echo $sala['id_sala']; ?>" <?php if ($sala['id_sala'] == $filtro_ubicacion) { echo 'selected'; } ?>><?php echo escapar($sala['nombre']); ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro">
                <label for="filtro-operativo">Funcionamiento</label>
                <select name="operativo" id="filtro-operativo">
                    <option value="">Todos</option>
                    <option value="operatiu" <?php if ($filtro_operativo == 'operatiu') { echo 'selected'; } ?>>Operativo</option>
                    <option value="averiat" <?php if ($filtro_operativo == 'averiat') { echo 'selected'; } ?>>Averiado</option>
                </select>
            </div>
            <div class="filtro">
                <label for="filtro-estado">Uso</label>
                <select name="estado" id="filtro-estado">
                    <option value="">Todos</option>
                    <option value="lliure" <?php if ($filtro_estado == 'lliure') { echo 'selected'; } ?>>Libre</option>
                    <option value="ocupat" <?php if ($filtro_estado == 'ocupat') { echo 'selected'; } ?>>Ocupado</option>
                </select>
            </div>
            <div class="filtro-botones">
                <button type="submit" class="boton-filtrar">Filtrar</button>
                <a href="inventario.php" class="boton-limpiar">Limpiar</a>
            </div>
        </form>

        <section class="panel-historico">
            <div class="cabecera-historico-tabla">
                <h2>Puestos</h2>
                <span><?php echo count($puestos); ?> registros</span>
            </div>
            <?php if (empty($puestos)) { ?>
                <p class="mensaje-vacio">No hay puestos que coincidan con los filtros.</p>
            <?php } else { ?>
                <div class="tabla-historico-contenedor">
                    <table class="tabla-historico">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Equipo</th>
                                <th>Ubicación</th>
                                <th>Uso</th>
                                <th>Funcionamiento</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($puestos as $puesto) { ?>
                                <tr>
                                    <td><strong><?php echo escapar($puesto['codigo']); ?></strong></td>
                                    <td><?php echo NOMBRES_EQUIPO[$puesto['tipo_equipo']]; ?></td>
                                    <td>
                                        <?php if ($puesto['id_modulo'] === null) { ?>
                                            <span class="texto-secundario">Almacén</span>
                                        <?php } else { ?>
                                            <?php echo escapar($puesto['sala']); ?> · <?php echo escapar($puesto['modulo']); ?>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <?php if ($puesto['estado'] == 'ocupat') { ?>
                                            <span class="estado-ocupado">Ocupado</span>
                                        <?php } else { ?>
                                            <span class="estado-libre">Libre</span>
                                        <?php } ?>
                                    </td>
                                    <td>
                                        <?php if ($puesto['operativo'] == 'averiat') { ?>
                                            <span class="etiqueta-rol rol-averiado">Averiado</span>
                                        <?php } else { ?>
                                            <span class="etiqueta-rol rol-operativo">Operativo</span>
                                        <?php } ?>
                                    </td>
                                    <td class="celda-acciones">
                                        <!-- Todos los botones dentro de un div flex para que vayan en una sola línea -->
                                        <div class="grupo-acciones">
                                        <?php if ($puesto['operativo'] == 'averiat' && !$puede_averiar) { ?>
                                            <span class="texto-secundario">Pendiente de reparar</span>
                                        <?php } elseif ($puesto['operativo'] == 'averiat') { ?>
                                            <!-- Averiado: solo se puede marcar como reparado (vuelve al almacén operativo) -->
                                            <form method="POST" action="../procs/puestos_proc.php" data-confirmacion="reparar" data-titulo="¿<?php echo escapar($puesto['codigo']); ?> ya está reparado?" data-texto="Quedará operativo en el almacén y se podrá meter en cualquier módulo.">
                                                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                                <input type="hidden" name="id_puesto" value="<?php echo $puesto['id_puesto']; ?>">
                                                <input type="hidden" name="accion" value="reparar">
                                                <button type="submit" class="boton-accion-sala"><i class="fa-solid fa-check"></i>Marcar reparado</button>
                                            </form>
                                        <?php } elseif ($puesto['id_modulo'] === null) { ?>
                                            <!-- En el almacén y operativo: se puede meter en un módulo con hueco -->
                                            <form method="POST" action="../procs/puestos_proc.php" class="formulario-asignar" data-confirmacion="asignar" data-titulo="¿Añadir <?php echo escapar($puesto['codigo']); ?> al módulo elegido?" data-texto="El puesto pasará a estar en producción. Si el módulo está lleno, se ampliará.">
                                                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                                <input type="hidden" name="id_puesto" value="<?php echo $puesto['id_puesto']; ?>">
                                                <input type="hidden" name="accion" value="asignar">
                                                <select name="id_modulo" aria-label="Módulo de destino" required>
                                                    <option value="">Elige módulo</option>
                                                    <?php foreach ($modulos_con_hueco as $modulo) { ?>
                                                        <option value="<?php echo $modulo['id_modulo']; ?>"><?php echo escapar($modulo['sala'] . ' · ' . $modulo['nombre'] . ' (' . $modulo['total'] . '/' . $modulo['capacidad'] . ')' . ($modulo['total'] >= $modulo['capacidad'] ? ' - ampliar' : '')); ?></option>
                                                    <?php } ?>
                                                </select>
                                                <button type="submit" class="boton-accion-sala"><i class="fa-solid fa-plus"></i>Añadir</button>
                                            </form>
                                        <?php } else { ?>
                                            <!-- En producción: se puede retirar al almacén -->
                                            <form method="POST" action="../procs/puestos_proc.php" data-confirmacion="retirar" data-titulo="¿Retirar <?php echo escapar($puesto['codigo']); ?> al almacén?" data-texto="Dejará de estar en <?php echo escapar($puesto['sala']); ?>. Tiene que estar libre y sin reservas pendientes.">
                                                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                                <input type="hidden" name="id_puesto" value="<?php echo $puesto['id_puesto']; ?>">
                                                <input type="hidden" name="accion" value="retirar">
                                                <button type="submit" class="boton-accion-sala" <?php if ($puesto['estado'] == 'ocupat') { echo 'disabled title="Está ocupado"'; } ?>><i class="fa-solid fa-box-archive"></i>Retirar</button>
                                            </form>
                                        <?php } ?>

                                        <?php if ($puesto['operativo'] == 'operatiu' && $puede_averiar) { ?>
                                            <!-- Avería: script.js pide el motivo en un SweetAlert y lo mete en el campo oculto -->
                                            <form method="POST" action="../procs/puestos_proc.php" data-confirmacion="averia" data-titulo="Retirar <?php echo escapar($puesto['codigo']); ?> de producción" data-texto="Escribe qué le pasa. Sus reservas pendientes se cancelarán.">
                                                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                                <input type="hidden" name="id_puesto" value="<?php echo $puesto['id_puesto']; ?>">
                                                <input type="hidden" name="accion" value="averia">
                                                <input type="hidden" name="motivo" value="">
                                                <button type="submit" class="boton-accion-sala boton-liberar-sala" <?php if ($puesto['estado'] == 'ocupat') { echo 'disabled title="Está ocupado"'; } ?>><i class="fa-solid fa-triangle-exclamation"></i>Avería</button>
                                            </form>
                                        <?php } ?>

                                        <?php if ($es_admin && $puesto['id_modulo'] === null) { ?>
                                            <a href="inventario.php?editar=<?php echo $puesto['id_puesto']; ?>" class="boton-accion-sala"><i class="fa-solid fa-pen"></i>Editar</a>
                                            <form method="POST" action="../procs/puestos_proc.php" data-confirmacion="eliminar" data-titulo="¿Dar de baja <?php echo escapar($puesto['codigo']); ?>?" data-texto="Se borrará del inventario. Solo es posible si nunca se ha usado.">
                                                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                                <input type="hidden" name="id_puesto" value="<?php echo $puesto['id_puesto']; ?>">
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

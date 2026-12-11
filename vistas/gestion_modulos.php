<?php
// VISTA: GESTIÓN DE MÓDULOS (solo admin)
// Un módulo es un grupo de puestos dentro de una sala (Squad, Dúo, Party o Solo) con una capacidad máxima.
// Los puestos se meten y se sacan desde el Inventario.

require_once '../includes/proteger.php';

permitirRoles(['admin'], $mi_rol, 'dashboard.php');

$filtro_sala = '';
$filtro_tipo = '';
$filtro_nombre = '';
$filtro_hueco = '';

if (isset($_GET['id_sala'])) {
    $filtro_sala = trim($_GET['id_sala']);
}
if (isset($_GET['tipo'])) {
    $filtro_tipo = trim($_GET['tipo']);
}
if (isset($_GET['nombre'])) {
    $filtro_nombre = trim($_GET['nombre']);
}
if (isset($_GET['hueco'])) {
    $filtro_hueco = trim($_GET['hueco']);
}

try {
    $stmt = $conexion->prepare("SELECT id_sala, nombre FROM salas ORDER BY id_sala");
    $stmt->execute();
    $salas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 1. Módulo a editar
    $editando = false;
    $modulo_form = ['id_modulo' => '', 'id_sala' => '', 'nombre' => '', 'tipo' => 'duo', 'capacidad' => 2];

    if (isset($_GET['editar']) && esId($_GET['editar'])) {
        $stmt = $conexion->prepare("SELECT id_modulo, id_sala, nombre, tipo, capacidad FROM modulos WHERE id_modulo = ?");
        $stmt->execute([$_GET['editar']]);
        $encontrado = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($encontrado) {
            $editando = true;
            $modulo_form = $encontrado;
        }
    }

    // 2. Listado: GROUP_CONCAT junta los códigos de los puestos de cada módulo en un texto
    $sql = "SELECT m.id_modulo, m.nombre, m.tipo, m.capacidad, s.nombre AS sala,
                   COUNT(p.id_puesto) AS total_puestos,
                   GROUP_CONCAT(p.codigo ORDER BY p.codigo SEPARATOR ', ') AS codigos
            FROM modulos m
            JOIN salas s ON m.id_sala = s.id_sala
            LEFT JOIN puestos p ON p.id_modulo = m.id_modulo
            WHERE 1=1";
    $datos = [];

    if ($filtro_sala != '') {
        $sql = $sql . " AND m.id_sala = ?";
        $datos[] = $filtro_sala;
    }
    if ($filtro_tipo != '') {
        $sql = $sql . " AND m.tipo = ?";
        $datos[] = $filtro_tipo;
    }
    if ($filtro_nombre != '') {
        $sql = $sql . " AND m.nombre LIKE ?";
        $datos[] = '%' . $filtro_nombre . '%';
    }

    $sql = $sql . " GROUP BY m.id_modulo, m.nombre, m.tipo, m.capacidad, s.nombre, s.id_sala";

    // HAVING filtra después de agrupar: así podemos usar el COUNT de puestos
    if ($filtro_hueco == 'si') {
        $sql = $sql . " HAVING total_puestos < m.capacidad";
    } elseif ($filtro_hueco == 'no') {
        $sql = $sql . " HAVING total_puestos >= m.capacidad";
    }

    $sql = $sql . " ORDER BY s.id_sala, m.nombre";

    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al cargar los módulos: " . $e->getMessage();
    die();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Módulos - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<!-- pagina-gestion + seccion-modulos: estilo neón de las pantallas de gestión, en morado (styles.css) -->
<body class="pagina-historico pagina-gestion seccion-modulos">
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo"><i class="fa-solid fa-table-cells-large"></i>Gestión de módulos</h1>
        <div class="cabecera-acciones">
            <a href="gestion_salas.php" class="boton-cabecera">Salas</a>
            <a href="inventario.php" class="boton-cabecera">Inventario</a>
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>
        </div>
    </header>

    <?php include '../includes/avisos.php'; ?>

    <main class="contenido-historico">
        <section class="panel-historico panel-gamemasters">
            <div class="cabecera-historico-tabla">
                <?php if ($editando) { ?>
                    <h2>Editar módulo: <?php echo escapar($modulo_form['nombre']); ?></h2>
                    <a href="gestion_modulos.php" class="boton-limpiar">Cancelar edición</a>
                <?php } else { ?>
                    <h2>Añadir módulo</h2>
                <?php } ?>
            </div>

            <form method="POST" action="../procs/modulos_proc.php" id="formulario-modulo" class="formulario-gamemaster" novalidate
                <?php if ($editando) { ?>data-confirmacion="editar" data-titulo="¿Guardar los cambios del módulo?" data-texto="La capacidad no puede ser menor que los puestos que ya tiene."<?php } ?>>
                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                <input type="hidden" name="id_modulo" value="<?php echo $modulo_form['id_modulo']; ?>">
                <input type="hidden" name="accion" value="<?php echo $editando ? 'editar' : 'crear'; ?>">

                <div class="filtro">
                    <label for="modulo-sala">Sala</label>
                    <select id="modulo-sala" name="id_sala">
                        <option value="">Elige una sala</option>
                        <?php foreach ($salas as $sala) { ?>
                            <option value="<?php echo $sala['id_sala']; ?>" <?php if ($sala['id_sala'] == $modulo_form['id_sala']) { echo 'selected'; } ?>><?php echo escapar($sala['nombre']); ?></option>
                        <?php } ?>
                    </select>
                    <small id="modulo-sala-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="modulo-nombre">Nombre</label>
                    <input type="text" id="modulo-nombre" name="nombre" maxlength="50" placeholder="Ej: Dúo C" value="<?php echo escapar($modulo_form['nombre']); ?>">
                    <small id="modulo-nombre-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="modulo-tipo">Tipo</label>
                    <select id="modulo-tipo" name="tipo">
                        <?php foreach (NOMBRES_TIPO_MODULO as $valor => $texto) { ?>
                            <option value="<?php echo $valor; ?>" <?php if ($valor == $modulo_form['tipo']) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="filtro">
                    <label for="modulo-capacidad">Capacidad (1 a 10)</label>
                    <input type="number" id="modulo-capacidad" name="capacidad" min="1" max="10" value="<?php echo escapar($modulo_form['capacidad']); ?>">
                    <small id="modulo-capacidad-error" class="error-campo"></small>
                </div>
                <button type="submit" class="boton-filtrar"><?php echo $editando ? 'Guardar cambios' : 'Crear módulo'; ?></button>
            </form>
        </section>

        <!-- Filtros sumativos -->
        <form method="GET" action="gestion_modulos.php" class="caja-filtros">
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
                <label for="filtro-tipo">Tipo</label>
                <select name="tipo" id="filtro-tipo">
                    <option value="">Todos</option>
                    <?php foreach (NOMBRES_TIPO_MODULO as $valor => $texto) { ?>
                        <option value="<?php echo $valor; ?>" <?php if ($valor == $filtro_tipo) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro">
                <label for="filtro-nombre">Nombre</label>
                <input type="text" name="nombre" id="filtro-nombre" maxlength="50" value="<?php echo escapar($filtro_nombre); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-hueco">Ocupación del módulo</label>
                <select name="hueco" id="filtro-hueco">
                    <option value="">Todos</option>
                    <option value="si" <?php if ($filtro_hueco == 'si') { echo 'selected'; } ?>>Con hueco libre</option>
                    <option value="no" <?php if ($filtro_hueco == 'no') { echo 'selected'; } ?>>Completos</option>
                </select>
            </div>
            <div class="filtro-botones">
                <button type="submit" class="boton-filtrar">Filtrar</button>
                <a href="gestion_modulos.php" class="boton-limpiar">Limpiar</a>
            </div>
        </form>

        <section class="panel-historico">
            <div class="cabecera-historico-tabla">
                <h2>Módulos</h2>
                <span><?php echo count($modulos); ?> registros</span>
            </div>
            <?php if (empty($modulos)) { ?>
                <p class="mensaje-vacio">No hay módulos que coincidan con los filtros.</p>
            <?php } else { ?>
                <div class="tabla-historico-contenedor">
                    <table class="tabla-historico">
                        <thead>
                            <tr>
                                <th>Sala</th>
                                <th>Módulo</th>
                                <th>Tipo</th>
                                <th>Puestos</th>
                                <th>Códigos</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($modulos as $modulo) { ?>
                                <tr>
                                    <td><?php echo escapar($modulo['sala']); ?></td>
                                    <td><?php echo escapar($modulo['nombre']); ?></td>
                                    <td><?php echo NOMBRES_TIPO_MODULO[$modulo['tipo']]; ?></td>
                                    <td>
                                        <?php if ($modulo['total_puestos'] < $modulo['capacidad']) { ?>
                                            <span class="estado-reservado"><?php echo $modulo['total_puestos']; ?>/<?php echo $modulo['capacidad']; ?></span>
                                        <?php } else { ?>
                                            <span class="estado-libre"><?php echo $modulo['total_puestos']; ?>/<?php echo $modulo['capacidad']; ?></span>
                                        <?php } ?>
                                    </td>
                                    <td><?php echo escapar($modulo['codigos'] ?? '—'); ?></td>
                                    <td class="celda-acciones">
                                        <div class="grupo-acciones">
                                        <a href="gestion_modulos.php?editar=<?php echo $modulo['id_modulo']; ?>" class="boton-accion-sala"><i class="fa-solid fa-pen"></i>Editar</a>
                                        <form method="POST" action="../procs/modulos_proc.php" data-confirmacion="eliminar" data-titulo="¿Eliminar el módulo <?php echo escapar($modulo['nombre']); ?>?" data-texto="Sus puestos volverán al almacén del inventario.">
                                            <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                            <input type="hidden" name="id_modulo" value="<?php echo $modulo['id_modulo']; ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <button type="submit" class="boton-accion-sala boton-liberar-sala"><i class="fa-solid fa-trash"></i>Eliminar</button>
                                        </form>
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

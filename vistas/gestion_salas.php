<?php
// VISTA: GESTIÓN DE SALAS (solo admin)
// Crear, editar (incluida la imagen) y eliminar salas, con filtros sumativos por nombre y tipo.

require_once '../includes/proteger.php';

permitirRoles(['admin'], $mi_rol, 'dashboard.php');

$filtro_nombre = '';
$filtro_tipo = '';

if (isset($_GET['nombre'])) {
    $filtro_nombre = trim($_GET['nombre']);
}
if (isset($_GET['tipo'])) {
    $filtro_tipo = trim($_GET['tipo']);
}

try {
    // 1. Sala a editar (si llega ?editar=id)
    $editando = false;
    $sala_form = ['id_sala' => '', 'nombre' => '', 'tipo' => 'pc', 'imagen' => ''];

    if (isset($_GET['editar']) && esId($_GET['editar'])) {
        $stmt = $conexion->prepare("SELECT id_sala, nombre, tipo, imagen FROM salas WHERE id_sala = ?");
        $stmt->execute([$_GET['editar']]);
        $encontrada = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($encontrada) {
            $editando = true;
            $sala_form = $encontrada;
        }
    }

    // 2. Listado con número de módulos y de puestos de cada sala.
    //    LEFT JOIN para que salgan también las salas vacías; COUNT(DISTINCT) para no contar repetidos
    $sql = "SELECT s.id_sala, s.nombre, s.tipo, s.imagen,
                   COUNT(DISTINCT m.id_modulo) AS total_modulos,
                   COUNT(p.id_puesto) AS total_puestos
            FROM salas s
            LEFT JOIN modulos m ON m.id_sala = s.id_sala
            LEFT JOIN puestos p ON p.id_modulo = m.id_modulo
            WHERE 1=1";
    $datos = [];

    if ($filtro_nombre != '') {
        $sql = $sql . " AND s.nombre LIKE ?";
        $datos[] = '%' . $filtro_nombre . '%';
    }
    if ($filtro_tipo != '') {
        $sql = $sql . " AND s.tipo = ?";
        $datos[] = $filtro_tipo;
    }

    $sql = $sql . " GROUP BY s.id_sala, s.nombre, s.tipo, s.imagen ORDER BY s.id_sala";

    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $salas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error al cargar las salas: " . $e->getMessage();
    die();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salas - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<!-- pagina-gestion + seccion-salas: estilo neón de las pantallas de gestión, en azul (styles.css) -->
<body class="pagina-historico pagina-gestion seccion-salas">
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo"><i class="fa-solid fa-door-open"></i>Gestión de salas</h1>
        <div class="cabecera-acciones">
            <a href="gestion_modulos.php" class="boton-cabecera">Módulos</a>
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>
        </div>
    </header>

    <?php include '../includes/avisos.php'; ?>

    <main class="contenido-historico">
        <section class="panel-historico panel-gamemasters">
            <div class="cabecera-historico-tabla">
                <?php if ($editando) { ?>
                    <h2>Editar sala: <?php echo escapar($sala_form['nombre']); ?></h2>
                    <a href="gestion_salas.php" class="boton-limpiar">Cancelar edición</a>
                <?php } else { ?>
                    <h2>Añadir sala</h2>
                <?php } ?>
            </div>

            <!-- enctype multipart/form-data: sin esto el fichero no se sube -->
            <form method="POST" action="../procs/salas_proc.php" enctype="multipart/form-data" id="formulario-sala-admin" class="formulario-gamemaster" novalidate
                <?php if ($editando) { ?>data-confirmacion="editar" data-titulo="¿Guardar los cambios de la sala?" data-texto="Si has elegido una imagen nueva, sustituirá a la actual."<?php } ?>>
                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                <input type="hidden" name="id_sala" value="<?php echo $sala_form['id_sala']; ?>">
                <input type="hidden" name="accion" value="<?php echo $editando ? 'editar' : 'crear'; ?>">
                <!-- Tamaño máximo en bytes (2 MB). Tiene que ir antes del input file -->
                <input type="hidden" name="MAX_FILE_SIZE" value="2097152">

                <div class="filtro">
                    <label for="sala-nombre">Nombre</label>
                    <input type="text" id="sala-nombre" name="nombre" maxlength="50" value="<?php echo escapar($sala_form['nombre']); ?>">
                    <small id="sala-nombre-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="sala-tipo">Tipo</label>
                    <select id="sala-tipo" name="tipo">
                        <?php foreach (NOMBRES_TIPO_SALA as $valor => $texto) { ?>
                            <option value="<?php echo $valor; ?>" <?php if ($valor == $sala_form['tipo']) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="filtro">
                    <label for="sala-imagen"><?php echo $editando ? 'Cambiar imagen (opcional)' : 'Imagen (jpg, png o webp, máx. 2 MB)'; ?></label>
                    <input type="file" id="sala-imagen" name="imagen" accept=".jpg,.jpeg,.png,.webp" data-opcional="<?php echo $editando ? 'si' : 'no'; ?>">
                    <small id="sala-imagen-error" class="error-campo"></small>
                </div>
                <?php if ($editando) { ?>
                    <div class="filtro">
                        <label>Imagen actual</label>
                        <img src="<?php echo escapar(imagenSala($sala_form['imagen'])); ?>" alt="" class="miniatura-tabla">
                    </div>
                <?php } ?>
                <button type="submit" class="boton-filtrar"><?php echo $editando ? 'Guardar cambios' : 'Crear sala'; ?></button>
            </form>
        </section>

        <!-- Filtros sumativos -->
        <form method="GET" action="gestion_salas.php" class="caja-filtros">
            <div class="filtro">
                <label for="filtro-nombre">Nombre</label>
                <input type="text" name="nombre" id="filtro-nombre" maxlength="50" value="<?php echo escapar($filtro_nombre); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-tipo">Tipo</label>
                <select name="tipo" id="filtro-tipo">
                    <option value="">Todos</option>
                    <?php foreach (NOMBRES_TIPO_SALA as $valor => $texto) { ?>
                        <option value="<?php echo $valor; ?>" <?php if ($valor == $filtro_tipo) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro-botones">
                <button type="submit" class="boton-filtrar">Filtrar</button>
                <a href="gestion_salas.php" class="boton-limpiar">Limpiar</a>
            </div>
        </form>

        <section class="panel-historico">
            <div class="cabecera-historico-tabla">
                <h2>Salas</h2>
                <span><?php echo count($salas); ?> registros</span>
            </div>
            <?php if (empty($salas)) { ?>
                <p class="mensaje-vacio">No hay salas que coincidan con los filtros.</p>
            <?php } else { ?>
                <!-- Cada sala es una tarjeta con su imagen grande arriba. La clase tarjeta-pc,
                     tarjeta-consola o tarjeta-vip (las mismas del panel) le da el color según el tipo -->
                <div class="rejilla-salas">
                    <?php foreach ($salas as $sala) { ?>
                        <article class="tarjeta-sala tarjeta-<?php echo $sala['tipo']; ?>">
                            <img src="<?php echo escapar(imagenSala($sala['imagen'])); ?>" alt="Imagen de <?php echo escapar($sala['nombre']); ?>" class="imagen-tarjeta-sala">
                            <div class="cuerpo-tarjeta-sala">
                                <span class="etiqueta-rol tipo-tarjeta-sala"><?php echo NOMBRES_TIPO_SALA[$sala['tipo']]; ?></span>
                                <h3><?php echo escapar($sala['nombre']); ?></h3>
                                <p class="datos-tarjeta-sala">
                                    <span><i class="fa-solid fa-table-cells-large"></i><?php echo $sala['total_modulos']; ?> módulos</span>
                                    <span><i class="fa-solid fa-desktop"></i><?php echo $sala['total_puestos']; ?> puestos</span>
                                </p>
                                <div class="grupo-acciones">
                                    <a href="gestion_salas.php?editar=<?php echo $sala['id_sala']; ?>" class="boton-accion-sala"><i class="fa-solid fa-pen"></i>Editar</a>
                                    <form method="POST" action="../procs/salas_proc.php" data-confirmacion="eliminar" data-titulo="¿Eliminar <?php echo escapar($sala['nombre']); ?>?" data-texto="Solo se puede eliminar una sala sin módulos. Esta acción no se puede deshacer.">
                                        <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                        <input type="hidden" name="id_sala" value="<?php echo $sala['id_sala']; ?>">
                                        <input type="hidden" name="accion" value="eliminar">
                                        <button type="submit" class="boton-accion-sala boton-liberar-sala" <?php if ($sala['total_modulos'] > 0) { echo 'disabled title="Primero elimina sus módulos"'; } ?>><i class="fa-solid fa-trash"></i>Eliminar</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php } ?>
                </div>
            <?php } ?>
        </section>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
    <script src="../js/script.js"></script>
</body>
</html>

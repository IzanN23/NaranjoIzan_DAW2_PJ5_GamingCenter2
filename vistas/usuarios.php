<?php
// VISTA: GESTIÓN DE USUARIOS (solo admin)
// Arriba el formulario para crear (o editar, si llega ?editar=id) y abajo el listado
// con filtros sumativos: se pueden combinar usuario, nombre, apellido y rol a la vez.

require_once '../includes/proteger.php';

permitirRoles(['admin'], $mi_rol, 'dashboard.php');

// Filtros que llegan por GET (vacíos = no filtran)
$filtro_username = '';
$filtro_nombre = '';
$filtro_apellido = '';
$filtro_rol = '';

if (isset($_GET['username'])) {
    $filtro_username = trim($_GET['username']);
}
if (isset($_GET['nombre'])) {
    $filtro_nombre = trim($_GET['nombre']);
}
if (isset($_GET['apellido'])) {
    $filtro_apellido = trim($_GET['apellido']);
}
if (isset($_GET['rol'])) {
    $filtro_rol = trim($_GET['rol']);
}

try {
    // 1. Si nos piden editar un usuario, lo cargamos para rellenar el formulario
    $editando = false;
    $usuario_form = ['id_usuario' => '', 'username' => '', 'nom_real' => '', 'cognom_real' => '', 'rol' => 'gamemaster'];

    if (isset($_GET['editar']) && esId($_GET['editar'])) {
        $stmt = $conexion->prepare("SELECT id_usuario, username, nom_real, cognom_real, rol FROM usuarios WHERE id_usuario = ?");
        $stmt->execute([$_GET['editar']]);
        $encontrado = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($encontrado) {
            $editando = true;
            $usuario_form = $encontrado;
        }
    }

    // 2. Listado con los filtros. Cada filtro rellenado añade un AND (por eso son sumativos)
    $sql = "SELECT u.id_usuario, u.username, u.nom_real, u.cognom_real, u.rol,
                   (SELECT COUNT(*) FROM ocupaciones o WHERE o.id_usuario = u.id_usuario AND o.fecha_fin IS NULL) AS abiertas
            FROM usuarios u
            WHERE 1=1";
    $datos = [];

    if ($filtro_username != '') {
        $sql = $sql . " AND u.username LIKE ?";
        $datos[] = '%' . $filtro_username . '%';
    }
    if ($filtro_nombre != '') {
        $sql = $sql . " AND u.nom_real LIKE ?";
        $datos[] = '%' . $filtro_nombre . '%';
    }
    if ($filtro_apellido != '') {
        $sql = $sql . " AND u.cognom_real LIKE ?";
        $datos[] = '%' . $filtro_apellido . '%';
    }
    if ($filtro_rol != '') {
        $sql = $sql . " AND u.rol = ?";
        $datos[] = $filtro_rol;
    }

    $sql = $sql . " ORDER BY FIELD(u.rol, 'admin', 'gerente', 'gamemaster', 'mantenimiento'), u.cognom_real";

    $stmt = $conexion->prepare($sql);
    $stmt->execute($datos);
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Cuántas personas hay de cada rol (para los recuadros de arriba). Sin filtros: es el total del local
    $stmt = $conexion->prepare("SELECT rol, COUNT(*) AS total FROM usuarios GROUP BY rol");
    $stmt->execute();
    $filas_rol = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Lo pasamos a un array rol => total, empezando todos en 0 por si algún rol no tiene a nadie
    $total_por_rol = [];
    foreach (NOMBRES_ROL as $valor => $texto) {
        $total_por_rol[$valor] = 0;
    }
    foreach ($filas_rol as $fila) {
        $total_por_rol[$fila['rol']] = $fila['total'];
    }
} catch (PDOException $e) {
    echo "Error al cargar los usuarios: " . $e->getMessage();
    die();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Usuarios - Hidden Arena</title>
    <link rel="icon" type="image/png" href="../img/logo-hidden-mini.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../css/styles.css">
    <link rel="stylesheet" href="../css/responsive.css">
</head>
<!-- pagina-gestion + seccion-usuarios: estilo neón de las pantallas de gestión, en naranja (styles.css) -->
<body class="pagina-historico pagina-gestion seccion-usuarios">
    <header class="cabecera">
        <a href="dashboard.php" class="boton-volver">&lt; Volver al panel</a>
        <h1 class="cabecera-titulo"><i class="fa-solid fa-users"></i>Gestión de usuarios</h1>
        <div class="cabecera-acciones">
            <div class="usuario-activo"><i class="fa-solid fa-user"></i> <?php echo escapar($usuario_activo['nom_real']); ?> (<?php echo NOMBRES_ROL[$mi_rol]; ?>)</div>
        </div>
    </header>

    <?php include '../includes/avisos.php'; ?>

    <main class="contenido-historico">
        <!-- Resumen: cuántas personas hay de cada rol -->
        <div class="resumen-salas">
            <?php foreach (NOMBRES_ROL as $valor => $texto) { ?>
                <div class="resumen-sala">
                    <span class="resumen-nombre"><?php echo $texto; ?></span>
                    <span class="resumen-total"><?php echo $total_por_rol[$valor]; ?></span>
                </div>
            <?php } ?>
        </div>

        <!-- Formulario de alta / edición. script.js lo valida antes de enviar y PHP lo vuelve a validar -->
        <section class="panel-historico panel-gamemasters">
            <div class="cabecera-historico-tabla">
                <?php if ($editando) { ?>
                    <h2>Editar usuario: <?php echo escapar($usuario_form['username']); ?></h2>
                    <a href="usuarios.php" class="boton-limpiar">Cancelar edición</a>
                <?php } else { ?>
                    <h2>Añadir usuario</h2>
                <?php } ?>
            </div>

            <form method="POST" action="../procs/usuarios_proc.php" id="formulario-usuario" class="formulario-gamemaster" novalidate
                <?php if ($editando) { ?>data-confirmacion="editar" data-titulo="¿Guardar los cambios del usuario?" data-texto="Se actualizarán sus datos y su rol."<?php } ?>>
                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                <input type="hidden" name="id_usuario" value="<?php echo $usuario_form['id_usuario']; ?>">
                <input type="hidden" name="accion" value="<?php echo $editando ? 'editar' : 'crear'; ?>">

                <div class="filtro">
                    <label for="usuario-username">Usuario</label>
                    <input type="text" id="usuario-username" name="username" maxlength="30" value="<?php echo escapar($usuario_form['username']); ?>">
                    <small id="usuario-username-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="usuario-nombre">Nombre real</label>
                    <input type="text" id="usuario-nombre" name="nom_real" maxlength="50" value="<?php echo escapar($usuario_form['nom_real']); ?>">
                    <small id="usuario-nombre-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="usuario-apellido">Apellido real</label>
                    <input type="text" id="usuario-apellido" name="cognom_real" maxlength="80" value="<?php echo escapar($usuario_form['cognom_real']); ?>">
                    <small id="usuario-apellido-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <label for="usuario-rol">Rol</label>
                    <select id="usuario-rol" name="rol">
                        <?php foreach (NOMBRES_ROL as $valor => $texto) { ?>
                            <option value="<?php echo $valor; ?>" <?php if ($valor == $usuario_form['rol']) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                        <?php } ?>
                    </select>
                    <small id="usuario-rol-error" class="error-campo"></small>
                </div>
                <div class="filtro">
                    <?php if ($editando) { ?>
                        <label for="usuario-password">Nueva contraseña (vacía = no cambia)</label>
                    <?php } else { ?>
                        <label for="usuario-password">Contraseña (mínimo 4)</label>
                    <?php } ?>
                    <input type="password" id="usuario-password" name="password" maxlength="255" data-opcional="<?php echo $editando ? 'si' : 'no'; ?>">
                    <small id="usuario-password-error" class="error-campo"></small>
                </div>
                <button type="submit" class="boton-filtrar"><?php echo $editando ? 'Guardar cambios' : 'Crear usuario'; ?></button>
            </form>
        </section>

        <!-- Filtros sumativos -->
        <form method="GET" action="usuarios.php" class="caja-filtros">
            <div class="filtro">
                <label for="filtro-username">Usuario</label>
                <input type="text" name="username" id="filtro-username" maxlength="30" value="<?php echo escapar($filtro_username); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-nombre">Nombre</label>
                <input type="text" name="nombre" id="filtro-nombre" maxlength="50" value="<?php echo escapar($filtro_nombre); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-apellido">Apellido</label>
                <input type="text" name="apellido" id="filtro-apellido" maxlength="80" value="<?php echo escapar($filtro_apellido); ?>">
            </div>
            <div class="filtro">
                <label for="filtro-rol">Rol</label>
                <select name="rol" id="filtro-rol">
                    <option value="">Todos</option>
                    <?php foreach (NOMBRES_ROL as $valor => $texto) { ?>
                        <option value="<?php echo $valor; ?>" <?php if ($valor == $filtro_rol) { echo 'selected'; } ?>><?php echo $texto; ?></option>
                    <?php } ?>
                </select>
            </div>
            <div class="filtro-botones">
                <button type="submit" class="boton-filtrar">Filtrar</button>
                <a href="usuarios.php" class="boton-limpiar">Limpiar</a>
            </div>
        </form>

        <section class="panel-historico">
            <div class="cabecera-historico-tabla">
                <h2>Personal del local</h2>
                <span><?php echo count($usuarios); ?> registros</span>
            </div>
            <?php if (empty($usuarios)) { ?>
                <p class="mensaje-vacio">No hay usuarios que coincidan con los filtros.</p>
            <?php } else { ?>
                <div class="tabla-historico-contenedor">
                    <table class="tabla-historico">
                        <thead>
                            <tr>
                                <th>Usuario</th>
                                <th>Nombre</th>
                                <th>Apellido</th>
                                <th>Rol</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($usuarios as $usuario) { ?>
                                <?php
                                // Iniciales: primera letra del nombre y del apellido. mb_substr en vez de substr
                                // para que no se rompan las letras con tilde (Á, Ñ...), que ocupan más de un byte
                                $iniciales = mb_strtoupper(mb_substr($usuario['nom_real'], 0, 1) . mb_substr($usuario['cognom_real'], 0, 1));
                                ?>
                                <tr>
                                    <td>
                                        <!-- El círculo usa la clase rol-... para tener el color de su rol -->
                                        <div class="celda-usuario">
                                            <span class="avatar rol-<?php echo $usuario['rol']; ?>"><?php echo escapar($iniciales); ?></span>
                                            <?php echo escapar($usuario['username']); ?>
                                        </div>
                                    </td>
                                    <td><?php echo escapar($usuario['nom_real']); ?></td>
                                    <td><?php echo escapar($usuario['cognom_real']); ?></td>
                                    <td><span class="etiqueta-rol rol-<?php echo $usuario['rol']; ?>"><?php echo NOMBRES_ROL[$usuario['rol']]; ?></span></td>
                                    <td class="celda-acciones">
                                        <div class="grupo-acciones">
                                        <a href="usuarios.php?editar=<?php echo $usuario['id_usuario']; ?>" class="boton-accion-sala"><i class="fa-solid fa-pen"></i>Editar</a>
                                        <?php if ($usuario['id_usuario'] != $mi_id) { ?>
                                            <form method="POST" action="../procs/usuarios_proc.php" data-confirmacion="eliminar" data-titulo="¿Eliminar a <?php echo escapar($usuario['username']); ?>?" data-texto="Se borrará definitivamente. Su historial se conserva como 'usuario eliminado'.">
                                                <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">
                                                <input type="hidden" name="id_usuario" value="<?php echo $usuario['id_usuario']; ?>">
                                                <input type="hidden" name="accion" value="eliminar">
                                                <button type="submit" class="boton-accion-sala boton-liberar-sala" <?php if ($usuario['abiertas'] > 0) { echo 'disabled title="Tiene puestos ocupados ahora mismo"'; } ?>><i class="fa-solid fa-trash"></i>Eliminar</button>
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

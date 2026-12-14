<?php
// PROCESO: INVENTARIO Y MANTENIMIENTO DE PUESTOS
// Acciones (campo "accion" por POST desde vistas/inventario.php):
// - crear, editar, eliminar   -> solo admin (alta y baja en el inventario)
// - asignar, retirar          -> admin, mantenimiento y gamemaster (meter / sacar un puesto de un módulo)
//                                 Si el módulo está lleno, admin y gamemaster lo amplían
// - averia, reparar           -> admin y mantenimiento (retirar de producción / volver a operativo)

require_once '../includes/proteger.php';

$volver = '../vistas/inventario.php';

comprobarPost($volver);
permitirRoles(['admin', 'mantenimiento', 'gamemaster'], $mi_rol, '../vistas/dashboard.php');

$accion = $_POST['accion'] ?? '';
$id_puesto = $_POST['id_puesto'] ?? '';

// El gamemaster puede mover puestos, pero las averías y reparaciones no son cosa suya
if ($accion == 'averia' || $accion == 'reparar') {
    permitirRoles(['admin', 'mantenimiento'], $mi_rol, $volver);
}

// Condición SQL de "reserva pendiente": activa y que todavía no ha terminado
$sql_pendiente = "r.estado = 'activa' AND (r.fecha > CURDATE() OR (r.fecha = CURDATE() AND r.hora_fin > CURTIME()))";


// ---------------------------------------------------------------------
// ALTA Y EDICIÓN (solo admin)
// ---------------------------------------------------------------------
if ($accion == 'crear' || $accion == 'editar') {
    permitirRoles(['admin'], $mi_rol, $volver);

    if ($accion == 'editar') {
        $volver = '../vistas/inventario.php?editar=' . urlencode($id_puesto);
    }

    // Los códigos los guardamos siempre en mayúsculas (pc-43 -> PC-43)
    $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
    $tipo_equipo = $_POST['tipo_equipo'] ?? '';

    $error = '';
    if (!preg_match('/^[A-Z0-9-]{2,20}$/', $codigo)) {
        $error = 'El código solo puede tener letras, números y guiones (de 2 a 20). Ej: PC-43';
    } elseif (!array_key_exists($tipo_equipo, NOMBRES_EQUIPO)) {
        $error = 'El tipo de equipo no es válido.';
    } elseif ($accion == 'editar' && !esId($id_puesto)) {
        $error = 'El puesto indicado no es válido.';
    }

    if ($error != '') {
        $_SESSION['error'] = $error;
        header('Location: ' . $volver);
        exit();
    }

    try {
        if ($accion == 'crear') {
            $stmt = $conexion->prepare("SELECT id_puesto FROM puestos WHERE codigo = ?");
            $stmt->execute([$codigo]);
        } else {
            $stmt = $conexion->prepare("SELECT id_puesto FROM puestos WHERE codigo = ? AND id_puesto != ?");
            $stmt->execute([$codigo, $id_puesto]);
        }
        if ($stmt->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['error'] = 'Ya existe un puesto con el código ' . $codigo . '.';
            header('Location: ' . $volver);
            exit();
        }

        $conexion->beginTransaction();
        if ($accion == 'crear') {
            // Un puesto nuevo entra siempre en el almacén: luego se mete en un módulo
            $stmt = $conexion->prepare("INSERT INTO puestos (codigo, tipo_equipo, id_modulo, estado, operativo) VALUES (?, ?, NULL, 'lliure', 'operatiu')");
            $stmt->execute([$codigo, $tipo_equipo]);
            registrarHistorial($conexion, $mi_id, 'inventario', 'Alta en inventario del puesto ' . $codigo . ' (' . $tipo_equipo . ')');
            $_SESSION['exito'] = 'Puesto ' . $codigo . ' dado de alta en el almacén.';
        } else {
            $stmt = $conexion->prepare("UPDATE puestos SET codigo = ?, tipo_equipo = ? WHERE id_puesto = ?");
            $stmt->execute([$codigo, $tipo_equipo, $id_puesto]);
            registrarHistorial($conexion, $mi_id, 'inventario', 'Puesto modificado: ' . $codigo . ' (' . $tipo_equipo . ')');
            $_SESSION['exito'] = 'Puesto ' . $codigo . ' actualizado.';
            $volver = '../vistas/inventario.php';
        }
        $conexion->commit();
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        echo 'No se ha podido guardar el puesto: ' . $e->getMessage();
        die();
    }

    header('Location: ' . $volver);
    exit();
}


// ---------------------------------------------------------------------
// El resto de acciones trabajan sobre un puesto que ya existe: lo cargamos
// ---------------------------------------------------------------------
if (!esId($id_puesto)) {
    $_SESSION['error'] = 'El puesto indicado no es válido.';
    header('Location: ' . $volver);
    exit();
}

try {
    $sql = "SELECT p.codigo, p.estado, p.operativo, p.id_modulo, m.nombre AS modulo, s.nombre AS sala
            FROM puestos p
            LEFT JOIN modulos m ON p.id_modulo = m.id_modulo
            LEFT JOIN salas s ON m.id_sala = s.id_sala
            WHERE p.id_puesto = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->execute([$id_puesto]);
    $puesto = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo 'Error al buscar el puesto: ' . $e->getMessage();
    die();
}

if (!$puesto) {
    $_SESSION['error'] = 'Ese puesto no existe.';
    header('Location: ' . $volver);
    exit();
}

$codigo = $puesto['codigo'];

try {
    // -----------------------------------------------------------------
    // ASIGNAR: meter un puesto del almacén en un módulo con hueco
    // -----------------------------------------------------------------
    if ($accion == 'asignar') {
        $id_modulo = $_POST['id_modulo'] ?? '';

        // Regla del inventario: solo se puede meter un puesto que existe, está en el
        // almacén y funciona. Los puestos no "aparecen de la nada"
        if ($puesto['id_modulo'] !== null) {
            $_SESSION['error'] = $codigo . ' ya está en un módulo. Retíralo primero al almacén.';
        } elseif ($puesto['operativo'] == 'averiat') {
            $_SESSION['error'] = $codigo . ' está averiado: hay que repararlo antes de ponerlo en producción.';
        } elseif (!esId($id_modulo)) {
            $_SESSION['error'] = 'Elige el módulo al que quieres añadir ' . $codigo . '.';
        } else {
            $conexion->beginTransaction();

            // FOR UPDATE bloquea la fila del módulo hasta el commit: si dos personas añaden
            // a la vez un puesto al mismo módulo, la segunda espera y ve el hueco ya ocupado
            $stmt = $conexion->prepare("SELECT m.nombre, m.capacidad, s.nombre AS sala FROM modulos m JOIN salas s ON m.id_sala = s.id_sala WHERE m.id_modulo = ? FOR UPDATE");
            $stmt->execute([$id_modulo]);
            $modulo = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM puestos WHERE id_modulo = ?");
            $stmt->execute([$id_modulo]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$modulo) {
                $conexion->rollBack();
                $_SESSION['error'] = 'El módulo elegido no existe.';
            } elseif ($fila['total'] >= $modulo['capacidad'] && ($mi_rol == 'mantenimiento' || $fila['total'] >= 10)) {
                // Lleno y no se puede ampliar: por el rol o porque ya tiene el máximo
                $conexion->rollBack();
                $_SESSION['error'] = 'El módulo ' . $modulo['nombre'] . ' ya está completo (' . $modulo['capacidad'] . ' puestos).';
            } else {
                // Repetimos las condiciones en el WHERE por si alguien lo ha cambiado justo antes
                $stmt = $conexion->prepare("UPDATE puestos SET id_modulo = ? WHERE id_puesto = ? AND id_modulo IS NULL AND operativo = 'operatiu'");
                $stmt->execute([$id_modulo, $id_puesto]);

                if ($stmt->rowCount() == 1) {
                    // Si el módulo estaba lleno (un Dúo para 3 clientes), subimos su capacidad
                    if ($fila['total'] >= $modulo['capacidad']) {
                        $nueva_capacidad = $fila['total'] + 1;
                        $stmt = $conexion->prepare("UPDATE modulos SET capacidad = ? WHERE id_modulo = ?");
                        $stmt->execute([$nueva_capacidad, $id_modulo]);
                        registrarHistorial($conexion, $mi_id, 'modulo', 'Capacidad del módulo ' . $modulo['nombre'] . ' (' . $modulo['sala'] . ') ampliada a ' . $nueva_capacidad . ' puestos');
                    }
                    registrarHistorial($conexion, $mi_id, 'asignacion', $codigo . ' añadido a ' . $modulo['nombre'] . ' (' . $modulo['sala'] . ')');
                    $conexion->commit();
                    $_SESSION['exito'] = $codigo . ' ya está en ' . $modulo['nombre'] . ' (' . $modulo['sala'] . ').';
                } else {
                    $conexion->rollBack();
                    $_SESSION['error'] = 'No se ha podido añadir el puesto: alguien lo acaba de modificar.';
                }
            }
        }

    // -----------------------------------------------------------------
    // RETIRAR: sacar un puesto de su módulo y devolverlo al almacén
    // -----------------------------------------------------------------
    } elseif ($accion == 'retirar') {
        $stmt = $conexion->prepare("SELECT COUNT(*) AS total FROM reservas r WHERE r.id_puesto = ? AND " . $sql_pendiente);
        $stmt->execute([$id_puesto]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($puesto['id_modulo'] === null) {
            $_SESSION['error'] = $codigo . ' ya está en el almacén.';
        } elseif ($puesto['estado'] == 'ocupat') {
            $_SESSION['error'] = $codigo . ' está ocupado: hay que liberarlo antes de retirarlo.';
        } elseif ($fila['total'] > 0) {
            $_SESSION['error'] = $codigo . ' tiene ' . textoCantidad($fila['total'], 'reserva pendiente', 'reservas pendientes') . '. Cancélalas antes de retirarlo.';
        } else {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("UPDATE puestos SET id_modulo = NULL WHERE id_puesto = ? AND estado = 'lliure'");
            $stmt->execute([$id_puesto]);
            registrarHistorial($conexion, $mi_id, 'retirada', $codigo . ' retirado de ' . $puesto['modulo'] . ' (' . $puesto['sala'] . ') al almacén');
            $conexion->commit();
            $_SESSION['exito'] = $codigo . ' ha vuelto al almacén.';
        }

    // -----------------------------------------------------------------
    // AVERÍA: retirar de producción. Sale de su módulo, queda 'averiat'
    // y sus reservas pendientes se cancelan (no se podría jugar en él)
    // -----------------------------------------------------------------
    } elseif ($accion == 'averia') {
        $motivo = trim($_POST['motivo'] ?? '');

        if ($puesto['operativo'] == 'averiat') {
            $_SESSION['error'] = $codigo . ' ya está marcado como averiado.';
        } elseif ($puesto['estado'] == 'ocupat') {
            $_SESSION['error'] = $codigo . ' está ocupado: el gamemaster tiene que liberarlo antes.';
        } elseif ($motivo == '' || mb_strlen($motivo) > 150) {
            $_SESSION['error'] = 'Escribe el motivo de la avería (máximo 150 caracteres).';
        } else {
            $conexion->beginTransaction();

            $stmt = $conexion->prepare("UPDATE reservas r SET r.estado = 'cancelada' WHERE r.id_puesto = ? AND " . $sql_pendiente);
            $stmt->execute([$id_puesto]);
            $canceladas = $stmt->rowCount();

            $stmt = $conexion->prepare("UPDATE puestos SET operativo = 'averiat', id_modulo = NULL WHERE id_puesto = ?");
            $stmt->execute([$id_puesto]);

            if ($puesto['id_modulo'] === null) {
                $donde = 'en el almacén';
            } else {
                $donde = '(' . $puesto['modulo'] . ' · ' . $puesto['sala'] . ')';
            }
            registrarHistorial($conexion, $mi_id, 'averia', $codigo . ' retirado de producción ' . $donde . '. Motivo: ' . $motivo);
            if ($canceladas > 0) {
                registrarHistorial($conexion, $mi_id, 'cancelacion', 'Se cancelan ' . $canceladas . ' reservas de ' . $codigo . ' por avería');
            }

            $conexion->commit();
            $_SESSION['exito'] = $codigo . ' está fuera de producción.';
            if ($canceladas > 0) {
                $_SESSION['exito'] = $_SESSION['exito'] . ' Se han cancelado ' . $canceladas . ' reservas: avisa a los clientes.';
            }
        }

    // -----------------------------------------------------------------
    // REPARAR: vuelve a estar operativo (en el almacén, listo para cualquier módulo)
    // -----------------------------------------------------------------
    } elseif ($accion == 'reparar') {
        if ($puesto['operativo'] != 'averiat') {
            $_SESSION['error'] = $codigo . ' no está averiado.';
        } else {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("UPDATE puestos SET operativo = 'operatiu' WHERE id_puesto = ?");
            $stmt->execute([$id_puesto]);
            registrarHistorial($conexion, $mi_id, 'reparacion', $codigo . ' reparado y operativo de nuevo (en el almacén)');
            $conexion->commit();
            $_SESSION['exito'] = $codigo . ' vuelve a estar operativo. Ya lo puedes añadir a cualquier módulo.';
        }

    // -----------------------------------------------------------------
    // ELIMINAR (solo admin): dar de baja del inventario un puesto que nunca se ha usado
    // -----------------------------------------------------------------
    } elseif ($accion == 'eliminar') {
        permitirRoles(['admin'], $mi_rol, $volver);

        $stmt = $conexion->prepare("SELECT
                                        (SELECT COUNT(*) FROM ocupaciones WHERE id_puesto = ?) AS ocupaciones,
                                        (SELECT COUNT(*) FROM reservas WHERE id_puesto = ?) AS reservas");
        $stmt->execute([$id_puesto, $id_puesto]);
        $uso = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($puesto['id_modulo'] !== null) {
            $_SESSION['error'] = 'Solo se pueden eliminar puestos que están en el almacén.';
        } elseif ($uso['ocupaciones'] > 0 || $uso['reservas'] > 0) {
            // Si lo borráramos, perderíamos su historial. Para eso está "Avería"
            $_SESSION['error'] = $codigo . ' tiene historial de uso y no se puede borrar. Si está roto, márcalo como averiado.';
        } else {
            $conexion->beginTransaction();
            $stmt = $conexion->prepare("DELETE FROM puestos WHERE id_puesto = ?");
            $stmt->execute([$id_puesto]);
            registrarHistorial($conexion, $mi_id, 'inventario', 'Baja del inventario del puesto ' . $codigo);
            $conexion->commit();
            $_SESSION['exito'] = 'Puesto ' . $codigo . ' eliminado del inventario.';
        }
    } else {
        $_SESSION['error'] = 'La acción solicitada no es válida.';
    }
} catch (PDOException $e) {
    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }
    echo 'No se ha podido completar la acción: ' . $e->getMessage();
    die();
}

header('Location: ' . $volver);
exit();
?>

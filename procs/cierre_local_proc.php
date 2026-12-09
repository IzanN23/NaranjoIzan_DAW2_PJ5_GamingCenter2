<?php
// PROCESO: CIERRE DE LOCAL
// Se llama desde el botón "Cierre de Local" de ocupados.php y libera todos los puestos.

require_once '../includes/proteger.php';

$volver = '../vistas/ocupados.php';

comprobarPost($volver);

// Solo pueden cerrar el local el admin y el gerente. Esconder el botón no basta:
// el rol se comprueba aquí también
permitirRoles(['admin', 'gerente'], $mi_rol, $volver);

// Varios cambios que van juntos, así que usamos una transacción
try {
    $conexion->beginTransaction();

    // Cerramos las ocupaciones abiertas y contamos cuántas eran para el mensaje
    $stmt1 = $conexion->prepare("UPDATE ocupaciones SET fecha_fin = NOW() WHERE fecha_fin IS NULL");
    $stmt1->execute();
    $total_cerradas = $stmt1->rowCount();

    // Dejamos libres todos los puestos ocupados
    $stmt2 = $conexion->prepare("UPDATE puestos SET estado = 'lliure' WHERE estado = 'ocupat'");
    $stmt2->execute();

    registrarHistorial($conexion, $mi_id, 'cierre', 'Cierre de local: se liberaron ' . $total_cerradas . ' puestos');

    $conexion->commit();
} catch (PDOException $e) {
    $conexion->rollBack();
    echo "Error en el cierre de local: " . $e->getMessage();
    die();
}

$_SESSION['exito'] = 'Cierre de local hecho: se han liberado ' . $total_cerradas . ' puestos.';
header('Location: ' . $volver);
exit();
?>

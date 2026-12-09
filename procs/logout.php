<?php
// PROCESO: CERRAR SESIÓN
// Se llama desde el botón "Cerrar sesión" del panel.

session_start();
session_unset();
session_destroy();

// Que con el botón "Atrás" no se vean páginas privadas guardadas en la caché
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

header('Location: ../vistas/login.php');
exit();
?>

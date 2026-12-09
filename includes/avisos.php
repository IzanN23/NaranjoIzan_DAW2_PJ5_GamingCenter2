<?php
// AVISOS DEL SERVIDOR
// Los procesos dejan un mensaje en $_SESSION['error'] o $_SESSION['exito'].
// Aquí lo pintamos en un div oculto (escapado) y script.js lo enseña en un SweetAlert.
if (isset($_SESSION['error'])) {
    echo "<div id='aviso-error' class='oculto'>" . htmlspecialchars($_SESSION['error']) . "</div>";
    unset($_SESSION['error']);
}
if (isset($_SESSION['exito'])) {
    echo "<div id='aviso-exito' class='oculto'>" . htmlspecialchars($_SESSION['exito']) . "</div>";
    unset($_SESSION['exito']);
}
?>

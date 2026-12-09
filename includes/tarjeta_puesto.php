<?php
// TARJETA DE UN PUESTO
// La incluyen sala.php y ocupados.php dentro de su foreach, con $puesto ya preparado
// (clase_estado, texto_estado, imagen, tipo_sala y, si se puede pulsar, enlace y accion).

// Si el puesto tiene enlace es un <a> y script.js pide confirmación al pulsarlo.
// Si no (ocupado por una reserva o sin permiso para tocarlo), es un <div> que solo informa
if (!empty($puesto['enlace'])) { ?>
<a href="<?php echo $puesto['enlace']; ?>" title="<?php echo $puesto['accion'] . ' ' . escapar($puesto['codigo']); ?>" data-tipo="<?php echo $puesto['tipo_sala']; ?>" data-aviso="<?php echo escapar($puesto['aviso'] ?? ''); ?>" class="tarjeta-puesto <?php echo $puesto['clase_estado']; ?>" onclick="return confirmarCambio(this)">
<?php } else { ?>
<div class="tarjeta-puesto <?php echo $puesto['clase_estado']; ?>" data-tipo="<?php echo $puesto['tipo_sala']; ?>">
<?php } ?>
    <div class="indicador-estado">
        <span class="icono-pantalla"></span>
        <span class="texto-estado"><?php echo $puesto['texto_estado']; ?></span>
    </div>
    <div class="contenedor-imagen">
        <img src="<?php echo $puesto['imagen']; ?>" alt="<?php echo escapar($puesto['codigo']); ?>" class="imagen-puesto">
    </div>
    <div class="nombre-puesto"><?php echo escapar($puesto['codigo']); ?></div>
    <?php if (isset($puesto['sala'])) { ?>
        <div class="dato-puesto"><?php echo escapar($puesto['sala']); ?></div>
    <?php } ?>
    <?php if (!empty($puesto['detalle'])) { ?>
        <div class="dato-puesto"><?php echo escapar($puesto['detalle']); ?></div>
    <?php } ?>
<?php if (!empty($puesto['enlace'])) { ?>
</a>
<?php } else { ?>
</div>
<?php } ?>

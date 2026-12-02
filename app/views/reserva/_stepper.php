<?php
$pasos_reserva = $pasos_reserva ?? [
    ['titulo' => 'Elige tu cita', 'desc' => 'Servicio, fecha y horario'],
    ['titulo' => 'Confirma el anticipo', 'desc' => 'QR o transferencia'],
    ['titulo' => 'Recibe tu detalle', 'desc' => 'Reserva registrada'],
];
$totalPasos = count($pasos_reserva);
?>
<div class="stepper stepper-rich" aria-label="Progreso de la reserva">
    <?php foreach ($pasos_reserva as $i => $info):
        $n = $i + 1;
        $c = $n < $paso ? 'done' : ($n === $paso ? 'active' : '');
        $tituloPaso = is_array($info) ? (string)($info['titulo'] ?? '') : (string)$info;
        $descPaso = is_array($info) ? (string)($info['desc'] ?? '') : '';
    ?>
        <?php if ($i > 0): ?><span class="sep" aria-hidden="true"></span><?php endif; ?>
        <div class="st <?= $c ?>" <?= $n === $paso ? 'aria-current="step"' : '' ?>>
            <b><?= $n < $paso ? '✓' : $n ?></b>
            <div class="st-text">
                <span><?= e($tituloPaso) ?></span>
                <?php if ($descPaso !== ''): ?><small><?= e($descPaso) ?></small><?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<p class="stepper-hint muted">Paso <?= (int)$paso ?> de <?= $totalPasos ?> · Completa la información con calma, puedes revisar antes de continuar.</p>

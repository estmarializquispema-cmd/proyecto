<?php
$titulo = 'Mis reservas';
$activo = 'mis_reservas';
require __DIR__ . '/../layout/header.php';
$meses = ['', 'ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
$reservas = $reservas ?? [];
?>

<div class="page-head">
    <div class="container">
        <span class="eyebrow">Tu espacio</span>
        <h1>Mis reservas</h1>
        <p>Revisa tus citas, el estado de tu pago y el saldo pendiente.</p>
    </div>
</div>

<section class="section" style="padding-top:2.5rem">
    <div class="container" style="max-width:920px">
        <p style="margin-bottom:1rem"><?= enlace_volver('panel', [], 'Volver a mi panel') ?></p>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.2rem;flex-wrap:wrap;gap:1rem">
            <div>
                <h2 style="font-size:1.8rem;margin-bottom:.2rem">Tus citas</h2>
                <p class="muted" style="font-size:.92rem">Aquí puedes revisar el estado, el pago y lo que falta hacer en cada reserva.</p>
            </div>
            <a class="btn btn-primary btn-sm" href="<?= ruta('reserva_nueva') ?>"><?= icon('plus', 16) ?> Nueva reserva</a>
        </div>

        <?php if (!$reservas): ?>
            <div class="card card-pad">
                <?= vacio('Aún no tienes reservas. Agenda tu primera cita y te guiaremos paso a paso.', 'calendar') ?>
                <div style="text-align:center">
                    <a class="btn btn-primary" href="<?= ruta('reserva_nueva') ?>">Reservar ahora</a>
                </div>
            </div>
        <?php else: ?>
        <div class="reserva-filters" id="reserva-filters">
            <button class="tab active" type="button" data-filtro="todas">Todas</button>
            <button class="tab" type="button" data-filtro="proximas">Próximas</button>
            <button class="tab" type="button" data-filtro="pasadas">Pasadas</button>
            <button class="tab" type="button" data-filtro="accion">Requieren acción</button>
        </div>
        <div class="card card-pad" id="lista-reservas">
            <?php foreach ($reservas as $r):
                $idReserva = (int)$r['id_reserva'];
                $t = strtotime((string)$r['fecha']);
                $resumen = \App\Models\Reserva::resumenPago($r);
                $estadoPago = (string)$resumen['estado'];
                $esEfectivo = (string)($r['id_metodoPago'] ?? '') === 'MP01';
                $puedeCancelar = in_array((string)$r['estado'], ['pendiente', 'confirmada'], true)
                    && (float)$resumen['pagado'] <= 0
                    && !in_array($estadoPago, ['por_verificar', 'anticipo_confirmado', 'parcial', 'pagado'], true);
            ?>
            <?php
                $fechaRes = (string)$r['fecha'];
                $esPasada = $fechaRes !== '' && $fechaRes < date('Y-m-d');
                $requiereAccion = in_array($estadoPago, ['sin_pago', 'rechazado'], true) && !$esEfectivo;
            ?>
            <div class="res-item" data-fecha="<?= e($fechaRes) ?>" data-pasada="<?= $esPasada ? '1' : '0' ?>" data-accion="<?= $requiereAccion ? '1' : '0' ?>">
                <div class="res-date">
                    <b><?= date('d', $t) ?></b>
                    <small><?= $meses[(int)date('n', $t)] ?></small>
                </div>
                <div>
                    <h3 style="font-size:1.2rem"><?= e($r['servicios'] ?? 'Tratamiento') ?></h3>
                    <span class="muted" style="font-size:.88rem">
                        <?= icon('clock', 14) ?> <?= e(substr((string)$r['hora'], 0, 5)) ?>
                        <?= icon('pin', 14) ?> <?= e($r['nombre_sucursal'] ?? 'Sucursal') ?>
                    </span>
                    <div class="summary-row" style="max-width:420px;font-size:.86rem">
                        <span>Total <?= bs($resumen['total']) ?> · Anticipo <?= bs($resumen['anticipo']) ?></span>
                        <span>Pagado <?= bs($resumen['pagado']) ?> · Saldo <?= bs($resumen['saldo']) ?></span>
                    </div>
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;margin-top:.4rem">
                        <?= estado((string)$r['estado']) ?>
                        <?= estado_pago($estadoPago) ?>
                        <?php if ($r['id_metodoPago'] ?? ''): ?>
                            <span class="muted" style="font-size:.8rem"><?= e($r['nombre_metodoPago'] ?? '') ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div style="text-align:right;display:flex;flex-direction:column;gap:.5rem;align-items:flex-end">
                    <a class="link" href="<?= ruta('reserva_recibo', ['id' => $idReserva]) ?>">Ver detalle</a>
                    <?php if (in_array($estadoPago, ['sin_pago', 'rechazado'], true) && !$esEfectivo): ?>
                        <a class="link" href="<?= ruta('reserva_pago', ['id' => $idReserva]) ?>">Pagar anticipo</a>
                    <?php endif; ?>
                    <?php if ($r['estado'] === 'atendida'): ?>
                        <a class="link" href="<?= ruta('recomendaciones') ?>">Mis recomendaciones</a>
                    <?php endif; ?>
                    <?php if ($puedeCancelar): ?>
                        <form method="post" action="<?= ruta('mis_reservas') ?>" data-confirm="¿Cancelar la reserva #<?= $idReserva ?>?" style="display:inline">
                            <?= csrf() ?>
                            <input type="hidden" name="accion" value="cancelar">
                            <input type="hidden" name="id_reserva" value="<?= $idReserva ?>">
                            <button class="link" type="submit" style="background:none;border:0;cursor:pointer;color:var(--danger)">Cancelar</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    var wrap = document.getElementById('reserva-filters');
    var lista = document.getElementById('lista-reservas');
    if (!wrap || !lista) return;
    var botones = wrap.querySelectorAll('[data-filtro]');
    var items = lista.querySelectorAll('.res-item');
    function aplicar(filtro) {
        items.forEach(function (item) {
            var pasada = item.getAttribute('data-pasada') === '1';
            var accion = item.getAttribute('data-accion') === '1';
            var visible = filtro === 'todas'
                || (filtro === 'proximas' && !pasada)
                || (filtro === 'pasadas' && pasada)
                || (filtro === 'accion' && accion);
            item.style.display = visible ? '' : 'none';
        });
    }
    botones.forEach(function (btn) {
        btn.addEventListener('click', function () {
            botones.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            aplicar(btn.getAttribute('data-filtro') || 'todas');
        });
    });
})();
</script>

<?php require __DIR__ . '/../layout/footer.php'; ?>

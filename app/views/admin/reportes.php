<?php
$titulo = 'Reportes';
$activo = 'admin_reportes';
require __DIR__ . '/../layout/admin_header.php';
$mes = $mes ?? '';
$anio = $anio ?? '';
$sucursal = $sucursal ?? '';
$sucursales = $sucursales ?? [];
$porSucursal = $porSucursal ?? [];
$promociones = $promociones ?? [];
$sucursalNombre = $sucursal === '' ? 'Todas las sucursales' : ($sucursal === 'NULL' ? 'Sin sucursal asignada' : $sucursal);
foreach ($sucursales as $s) {
    if ($s['id_sucursal'] === $sucursal) {
        $sucursalNombre = $s['nombre_sucursal'];
    }
}
$anios = $anios ?? [(int)date('Y')];
$meses = ['1' => 'Enero', '2' => 'Febrero', '3' => 'Marzo', '4' => 'Abril', '5' => 'Mayo', '6' => 'Junio', '7' => 'Julio', '8' => 'Agosto', '9' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'];
$hayFiltros = $mes !== '' || $anio !== '';


$serie = $serie ?? ['etiquetas' => [], 'compras' => [], 'montos' => [], 'reservas' => [], 'futuras' => [], 'por_mes' => false];
$porMetodo = $porMetodo ?? [];
$proximas = $proximas ?? [];
$maxMonto = max(array_merge([1.0], array_map('floatval', $serie['montos'] ?: [0])));
$maxReservas = max(array_merge([1], array_map('intval', $serie['reservas'] ?: [0])));
$totalMonto = array_sum($serie['montos']);
$totalReservas = array_sum($serie['reservas']);
$totalFuturasRango = array_sum($serie['futuras'] ?? []);
$totalProximas = count($proximas);
$pasoEtiquetas = count($serie['etiquetas']) > 24 ? 5 : (count($serie['etiquetas']) > 12 ? 2 : 1);
$periodoTexto = !empty($serie['por_mes']) ? 'por mes' : 'por día';

$maxProducto = 0.0;
foreach ($porProducto as $p) {
    $maxProducto = max($maxProducto, (float)$p['total']);
}
$maxServicio = 0;
foreach ($porServicio as $s) {
    $maxServicio = max($maxServicio, (int)$s['citas']);
}

$colores = ['#54458e', '#9b6fb5', '#d18a5c', '#3f8f6b', '#3d7fa6', '#b8801f'];
$totalMetodos = 0.0;
foreach ($porMetodo as $m) {
    $totalMetodos += (float)$m['total'];
}
$stops = [];
$leyenda = [];
$acum = 0.0;
foreach ($porMetodo as $i => $m) {
    $porc = $totalMetodos > 0 ? ((float)$m['total'] / $totalMetodos) * 100 : 0;
    $color = $colores[$i % count($colores)];
    $stops[] = $color . ' ' . round($acum, 2) . '% ' . round($acum + $porc, 2) . '%';
    $acum += $porc;
    $leyenda[] = [
        'nombre' => (string)$m['nombre'],
        'compras' => (int)$m['compras'],
        'total' => (float)$m['total'],
        'porc' => $porc,
        'color' => $color,
    ];
}
$donut = $stops ? 'conic-gradient(' . implode(', ', $stops) . ')' : 'conic-gradient(var(--lila-claro) 0 100%)';
?>

<div class="page-title">
    <div>
        <h1>Reportes</h1>
        <p class="muted">Resumen de ventas, servicios y clientes por rango de fechas.</p>
    </div>
</div>

<form class="filters panel" method="get" action="<?= BASE_URL ?>/index.php" style="display:flex;gap:.8rem;flex-wrap:wrap;align-items:flex-end;margin-bottom:1.5rem">
    <input type="hidden" name="v" value="admin_reportes">
    <div class="field" style="margin:0"><label>Desde</label><input class="input" type="date" name="desde" value="<?= e($desde) ?>"></div>
    <div class="field" style="margin:0"><label>Hasta</label><input class="input" type="date" name="hasta" value="<?= e($hasta) ?>"></div>
    <div class="field" style="margin:0"><label>Mes</label>
        <select class="input" name="mes">
            <option value="">Todos los meses</option>
            <?php foreach ($meses as $num => $nombre): ?>
                <option value="<?= $num ?>" <?= $mes === (string)$num ? 'selected' : '' ?>><?= e($nombre) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field" style="margin:0"><label>Año</label>
        <select class="input" name="anio">
            <option value="">Todos los años</option>
            <?php foreach ($anios as $a): ?>
                <option value="<?= (int)$a ?>" <?= $anio === (string)$a ? 'selected' : '' ?>><?= (int)$a ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field" style="margin:0"><label>Sucursal</label>
        <select class="input" name="sucursal">
            <option value="">Todas las sucursales</option>
            <?php foreach ($sucursales as $s): ?>
                <option value="<?= e($s['id_sucursal']) ?>" <?= $sucursal === $s['id_sucursal'] ? 'selected' : '' ?>><?= e($s['nombre_sucursal']) ?></option>
            <?php endforeach; ?>
            <option value="NULL" <?= $sucursal === 'NULL' ? 'selected' : '' ?>>Sin sucursal asignada</option>
        </select>
    </div>
    <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Aplicar</button>
    <?php if ($hayFiltros || $sucursal !== ''): ?>
        <a class="btn btn-outline" href="<?= ruta('admin_reportes', ['desde' => $desde, 'hasta' => $hasta]) ?>"><?= icon('trash', 14) ?> Limpiar</a>
    <?php endif; ?>
    <span style="flex:1"></span>
    <a class="btn btn-primary" href="<?= ruta('admin_reportes', ['desde' => $desde, 'hasta' => $hasta, 'sucursal' => $sucursal, 'export' => 'pdf']) ?>"><?= icon('download', 16) ?> Descargar PDF</a>
    <a class="btn btn-outline" href="<?= ruta('admin_reportes', ['desde' => $desde, 'hasta' => $hasta, 'sucursal' => $sucursal, 'export' => 'excel']) ?>"><?= icon('download', 16) ?> Descargar Excel</a>
    <a class="btn btn-outline" href="<?= ruta('admin_reportes', ['desde' => $desde, 'hasta' => $hasta, 'sucursal' => $sucursal, 'export' => 'compras']) ?>"><?= icon('download', 16) ?> CSV compras</a>
</form>

<?php if ($sucursal !== ''): ?>
    <div class="alert" style="margin-bottom:1.2rem">
        Mostrando los reportes de <b><?= e($sucursalNombre) ?></b>.
        <a class="link" href="<?= ruta('admin_reportes', ['desde' => $desde, 'hasta' => $hasta]) ?>">Ver todas las sucursales</a>
    </div>
<?php endif; ?>

<div class="kpis report-kpis" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr))">
    <div class="kpi"><span class="ico"><?= icon('cart', 24) ?></span><div><small>Compras</small><strong><?= (int)($resumen['compras'] ?? 0) ?></strong></div></div>
    <div class="kpi"><span class="ico"><?= icon('chart', 24) ?></span><div><small>Ingresos tienda</small><strong><?= bs($resumen['monto'] ?? 0) ?></strong></div></div>
    <div class="kpi"><span class="ico"><?= icon('calendar', 24) ?></span><div><small>Reservas</small><strong><?= (int)($reservas['total'] ?? 0) ?></strong><small class="muted"><?= (int)($totalFuturasRango) ?> futuras en el rango</small></div></div>
    <div class="kpi"><span class="ico"><?= icon('check', 24) ?></span><div><small>Atendidas</small><strong><?= (int)($reservas['atendidas'] ?? 0) ?></strong><small class="muted"><?= (int)($reservas['canceladas'] ?? 0) ?> canceladas</small></div></div>
    <div class="kpi kpi-futura"><span class="ico"><?= icon('calendar', 24) ?></span><div><small>Futuras por atender</small><strong><?= (int)$totalProximas ?></strong><small class="muted">próximos 12 meses</small></div></div>
</div>

<section class="panel" style="margin-bottom:1.4rem">
    <div class="panel-head">
        <h3>Reportes por sucursal</h3>
        <span class="muted" style="font-size:.85rem">Mismo detalle para cada sucursal</span>
    </div>
    <div class="sucursal-grid">
        <?php foreach ($porSucursal as $s): ?>
            <?php
            $idS = (string)$s['id_sucursal'];
            $paramsSuc = ['desde' => $desde, 'hasta' => $hasta, 'sucursal' => $idS];
            ?>
            <article class="suc-card">
                <h4><?= e($s['nombre_sucursal']) ?></h4>
                <div class="suc-monto"><?= bs($s['monto']) ?></div>
                <small class="muted">ingresos en el período</small>
                <div class="suc-meta"><span>Compras</span><b><?= (int)$s['compras'] ?></b></div>
                <div class="suc-meta"><span>Reservas</span><b><?= (int)$s['reservas'] ?></b></div>
                <div class="suc-meta"><span>Atendidas</span><b><?= (int)$s['atendidas'] ?></b></div>
                <div class="suc-meta"><span>Canceladas</span><b><?= (int)$s['canceladas'] ?></b></div>
                <div class="suc-meta"><span>Futuras por atender</span><b class="txt-futura"><?= (int)($s['pendientes_futuras'] ?? 0) ?></b></div>
                <a class="btn btn-outline btn-sm" style="margin-top:.9rem;width:100%" href="<?= ruta('admin_reportes', $paramsSuc) ?>">Ver reporte de esta sucursal</a>
            </article>
        <?php endforeach; ?>
        <?php if ($porSucursal === []): ?>
            <?= vacio('No hay sucursales registradas.', 'pin') ?>
        <?php endif; ?>
    </div>
</section>

<div class="panel-grid">
    <section class="panel">
        <div class="panel-head">
            <h3>Ingresos de la tienda</h3>
            <span class="muted" style="font-size:.85rem"><?= e($periodoTexto) ?> · <?= bs($totalMonto) ?> en total</span>
        </div>
        <?php if ($totalMonto <= 0): ?>
            <?= vacio('Sin ventas en este rango.', 'chart') ?>
        <?php else: ?>
        <div class="chart-shell">
            <div class="chart-grid" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
            <div class="chart-bars">
                <?php foreach ($serie['etiquetas'] as $i => $etq): ?>
                    <?php $monto = (float)($serie['montos'][$i] ?? 0); ?>
                    <div class="chart-col" title="<?= e($etq) ?>: <?= bs($monto) ?>">
                        <span class="chart-value"><?= $monto > 0 ? bs($monto) : '' ?></span>
                        <div class="chart-track grid-lines">
                            <div class="chart-bar" style="height:<?= max(2, (int)round($monto / $maxMonto * 100)) ?>%"></div>
                        </div>
                        <span class="chart-x"><?= $i % $pasoEtiquetas === 0 ? e($etq) : '' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="chart-foot"><span class="chart-legend-dot ingreso"></span> Ingresos registrados · <?= e($periodoTexto) ?></div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h3>Métodos de pago</h3>
            <span class="muted" style="font-size:.85rem"><?= count($porMetodo) ?> método(s)</span>
        </div>
        <?php if (empty($porMetodo) || $totalMetodos <= 0): ?>
            <?= vacio('Sin pagos registrados en este rango.', 'chart') ?>
        <?php else: ?>
        <div class="donut-wrap">
            <div class="donut-card">
                <div class="donut" style="background:<?= e($donut) ?>">
                    <div class="donut-center"><small>Total</small><strong><?= bs($totalMetodos) ?></strong></div>
                </div>
            </div>
            <div class="donut-legend">
                <?php foreach ($leyenda as $l): ?>
                    <div class="legend-item">
                        <span class="dot" style="background:<?= e($l['color']) ?>"></span>
                        <span class="legend-name"><?= e($l['nombre']) ?></span>
                        <span class="legend-monto"><?= bs($l['total']) ?> · <?= (int)round($l['porc']) ?>%</span>
                        <span class="legend-sub"><?= (int)$l['compras'] ?> compra(s)</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </section>
</div>

<div class="panel-grid" style="grid-template-columns:1.5fr 1fr">
    <section class="panel">
        <div class="panel-head">
            <h3>Reservas</h3>
            <span class="muted" style="font-size:.85rem"><?= e($periodoTexto) ?> · <?= (int)$totalReservas ?> en total</span>
        </div>
        <?php if ($totalReservas <= 0): ?>
            <?= vacio('Sin reservas en este rango.', 'calendar') ?>
        <?php else: ?>
        <div class="chart-shell">
            <div class="chart-grid" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
            <div class="chart-bars">
                <?php foreach ($serie['etiquetas'] as $i => $etq): ?>
                    <?php
                    $cantidad = (int)($serie['reservas'][$i] ?? 0);
                    $futuras = (int)($serie['futuras'][$i] ?? 0);
                    $anteriores = max(0, $cantidad - $futuras);
                    ?>
                    <div class="chart-col" title="<?= e($etq) ?>: <?= $cantidad ?> reserva(s) · <?= $futuras ?> pendiente(s) futura(s)">
                        <span class="chart-value"><?= $cantidad > 0 ? $cantidad : '' ?><?php if ($futuras > 0): ?><small>+<?= $futuras ?> fut.</small><?php endif; ?></span>
                        <div class="chart-track grid-lines">
                            <div class="chart-stack">
                                <?php if ($futuras > 0): ?><div class="chart-bar futura" style="height:<?= max(3, (int)round($futuras / $maxReservas * 100)) ?>%"></div><?php endif; ?>
                                <?php if ($anteriores > 0): ?><div class="chart-bar reserva" style="height:<?= max(3, (int)round($anteriores / $maxReservas * 100)) ?>%"></div><?php endif; ?>
                            </div>
                        </div>
                        <span class="chart-x"><?= $i % $pasoEtiquetas === 0 ? e($etq) : '' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="chart-foot"><span class="chart-legend-dot reserva"></span> Hoy y anteriores · <span class="chart-legend-dot futura"></span> Pendientes futuras (fecha posterior a hoy) · sin canceladas</div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h3>Servicios más reservados</h3></div>
        <?php if (empty($porServicio)): ?>
            <?= vacio('Sin reservas en este rango.', 'sparkle') ?>
        <?php else: ?>
        <div class="hbars">
            <?php foreach ($porServicio as $s): ?>
                <div class="hbar">
                    <div class="hbar-top">
                        <span><?= e($s['nombre']) ?></span>
                        <b><?= (int)$s['citas'] ?> citas · <?= bs($s['total']) ?></b>
                    </div>
                    <div class="hbar-track"><i class="servicio" style="width:<?= $maxServicio > 0 ? max(3, (int)round((int)$s['citas'] / $maxServicio * 100)) : 0 ?>%"></i></div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</div>

<section class="panel" style="margin-bottom:1.4rem">
    <div class="panel-head">
        <h3>Próximas reservas por atender</h3>
        <span class="muted" style="font-size:.85rem">Próximos 12 meses desde hoy · <?= (int)$totalProximas ?> reserva(s) · sin importar el rango</span>
    </div>
    <?php if ($proximas === []): ?>
        <?= vacio('No hay reservas pendientes con fecha futura.', 'calendar') ?>
    <?php else: ?>
        <table class="table">
            <thead><tr><th>Reserva</th><th>Fecha</th><th>Hora</th><th>Cliente</th><th>Sucursal</th><th>Tratamiento</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($proximas, 0, 15) as $p): ?>
                <tr>
                    <td><b>#<?= (int)$p['id_reserva'] ?></b></td>
                    <td><?= e(!empty($p['fecha']) ? date('d/m/Y', strtotime($p['fecha'])) : '-') ?></td>
                    <td><?= e($p['hora'] ?? '') ?></td>
                    <td><?= e($p['cliente'] ?? '') ?></td>
                    <td><?= e($p['sucursal'] ?? '') ?></td>
                    <td><?= e($p['tipo_tratamiento'] ?? '') ?></td>
                    <td><span class="badge-st st-futura"><?= e(ucfirst((string)($p['estado'] ?? ''))) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($totalProximas > 15): ?>
            <p class="muted" style="margin-top:.8rem">Se muestran las primeras 15 de <?= (int)$totalProximas ?> reservas futuras.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section class="panel" style="margin-bottom:1.4rem">
    <div class="panel-head"><h3>Productos más vendidos</h3><span class="muted" style="font-size:.85rem">Por ingreso</span></div>
    <?php if (empty($porProducto)): ?>
        <?= vacio('Sin ventas en este rango.', 'box') ?>
    <?php else: ?>
    <div class="hbars">
        <?php foreach ($porProducto as $p): ?>
            <div class="hbar">
                <div class="hbar-top">
                    <span><?= e($p['nombre_producto']) ?></span>
                    <b><?= (int)$p['unidades'] ?> u. · <?= bs($p['total']) ?></b>
                </div>
                <div class="hbar-track"><i class="producto" style="width:<?= $maxProducto > 0 ? max(3, (int)round((float)$p['total'] / $maxProducto * 100)) : 0 ?>%"></i></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head"><h3>Clientes destacados</h3><span class="muted" style="font-size:.85rem"><?= e(date('d/m/Y', strtotime($desde))) ?> — <?= e(date('d/m/Y', strtotime($hasta))) ?></span></div>
    <?php if (empty($topClientes)): ?>
        <?= vacio('Sin actividad de clientes en este rango.', 'users') ?>
    <?php else: ?>
    <table class="table">
        <thead><tr><th>Cliente</th><th>Compras</th><th>Reservas</th><th>Total gastado</th></tr></thead>
        <tbody>
        <?php foreach ($topClientes as $t): ?>
            <tr><td><?= e($t['cliente']) ?></td><td><?= (int)$t['compras'] ?></td><td><?= (int)$t['reservas'] ?></td><td><b><?= bs($t['gastado']) ?></b></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>

<section class="panel" style="margin-top:1.4rem">
    <div class="panel-head"><h3>Promociones vigentes</h3><span class="muted" style="font-size:.85rem">Relacionadas con productos y servicios</span></div>
    <?php if (empty($promociones)): ?>
        <?= vacio('No hay promociones vigentes.', 'heart') ?>
    <?php else: ?>
    <table class="table">
        <thead><tr><th>Promoción</th><th>Artículo</th><th>Precio original</th><th>Precio promo</th><th>Descuento</th><th>Vence</th></tr></thead>
        <tbody>
        <?php foreach ($promociones as $promo): ?>
            <tr>
                <td><b><?= e($promo['nombre']) ?></b><br><small class="muted"><?= e($promo['descripcion'] ?? '') ?></small></td>
                <td><?= e($promo['articulo'] ?? 'General') ?><br><small class="muted"><?= e($promo['tipo_articulo'] ?? '') ?></small></td>
                <td><s class="muted"><?= bs($promo['precio_original']) ?></s></td>
                <td><b><?= bs($promo['precio_promocional']) ?></b></td>
                <td><?= number_format((float)($promo['descuento'] ?? 0), 0) ?>%</td>
                <td><?= e(date('d/m/Y', strtotime((string)$promo['fecha_fin']))) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../layout/admin_footer.php'; ?>

<?php
$titulo = 'Auditorías';
$activo = 'admin_auditorias';
require __DIR__ . '/../layout/admin_header.php';

$tipo = $tipo ?? 'todas';
$tipos = $tipos ?? [];
$desde = $desde ?? '';
$hasta = $hasta ?? '';
$q = $q ?? '';
$resumen = $resumen ?? ['total' => 0, 'seguridad' => 0, 'inventario' => 0, 'negocio' => 0];
$filas = $filas ?? [];
$total = $total ?? 0;
$pagina = $pagina ?? 1;
$porPagina = $porPagina ?? \App\Models\Auditoria::POR_PAGINA;

$hayFiltros = $tipo !== 'todas' || $desde !== '' || $hasta !== '' || $q !== '';
$paramsFiltro = ['tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta, 'q' => $q];
?>

<div class="page-title">
    <div>
        <h1>Auditorías</h1>
        <p class="muted">Registros automáticos de accesos, cambios de productos y movimientos de ventas y citas.</p>
    </div>
</div>

<form class="filters panel" method="get" action="<?= BASE_URL ?>/index.php" style="display:flex;gap:.8rem;flex-wrap:wrap;align-items:flex-end;margin-bottom:1.5rem">
    <input type="hidden" name="v" value="admin_auditorias">
    <div class="field" style="margin:0"><label>Área</label>
        <select class="input" name="tipo">
            <option value="todas" <?= $tipo === 'todas' ? 'selected' : '' ?>>Todas las áreas</option>
            <?php foreach ($tipos as $clave => $nombre): ?>
                <option value="<?= e($clave) ?>" <?= $tipo === $clave ? 'selected' : '' ?>><?= e($nombre) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field" style="margin:0"><label>Desde</label><input class="input" type="date" name="desde" value="<?= e($desde) ?>"></div>
    <div class="field" style="margin:0"><label>Hasta</label><input class="input" type="date" name="hasta" value="<?= e($hasta) ?>"></div>
    <div class="field" style="margin:0;min-width:220px"><label>Buscar</label><input class="input" type="search" name="q" maxlength="100" placeholder="Cliente, producto, acción o detalle..." value="<?= e($q) ?>"></div>
    <button class="btn btn-primary" type="submit"><?= icon('filter', 16) ?> Aplicar</button>
    <?php if ($hayFiltros): ?>
        <a class="btn btn-outline" href="<?= ruta('admin_auditorias') ?>"><?= icon('trash', 14) ?> Limpiar</a>
    <?php endif; ?>
    <span style="flex:1"></span>
    <span class="muted" style="font-size:.85rem"><?= (int)$total ?> registro(s) en la selección</span>
</form>

<div class="kpis" style="grid-template-columns:repeat(4,1fr)">
    <div class="kpi"><span class="ico"><?= icon('history', 24) ?></span><div><small>Total de registros</small><strong><?= (int)$resumen['total'] ?></strong></div></div>
    <div class="kpi"><span class="ico"><?= icon('shield', 24) ?></span><div><small>Accesos y seguridad</small><strong><?= (int)$resumen['seguridad'] ?></strong></div></div>
    <div class="kpi"><span class="ico"><?= icon('box', 24) ?></span><div><small>Productos e inventario</small><strong><?= (int)$resumen['inventario'] ?></strong></div></div>
    <div class="kpi"><span class="ico"><?= icon('chart', 24) ?></span><div><small>Ventas y citas</small><strong><?= (int)$resumen['negocio'] ?></strong></div></div>
</div>

<section class="panel" style="margin-top:1.4rem">
    <div class="panel-head">
        <h3>Historial de actividad</h3>
        <span class="muted" style="font-size:.85rem">Los registros se generan solos cuando cambia un dato importante</span>
    </div>
    <?php if ($filas === []): ?>
        <?= vacio('No hay registros con los filtros elegidos.', 'history') ?>
    <?php else: ?>
        <table class="table">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Área</th>
                    <th>Acción</th>
                    <th>Detalle</th>
                    <th>Relacionado con</th>
                    <th>Desde</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($filas as $f): ?>
                <?php
                $ts = strtotime((string)$f['fecha']);
                $fecha = $ts !== false ? date('d/m/Y', $ts) : '—';
                $hora = $ts !== false ? date('H:i', $ts) : '';
                ?>
                <tr>
                    <td><b><?= e($fecha) ?></b><?php if ($hora !== ''): ?><br><small class="muted"><?= e($hora) ?></small><?php endif; ?></td>
                    <td><span class="badge-st <?= e($f['badge']) ?>"><?= e($f['area_label']) ?></span></td>
                    <td><?= e($f['accion']) ?></td>
                    <td><?= e($f['detalle']) ?></td>
                    <td><?= e($f['relacionado']) ?></td>
                    <td><?= $f['origen'] !== '' ? '<small class="muted">' . e($f['origen']) . '</small>' : '<span class="muted">—</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?= paginacion('admin_auditorias', $paramsFiltro, (int)$total, (int)$pagina, (int)$porPagina) ?>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../layout/admin_footer.php'; ?>

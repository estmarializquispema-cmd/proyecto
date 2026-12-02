<?php
$titulo = 'Usuarios';
$activo = 'admin_usuarios';
require __DIR__ . '/../layout/admin_header.php';
$filtroRol = $filtroRol ?? '';
$totalEmpleados = $totalEmpleados ?? 0;
$totalAdmins = $totalAdmins ?? 0;
$todosUsuarios = $usuarios;
$editar = null;
if (($_GET['editar'] ?? '') !== '') {
    $todosParaEditar = \App\Models\Usuario::personal();
    foreach ($todosParaEditar as $u) {
        if ($u['id_usuario'] === $_GET['editar']) {
            $editar = $u;
            break;
        }
    }
}
?>

<div class="page-title">
    <div>
        <h1>Usuarios y empleados</h1>
        <p class="muted">Consulta y administra al personal del sistema. Puedes filtrar para ver solo empleados.</p>
    </div>
    <a class="btn btn-primary" href="<?= ruta('admin_usuarios', ['nuevo' => 1]) ?>"><?= icon('plus', 18) ?> Nuevo usuario</a>
</div>

<div class="kpis" style="grid-template-columns:repeat(3,minmax(0,1fr));margin-bottom:1.2rem">
    <div class="kpi"><span class="ico"><?= icon('users', 22) ?></span><div><small>Personal total</small><strong><?= (int)$totalAdmins + (int)$totalEmpleados ?></strong></div></div>
    <div class="kpi"><span class="ico"><?= icon('user', 22) ?></span><div><small>Empleados</small><strong><?= (int)$totalEmpleados ?></strong></div></div>
    <div class="kpi"><span class="ico"><?= icon('shield', 22) ?></span><div><small>Administradores</small><strong><?= (int)$totalAdmins ?></strong></div></div>
</div>

<div class="split">
    <section class="panel">
        <div class="panel-head" style="align-items:center;gap:1rem;flex-wrap:wrap">
            <h3 style="margin:0">Lista del personal</h3>
            <div class="tabs" style="margin:0">
                <a class="tab <?= $filtroRol === '' ? 'active' : '' ?>" href="<?= ruta('admin_usuarios') ?>">Todos</a>
                <a class="tab <?= $filtroRol === 'ROL02' ? 'active' : '' ?>" href="<?= ruta('admin_usuarios', ['rol' => 'ROL02']) ?>">Empleados</a>
                <a class="tab <?= $filtroRol === 'ROL01' ? 'active' : '' ?>" href="<?= ruta('admin_usuarios', ['rol' => 'ROL01']) ?>">Administradores</a>
            </div>
        </div>

        <?php if (empty($usuarios)): ?>
            <?= vacio($filtroRol === 'ROL02' ? 'No hay empleados registrados todavía.' : 'Aún no hay usuarios del personal con este filtro.', 'shield') ?>
        <?php else: ?>
        <table class="table">
            <thead><tr><th>Usuario</th><th>Rol</th><th>Correo</th><th>Sucursal</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td><div class="person"><span class="avatar"><?= e(mb_substr($u['nombre'], 0, 1)) ?></span><?= e(trim($u['nombre'] . ' ' . $u['ap_paterno'])) ?></div></td>
                    <td><span class="badge-st <?= $u['id_rol'] === 'ROL01' ? 'st-confirmada' : 'st-activo' ?>"><?= e($u['nombre_rol']) ?></span></td>
                    <td><?= e($u['correo'] ?: '—') ?></td>
                    <td><?= e($u['nombre_sucursal'] ?: 'Sin sucursal') ?></td>
                    <td><div class="acts">
                        <a class="ic-btn" href="<?= ruta('admin_usuarios', ['editar' => $u['id_usuario'], 'rol' => $filtroRol]) ?>" aria-label="Editar"><?= icon('edit', 16) ?></a>
                        <?php if ((string)$u['id_usuario'] !== (string)\App\Core\Auth::id()): ?>
                        <form method="post" action="<?= ruta('admin_usuarios') ?>" style="display:inline" data-confirm="¿Eliminar la cuenta de <?= e(trim($u['nombre'] . ' ' . $u['ap_paterno'])) ?>? Esta acción no se puede deshacer.">
                            <?= csrf() ?>
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="id_usuario" value="<?= e($u['id_usuario']) ?>">
                            <button class="ic-btn danger" type="submit" aria-label="Eliminar"><?= icon('trash', 16) ?></button>
                        </form>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>

    <aside class="panel">
        <div class="panel-head"><h3><?= $editar !== null ? 'Editar usuario' : 'Nuevo usuario' ?></h3></div>
        <form method="post" action="<?= ruta('admin_usuarios') ?>" data-guardar>
            <?= csrf() ?>
            <?php if ($editar !== null): ?><input type="hidden" name="id_usuario" value="<?= e($editar['id_usuario']) ?>"><?php endif; ?>
            <div class="field"><label>Nombre *</label><input class="input" name="nombre" required maxlength="50" value="<?= e($editar['nombre'] ?? '') ?>"></div>
            <div class="field"><label>Apellido paterno *</label><input class="input" name="ap_paterno" required maxlength="50" value="<?= e($editar['ap_paterno'] ?? '') ?>"></div>
            <div class="field"><label>Apellido materno</label><input class="input" name="ap_materno" maxlength="50" value="<?= e($editar['ap_materno'] ?? '') ?>"></div>
            <div class="field"><label>Teléfono</label><input class="input" name="telefono" maxlength="20" value="<?= e($editar['telefono'] ?? '') ?>"></div>
            <div class="field"><label>Rol *</label>
                <select class="input" name="id_rol" required>
                    <option value="ROL02" <?= ($editar['id_rol'] ?? '') === 'ROL02' ? 'selected' : '' ?>>Personal</option>
                    <option value="ROL01" <?= ($editar['id_rol'] ?? '') === 'ROL01' ? 'selected' : '' ?>>Administrador</option>
                </select>
            </div>
            <div class="field"><label>Sucursal <small>(obligatoria para empleados)</small></label>
                <select class="input" name="id_sucursal">
                    <option value="">Sin sucursal asignada</option>
                    <?php foreach (($sucursales ?? []) as $s): ?>
                        <option value="<?= e($s['id_sucursal']) ?>" <?= (($editar['id_sucursal'] ?? '') === $s['id_sucursal']) ? 'selected' : '' ?>><?= e($s['nombre_sucursal']) ?></option>
                    <?php endforeach; ?>
                </select>
                <small class="muted">El empleado verá las citas y la agenda de esta sucursal.</small>
            </div>
            <?php if ($editar === null): ?>
                <div class="field"><label>Correo electrónico *</label><input class="input" type="email" name="correo" required placeholder="personal@tatiana.bo"></div>
                <?= password_campo('password', [], 'Contraseña * <small>(mín. 8)</small>', '••••••••', 'new-password', true, 8) ?>
            <?php else: ?>
                <div class="field"><label>Correo</label><input class="input" value="<?= e($editar['correo'] ?? '') ?>" disabled></div>
                <?= password_campo('nueva_password', [], 'Nueva contraseña <small>(opcional, mín. 8)</small>', 'Dejar vacío para no cambiar', 'new-password', false, 8) ?>
            <?php endif; ?>
            <div style="display:flex;gap:.6rem;margin-top:1rem">
                <?php if ($editar !== null): ?>
                    <a href="<?= ruta('admin_usuarios') ?>" class="btn btn-outline" style="flex:1" data-cancelar>Cancelar</a>
                <?php else: ?>
                    <button type="reset" class="btn btn-outline" style="flex:1" data-cancelar>Cancelar</button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary" style="flex:1"><?= $editar !== null ? 'Guardar' : 'Crear usuario' ?></button>
            </div>
        </form>
    </aside>
</div>

<?php require __DIR__ . '/../layout/admin_footer.php'; ?>

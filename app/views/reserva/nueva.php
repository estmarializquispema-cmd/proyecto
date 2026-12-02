<?php
$titulo = 'Reservar cita';
$activo = 'servicios';
require __DIR__ . '/../layout/header.php';

$selServicio = (string)($idServicio ?? ($servicios[0]['id_servicio'] ?? ''));
$selSucursal = (string)($idSucursal ?? ($sucursales[0]['id_sucursal'] ?? ''));
$selFecha    = (string)($fecha ?? date('Y-m-d', strtotime('+1 day')));
$selHora     = (string)($hora ?? '');
$selMetodo   = (string)($metodoSeleccionado ?? '');
$zonas       = \App\Models\Servicio::zonasDepilacion();
$tipoPielSel = (string)($_POST['tipo_piel'] ?? '');
$objetivosSel = array_map('strval', (array)($_POST['objetivo'] ?? []));
$zonaSel     = strtolower(trim((string)($_POST['zona'] ?? '')));
$tiposPiel   = ['Normal', 'Seca', 'Grasa', 'Mixta', 'Sensible', 'No lo sé'];
$objetivos   = ['Hidratación', 'Luminosidad', 'Antiedad', 'Control de acné', 'Manchas', 'Poros'];
$servicioPorId = [];
foreach ($servicios as $s) {
    $servicioPorId[(string)$s['id_servicio']] = $s;
}
$tipoSel = isset($servicioPorId[$selServicio]) ? \App\Models\Servicio::tipoTratamiento($servicioPorId[$selServicio]) : 'facial';
$preguntasZona = \App\Models\Servicio::mapaPreguntasZona();
?>

<div class="page-head">
    <div class="container">
        <span class="eyebrow">Reserva en línea</span>
        <h1>Agenda tu cita</h1>
        <p>Elige tu tratamiento, busca un horario disponible y cuéntanos lo necesario para atenderte mejor.</p>
    </div>
</div>

<section class="section" style="padding-top:2.5rem">
    <div class="container">
        <p style="margin-bottom:1.2rem"><?= enlace_volver('panel', [], 'Volver a mi panel') ?></p>
        <?php $paso = 1; require __DIR__ . '/_stepper.php'; ?>

        <div class="reserva-guide" aria-label="Cómo funciona la reserva">
            <div class="reserva-guide-item">
                <span class="reserva-guide-ico"><?= icon('sparkle', 20) ?></span>
                <div><b>1. Elige el servicio</b><small>Selecciona el tratamiento que deseas.</small></div>
            </div>
            <div class="reserva-guide-item">
                <span class="reserva-guide-ico"><?= icon('calendar', 20) ?></span>
                <div><b>2. Busca horario</b><small>Escoge sucursal, fecha y una hora libre.</small></div>
            </div>
            <div class="reserva-guide-item">
                <span class="reserva-guide-ico"><?= icon('shield', 20) ?></span>
                <div><b>3. Confirma con tranquilidad</b><small>Revisas el resumen antes de enviar la reserva.</small></div>
            </div>
        </div>

        <?php if (!empty($errores['_general'])): ?>
            <div class="alert warn"><?= e($errores['_general'][0]) ?></div>
        <?php endif; ?>

        <?php if (!$servicios): ?>
            <div class="empty">
                <?= icon('leaf', 40) ?>
                <p>Aún no hay servicios publicados. Vuelve pronto o contáctanos para agendar manualmente.</p>
                <a class="btn btn-outline" href="<?= ruta('home') ?>">Volver al inicio</a>
            </div>
        <?php else: ?>
        <form method="post" action="<?= ruta('reserva_nueva') ?>" class="book-layout" id="form-reserva" data-guardar data-horarios-url="<?= ruta('reserva_horarios') ?>">
            <?= csrf() ?>
            <div class="form-card">
                <div class="field">
                    <span class="label">1. Elige tu servicio</span>
                    <div class="option-cards">
                        <?php foreach ($servicios as $s): ?>
                        <label class="opt">
                            <input type="radio" name="servicio" value="<?= e($s['id_servicio']) ?>"
                                   data-nombre="<?= e($s['nombre']) ?>"
                                   data-precio="<?= (float)$s['precio'] ?>"
                                   data-duracion="<?= (int)$s['duracion_minutos'] ?>"
                                   data-tipo="<?= e(\App\Models\Servicio::tipoTratamiento($s)) ?>"
                                   <?= $selServicio === (string)$s['id_servicio'] ? 'checked' : '' ?>>
                            <div class="box">
                                <h4><?= e($s['nombre']) ?></h4>
                                <small><?= icon('clock', 13) ?> <?= (int)$s['duracion_minutos'] ?> min · <?= e($s['categoria'] ?? 'General') ?></small>
                                <div class="p"><?= bs($s['precio']) ?></div>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <?= error_campo($errores, 'servicio') ?>
                </div>

                <div class="form-grid">
                    <div class="field">
                        <label for="sucursal">2. Sucursal</label>
                        <select class="input" id="sucursal" name="sucursal">
                            <?php foreach ($sucursales as $s): ?>
                                <option value="<?= e($s['id_sucursal']) ?>" <?= $selSucursal === (string)$s['id_sucursal'] ? 'selected' : '' ?>><?= e($s['nombre_sucursal']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= error_campo($errores, 'sucursal') ?>
                    </div>
                    <div class="field">
                        <label for="fecha">3. Fecha</label>
                        <input class="input" id="fecha" type="date" name="fecha" value="<?= e($selFecha) ?>" min="<?= date('Y-m-d') ?>">
                        <?= error_campo($errores, 'fecha') ?>
                    </div>
                </div>

                <div class="field reserva-action-row">
                    <button class="btn btn-outline btn-sm" type="button" id="btn-horarios">
                        <?= icon('calendar', 16) ?> <span class="btn-horarios-texto">Ver horarios disponibles</span>
                    </button>
                    <span class="hint">Cambia la sucursal o la fecha y verás los horarios disponibles aquí mismo. <b>No crea la reserva todavía.</b></span>
                </div>

                <div class="field" id="bloque-horarios">
                    <div id="horarios-dinamico" aria-live="polite">
                        <div class="field-head">
                            <span class="label">4. Horas disponibles</span>
                            <?php
                            $libres = 0;
                            foreach ($horas as $h) { if (!empty($h['libre'])) $libres++; }
                            ?>
                            <?php if ($horas): ?>
                                <span class="pill-soft" id="horarios-conteo"><?= $libres ?> hora<?= $libres === 1 ? '' : 's' ?> libre<?= $libres === 1 ? '' : 's' ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!$horas): ?>
                            <div class="empty reserva-empty" id="horarios-vacio">
                                <?= icon('calendar', 28) ?>
                                <p><b>No hay horarios para esta fecha.</b><br>Prueba con otra fecha o sucursal.</p>
                            </div>
                        <?php else: ?>
                        <div class="slots" role="radiogroup" aria-label="Horas disponibles" id="horarios-slots">
                            <?php foreach ($horas as $h): ?>
                            <label class="slot">
                                <input type="radio" name="hora" value="<?= e($h['hora']) ?>" <?= !$h['libre'] ? 'disabled' : '' ?> <?= $selHora === $h['hora'] ? 'checked' : '' ?>>
                                <span><?= e($h['hora']) ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div id="horarios-error"><?= error_campo($errores, 'hora') ?></div>
                    <span class="hint"><?= icon('clock', 14) ?> Las horas tachadas ya están ocupadas. Al cambiar fecha o sucursal, actualiza los horarios.</span>
                </div>


                <div class="field">
                    <span class="label">5. Cuéntanos sobre tu tratamiento</span>
                    <span class="hint">Solo te mostraremos las preguntas que correspondan al servicio elegido.</span>
                </div>

                <div id="panel-facial" class="panel-preguntas">
                    <div class="reserva-panel-note"><?= icon('sparkle', 16) ?> <span>Preguntas para tu tratamiento facial</span></div>
                    <div class="form-grid">
                        <div class="field">
                            <label for="tipo_piel">Tipo de piel</label>
                            <select class="input<?= clase_campo($errores, 'tipo_piel') ?>" id="tipo_piel" name="tipo_piel">
                                <option value="">— Selecciona —</option>
                                <?php foreach ($tiposPiel as $tp): ?>
                                    <option value="<?= e($tp) ?>" <?= $tipoPielSel === $tp ? 'selected' : '' ?>><?= e($tp) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= error_campo($errores, 'tipo_piel') ?>
                        </div>
                        <div class="field">
                            <label>Objetivo del tratamiento</label>
                            <div class="chips">
                                <?php foreach ($objetivos as $i => $obj): $idObj = 'obj_' . $i; ?>
                                <label class="chip" for="<?= $idObj ?>">
                                    <input type="checkbox" id="<?= $idObj ?>" name="objetivo[]" value="<?= e($obj) ?>" <?= in_array($obj, $objetivosSel, true) ? 'checked' : '' ?>>
                                    <span><?= e($obj) ?></span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <?= error_campo($errores, 'objetivo') ?>
                            <span class="hint">Puedes elegir más de uno.</span>
                        </div>
                    </div>

                    <div class="field">
                        <label>¿Te has realizado un tratamiento facial antes?</label>
                        <?= radios_si_no('tratamiento_previo', (string)($_POST['tratamiento_previo'] ?? '')) ?>
                        <?= error_campo($errores, 'tratamiento_previo') ?>
                    </div>
                    <div class="field" data-si-no="tratamiento_previo" hidden>
                        <label for="tratamiento_previo_detalle">¿Cuál y cuándo?</label>
                        <input class="input" id="tratamiento_previo_detalle" type="text" name="tratamiento_previo_detalle" maxlength="150" value="<?= e($_POST['tratamiento_previo_detalle'] ?? '') ?>" placeholder="Ej.: limpieza facial hace 3 meses">
                        <?= error_campo($errores, 'tratamiento_previo_detalle') ?>
                    </div>
                </div>

                <div id="panel-depilacion" class="panel-preguntas" hidden>
                    <div class="reserva-panel-note"><?= icon('calendar', 16) ?> <span>Preguntas para tu depilación</span></div>
                    <div class="form-grid">
                        <div class="field">
                            <label for="zona">Zona a depilar</label>
                            <select class="input<?= clase_campo($errores, 'zona') ?>" id="zona" name="zona">
                                <option value="">— Selecciona la zona —</option>
                                <?php foreach ($zonas as $clave => $nombre): ?>
                                    <option value="<?= e($clave) ?>" <?= $zonaSel === $clave ? 'selected' : '' ?>><?= e($nombre) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= error_campo($errores, 'zona') ?>
                        </div>
                        <div class="field" id="zona-otra-wrap" hidden>
                            <label for="zona_otra">Describe la zona</label>
                            <input class="input" id="zona_otra" type="text" name="zona_otra" maxlength="60" value="<?= e($_POST['zona_otra'] ?? '') ?>" placeholder="Ej.: línea del abdomen">
                            <?= error_campo($errores, 'zona_otra') ?>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label>¿Te has depilado antes?</label>
                            <?= radios_si_no('depil_previa', (string)($_POST['depil_previa'] ?? '')) ?>
                            <?= error_campo($errores, 'depil_previa') ?>
                        </div>
                        <div class="field">
                            <label>¿Tienes la piel sensible?</label>
                            <?= radios_si_no('sensibilidad', (string)($_POST['sensibilidad'] ?? '')) ?>
                            <?= error_campo($errores, 'sensibilidad') ?>
                        </div>
                    </div>

                    <?php foreach ($preguntasZona as $claveZona => $preguntas): ?>
                        <div class="zona-bloque" data-zona="<?= e($claveZona) ?>" hidden>
                            <?php foreach ($preguntas as $campo => $etiqueta): ?>
                                <div class="field">
                                    <label><?= e($etiqueta) ?></label>
                                    <?= radios_si_no($campo, (string)($_POST[$campo] ?? '')) ?>
                                    <?= error_campo($errores, $campo) ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="field">
                    <label>¿Tienes alergias o sensibilidades?</label>
                    <?= radios_si_no('alergias', (string)($_POST['alergias'] ?? '')) ?>
                    <?= error_campo($errores, 'alergias') ?>
                </div>
                <div class="field" data-si-no="alergias" hidden>
                    <label for="alergias_detalle">Describe tus alergias</label>
                    <textarea class="input" id="alergias_detalle" name="alergias_detalle" maxlength="300" placeholder="Medicamentos, productos, látex..."><?= e($_POST['alergias_detalle'] ?? '') ?></textarea>
                    <?= error_campo($errores, 'alergias_detalle') ?>
                </div>

                <div class="field">
                    <label for="observaciones">Observaciones para el personal (opcional)</label>
                    <textarea class="input" id="observaciones" name="observaciones" maxlength="600" placeholder="¿Algo que debamos saber antes de tu visita?"><?= e($_POST['observaciones'] ?? '') ?></textarea>
                    <?= error_campo($errores, 'observaciones') ?>
                </div>

                <div class="field">
                    <label for="id_metodoPago">6. Método de pago</label>
                    <?php if ($metodos): ?>
                        <select class="input<?= clase_campo($errores, 'id_metodoPago') ?>" id="id_metodoPago" name="id_metodoPago">
                            <?php foreach ($metodos as $m): ?>
                                <option value="<?= e($m['id_metodoPago']) ?>" <?= $selMetodo === (string)$m['id_metodoPago'] ? 'selected' : '' ?>>
                                    <?= e($m['nombre_metodoPago']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <p class="hint">Aún no hay métodos de pago activos; el personal te indicará cómo pagar.</p>
                    <?php endif; ?>
                    <?= error_campo($errores, 'id_metodoPago') ?>
                    <span class="hint">Con QR/transferencia abonas un anticipo de <?= bs($anticipoMonto) ?> (o el total si el servicio cuesta menos). Con efectivo pagas el total en sucursal el día de tu cita.</span>
                </div>
            </div>

            <aside class="card card-pad summary reserva-summary">
                <div class="summary-top">
                    <span class="eyebrow">Tu reserva</span>
                    <h3 style="margin:.2rem 0 0">Resumen antes de continuar</h3>
                </div>
                <div class="summary-row"><span>Servicio</span><span id="res-nombre">—</span></div>
                <div class="summary-row"><span>Duración</span><span id="res-duracion">—</span></div>
                <div class="summary-row"><span>Precio</span><span id="res-precio"><?= bs(0) ?></span></div>
                <div class="summary-row"><span>Anticipo</span><span id="res-anticipo"><?= bs(0) ?></span></div>
                <div class="summary-row total"><span>Saldo en sucursal</span><strong id="res-saldo"><?= bs(0) ?></strong></div>
                <div class="alert info" id="res-nota" style="margin:1.2rem 0">
                    <?= icon('shield', 20) ?>
                    <span id="res-nota-texto">Selecciona un método de pago para ver el anticipo.</span>
                </div>

                <div class="reserva-checklist">
                    <span class="label" style="display:block;margin-bottom:.45rem">Antes de continuar</span>
                    <ul>
                        <li><?= icon('check', 14) ?> Revisa servicio, fecha y hora.</li>
                        <li><?= icon('check', 14) ?> Completa las preguntas de tu tratamiento.</li>
                        <li><?= icon('check', 14) ?> Elige cómo pagarás el anticipo o el total.</li>
                    </ul>
                </div>

                <div id="res-productos" style="margin:1rem 0"></div>

                <button class="btn btn-primary btn-block" type="submit">Continuar con mi reserva</button>
                <p class="hint muted" style="text-align:center;margin-top:.8rem;font-size:.8rem">
                    No se cobrará nada automáticamente. Si eliges QR, te pediremos el comprobante en el siguiente paso.
                </p>
            </aside>
        </form>

        <?php foreach ($productosPorServicio as $sid => $prods): ?>
            <template id="prod-servicio-<?= e($sid) ?>">
                <?php if ($prods): ?>
                    <span class="label" style="display:block;margin-bottom:.5rem">Productos recomendados</span>
                    <?php foreach ($prods as $p): ?>
                        <?php $imgProd = trim((string)($p['imagen_url'] ?? '')); ?>
                        <div class="summary-row" style="font-size:.86rem;align-items:center;gap:.6rem">
                            <span style="display:flex;align-items:center;gap:.55rem;min-width:0">
                                <?php if ($imgProd !== '' && archivo_existe($imgProd)): ?>
                                    <img src="<?= e(url_archivo($imgProd)) ?>" alt="<?= e($p['nombre']) ?>" style="width:38px;height:38px;object-fit:cover;border-radius:8px;flex:none;border:1px solid var(--lila-claro)">
                                <?php else: ?>
                                    <span style="width:38px;height:38px;border-radius:8px;background:var(--lila-suave);display:grid;place-items:center;flex:none;color:var(--morado)"><?= icon('box', 16) ?></span>
                                <?php endif; ?>
                                <a class="link" href="<?= ruta('producto', ['id' => $p['id']]) ?>" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($p['nombre']) ?></a>
                            </span>
                            <span style="flex:none"><?= bs($p['precio']) ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </template>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<script>
(function () {
    var ANTICIPO = <?= json_encode((float)$anticipoMonto) ?>;
    var panelFacial = document.getElementById('panel-facial');
    var panelDepil = document.getElementById('panel-depilacion');
    var zonaSelect = document.getElementById('zona');
    var metodoSelect = document.getElementById('id_metodoPago');
    var ultimoTipo = null;

    function tipoSeleccionado() {
        var s = document.querySelector('input[name="servicio"]:checked');
        return s ? s.dataset.tipo : 'facial';
    }

    function limpiar(panel) {
        if (!panel) return;
        panel.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (el.type === 'radio' || el.type === 'checkbox') {
                el.checked = false;
            } else if (el.tagName === 'SELECT') {
                el.selectedIndex = 0;
            } else {
                el.value = '';
            }
        });
    }

    function habilitarPanel(panel, activo) {
        if (!panel) return;
        panel.hidden = !activo;
        panel.querySelectorAll('input, select, textarea').forEach(function (el) {
            el.disabled = !activo;
        });
    }

    function actualizarZona() {
        if (!zonaSelect) return;
        var valor = zonaSelect.value;
        document.querySelectorAll('.zona-bloque').forEach(function (bloque) {
            var activo = bloque.dataset.zona === valor;
            bloque.hidden = !activo;
            bloque.querySelectorAll('input, select, textarea').forEach(function (el) {
                el.disabled = !activo || panelDepil.hidden;
            });
        });
        var otra = document.getElementById('zona-otra-wrap');
        if (otra) {
            var mostrar = valor === 'otras';
            otra.hidden = !mostrar;
            otra.querySelectorAll('input, select, textarea').forEach(function (el) {
                el.disabled = !mostrar || panelDepil.hidden;
            });
        }
    }

    function refrescarDetalles() {
        document.querySelectorAll('[data-si-no]').forEach(function (bloque) {
            var grupo = bloque.dataset.siNo;
            var activo = false;
            if (grupo) {
                var sel = document.querySelector('input[name="' + grupo + '"]:checked:not(:disabled)');
                activo = !!sel && sel.value === 'si';
            }
            bloque.hidden = !activo;
            bloque.querySelectorAll('input, select, textarea').forEach(function (el) {
                el.disabled = !activo;
            });
        });
    }

    function actualizarResumen() {
        var s = document.querySelector('input[name="servicio"]:checked');
        if (!s) return;
        var precio = parseFloat(s.dataset.precio || '0');
        var efectivo = metodoSelect && metodoSelect.value === 'MP01';
        var anticipo = efectivo ? 0 : Math.min(ANTICIPO, precio);
        var saldo = Math.max(0, precio - anticipo);
        var nombreMetodo = metodoSelect && metodoSelect.options[metodoSelect.selectedIndex]
            ? metodoSelect.options[metodoSelect.selectedIndex].text : '';
        var fmt = function (n) { return 'Bs. ' + n.toFixed(2); };

        document.getElementById('res-nombre').textContent = s.dataset.nombre || '—';
        document.getElementById('res-duracion').textContent = (s.dataset.duracion || '0') + ' min';
        document.getElementById('res-precio').textContent = fmt(precio);
        document.getElementById('res-anticipo').textContent = fmt(anticipo);
        document.getElementById('res-saldo').textContent = fmt(saldo);

        var nota = document.getElementById('res-nota-texto');
        if (nota) {
            nota.textContent = efectivo
                ? 'Pago en efectivo: abonas el total en sucursal. No se requiere QR ni comprobante.'
                : 'Anticipo por QR/transferencia (' + nombreMetodo + '): ' + fmt(anticipo) + '. El saldo de ' + fmt(saldo) + ' se paga el día de la cita.';
        }

        var cont = document.getElementById('res-productos');
        if (cont) {
            cont.innerHTML = '';
            var tpl = document.getElementById('prod-servicio-' + s.value);
            if (tpl) {
                cont.appendChild(tpl.content.cloneNode(true));
            }
        }
    }

    function refrescarPaneles(inicial) {
        var tipo = tipoSeleccionado();
        if (!inicial && tipo !== ultimoTipo) {
            if (tipo === 'facial') {
                limpiar(panelDepil);
            } else {
                limpiar(panelFacial);
            }
        }
        habilitarPanel(panelFacial, tipo === 'facial');
        habilitarPanel(panelDepil, tipo !== 'facial');
        actualizarZona();
        refrescarDetalles();
        actualizarResumen();
        ultimoTipo = tipo;
    }

    function horaSeleccionada() {
        var sel = document.querySelector('input[name="hora"]:checked');
        return sel ? sel.value : '';
    }

    function renderHorarios(data) {
        var cont = document.getElementById('horarios-dinamico');
        var errorBox = document.getElementById('horarios-error');
        if (!cont) return;
        if (errorBox) errorBox.innerHTML = '';

        var horas = Array.isArray(data.horas) ? data.horas : [];
        var libres = typeof data.libres === 'number' ? data.libres : horas.filter(function (h) { return h && h.libre; }).length;
        var horaActual = horaSeleccionada();
        var horaServidor = data.horaSeleccionada || '';

        var html = '<div class="field-head">'
            + '<span class="label">4. Horas disponibles</span>';
        if (horas.length) {
            html += '<span class="pill-soft" id="horarios-conteo">' + libres + ' hora' + (libres === 1 ? '' : 's') + ' libre' + (libres === 1 ? '' : 's') + '</span>';
        }
        html += '</div>';

        if (!horas.length) {
            var msg = data.mensaje || 'No hay horarios para esta fecha.';
            html += '<div class="empty reserva-empty" id="horarios-vacio">'
                + '<p><b>' + escapeHtml(msg) + '</b><br>Prueba con otra fecha o sucursal.</p>'
                + '</div>';
        } else {
            html += '<div class="slots" role="radiogroup" aria-label="Horas disponibles" id="horarios-slots">';
            horas.forEach(function (h) {
                var hora = String(h.hora || '');
                var libre = !!h.libre;
                var checked = libre && (hora === horaActual || hora === horaServidor);
                html += '<label class="slot">'
                    + '<input type="radio" name="hora" value="' + escapeAttr(hora) + '"' + (libre ? '' : ' disabled') + (checked ? ' checked' : '') + '>'
                    + '<span>' + escapeHtml(hora) + '</span>'
                    + '</label>';
            });
            html += '</div>';
        }
        cont.innerHTML = html;
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
    function escapeAttr(str) { return escapeHtml(str); }

    function actualizarHorarios(forzar) {
        var form = document.getElementById('form-reserva');
        var url = form ? form.dataset.horariosUrl : '';
        var sucursal = document.getElementById('sucursal') || document.getElementById('id_sucursal');
        var fecha = document.getElementById('fecha');
        var btn = document.getElementById('btn-horarios');
        if (!url || !sucursal || !fecha) return;

        var params = new URLSearchParams();
        params.set('sucursal', sucursal.value || '');
        params.set('fecha', fecha.value || '');
        params.set('hora', horaSeleccionada());

        var textoBtn = btn ? btn.querySelector('.btn-horarios-texto') : null;
        if (btn) btn.disabled = true;
        if (textoBtn) textoBtn.textContent = 'Actualizando horarios...';

        fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + params.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store'
        })
        .then(function (r) {
            var ct = (r.headers.get('content-type') || '').toLowerCase();
            if (r.redirected || !r.ok || ct.indexOf('application/json') === -1) {
                throw new Error('http');
            }
            return r.json();
        })
        .then(function (data) {
            if (!data || data.ok === false) {
                renderHorarios({ horas: [], libres: 0, mensaje: (data && data.mensaje) ? data.mensaje : 'No se pudieron cargar los horarios.' });
                return;
            }
            renderHorarios(data);
        })
        .catch(function () {
            renderHorarios({ horas: [], libres: 0, mensaje: 'No se pudieron cargar los horarios. Actualiza la página e intenta de nuevo.' });
        })
        .finally(function () {
            if (btn) btn.disabled = false;
            if (textoBtn) textoBtn.textContent = 'Ver horarios disponibles';
        });
    }

    var formReserva = document.getElementById('form-reserva');
    var btnHorarios = document.getElementById('btn-horarios');
    if (btnHorarios) {
        btnHorarios.addEventListener('click', function (ev) {
            ev.preventDefault();
            actualizarHorarios(true);
        });
    }
    if (formReserva) {
        formReserva.addEventListener('submit', function (ev) {
            var submitter = ev.submitter || document.activeElement;
            if (submitter && submitter.id === 'btn-horarios') {
                ev.preventDefault();
                actualizarHorarios(true);
            }
        });
    }
    var sucursalSelect = document.getElementById('sucursal') || document.getElementById('id_sucursal');
    var fechaInput = document.getElementById('fecha');
    if (sucursalSelect) sucursalSelect.addEventListener('change', function () { actualizarHorarios(false); });
    if (fechaInput) fechaInput.addEventListener('change', function () { actualizarHorarios(false); });

    document.querySelectorAll('input[name="servicio"]').forEach(function (r) {
        r.addEventListener('change', function () { refrescarPaneles(false); });
    });
    if (metodoSelect) {
        metodoSelect.addEventListener('change', actualizarResumen);
    }
    if (zonaSelect) {
        zonaSelect.addEventListener('change', function () {
            actualizarZona();
            refrescarDetalles();
        });
    }
    document.querySelectorAll('#panel-facial input, #panel-depilacion input').forEach(function (r) {
        if (r.type === 'radio') {
            r.addEventListener('change', refrescarDetalles);
        }
    });

    refrescarPaneles(true);
})();
</script>

<?php require __DIR__ . '/../layout/footer.php'; ?>

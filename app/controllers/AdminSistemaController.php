<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Pdf;
use App\Core\Validate;
use App\Core\Xlsx;
use App\Models\Auditoria;
use App\Models\Compra;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\Reporte;
use App\Models\Reserva;
use App\Models\Sucursal;
use App\Models\Usuario;

final class AdminSistemaController extends Controller
{
    public function sucursales(): void
    {
        if ($this->esPost()) {
            $v = Validate::make()->opcion('accion', 'acción', ['sucursal', 'horario']);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('admin_sucursales');
            }
            if ($this->postTexto('accion') === 'horario') {
                $this->guardarHorario();
            } else {
                $this->guardarSucursal();
            }
        }

        $idEditar = $this->texto('editar');
        $editar = $idEditar !== '' ? Sucursal::porId($idEditar) : null;
        $sucursales = Sucursal::todas();
        $horarios = [];
        foreach ($sucursales as $s) {
            $horarios[$s['id_sucursal']] = Sucursal::horarios((string)$s['id_sucursal']);
        }

        $this->vista('admin/sucursales.php', compact('sucursales', 'horarios', 'editar'));
    }

    private function guardarSucursal(): void
    {
        $idEditar = $this->postTexto('id_sucursal');
        $v = Validate::make()
            ->nombreArticulo('nombre_sucursal', 'El nombre de la sucursal', 5, 50)
            ->texto('direccion', 'La dirección', 0, 150)
            ->telefonoBolivia('telefono', false);
        if ($idEditar !== '' && Sucursal::porId($idEditar) === null) {
            $v->fallo('id_sucursal', 'La sucursal que intentas editar no existe.');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_sucursales');
        }

        try {
            [$id, $creado] = Sucursal::guardar($idEditar !== '' ? $idEditar : null, [
                'nombre_sucursal' => preg_replace('/\s+/u', ' ', $this->postTexto('nombre_sucursal')),
                'direccion'       => $this->postTexto('direccion'),
                'telefono'        => $this->postTexto('telefono') !== '' ? Validate::normalizarTelefono($this->postTexto('telefono')) : null,
            ]);
            Flash::ok($creado ? 'Sucursal creada correctamente. Ahora configura su horario.' : 'Sucursal actualizada.');
        } catch (\Throwable $e) {
            error_log('[ADMIN-SUC] ' . $e->getMessage());
            Flash::error('No se pudo guardar la sucursal.');
        }
        $this->redirigir('admin_sucursales');
    }

    private function guardarHorario(): void
    {
        $idSucursal = $this->postTexto('id_sucursal');
        $v = Validate::make()
            ->texto('id_sucursal', 'La sucursal', 1, 20)
            ->horarioDias('dia', 'apertura', 'cierre', Sucursal::DIAS);
        if ($idSucursal !== '' && Sucursal::porId($idSucursal) === null) {
            $v->fallo('id_sucursal', 'Sucursal no válida.');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_sucursales');
        }
        Sucursal::guardarHorario(
            $idSucursal,
            (array)($_POST['dia'] ?? []),
            (array)($_POST['apertura'] ?? []),
            (array)($_POST['cierre'] ?? [])
        );
        Flash::ok('Horario actualizado.');
        $this->redirigir('admin_sucursales');
    }

    public function usuarios(): void
    {
        if ($this->esPost()) {
            $accion = $this->postTexto('accion', 'guardar');
            if ($accion === 'eliminar') {
                $this->eliminarUsuario();
            } else {
                $this->guardarUsuario();
            }
        }

        $filtroRol = $this->texto('rol');
        if (!in_array($filtroRol, ['ROL01', 'ROL02'], true)) {
            $filtroRol = '';
        }

        $todos = Usuario::personal();
        $usuarios = $filtroRol === ''
            ? $todos
            : array_values(array_filter($todos, static fn (array $u): bool => (string)($u['id_rol'] ?? '') === $filtroRol));
        $sucursales = Sucursal::lista();
        $totalEmpleados = count(array_filter($todos, static fn (array $u): bool => (string)($u['id_rol'] ?? '') === 'ROL02'));
        $totalAdmins = count(array_filter($todos, static fn (array $u): bool => (string)($u['id_rol'] ?? '') === 'ROL01'));

        $this->vista('admin/usuarios.php', compact('usuarios', 'sucursales', 'filtroRol', 'totalEmpleados', 'totalAdmins'));
    }

    private function guardarUsuario(): void
    {
        $idEditar = $this->postTexto('id_usuario');
        $idRol = $this->postTexto('id_rol');
        $idSucursal = $this->postTexto('id_sucursal');
        $v = Validate::make()
            ->nombrePersona('nombre', 'El nombre', 2, 50)
            ->nombrePersona('ap_paterno', 'El apellido paterno', 2, 50)
            ->nombrePersona('ap_materno', 'El apellido materno', 2, 50, false)
            ->telefonoBolivia('telefono', false)
            ->opcion('id_rol', 'rol', ['ROL01', 'ROL02'])
            ->opcion('id_sucursal', 'sucursal', array_merge([''], array_column(Sucursal::lista(), 'id_sucursal')), false);
        if ($idEditar !== '' && Usuario::porId($idEditar) === null) {
            $v->fallo('id_usuario', 'El usuario que intentas editar no existe.');
        }
        if ($idRol === 'ROL02' && $idSucursal === '') {
            $v->fallo('id_sucursal', 'Asigna una sucursal al empleado. Es obligatoria para su panel de trabajo.');
        }
        if ($idEditar === '') {
            $_POST['correo'] = mb_strtolower(trim((string)($_POST['correo'] ?? '')));
            $v->correo('correo')
              ->unico('cuenta_usuario', 'correo', 'correo', 'correo electrónico')
              ->passwordSegura('password');
        }
        if ($this->postTexto('nueva_password') !== '') {
            $v->passwordSegura('nueva_password');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_usuarios');
        }

        try {
            $r = Usuario::guardarPersonal(
                $idEditar !== '' ? $idEditar : null,
                [
                    'nombre'      => preg_replace('/\s+/u', ' ', $this->postTexto('nombre')),
                    'ap_paterno'  => preg_replace('/\s+/u', ' ', $this->postTexto('ap_paterno')),
                    'ap_materno'  => preg_replace('/\s+/u', ' ', $this->postTexto('ap_materno')),
                    'telefono'    => $this->postTexto('telefono') !== '' ? Validate::normalizarTelefono($this->postTexto('telefono')) : null,
                    'id_rol'      => $idRol,
                    'id_sucursal' => $idSucursal !== '' ? $idSucursal : null,
                ],
                $idEditar === '' ? $this->postTexto('correo') : null,
                $idEditar === '' ? $this->postTexto('password') : null,
                $this->postTexto('nueva_password') !== '' ? $this->postTexto('nueva_password') : null
            );
            if ($r['creado']) {
                Flash::ok($idRol === 'ROL02' ? 'Empleado registrado correctamente.' : 'Usuario administrador registrado correctamente.');
            } else {
                Flash::ok('Usuario actualizado.');
            }
            if ($r['passwordCambiada']) {
                Flash::ok('Contraseña restablecida.');
            }
        } catch (\Throwable $e) {
            error_log('[ADMIN-USU] ' . $e->getMessage());
            Flash::error('No se pudo guardar el usuario.');
        }
        $this->redirigir('admin_usuarios');
    }

    private function eliminarUsuario(): void
    {
        $idUsuario = $this->postTexto('id_usuario');
        $actual = \App\Core\Auth::id();
        if ($idUsuario === '' || $idUsuario === $actual) {
            Flash::error($idUsuario === $actual ? 'No puedes eliminar tu propia cuenta.' : 'Selecciona un usuario válido.');
            $this->redirigir('admin_usuarios');
        }

        $usuario = Usuario::porId($idUsuario);
        if ($usuario === null || !in_array((string)($usuario['id_rol'] ?? ''), ['ROL01', 'ROL02'], true)) {
            Flash::error('El usuario no existe o no se puede eliminar desde aquí.');
            $this->redirigir('admin_usuarios');
        }

        try {
            $ok = Usuario::eliminarPersonal($idUsuario);
            if ($ok) {
                Flash::ok('Cuenta eliminada correctamente.');
            } else {
                Flash::error('No se pudo eliminar la cuenta. Verifica que no tenga registros asociados.');
            }
        } catch (\Throwable $e) {
            error_log('[ADMIN-USU-ELIMINAR] ' . $e->getMessage());
            Flash::error('No se pudo eliminar la cuenta porque tiene registros asociados (reservas, compras u otros).');
        }
        $this->redirigir('admin_usuarios');
    }

    public function reportes(): void
    {
        $desde = $this->texto('desde', date('Y-m-01'));
        $hasta = $this->texto('hasta', date('Y-m-d'));
        $mes = $this->texto('mes');
        $anio = $this->texto('anio');



        if (ctype_digit($anio) && (int)$anio > 0) {
            if (ctype_digit($mes) && (int)$mes >= 1 && (int)$mes <= 12) {
                $desde = sprintf('%04d-%02d-01', (int)$anio, (int)$mes);
                $hasta = date('Y-m-t', strtotime($desde));
            } else {
                $mes = '';
                $desde = sprintf('%04d-01-01', (int)$anio);
                $hasta = sprintf('%04d-12-31', (int)$anio);
            }
        } else {
            $anio = '';
            $mes = '';
        }
        if (!self::fechaValida($desde)) {
            $desde = date('Y-m-01');
        }
        if (!self::fechaValida($hasta)) {
            $hasta = date('Y-m-d');
        }
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $sucursales = Sucursal::lista();
        $sucursal = $this->texto('sucursal');
        $idsSucursal = array_column($sucursales, 'id_sucursal');
        if ($sucursal !== '' && $sucursal !== 'NULL' && !in_array($sucursal, $idsSucursal, true)) {
            $sucursal = '';
        }
        $filtro = $sucursal === '' ? null : $sucursal;

        if (($export = $this->texto('export')) !== '') {
            if ($export === 'excel') {
                $this->exportarExcel($desde, $hasta, $sucursal, $sucursales, Promocion::activas());

                return;
            }
            if ($export === 'pdf') {
                $this->exportarPdf($desde, $hasta, $sucursal, $sucursales, Promocion::activas());

                return;
            }
            $this->exportarCSV($export, $desde, $hasta, $filtro);

            return;
        }

        $resumen = Reporte::resumenCompras($desde, $hasta, $filtro);
        $reservas = Reporte::resumenReservas($desde, $hasta, $filtro);
        $porProducto = Reporte::porProducto($desde, $hasta, 10, $filtro);
        $porServicio = Reporte::porServicio($desde, $hasta, 10, $filtro);
        $topClientes = Reporte::topClientes($desde, $hasta, 10, $filtro);
        $serie = Reporte::serie($desde, $hasta, $filtro);
        $porMetodo = Reporte::porMetodoPago($desde, $hasta, $filtro);
        $porSucursal = Reporte::porSucursal($desde, $hasta, $filtro);
        $proximas = Reporte::proximasReservas(
            date('Y-m-d'),
            date('Y-m-d', strtotime('+1 year')),
            $filtro
        );
        $promociones = Promocion::activas();
        $anios = $this->aniosReportes();

        $this->vista('admin/reportes.php', compact(
            'desde', 'hasta', 'mes', 'anio', 'anios', 'sucursal', 'sucursales',
            'resumen', 'reservas', 'porProducto', 'porServicio', 'topClientes',
            'serie', 'porMetodo', 'porSucursal', 'proximas', 'promociones'
        ));
    }

    private static function fechaLarga(string $fecha): string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        return $d === false ? $fecha : $d->format('d/m/Y');
    }

    private static function nombreSucursal(string $id, array $sucursales): string
    {
        if ($id === '') {
            return 'Todas las sucursales';
        }
        if ($id === 'NULL') {
            return 'Sin sucursal asignada';
        }
        foreach ($sucursales as $s) {
            if (($s['id_sucursal'] ?? '') === $id) {
                return (string)$s['nombre_sucursal'];
            }
        }
        return $id;
    }

    private function exportarPdf(
        string $desde,
        string $hasta,
        string $sucursal,
        array $sucursales,
        array $promociones = []
    ): void {
        $filtro = $sucursal === '' ? null : $sucursal;
        $nombreSucursal = self::nombreSucursal($sucursal, $sucursales);
        $generado = date('d/m/Y H:i');
        $rango = self::fechaLarga($desde) . ' - ' . self::fechaLarga($hasta);

        $resumen = Reporte::resumenCompras($desde, $hasta, $filtro);
        $reservas = Reporte::resumenReservas($desde, $hasta, $filtro);
        $serie = Reporte::serie($desde, $hasta, $filtro);
        $metodos = Reporte::porMetodoPago($desde, $hasta, $filtro);
        $servicios = Reporte::porServicio($desde, $hasta, 10, $filtro);
        $productos = Reporte::porProducto($desde, $hasta, 10, $filtro);
        $clientes = Reporte::topClientes($desde, $hasta, 10, $filtro);
        $porSucursal = Reporte::porSucursal($desde, $hasta, $filtro);
        $proximas = Reporte::proximasReservas(
            date('Y-m-d'),
            date('Y-m-d', strtotime('+1 year')),
            $filtro
        );

        $bs = static fn ($monto): string => 'Bs. ' . number_format((float)$monto, 2);
        $numero = static fn ($valor): string => number_format((float)$valor, 0);

        $pdf = new Pdf('landscape');
        $ancho = $pdf->ancho();
        $alto = $pdf->alto();
        $margen = 28.0;
        $contenido = $ancho - ($margen * 2);
        $col = ($contenido - 14.0) / 2;

        $pdf->recuadro(0, 0, $ancho, $alto, '#F7F4FA');
        $pdf->recuadro(0, 0, $ancho, 72, '#54458E');
        $pdf->recuadro(0, 72, $ancho, 4, '#D18A5C');
        $pdf->circulo(48, 36, 18, '#FFFFFF');
        $pdf->texto(48, 42, 'T', 18, '#54458E', 'F2', 'center');
        $pdf->texto(76, 29, 'TATIANA SKIN AND BEAUTY', 15, '#FFFFFF', 'F2');
        $pdf->texto(76, 48, 'Reporte integral de gestión', 9, '#E7DDF2', 'F1');
        $pdf->texto($ancho - 28, 27, 'Generado: ' . $generado, 8, '#E7DDF2', 'F1', 'right');
        $pdf->texto($ancho - 28, 45, 'Sucursal: ' . $nombreSucursal, 8.5, '#FFFFFF', 'F2', 'right');

        $pdf->tarjeta($margen, 86, $contenido, 36);
        $pdf->texto($margen + 14, 109, 'Período: ' . $rango, 9, '#2F2750', 'F2');
        $pdf->texto($margen + $contenido - 14, 109, 'Fuente: compras, reservas y catálogo vigente', 7.6, '#8C82A8', 'F1', 'right');

        $anchoKpi = ($contenido - 40.0) / 5;
        $kpis = [
            ['Compras', $numero($resumen['compras'] ?? 0), '#54458E'],
            ['Ingresos tienda', $bs($resumen['monto'] ?? 0), '#9B6FB5'],
            ['Reservas', $numero($reservas['total'] ?? 0), '#3D7FA6'],
            ['Atendidas', $numero($reservas['atendidas'] ?? 0), '#3F8F6B'],
            ['Futuras por atender', $numero(count($proximas)), '#D18A5C'],
        ];
        foreach ($kpis as $i => [$etiqueta, $valor, $color]) {
            $pdf->kpi($margen + $i * ($anchoKpi + 10), 132, $anchoKpi, 72, $etiqueta, $valor, $color);
        }

        $pdf->texto($margen, 220, 'Evolución del período', 12, '#54458E', 'F2');
        $pdf->linea($margen + 118, 216, $ancho - $margen, 216, '#D9C9E1', 0.8);

        $itemsIngresos = [];
        $itemsReservas = [];
        $itemsFuturas = [];
        foreach ($serie['etiquetas'] as $i => $etiqueta) {
            $itemsIngresos[] = [
                'label' => (string)$etiqueta,
                'value' => (float)($serie['montos'][$i] ?? 0),
                'display' => $numero($serie['montos'][$i] ?? 0),
            ];
            $cantidad = (int)($serie['reservas'][$i] ?? 0);
            $futuras = (int)($serie['futuras'][$i] ?? 0);
            $itemsReservas[] = [
                'label' => (string)$etiqueta,
                'value' => max(0, $cantidad - $futuras),
                'display' => (string)$cantidad,
            ];
            $itemsFuturas[] = [
                'label' => (string)$etiqueta,
                'value' => $futuras,
                'display' => (string)$futuras,
            ];
        }

        $y = 228;
        $h = 165;
        $pdf->tarjeta($margen, $y, $col, $h);
        $pdf->texto($margen + 14, $y + 19, 'Ingresos registrados', 9.5, '#2F2750', 'F2');
        $pdf->texto($margen + $col - 14, $y + 19, 'Bs. ' . $numero(array_sum($serie['montos'])), 7.6, '#8C82A8', 'F1', 'right');
        $pdf->barras($margen + 12, $y + 24, $col - 24, $h - 32, $itemsIngresos, '#54458E');

        $x2 = $margen + $col + 14;
        $pdf->tarjeta($x2, $y, $col, $h);
        $pdf->texto($x2 + 14, $y + 19, 'Reservas por fecha', 9.5, '#2F2750', 'F2');
        $pdf->texto($x2 + $col - 14, $y + 19, $numero(array_sum($serie['reservas'])) . ' citas', 7.6, '#8C82A8', 'F1', 'right');
        $pdf->recuadro($x2 + 14, $y + 33, 7, 7, '#3F8F6B');
        $pdf->texto($x2 + 25, $y + 40, 'Hoy y anteriores', 7, '#6E6490', 'F1');
        $pdf->recuadro($x2 + 150, $y + 33, 7, 7, '#D18A5C');
        $pdf->texto($x2 + 161, $y + 40, 'Pendientes futuras', 7, '#6E6490', 'F1');
        $pdf->barras($x2 + 12, $y + 24, $col - 24, $h - 32, $itemsReservas, '#3F8F6B', '', $itemsFuturas, '#D18A5C');

        $pdf->texto($margen, 410, 'Composición y preferencias', 12, '#54458E', 'F2');
        $pdf->linea($margen + 150, 406, $ancho - $margen, 406, '#D9C9E1', 0.8);

        $totalMetodos = 0.0;
        foreach ($metodos as $m) {
            $totalMetodos += (float)($m['total'] ?? 0);
        }
        $paleta = ['#54458E', '#9B6FB5', '#D18A5C', '#3F8F6B', '#3D7FA6', '#B8801F'];
        $segmentos = [];
        foreach ($metodos as $i => $m) {
            $total = (float)($m['total'] ?? 0);
            $segmentos[] = [
                'label' => (string)($m['nombre'] ?? 'Sin método'),
                'value' => $total,
                'display' => $totalMetodos > 0 ? number_format(($total / $totalMetodos) * 100, 1) . '%' : '0%',
                'color' => $paleta[$i % count($paleta)],
            ];
        }

        $y2 = 418;
        $h2 = 136;
        $pdf->tarjeta($margen, $y2, $col, $h2);
        $pdf->texto($margen + 14, $y2 + 19, 'Métodos de pago', 9.5, '#2F2750', 'F2');
        $pdf->dona($margen + 10, $y2 + 24, $col - 20, $h2 - 32, $segmentos);

        $itemsServicios = [];
        foreach ($servicios as $s) {
            $citas = (int)($s['citas'] ?? 0);
            $itemsServicios[] = [
                'label' => (string)($s['nombre'] ?? ''),
                'value' => $citas,
                'display' => $citas . ' citas',
            ];
        }
        $pdf->tarjeta($x2, $y2, $col, $h2);
        $pdf->texto($x2 + 14, $y2 + 19, 'Servicios más reservados', 9.5, '#2F2750', 'F2');
        $pdf->barrasHorizontales($x2 + 12, $y2 + 30, $col - 24, $h2 - 40, $itemsServicios, '#9B6FB5');

        $pdf->pie('Reporte generado el ' . $generado . ' · ' . $rango . ' · ' . $nombreSucursal);

        $pdf->addPage();
        $pdf->recuadro(0, 0, $ancho, $alto, '#F7F4FA');
        $pdf->recuadro(0, 0, $ancho, 54, '#54458E');
        $pdf->circulo(36, 27, 12, '#FFFFFF');
        $pdf->texto(36, 32, 'T', 12, '#54458E', 'F2', 'center');
        $pdf->texto(58, 23, 'TATIANA SKIN AND BEAUTY', 12, '#FFFFFF', 'F2');
        $pdf->texto(58, 40, 'Anexos · rankings, sucursales y promociones', 8, '#E7DDF2', 'F1');
        $pdf->texto($ancho - 28, 30, 'Sucursal: ' . $nombreSucursal, 8.5, '#FFFFFF', 'F2', 'right');

        $pdf->texto($margen, 76, 'Rankings del período', 12, '#54458E', 'F2');
        $pdf->linea($margen + 115, 72, $ancho - $margen, 72, '#D9C9E1', 0.8);

        $filasProductos = [];
        foreach (array_slice($productos, 0, 8) as $p) {
            $filasProductos[] = [
                (string)($p['nombre_producto'] ?? ''),
                (string)(int)($p['unidades'] ?? 0),
                $bs($p['total'] ?? 0),
            ];
        }
        $pdf->tarjeta($margen, 84, $col, 200);
        $pdf->texto($margen + 14, 103, 'Productos más vendidos', 9.5, '#2F2750', 'F2');
        $pdf->texto($margen + $col - 14, 103, 'Por ingreso', 7.6, '#8C82A8', 'F1', 'right');
        $pdf->tabla($margen + 12, 112, $col - 24, [30, 12, 18], ['Producto', 'Und.', 'Total'], $filasProductos, 15);

        $filasClientes = [];
        foreach (array_slice($clientes, 0, 8) as $c) {
            $filasClientes[] = [
                (string)($c['cliente'] ?? ''),
                (string)(int)($c['compras'] ?? 0),
                (string)(int)($c['reservas'] ?? 0),
                $bs($c['gastado'] ?? 0),
            ];
        }
        $pdf->tarjeta($x2, 84, $col, 200);
        $pdf->texto($x2 + 14, 103, 'Clientes destacados', 9.5, '#2F2750', 'F2');
        $pdf->texto($x2 + $col - 14, 103, 'Compras / reservas / gasto', 7.6, '#8C82A8', 'F1', 'right');
        $pdf->tabla($x2 + 12, 112, $col - 24, [30, 12, 12, 18], ['Cliente', 'Compras', 'Reservas', 'Gasto'], $filasClientes, 15);

        $pdf->texto($margen, 300, 'Detalle por sucursal', 12, '#54458E', 'F2');
        $pdf->linea($margen + 116, 296, $ancho - $margen, 296, '#D9C9E1', 0.8);
        $filasSucursales = [];
        foreach ($porSucursal as $s) {
            $filasSucursales[] = [
                (string)($s['nombre_sucursal'] ?? ''),
                (string)(int)($s['compras'] ?? 0),
                $bs($s['monto'] ?? 0),
                (string)(int)($s['reservas'] ?? 0),
                (string)(int)($s['atendidas'] ?? 0),
                (string)(int)($s['canceladas'] ?? 0),
                (string)(int)($s['pendientes_futuras'] ?? 0),
            ];
        }
        $pdf->tarjeta($margen, 308, $contenido, 136);
        $pdf->texto($margen + 14, 327, $sucursal === '' ? 'Todas las sucursales' : 'Sucursal seleccionada', 9.5, '#2F2750', 'F2');
        $pdf->texto($margen + $contenido - 14, 327, $rango, 7.6, '#8C82A8', 'F1', 'right');
        $pdf->tabla(
            $margen + 12,
            336,
            $contenido - 24,
            [24, 11, 13, 11, 11, 11, 11],
            ['Sucursal', 'Compras', 'Ingresos', 'Reservas', 'Atendidas', 'Canceladas', 'Futuras'],
            $filasSucursales,
            15
        );
        $pdf->texto($margen + 14, 430, 'Nota: "Sin sucursal asignada" agrupa registros cargados antes de asignar una sucursal.', 7, '#8C82A8', 'F3');

        $pdf->texto($margen, 460, 'Promociones vigentes', 12, '#54458E', 'F2');
        $pdf->linea($margen + 122, 456, $ancho - $margen, 456, '#D9C9E1', 0.8);
        $filasPromociones = [];
        foreach (array_slice($promociones, 0, 3) as $promo) {
            $filasPromociones[] = [
                (string)($promo['nombre'] ?? ''),
                (string)($promo['tipo_articulo'] ?? ''),
                $bs($promo['precio_original'] ?? 0),
                $bs($promo['precio_promocional'] ?? 0),
                number_format((float)($promo['descuento'] ?? 0), 0) . '%',
            ];
        }
        $pdf->tarjeta($margen, 468, $contenido, 86);
        $pdf->texto($margen + 14, 487, 'Precios y descuentos activos', 9.5, '#2F2750', 'F2');
        if (count($promociones) > 3) {
            $pdf->texto($margen + $contenido - 14, 487, 'Se muestran las primeras 3 de ' . count($promociones), 7.6, '#8C82A8', 'F1', 'right');
        }
        $pdf->tabla(
            $margen + 12,
            496,
            $contenido - 24,
            [30, 16, 14, 14, 10],
            ['Promoción', 'Tipo', 'Original', 'Promocional', 'Desc.'],
            $filasPromociones,
            14
        );

        $pdf->pie('Reporte generado el ' . $generado . ' · ' . $rango . ' · ' . $nombreSucursal);

        $pdf->addPage();
        $pdf->recuadro(0, 0, $ancho, $alto, '#F7F4FA');
        $pdf->recuadro(0, 0, $ancho, 54, '#54458E');
        $pdf->circulo(36, 27, 12, '#FFFFFF');
        $pdf->texto(36, 32, 'T', 12, '#54458E', 'F2', 'center');
        $pdf->texto(58, 23, 'TATIANA SKIN AND BEAUTY', 12, '#FFFFFF', 'F2');
        $pdf->texto(58, 40, 'Agenda futura · reservas pendientes de atención', 8, '#E7DDF2', 'F1');
        $pdf->texto($ancho - 28, 30, 'Sucursal: ' . $nombreSucursal, 8.5, '#FFFFFF', 'F2', 'right');

        $pdf->texto($margen, 76, 'Próximas reservas por atender', 12, '#54458E', 'F2');
        $pdf->linea($margen + 170, 72, $ancho - $margen, 72, '#D9C9E1', 0.8);
        $pdf->tarjeta($margen, 86, $contenido, 36);
        $pdf->texto($margen + 14, 109, 'Próximos 12 meses desde hoy · ' . count($proximas) . ' reserva(s) · no depende del rango del reporte', 8.5, '#2F2750', 'F2');
        $pdf->texto(
            $margen + 14,
            124,
            'Se cuentan como pendientes los estados "pendiente" y "confirmada"; el naranja del gráfico representa dentro del rango.',
            7.2,
            '#8C82A8',
            'F3'
        );

        $filasProximas = [];
        foreach (array_slice($proximas, 0, 15) as $p) {
            $filasProximas[] = [
                '#' . (int)($p['id_reserva'] ?? 0),
                self::fechaLarga((string)($p['fecha'] ?? '')),
                (string)($p['hora'] ?? ''),
                (string)($p['cliente'] ?? ''),
                (string)($p['sucursal'] ?? ''),
                (string)($p['tipo_tratamiento'] ?? ''),
                ucfirst((string)($p['estado'] ?? '')),
            ];
        }
        $pdf->tabla(
            $margen,
            138,
            $contenido,
            [10, 13, 10, 26, 20, 28, 16],
            ['Reserva', 'Fecha', 'Hora', 'Cliente', 'Sucursal', 'Tratamiento', 'Estado'],
            $filasProximas,
            18
        );
        if (count($proximas) > 15) {
            $pdf->texto($margen + 14, 440, 'Se muestran las primeras 15 de ' . count($proximas) . ' reservas futuras.', 7.2, '#8C82A8', 'F3');
        }
        $pdf->pie('Reporte generado el ' . $generado . ' · ' . $rango . ' · ' . $nombreSucursal);

        $sufijo = $sucursal !== ''
            ? '_' . (preg_replace('/[^A-Za-z0-9]/', '_', $sucursal) ?: 'sucursal')
            : '';
        $pdf->descargar('reporte_tatiana_' . $desde . '_' . $hasta . $sufijo . '.pdf');
    }


    private function exportarExcel(string $desde, string $hasta, string $sucursal, array $sucursales, array $promociones = []): void
    {
        $x = new Xlsx();
        $filtro = $sucursal === '' ? null : $sucursal;
        $porSucursal = Reporte::porSucursal($desde, $hasta, $filtro);
        $proximas = Reporte::proximasReservas(
            date('Y-m-d'),
            date('Y-m-d', strtotime('+1 year')),
            $filtro
        );
        $rango = 'Desde ' . self::fechaLarga($desde) . ' hasta ' . self::fechaLarga($hasta)
            . '   ·   Sucursal: ' . self::nombreSucursal($sucursal, $sucursales);

        $head = static fn (string $t) => Xlsx::celda($t, Xlsx::S_HEAD);
        $h = $x->addSheet('Resumen', [30, 13, 17, 14, 14, 14, 3, 17, 17, 17], 5);
        $x->fila($h, 1, [Xlsx::celda('TATIANA SKIN AND BEAUTY  |  REPORTES', Xlsx::S_TITLE)], 32);
        $x->fila($h, 2, [Xlsx::celda($rango, Xlsx::S_SUBTITLE)], 20);
        $x->fila($h, 3, [Xlsx::celda('Generado el ' . date('d/m/Y H:i'), Xlsx::S_SUBTITLE)], 18);

        $resumen = Reporte::resumenCompras($desde, $hasta, $filtro);
        $reservas = Reporte::resumenReservas($desde, $hasta, $filtro);
        $x->fila($h, 5, [$head('Compras'), $head('Ingresos tienda'), $head('Reservas'), $head('Atendidas'), $head('Futuras por atender')], 24);
        $x->fila($h, 6, [
            Xlsx::celda((int)($resumen['compras'] ?? 0), Xlsx::S_VALUE),
            Xlsx::celda((float)($resumen['monto'] ?? 0), Xlsx::S_MONEY),
            Xlsx::celda((int)($reservas['total'] ?? 0), Xlsx::S_VALUE),
            Xlsx::celda((int)($reservas['atendidas'] ?? 0), Xlsx::S_VALUE),
            Xlsx::celda(count($proximas), Xlsx::S_VALUE),
        ], 32);

        $x->fila($h, 8, [Xlsx::celda('RESUMEN POR SUCURSAL', Xlsx::S_SECTION)], 22);
        $x->fila($h, 9, [$head('Sucursal'), $head('Compras'), $head('Ingresos'), $head('Reservas'), $head('Atendidas'), $head('Canceladas'), $head('Futuras')], 22);
        $f = 10;
        $catsIngresos = $valsIngresos = $catsReservas = $valsReservas = [];
        $valsCompras = $valsAtendidas = $valsCanceladas = $valsPendientes = $valsFuturas = [];
        foreach ($porSucursal as $s) {
            $x->fila($h, $f, [
                Xlsx::celda((string)$s['nombre_sucursal'], Xlsx::S_TEXT),
                Xlsx::celda((int)$s['compras'], Xlsx::S_INT),
                Xlsx::celda((float)$s['monto'], Xlsx::S_MONEY),
                Xlsx::celda((int)$s['reservas'], Xlsx::S_INT),
                Xlsx::celda((int)$s['atendidas'], Xlsx::S_INT),
                Xlsx::celda((int)$s['canceladas'], Xlsx::S_INT),
                Xlsx::celda((int)($s['pendientes_futuras'] ?? 0), Xlsx::S_INT),
            ]);
            $catsIngresos[] = (string)$s['nombre_sucursal'];
            $valsIngresos[] = (float)$s['monto'];
            $catsReservas[] = (string)$s['nombre_sucursal'];
            $valsReservas[] = (int)$s['reservas'];
            $valsCompras[] = (int)$s['compras'];
            $valsAtendidas[] = (int)$s['atendidas'];
            $valsCanceladas[] = (int)$s['canceladas'];
            $valsPendientes[] = max(0, (int)$s['reservas'] - (int)$s['atendidas'] - (int)$s['canceladas']);
            $valsFuturas[] = (int)($s['pendientes_futuras'] ?? 0);
            $f++;
        }
        $x->fila($h, $f + 1, [Xlsx::celda('Nota: "Sin sucursal asignada" agrupa registros cargados antes de asignar una sucursal.', Xlsx::S_NOTE)]);
        $x->grafico($h, 'bar', 'Ingresos por sucursal', $catsIngresos, [
            ['name' => 'Ingresos (Bs.)', 'values' => $valsIngresos],
        ], ['c1' => 7, 'f1' => 2, 'c2' => 15, 'f2' => 17]);
        $x->grafico($h, 'bar', 'Reservas por sucursal', $catsReservas, [
            ['name' => 'Reservas', 'values' => $valsReservas],
        ], ['c1' => 7, 'f1' => 18, 'c2' => 15, 'f2' => 33], 'bar');
        $x->grafico($h, 'bar', 'Compras, reservas y futuras por sucursal', $catsReservas, [
            ['name' => 'Compras', 'values' => $valsCompras],
            ['name' => 'Reservas', 'values' => $valsReservas],
            ['name' => 'Futuras por atender', 'values' => $valsFuturas],
        ], ['c1' => 7, 'f1' => 34, 'c2' => 15, 'f2' => 49]);
        if (array_sum($valsReservas) > 0) {
            $x->grafico($h, 'pie', 'Estado de las reservas', ['Atendidas', 'Canceladas', 'Pendientes'], [
                ['name' => 'Reservas', 'values' => [
                    array_sum($valsAtendidas),
                    array_sum($valsCanceladas),
                    array_sum($valsPendientes),
                ]],
            ], ['c1' => 7, 'f1' => 50, 'c2' => 15, 'f2' => 65]);
        }

        $destinos = [];
        foreach ($sucursales as $s) {
            if ($sucursal === '' || $sucursal === $s['id_sucursal']) {
                $destinos[] = [(string)$s['nombre_sucursal'], (string)$s['id_sucursal']];
            }
        }
        foreach ($porSucursal as $s) {
            if ($s['id_sucursal'] === 'NULL' && ($sucursal === '' || $sucursal === 'NULL')) {
                $destinos[] = ['Sin sucursal asignada', 'NULL'];
            }
        }
        foreach ($destinos as [$nombre, $id]) {
            $this->hojaExcelSucursal($x, $nombre, $desde, $hasta, $id, $rango);
        }

        $pr = $x->addSheet('Proximas reservas', [10, 14, 10, 28, 22, 28, 16], 5);
        $x->fila($pr, 1, [Xlsx::celda('TATIANA SKIN AND BEAUTY  |  PRÓXIMAS RESERVAS', Xlsx::S_TITLE)], 32);
        $x->fila($pr, 2, [Xlsx::celda('Próximos 12 meses desde hoy · ' . count($proximas) . ' reserva(s) · no depende del rango', Xlsx::S_SUBTITLE)], 20);
        $x->fila($pr, 3, [Xlsx::celda('Se consideran pendientes los estados "pendiente" y "confirmada" con fecha posterior a hoy.', Xlsx::S_NOTE)], 18);
        $x->fila($pr, 5, [
            $head('Reserva'), $head('Fecha'), $head('Hora'), $head('Cliente'),
            $head('Sucursal'), $head('Tratamiento'), $head('Estado'),
        ], 24);
        $f = 6;
        foreach ($proximas as $p) {
            $x->fila($pr, $f, [
                Xlsx::celda('#' . (int)($p['id_reserva'] ?? 0), Xlsx::S_TEXT),
                Xlsx::celda(self::fechaLarga((string)($p['fecha'] ?? '')), Xlsx::S_TEXT),
                Xlsx::celda((string)($p['hora'] ?? ''), Xlsx::S_TEXT),
                Xlsx::celda((string)($p['cliente'] ?? ''), Xlsx::S_TEXT),
                Xlsx::celda((string)($p['sucursal'] ?? ''), Xlsx::S_TEXT),
                Xlsx::celda((string)($p['tipo_tratamiento'] ?? ''), Xlsx::S_TEXT),
                Xlsx::celda(ucfirst((string)($p['estado'] ?? '')), Xlsx::S_TEXT),
            ]);
            $f++;
        }
        if ($proximas === []) {
            $x->fila($pr, $f + 1, [Xlsx::celda('No hay reservas pendientes con fecha futura.', Xlsx::S_NOTE)]);
        }

        $p = $x->addSheet('Promociones', [28, 26, 16, 16, 12, 15, 15, 12]);
        $x->fila($p, 1, [Xlsx::celda('TATIANA SKIN AND BEAUTY  |  PROMOCIONES VIGENTES', Xlsx::S_TITLE)], 32);
        $x->fila($p, 2, [Xlsx::celda('Generado el ' . date('d/m/Y H:i'), Xlsx::S_SUBTITLE)], 20);
        $x->fila($p, 4, [
            $head('Promoción'), $head('Artículo vinculado'), $head('Tipo'),
            $head('Precio original'), $head('Precio promo'), $head('Descuento'),
            $head('Inicio'), $head('Fin'),
        ], 24);
        $f = 5;
        $catsPromo = $valsPromo = [];
        foreach ($promociones as $promo) {
            $x->fila($p, $f, [
                Xlsx::celda((string)($promo['nombre'] ?? ''), Xlsx::S_TEXT),
                Xlsx::celda((string)($promo['articulo'] ?? ''), Xlsx::S_TEXT),
                Xlsx::celda((string)($promo['tipo_articulo'] ?? ''), Xlsx::S_TEXT),
                Xlsx::celda((float)($promo['precio_original'] ?? 0), Xlsx::S_MONEY),
                Xlsx::celda((float)($promo['precio_promocional'] ?? 0), Xlsx::S_MONEY),
                Xlsx::celda((float)($promo['descuento'] ?? 0) / 100, Xlsx::S_PCT),
                Xlsx::celda(self::fechaLarga((string)($promo['fecha_inicio'] ?? '')), Xlsx::S_TEXT),
                Xlsx::celda(self::fechaLarga((string)($promo['fecha_fin'] ?? '')), Xlsx::S_TEXT),
            ]);
            $catsPromo[] = (string)($promo['nombre'] ?? '');
            $valsPromo[] = (float)($promo['descuento'] ?? 0);
            $f++;
        }
        if ($catsPromo !== []) {
            $x->grafico($p, 'bar', 'Descuento de las promociones (%)', $catsPromo, [
                ['name' => 'Descuento (%)', 'values' => $valsPromo],
            ], ['c1' => 1, 'f1' => $f + 2, 'c2' => 9, 'f2' => $f + 17], 'bar');
        } else {
            $x->fila($p, $f + 1, [Xlsx::celda('No hay promociones vigentes en este momento.', Xlsx::S_NOTE)]);
        }

        $x->descargar('reporte_tatiana_' . $desde . '_' . $hasta . '.xlsx');
    }


    private function hojaExcelSucursal(Xlsx $x, string $nombre, string $desde, string $hasta, string $sucursal, string $rango): void
    {
        $filtro = $sucursal === '' ? null : $sucursal;
        $resumen = Reporte::resumenCompras($desde, $hasta, $filtro);
        $reservas = Reporte::resumenReservas($desde, $hasta, $filtro);
        $serie = Reporte::serie($desde, $hasta, $filtro);
        $metodos = Reporte::porMetodoPago($desde, $hasta, $filtro);
        $servicios = Reporte::porServicio($desde, $hasta, 10, $filtro);
        $productos = Reporte::porProducto($desde, $hasta, 10, $filtro);
        $clientes = Reporte::topClientes($desde, $hasta, 10, $filtro);
        $proximas = Reporte::proximasReservas(
            date('Y-m-d'),
            date('Y-m-d', strtotime('+1 year')),
            $filtro
        );

        $head = static fn (string $t) => Xlsx::celda($t, Xlsx::S_HEAD);
        $h = $x->addSheet($nombre, [30, 17, 13, 14, 14, 3, 17, 17, 17], 5);
        $x->fila($h, 1, [Xlsx::celda('REPORTE · ' . mb_strtoupper($nombre), Xlsx::S_TITLE)], 32);
        $x->fila($h, 2, [Xlsx::celda($rango, Xlsx::S_SUBTITLE)], 20);
        $x->fila($h, 3, [Xlsx::celda('Generado el ' . date('d/m/Y H:i'), Xlsx::S_SUBTITLE)], 18);
        $x->fila($h, 5, [$head('Compras'), $head('Ingresos tienda'), $head('Reservas'), $head('Atendidas'), $head('Futuras por atender')], 24);
        $x->fila($h, 6, [
            Xlsx::celda((int)($resumen['compras'] ?? 0), Xlsx::S_VALUE),
            Xlsx::celda((float)($resumen['monto'] ?? 0), Xlsx::S_MONEY),
            Xlsx::celda((int)($reservas['total'] ?? 0), Xlsx::S_VALUE),
            Xlsx::celda((int)($reservas['atendidas'] ?? 0), Xlsx::S_VALUE),
            Xlsx::celda(count($proximas), Xlsx::S_VALUE),
        ], 32);

        $f = 8;
        $x->fila($h, $f, [Xlsx::celda('INGRESOS Y RESERVAS POR PERÍODO', Xlsx::S_SECTION)], 22);
        $f += 2;
        $x->fila($h, $f, [$head('Período'), $head('Ingresos (Bs.)'), $head('Compras'), $head('Reservas'), $head('Futuras')], 22);
        $f++;
        foreach ($serie['etiquetas'] as $i => $etq) {
            $x->fila($h, $f, [
                Xlsx::celda((string)$etq, Xlsx::S_TEXT),
                Xlsx::celda((float)$serie['montos'][$i], Xlsx::S_MONEY),
                Xlsx::celda((int)$serie['compras'][$i], Xlsx::S_INT),
                Xlsx::celda((int)$serie['reservas'][$i], Xlsx::S_INT),
                Xlsx::celda((int)($serie['futuras'][$i] ?? 0), Xlsx::S_INT),
            ]);
            $f++;
        }
        $x->grafico($h, 'bar', 'Ingresos por período', $serie['etiquetas'], [
            ['name' => 'Ingresos (Bs.)', 'values' => $serie['montos']],
        ], ['c1' => 6, 'f1' => 2, 'c2' => 15, 'f2' => 17]);
        $x->grafico($h, 'bar', 'Reservas por período (futuras incluidas)', $serie['etiquetas'], [
            ['name' => 'Reservas', 'values' => $serie['reservas']],
            ['name' => 'Futuras por atender', 'values' => $serie['futuras'] ?? []],
        ], ['c1' => 6, 'f1' => 18, 'c2' => 15, 'f2' => 33]);

        $f++;
        $x->fila($h, $f, [Xlsx::celda('MÉTODOS DE PAGO', Xlsx::S_SECTION)], 22);
        $f += 2;
        $x->fila($h, $f, [$head('Método'), $head('Compras'), $head('Total')], 22);
        $f++;
        $catsMetodos = $valsMetodos = [];
        foreach ($metodos as $m) {
            $x->fila($h, $f, [
                Xlsx::celda((string)$m['nombre'], Xlsx::S_TEXT),
                Xlsx::celda((int)$m['compras'], Xlsx::S_INT),
                Xlsx::celda((float)$m['total'], Xlsx::S_MONEY),
            ]);
            $catsMetodos[] = (string)$m['nombre'];
            $valsMetodos[] = (float)$m['total'];
            $f++;
        }
        if ($catsMetodos !== []) {
            $x->grafico($h, 'pie', 'Ventas por método de pago', $catsMetodos, [
                ['name' => 'Total (Bs.)', 'values' => $valsMetodos],
            ], ['c1' => 6, 'f1' => 34, 'c2' => 15, 'f2' => 49]);
        }

        $f++;
        $x->fila($h, $f, [Xlsx::celda('SERVICIOS MÁS RESERVADOS', Xlsx::S_SECTION)], 22);
        $f += 2;
        $x->fila($h, $f, [$head('Servicio'), $head('Citas'), $head('Ingreso')], 22);
        $f++;
        $catsServ = $valsServ = [];
        foreach ($servicios as $s) {
            $x->fila($h, $f, [
                Xlsx::celda((string)$s['nombre'], Xlsx::S_TEXT),
                Xlsx::celda((int)$s['citas'], Xlsx::S_INT),
                Xlsx::celda((float)$s['total'], Xlsx::S_MONEY),
            ]);
            $catsServ[] = (string)$s['nombre'];
            $valsServ[] = (int)$s['citas'];
            $f++;
        }
        if ($catsServ !== []) {
            $x->grafico($h, 'bar', 'Servicios más reservados', $catsServ, [
                ['name' => 'Citas', 'values' => $valsServ],
            ], ['c1' => 6, 'f1' => 50, 'c2' => 15, 'f2' => 65], 'bar');
        }

        $f++;
        $x->fila($h, $f, [Xlsx::celda('PRODUCTOS MÁS VENDIDOS', Xlsx::S_SECTION)], 22);
        $f += 2;
        $x->fila($h, $f, [$head('Producto'), $head('Unidades'), $head('Total')], 22);
        $f++;
        $catsProd = $valsProd = [];
        foreach ($productos as $p) {
            $x->fila($h, $f, [
                Xlsx::celda((string)$p['nombre_producto'], Xlsx::S_TEXT),
                Xlsx::celda((int)$p['unidades'], Xlsx::S_INT),
                Xlsx::celda((float)$p['total'], Xlsx::S_MONEY),
            ]);
            $catsProd[] = (string)$p['nombre_producto'];
            $valsProd[] = (float)$p['total'];
            $f++;
        }
        if ($catsProd !== []) {
            $x->grafico($h, 'bar', 'Productos más vendidos', $catsProd, [
                ['name' => 'Total (Bs.)', 'values' => $valsProd],
            ], ['c1' => 6, 'f1' => 66, 'c2' => 15, 'f2' => 81], 'bar');
        }

        $f++;
        $x->fila($h, $f, [Xlsx::celda('CLIENTES DESTACADOS', Xlsx::S_SECTION)], 22);
        $f += 2;
        $x->fila($h, $f, [$head('Cliente'), $head('Compras'), $head('Reservas'), $head('Gastado')], 22);
        $f++;
        $catsClientes = $valsClientes = [];
        foreach ($clientes as $c) {
            $x->fila($h, $f, [
                Xlsx::celda((string)$c['cliente'], Xlsx::S_TEXT),
                Xlsx::celda((int)$c['compras'], Xlsx::S_INT),
                Xlsx::celda((int)$c['reservas'], Xlsx::S_INT),
                Xlsx::celda((float)$c['gastado'], Xlsx::S_MONEY),
            ]);
            $catsClientes[] = (string)$c['cliente'];
            $valsClientes[] = (float)$c['gastado'];
            $f++;
        }
        if ($catsClientes !== []) {
            $x->grafico($h, 'bar', 'Clientes con mayor gasto', $catsClientes, [
                ['name' => 'Gastado (Bs.)', 'values' => $valsClientes],
            ], ['c1' => 6, 'f1' => 82, 'c2' => 15, 'f2' => 97], 'bar');
        }
        if ((int)($reservas['total'] ?? 0) > 0) {
            $x->grafico($h, 'pie', 'Estado de las reservas', ['Atendidas', 'Canceladas', 'Pendientes'], [
                ['name' => 'Reservas', 'values' => [
                    (int)($reservas['atendidas'] ?? 0),
                    (int)($reservas['canceladas'] ?? 0),
                    max(0, (int)($reservas['total'] ?? 0) - (int)($reservas['atendidas'] ?? 0) - (int)($reservas['canceladas'] ?? 0)),
                ]],
            ], ['c1' => 6, 'f1' => 98, 'c2' => 15, 'f2' => 113]);
        }
    }

    private static function fechaValida(string $fecha): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            return false;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        return $d !== false && $d->format('Y-m-d') === $fecha;
    }


    private function aniosReportes(): array
    {
        $lista = array_merge([(int)date('Y')], Compra::anios(), Reserva::anios());
        $lista = array_values(array_unique(array_filter(array_map('intval', $lista), static fn ($a) => $a > 0)));
        rsort($lista);
        return $lista;
    }

    private function exportarCSV(string $tipo, string $desde, string $hasta, ?string $sucursal = null): void
    {
        $filas = [];
        switch ($tipo) {
            case 'compras':
                $filas[] = ['N°', 'Fecha', 'Cliente', 'Método', 'Sucursal', 'Total'];
                foreach (Reporte::comprasDetalle($desde, $hasta, $sucursal) as $f) {
                    $filas[] = [$f['nro_compra'], $f['fecha_compra'], $f['cliente'], $f['nombre_metodoPago'], $f['sucursal'], $f['total_pagar']];
                }
                break;
            case 'productos':
                $filas[] = ['Producto', 'Unidades vendidas', 'Total Bs.'];
                foreach (Reporte::porProducto($desde, $hasta, null, $sucursal) as $f) {
                    $filas[] = [$f['nombre_producto'], $f['unidades'], $f['total']];
                }
                break;
            case 'servicios':
                $filas[] = ['Servicio', 'Citas', 'Total Bs.'];
                foreach (Reporte::porServicio($desde, $hasta, null, $sucursal) as $f) {
                    $filas[] = [$f['nombre'], $f['citas'], $f['total']];
                }
                break;
            default:
                Flash::error('Tipo de reporte no válido.');
                $this->redirigir('admin_reportes');
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="reporte_' . $tipo . '_' . $desde . '_' . $hasta . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($filas as $fila) {
            fputcsv($out, $fila, ';');
        }
        fclose($out);
        exit;
    }

    public function notificaciones(): void
    {
        $this->vista('admin/notificaciones.php', [
            'pendientes' => Reserva::pendientesPago(),
            'stockBajo'  => Producto::stockBajo(),
            'citasHoy'   => Reserva::resumenDelDia(date('Y-m-d')),
        ]);
    }

    public function perfil(): void
    {
        $id = Auth::id();
        $errores = [];
        $accion = '';

        if ($this->esPost()) {
            $v = Validate::make()->opcion('accion', 'acción', ['datos', 'password']);
            if ($v->fallido()) {
                $errores = $v->errores();
            } else {
                $accion = $this->postTexto('accion');
            }
            if ($accion === 'datos') {
                $v = Validate::make()
                    ->nombrePersona('nombre', 'El nombre', 2, 50)
                    ->nombrePersona('ap_paterno', 'El apellido paterno', 2, 50)
                    ->nombrePersona('ap_materno', 'El apellido materno', 2, 50, false)
                    ->telefonoBolivia('telefono', false);
                if ($v->fallido()) {
                    $errores = $v->errores();
                } else {
                    Usuario::actualizarPerfilPersonal($id, [
                        'nombre'     => preg_replace('/\s+/u', ' ', $this->postTexto('nombre')),
                        'ap_paterno' => preg_replace('/\s+/u', ' ', $this->postTexto('ap_paterno')),
                        'ap_materno' => preg_replace('/\s+/u', ' ', $this->postTexto('ap_materno')),
                        'telefono'   => $this->postTexto('telefono') !== '' ? Validate::normalizarTelefono($this->postTexto('telefono')) : null,
                    ]);
                    Flash::ok('Datos actualizados.');
                    $this->redirigir('admin_perfil');
                }
            } elseif ($accion === 'password') {
                $errores = $this->cambiarPassword($id);
                if ($errores === []) {
                    Flash::ok('Contraseña actualizada.');
                    $this->redirigir('admin_perfil');
                }
            }
        }

        $usuario = Usuario::porId($id);
        $cuenta = ['correo' => Usuario::correoDe($id)];
        $this->vista('admin/perfil.php', compact('usuario', 'cuenta', 'errores'));
    }

    private function cambiarPassword(string $id): array
    {
        $actual = (string)($_POST['password_actual'] ?? '');
        $nueva = (string)($_POST['password_nueva'] ?? '');
        $rep = (string)($_POST['password_rep'] ?? '');

        $v = Validate::make();
        if (!Auth::verificarPassword($actual, Usuario::passwordDe($id), Usuario::correoDe($id))) {
            $v->fallo('password_actual', 'La contraseña actual no es correcta.');
        } else {
            $v->passwordSegura('password_nueva')
              ->coincide('password_rep', 'password_nueva', 'Las contraseñas no coinciden.');
            if (!$v->fallido()) {
                Usuario::cambiarPassword($id, $nueva);
            }
        }
        return $v->errores();
    }

    public function config(): void
    {
        if ($this->esPost()) {
            $metodos = MetodoPago::conUso();
            $idsMetodo = array_merge([''], array_column($metodos, 'id_metodoPago'));
            $v = Validate::make()
                ->opcion('accion', 'acción', ['crear', 'estado', 'eliminar'])
                ->opcion('id_metodoPago', 'método de pago', $idsMetodo, false);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('admin_config');
            }
            $accion = $this->postTexto('accion');
            if ($accion === 'crear') {
                $v = Validate::make()
                    ->texto('nombre_metodoPago', 'El nombre del método de pago', 2, 50)
                    ->opcion('tipo', 'tipo', ['general', 'transferencia', 'qr', 'efectivo', 'tarjeta']);
                $nombre = $this->postTexto('nombre_metodoPago');
                if (MetodoPago::existeNombre($nombre)) {
                    $v->fallo('nombre_metodoPago', 'Ya existe un método de pago con ese nombre.');
                }
                if ($v->fallido()) {
                    Flash::error(implode(' ', $v->mensajes()));
                    $this->redirigir('admin_config');
                }
                MetodoPago::crear($nombre, $this->postTexto('tipo'));
                Flash::ok('Método de pago creado correctamente.');
            } elseif ($accion === 'estado') {
                $v = Validate::make()
                    ->opcion('id_metodoPago', 'método de pago', $idsMetodo)
                    ->opcion('nuevo_estado', 'estado', ['activo', 'inactivo']);
                if ($v->fallido()) {
                    Flash::error(implode(' ', $v->mensajes()));
                    $this->redirigir('admin_config');
                }
                MetodoPago::cambiarEstado($this->postTexto('id_metodoPago'), $this->postTexto('nuevo_estado'));
                Flash::ok('Estado actualizado.');
            } else {
                $id = $this->postTexto('id_metodoPago');
                $v = Validate::make()->opcion('id_metodoPago', 'método de pago', $idsMetodo);
                if ($v->fallido()) {
                    Flash::error(implode(' ', $v->mensajes()));
                    $this->redirigir('admin_config');
                }
                $uso = MetodoPago::usos($id);
                if ($uso > 0) {
                    Flash::error('No se puede eliminar: ' . $uso . ' registro(s) lo usan. Desactívalo en su lugar.');
                } else {
                    MetodoPago::eliminar($id);
                    Flash::ok('Método de pago eliminado.');
                }
            }
            $this->redirigir('admin_config');
        }

        $this->vista('admin/config.php', ['metodos' => MetodoPago::conUso()]);
    }

    public function auditorias(): void
    {
        $tipos = Auditoria::tipos();
        $tipo = $this->texto('tipo');
        if ($tipo !== 'todas' && !isset($tipos[$tipo])) {
            $tipo = 'todas';
        }

        $desde = $this->texto('desde');
        $hasta = $this->texto('hasta');
        if ($desde !== '' && !Validate::fechaValida($desde)) {
            $desde = '';
        }
        if ($hasta !== '' && !Validate::fechaValida($hasta)) {
            $hasta = '';
        }
        if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $q = mb_substr($this->texto('q'), 0, 100);
        $pagina = max(1, $this->entero('p', 1));
        $porPagina = Auditoria::POR_PAGINA;

        $resumen = Auditoria::resumen($desde, $hasta, $q);
        $resultado = Auditoria::listado(
            $tipo,
            $desde,
            $hasta,
            $q,
            $porPagina,
            ($pagina - 1) * $porPagina
        );

        $this->vista('admin/auditorias.php', compact(
            'tipos',
            'tipo',
            'desde',
            'hasta',
            'q',
            'resumen',
            'porPagina',
            'pagina'
        ) + $resultado);
    }
}

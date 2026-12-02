<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Validate;
use App\Models\Compra;
use App\Models\Historial;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\Sucursal;
use App\Models\Usuario;








final class EmpleadoController extends Controller
{
    private const POR_PAGINA = 10;

    public function __construct()
    {
        if (!Auth::esEmpleado()) {
            (new ErroresController())->denegado();
            exit;
        }
    }

    public function dashboard(): void
    {
        $ctx = $this->exigirSucursal();
        $hoy = date('Y-m-d');

        $citasHoy = Reserva::citasDelDiaSucursal($hoy, $ctx['id']);
        $proximas = Reserva::proximasDeSucursal($ctx['id'], $hoy, 6);
        $pendientes = Reserva::contarPendientesSucursal($ctx['id']);
        $totalCitasHoy = Reserva::contarDelDiaSucursal($hoy, $ctx['id']);
        $totalProximas = Reserva::contarProximasSucursal($ctx['id'], $hoy);
        $totalClientes = Usuario::contarClientesDeSucursal($ctx['id']);
        $pagosPendientes = Reserva::pendientesPagoDeSucursal($ctx['id']);

        $this->vistaEmpleado('empleado/dashboard.php', $ctx, compact(
            'citasHoy',
            'proximas',
            'pendientes',
            'totalCitasHoy',
            'totalProximas',
            'totalClientes',
            'pagosPendientes',
            'hoy'
        ));
    }

    public function clientes(): void
    {
        $ctx = $this->exigirSucursal();
        $q = $this->texto('q');
        $pagina = max(1, $this->entero('p', 1));

        ['filas' => $clientes, 'total' => $total] = Usuario::buscarClientesDeSucursal(
            $q,
            $pagina,
            self::POR_PAGINA,
            $ctx['id']
        );

        $ficha = null;
        $historial = [];
        $reservas = [];
        $idFicha = $this->texto('ficha');
        if ($idFicha !== '') {
            $ficha = Usuario::clienteDeSucursal($idFicha, $ctx['id']);
            if ($ficha === null) {
                Flash::error('La clienta seleccionada no pertenece a tu sucursal.');
            } else {
                $historial = Historial::deUsuarioDeSucursal($idFicha, $ctx['id']);
                $reservas = Reserva::deClienteDeSucursal($idFicha, $ctx['id']);
            }
        }

        $this->vistaEmpleado('empleado/clientes.php', $ctx, compact(
            'clientes',
            'q',
            'pagina',
            'total',
            'ficha',
            'historial',
            'reservas'
        ));
    }

    public function citas(): void
    {
        $ctx = $this->exigirSucursal();

        if ($this->esPost()) {
            $v = Validate::make()
                ->opcion('accion', 'acción', ['crear', 'reprogramar', 'estado', 'observacion'])
                ->fecha('fecha', 'de la cita')
                ->opcion('estado', 'estado', array_merge([''], Reserva::ESTADOS), false)
                ->texto('cliente', 'El cliente', 0, 20)
                ->entero('ficha', 'La ficha', 0, PHP_INT_MAX, false);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('empleado_citas', array_filter([
                    'fecha'   => $this->texto('fecha'),
                    'estado'  => $this->texto('estado'),
                    'cliente' => $this->texto('cliente'),
                    'ficha'   => $this->entero('ficha') ?: null,
                ]));
            }
            $accion = $this->postTexto('accion');
            if ($accion === 'crear') {
                $this->crearCita($ctx);
            } elseif ($accion === 'reprogramar') {
                $this->reprogramarCita($ctx);
            } elseif ($accion === 'estado') {
                $this->cambiarEstadoCita($ctx);
            } elseif ($accion === 'observacion') {
                $this->guardarObservacionCita($ctx);
            }

            $this->redirigir('empleado_citas', array_filter([
                'fecha'   => $this->postTexto('fecha'),
                'estado'  => $this->postTexto('estado'),
                'cliente' => $this->postTexto('cliente'),
                'ficha'   => $this->postEntero('ficha') ?: null,
            ]));
        }

        $fecha = $this->texto('fecha');
        $estado = $this->texto('estado');
        $idCliente = $this->texto('cliente');
        $idFicha = $this->entero('ficha');

        $reservas = Reserva::filtrar($fecha, $estado, $ctx['id'], 100, $idCliente);
        $clientes = Usuario::listaClientesDeSucursal($ctx['id']);
        $servicios = Servicio::todos();
        $metodos = MetodoPago::activos();

        $fichaCliente = null;
        if ($idFicha > 0) {
            $reservaFicha = Reserva::porIdDeSucursal($idFicha, $ctx['id']);
            if ($reservaFicha !== null) {
                $fichaCliente = [
                    'reserva'   => $reservaFicha,
                    'usuario'   => Usuario::clienteConCorreo((string)$reservaFicha['id_usuario']),
                    'historial' => Historial::deUsuarioDeSucursal((string)$reservaFicha['id_usuario'], $ctx['id']),
                ];
            }
        }

        $idEditar = $this->entero('editar');
        $editarReserva = $idEditar > 0 ? Reserva::porIdDeSucursal($idEditar, $ctx['id']) : null;
        $editarItems = $editarReserva !== null ? Reserva::items($idEditar) : [];
        $editarServicio = (string)($editarItems[0]['id_servicio'] ?? '');

        $this->vistaEmpleado('empleado/citas.php', $ctx, compact(
            'reservas',
            'clientes',
            'servicios',
            'metodos',
            'fecha',
            'estado',
            'idCliente',
            'fichaCliente',
            'editarReserva',
            'editarServicio'
        ));
    }

    public function disponibilidad(): void
    {
        $ctx = $this->sucursalJson();
        $fecha = $this->texto('fecha');
        $idServicio = $this->texto('servicio');
        $excluir = $this->entero('excluir');

        if (!Validate::fechaValida($fecha) || $idServicio === '' || mb_strlen($idServicio) > 20 || $excluir < 0) {
            $this->json(['ok' => false, 'horas' => [], 'mensaje' => 'Selecciona una fecha y un servicio válidos.'], 422);
        }
        $servicio = Servicio::porId($idServicio);
        if ($servicio === null) {
            $this->json(['ok' => false, 'horas' => [], 'mensaje' => 'Selecciona un servicio válido.'], 422);
        }

        $horas = Reserva::horasDisponibles(
            $fecha,
            $ctx['id'],
            (int)$servicio['duracion_minutos'],
            $excluir > 0 ? $excluir : null
        );

        $mensaje = '';
        if (Sucursal::horarioParaFecha($ctx['id'], $fecha) === null) {
            $mensaje = 'La sucursal está cerrada ese día.';
            $horas = [];
        } elseif ($horas === []) {
            $mensaje = 'No quedan horarios disponibles para ese día.';
        }

        $this->json(['ok' => true, 'horas' => $horas, 'mensaje' => $mensaje]);
    }

    public function historial(): void
    {
        $ctx = $this->exigirSucursal();

        if ($this->esPost()) {
            $v = Validate::make()->opcion('accion', 'acción', ['seguimiento']);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('empleado_historial');
            }
            if ($this->postTexto('accion') === 'seguimiento') {
                $idUsuario = $this->postTexto('id_usuario');
                $this->registrarSeguimiento($ctx);
                $this->redirigir('empleado_historial', array_filter(['cliente' => $idUsuario]));
            }
        }

        $q = $this->texto('q');
        $idCliente = $this->texto('cliente');
        $clientes = Usuario::buscarClientesDeSucursal($q, 1, 30, $ctx['id'])['filas'];

        $ficha = null;
        $historial = [];
        $reservas = [];
        if ($idCliente !== '') {
            $ficha = Usuario::clienteDeSucursal($idCliente, $ctx['id']);
            if ($ficha === null) {
                Flash::error('La clienta seleccionada no pertenece a tu sucursal.');
            } else {
                $historial = Historial::deUsuarioDeSucursal($idCliente, $ctx['id']);
                $reservas = Reserva::deClienteDeSucursal($idCliente, $ctx['id']);
            }
        }

        $this->vistaEmpleado('empleado/historial.php', $ctx, compact(
            'clientes',
            'q',
            'idCliente',
            'ficha',
            'historial',
            'reservas'
        ));
    }

    public function ventas(): void
    {
        $ctx = $this->exigirSucursal();

        if ($this->esPost()) {
            $v = Validate::make()->opcion('accion', 'acción', ['venta', 'pago_confirmar', 'pago_rechazar']);
            $accion = $this->postTexto('accion');
            if ($accion === 'venta') {
                $v->texto('id_usuario', 'El cliente', 1, 20)
                  ->opcion('id_metodoPago', 'método de pago', array_merge([''], array_column(MetodoPago::activos(), 'id_metodoPago')), false);
            } else {
                $v->entero('id_compra', 'La venta', 1);
            }
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('empleado_ventas');
            }
            if ($accion === 'pago_confirmar' || $accion === 'pago_rechazar') {
                $this->verificarPagoCompra($ctx, $accion);
            } else {
                $this->registrarVenta($ctx);
            }
        }

        $clientes = Usuario::listaClientesDeSucursal($ctx['id']);
        $productos = Producto::lista();
        $servicios = Servicio::todos();
        $metodos = MetodoPago::activos();
        $ventas = Compra::recientesDeSucursal($ctx['id'], 10);

        $this->vistaEmpleado('empleado/ventas.php', $ctx, compact(
            'clientes',
            'productos',
            'servicios',
            'metodos',
            'ventas'
        ));
    }


    private function verificarPagoCompra(array $ctx, string $accion): void
    {
        $id = $this->postEntero('id_compra');
        $compra = $id > 0 ? Compra::porId($id) : null;
        $idCliente = (string)($compra['id_usuario'] ?? '');
        $deSucursal = $compra !== null && (
            (string)($compra['id_sucursal'] ?? '') === (string)$ctx['id']
            || ($idCliente !== '' && Usuario::clienteDeSucursal($idCliente, (string)$ctx['id']) !== null)
        );
        if (!$deSucursal) {
            Flash::error('No puedes gestionar el pago de esa compra.');
            $this->redirigir('empleado_ventas');
        }

        if ($accion === 'pago_confirmar') {
            if (Compra::confirmarPago($id, Auth::id())) {
                Flash::ok('Pago de la compra #' . $id . ' confirmado.');
            } else {
                Flash::error('No se pudo confirmar el pago de esa compra.');
            }
        } else {
            $motivo = $this->postTexto('motivo') ?: 'Comprobante rechazado por el personal.';
            $v = Validate::make()->texto('motivo', 'El motivo', 1, 500);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('empleado_ventas');
            }
            if (Compra::rechazarPago($id, $motivo, Auth::id())) {
                Flash::ok('Comprobante de la compra #' . $id . ' rechazado. El stock fue devuelto.');
            } else {
                Flash::error('No se pudo rechazar el comprobante de esa compra.');
            }
        }
        $this->redirigir('empleado_ventas');
    }

    public function comprobante(): void
    {
        $ctx = $this->exigirSucursal();
        $compra = Compra::porId($this->entero('id'));

        $idCliente = (string)($compra['id_usuario'] ?? '');
        if (
            $compra === null ||
            $idCliente === '' ||
            Usuario::clienteDeSucursal($idCliente, $ctx['id']) === null
        ) {
            (new ErroresController())->denegado();
            return;
        }

        $items = Compra::items((int)$compra['id_compra']);
        $this->vista('cliente/detalle_compra.php', compact('compra', 'items'));
    }

    public function perfil(): void
    {
        $ctx = $this->actual();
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
                    Flash::ok('Tus datos fueron actualizados.');
                    $this->redirigir('empleado_perfil');
                }
            } elseif ($accion === 'password') {
                $errores = $this->cambiarPassword($id);
                if ($errores === []) {
                    Flash::ok('Contraseña actualizada.');
                    $this->redirigir('empleado_perfil');
                }
            }
        }

        $usuario = Usuario::porId($id);
        $cuenta = ['correo' => Usuario::correoDe($id)];
        $this->vistaEmpleado('empleado/perfil.php', $ctx, compact('usuario', 'cuenta', 'errores'));
    }

    private function crearCita(array $ctx): void
    {
        $idCliente = $this->postTexto('id_usuario');
        $idServicio = $this->postTexto('id_servicio');
        $fecha = $this->postTexto('fecha');
        $hora = $this->postTexto('hora');
        $notas = $this->postTexto('notas');
        $idMetodoPago = $this->postTexto('id_metodoPago');

        $v = Validate::make()
            ->texto('notas', 'Las notas', 0, 500)
            ->opcion('id_metodoPago', 'método de pago', array_merge([''], array_column(MetodoPago::activos(), 'id_metodoPago')), false);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            return;
        }
        if (Usuario::clienteDeSucursal($idCliente, $ctx['id']) === null) {
            Flash::error('Selecciona una clienta vinculada a tu sucursal.');
            return;
        }
        $servicio = Servicio::porId($idServicio);
        if ($servicio === null) {
            Flash::error('Selecciona un servicio válido.');
            return;
        }
        if ($mensaje = $this->validarFechaHora($fecha, $hora)) {
            Flash::error($mensaje);
            return;
        }

        $motivo = Reserva::motivoHorarioInvalido($fecha, $hora, $ctx['id'], (int)$servicio['duracion_minutos']);
        if ($motivo !== null) {
            Flash::error($motivo);
            return;
        }
        if (Reserva::citaDuplicadaCliente($idCliente, $fecha, $hora, $ctx['id'])) {
            Flash::error('La clienta ya tiene una cita a esa misma fecha y hora.');
            return;
        }

        try {
            $idReserva = Reserva::crear(
                $idCliente,
                $ctx['id'],
                $fecha,
                $hora,
                [
                    'id_servicio' => (string)$servicio['id_servicio'],
                    'precio'      => (float)$servicio['precio'],
                ],
                [
                    'tipo_tratamiento' => Servicio::tipoTratamiento($servicio),
                    'respuestas'       => $notas !== '' ? ['observaciones' => $notas] : [],
                    'estado'           => 'confirmada',
                    'id_metodoPago'    => $idMetodoPago !== '' ? $idMetodoPago : null,
                ]
            );
            if ($notas !== '') {
                Historial::registrarNota($idReserva, 'Notas de reserva: ' . $notas);
            }
            Flash::ok('Cita #' . $idReserva . ' registrada para el ' . date('d/m/Y', strtotime($fecha)) . ' a las ' . substr($hora, 0, 5) . '.');
        } catch (\Throwable $e) {
            error_log('[EMPLEADO-CITAS] ' . $e->getMessage());
            Flash::error('No se pudo registrar la cita.');
        }
    }

    private function reprogramarCita(array $ctx): void
    {
        $idReserva = $this->postEntero('id_reserva');
        $reserva = $idReserva > 0 ? Reserva::porIdDeSucursal($idReserva, $ctx['id']) : null;
        if ($reserva === null) {
            Flash::error('La cita no pertenece a tu sucursal.');
            return;
        }

        $idServicio = $this->postTexto('id_servicio');
        $fecha = $this->postTexto('fecha');
        $hora = $this->postTexto('hora');
        $servicio = Servicio::porId($idServicio);
        if ($servicio === null) {
            Flash::error('Selecciona un servicio válido.');
            return;
        }
        if ($mensaje = $this->validarFechaHora($fecha, $hora)) {
            Flash::error($mensaje);
            return;
        }

        $motivo = Reserva::motivoHorarioInvalido(
            $fecha,
            $hora,
            $ctx['id'],
            (int)$servicio['duracion_minutos'],
            $idReserva
        );
        if ($motivo !== null) {
            Flash::error($motivo);
            return;
        }
        if (Reserva::citaDuplicadaCliente((string)$reserva['id_usuario'], $fecha, $hora, $ctx['id'], $idReserva)) {
            Flash::error('La clienta ya tiene otra cita a esa misma fecha y hora.');
            return;
        }

        try {
            Reserva::actualizar($idReserva, $ctx['id'], $fecha, $hora, [
                'id_servicio' => (string)$servicio['id_servicio'],
                'precio'      => (float)$servicio['precio'],
            ]);
            Flash::ok('Cita #' . $idReserva . ' reprogramada.');
        } catch (\Throwable $e) {
            error_log('[EMPLEADO-CITAS] ' . $e->getMessage());
            Flash::error('No se pudo reprogramar la cita.');
        }
    }

    private function cambiarEstadoCita(array $ctx): void
    {
        $idReserva = $this->postEntero('id_reserva');
        $estado = $this->postTexto('nuevo_estado');
        $v = Validate::make()
            ->entero('id_reserva', 'La reserva', 1)
            ->opcion('nuevo_estado', 'estado', Reserva::ESTADOS);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            return;
        }
        if (Reserva::porIdDeSucursal($idReserva, $ctx['id']) === null) {
            Flash::error('La cita no pertenece a tu sucursal.');
            return;
        }
        if (Reserva::cambiarEstado($idReserva, $estado)) {
            Flash::ok('Cita #' . $idReserva . ' marcada como ' . $estado . '.');
        } else {
            Flash::error('No se pudo actualizar la cita.');
        }
    }

    private function guardarObservacionCita(array $ctx): void
    {
        $idReserva = $this->postEntero('id_reserva');
        $observaciones = $this->postTexto('observaciones');
        $v = Validate::make()
            ->entero('id_reserva', 'La reserva', 1)
            ->texto('observaciones', 'La observación', 1, 2000);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            return;
        }
        if (Reserva::porIdDeSucursal($idReserva, $ctx['id']) === null) {
            Flash::error('La cita no pertenece a tu sucursal.');
            return;
        }

        Historial::registrarSeguimiento($idReserva, ['observaciones_sesion' => $observaciones]);
        Flash::ok('Observación guardada en el historial de piel.');
    }

    private function registrarSeguimiento(array $ctx): void
    {
        $idUsuario = $this->postTexto('id_usuario');
        $idReserva = $this->postEntero('id_reserva');
        $reserva = $idReserva > 0 ? Reserva::porIdDeSucursal($idReserva, $ctx['id']) : null;

        if ($reserva === null || (string)$reserva['id_usuario'] !== $idUsuario) {
            Flash::error('Selecciona una cita válida de la clienta en tu sucursal.');
            return;
        }
        if (Usuario::clienteDeSucursal($idUsuario, $ctx['id']) === null) {
            Flash::error('La clienta no pertenece a tu sucursal.');
            return;
        }

        $datos = [
            'alergias'                => $this->postTexto('alergias'),
            'objetivo_piel'           => $this->postTexto('objetivo_piel'),
            'rutina_actual'           => $this->postTexto('rutina_actual'),
            'observaciones_sesion'    => $this->postTexto('observaciones_sesion'),
            'abierto_recomendaciones' => $this->postTexto('abierto_recomendaciones') !== '',
        ];

        $v = Validate::make()
            ->entero('id_reserva', 'La reserva', 1)
            ->texto('id_usuario', 'La clienta', 1, 20)
            ->texto('alergias', 'Las alergias', 0, 300)
            ->texto('objetivo_piel', 'El objetivo', 0, 300)
            ->texto('rutina_actual', 'La rutina', 0, 1000)
            ->texto('observaciones_sesion', 'La observación', 0, 2000);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            return;
        }

        if (
            $datos['alergias'] === '' &&
            $datos['objetivo_piel'] === '' &&
            $datos['rutina_actual'] === '' &&
            $datos['observaciones_sesion'] === ''
        ) {
            Flash::error('Registra al menos un dato de la ficha o una observación de la sesión.');
            return;
        }

        try {
            Historial::registrarSeguimiento($idReserva, $datos);
            Flash::ok('Ficha de seguimiento guardada para la cita #' . $idReserva . '.');
        } catch (\Throwable $e) {
            error_log('[EMPLEADO-HISTORIAL] ' . $e->getMessage());
            Flash::error('No se pudo guardar la ficha de seguimiento.');
        }
    }

    private function registrarVenta(array $ctx): void
    {
        $idCliente = $this->postTexto('id_usuario');
        $idMetodo = $this->postTexto('id_metodoPago');

        if (Usuario::clienteDeSucursal($idCliente, $ctx['id']) === null) {
            Flash::error('Selecciona una clienta vinculada a tu sucursal.');
            $this->redirigir('empleado_ventas');
        }

        $metodos = MetodoPago::activos();
        if ($metodos !== []) {
            if ($idMetodo === '' || MetodoPago::activo($idMetodo) === null) {
                Flash::error('Selecciona un método de pago válido.');
                $this->redirigir('empleado_ventas');
            }
        } else {
            $idMetodo = '';
        }

        $items = $this->itemsDeVenta();
        if ($items === []) {
            Flash::error('Agrega al menos un producto o servicio a la venta.');
            $this->redirigir('empleado_ventas');
        }

        try {
            $compra = Compra::crear($idCliente, $idMetodo !== '' ? $idMetodo : null, $items);
            Flash::ok('Venta registrada: ' . $compra['nro'] . ' por ' . bs($compra['total']) . '.');
            $this->redirigir('empleado_comprobante', ['id' => $compra['id']]);
        } catch (\DomainException $e) {
            Flash::error($e->getMessage());
        } catch (\Throwable $e) {
            error_log('[EMPLEADO-VENTAS] ' . $e->getMessage());
            Flash::error('No se pudo registrar la venta.');
        }
        $this->redirigir('empleado_ventas');
    }


    private function itemsDeVenta(): array
    {
        $selecciones = $_POST['item'] ?? [];
        $cantidades = $_POST['cantidad'] ?? [];
        $v = Validate::make();
        if (!is_array($selecciones) || !is_array($cantidades) || count($selecciones) > 50) {
            $v->fallo('item', 'La venta enviada no es válida.');
        } else {
            foreach ($selecciones as $i => $valor) {
                if (!is_scalar($valor) || !isset($cantidades[$i]) || !is_scalar($cantidades[$i])) {
                    $v->fallo('item', 'Hay líneas de venta incompletas.');
                    break;
                }
                $partes = explode(':', trim((string)$valor), 2);
                $tipo = strtolower(trim($partes[0] ?? ''));
                $id = trim($partes[1] ?? '');
                $cantidad = trim((string)$cantidades[$i]);
                if (count($partes) !== 2 || !in_array($tipo, ['producto', 'servicio'], true) || $id === '' || mb_strlen($id) > 20) {
                    $v->fallo('item', 'Hay un producto o servicio no válido en la venta.');
                    break;
                }
                if (preg_match('/^\d+$/', $cantidad) !== 1 || (int)$cantidad < 1 || (int)$cantidad > 999) {
                    $v->fallo('cantidad', 'Cada cantidad debe estar entre 1 y 999.');
                    break;
                }
            }
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('empleado_ventas');
        }

        $items = [];
        foreach ($selecciones as $i => $valor) {
            $partes = explode(':', trim((string)$valor), 2);
            $items[] = [
                'tipo'     => strtolower(trim($partes[0])),
                'id'       => trim($partes[1]),
                'cantidad' => (int)$cantidades[$i],
            ];
        }
        return $items;
    }

    private function validarFechaHora(string $fecha, string $hora): ?string
    {
        if (!Validate::fechaValida($fecha)) {
            return 'Selecciona una fecha válida.';
        }
        if (!Validate::horaValida($hora)) {
            return 'Selecciona una hora válida.';
        }
        $marca = strtotime($fecha . ' ' . $hora);
        if ($marca === false || $marca <= time()) {
            return 'La cita debe programarse para una fecha y hora futuras.';
        }
        return null;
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

    private function actual(): array
    {
        $usuario = Usuario::porId(Auth::id()) ?? [];
        $idSucursal = (string)($usuario['id_sucursal'] ?? '');
        $sucursal = $idSucursal !== '' ? Sucursal::porId($idSucursal) : null;

        return ['id' => $idSucursal, 'sucursal' => $sucursal, 'usuario' => $usuario];
    }

    private function exigirSucursal(): array
    {
        $ctx = $this->actual();
        if ($ctx['sucursal'] === null) {
            http_response_code(403);
            $this->vista('empleado/sin_sucursal.php', $this->datosContexto($ctx));
            exit;
        }
        return $ctx;
    }

    private function sucursalJson(): array
    {
        $ctx = $this->actual();
        if ($ctx['sucursal'] === null) {
            $this->json([
                'ok'      => false,
                'horas'   => [],
                'mensaje' => 'Tu cuenta no tiene una sucursal activa asignada.',
            ], 403);
        }
        return $ctx;
    }

    private function datosContexto(array $ctx): array
    {
        return [
            'sucursal_actual' => $ctx['sucursal'],
            'usuario_actual'  => $ctx['usuario'],
        ];
    }

    private function vistaEmpleado(string $archivo, array $ctx, array $datos = []): void
    {
        $this->vista($archivo, $datos + $this->datosContexto($ctx));
    }
}

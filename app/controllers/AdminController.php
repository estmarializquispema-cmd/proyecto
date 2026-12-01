<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Upload;
use App\Core\Validate;
use App\Models\Compra;
use App\Models\Historial;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Reserva;
use App\Models\Servicio;
use App\Models\Sucursal;
use App\Models\Usuario;

final class AdminController extends Controller
{
    private const POR_PAGINA = 10;

    public function dashboard(): void
    {
        $hoy = date('Y-m-d');
        $kpi = [
            'clientes'   => Usuario::contarClientes(),
            'citas'      => Reserva::contarDelDia($hoy),
            'ventas'     => Compra::totalDelDia($hoy),
            'stock_bajo' => Producto::contarStockBajo(),
        ];
        $semana = Compra::ultimosDias(7);

        $this->vista('admin/dashboard.php', [
            'kpi'           => $kpi,
            'citas_hoy'     => Reserva::citasDelDia($hoy),
            'ventas_semana' => $semana['montos'],
            'dias'          => $semana['dias'],
        ]);
    }

    public function clientes(): void
    {
        $q = $this->texto('q');
        $pagina = max(1, $this->entero('p', 1));

        if ($this->esPost()) {
            $this->guardarCliente();
        }

        ['filas' => $clientes, 'total' => $total] = Usuario::buscarClientes($q, $pagina, self::POR_PAGINA);
        $editar = $this->texto('editar') !== '' ? Usuario::clienteConCorreo($this->texto('editar')) : null;

        $this->vista('admin/clientes.php', compact('clientes', 'q', 'pagina', 'total', 'editar'));
    }

    private function guardarCliente(): void
    {
        $idEditar = $this->postTexto('id_usuario');
        $v = Validate::make()
            ->nombrePersona('nombre', 'El nombre', 2, 50)
            ->nombrePersona('ap_paterno', 'El apellido paterno', 2, 50)
            ->nombrePersona('ap_materno', 'El apellido materno', 2, 50, false)
            ->telefonoBolivia('telefono')
            ->fechaNacimiento('fecha_nacimiento', false, 18);
        if ($idEditar !== '' && Usuario::porId($idEditar) === null) {
            $v->fallo('id_usuario', 'El cliente que intentas editar no existe.');
        }
        if ($idEditar === '') {
            $_POST['correo'] = mb_strtolower(trim((string)($_POST['correo'] ?? '')));
            $v->correo('correo')
              ->unico('cuenta_usuario', 'correo', 'correo', 'correo electrónico')
              ->passwordSegura('password');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_clientes', ['q' => $this->postTexto('q')]);
        }

        try {
            $datos = [
                'nombre'           => $this->postTexto('nombre'),
                'ap_paterno'       => $this->postTexto('ap_paterno'),
                'ap_materno'       => $this->postTexto('ap_materno'),
                'telefono'         => Validate::normalizarTelefono($this->postTexto('telefono')),
                'fecha_nacimiento' => $this->postTexto('fecha_nacimiento') !== '' ? $this->postTexto('fecha_nacimiento') : null,
            ];
            if ($idEditar !== '') {
                Usuario::actualizarCliente($idEditar, $datos);
                Flash::ok('Cliente actualizado.');
            } else {
                $id = Usuario::crearCliente($datos, $this->postTexto('correo'), $this->postTexto('password'));
                Flash::ok('Cliente registrado correctamente.');
            }
        } catch (\Throwable $e) {
            error_log('[ADMIN-CLIENTES] ' . $e->getMessage());
            Flash::error('No se pudo guardar el cliente.');
        }
        $this->redirigir('admin_clientes', ['q' => $this->postTexto('q')]);
    }

    public function citas(): void
    {
        $fecha = $this->texto('fecha');
        $mes = $this->texto('mes');
        $anio = $this->texto('anio');
        $estado = $this->texto('estado');
        $idSucursal = $this->texto('sucursal');
        $ficha = $this->entero('ficha');

        if ($this->esPost()) {
            $v = Validate::make()
                ->opcion('accion', 'acción', ['estado', 'observacion', 'pago_confirmar', 'pago_rechazar', 'pago_efectivo'])
                ->fecha('fecha', 'de la cita')
                ->opcion('mes', 'mes', array_map('strval', range(1, 12)), false)
                ->opcion('anio', 'año', array_map('strval', range(2000, (int)date('Y') + 5)), false)
                ->opcion('estado', 'estado', array_merge([''], Reserva::ESTADOS), false)
                ->opcion('sucursal', 'sucursal', array_merge([''], array_column(Sucursal::lista(), 'id_sucursal')), false);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('admin_citas', array_filter([
                    'fecha' => $fecha, 'mes' => $mes, 'anio' => $anio,
                    'estado' => $estado, 'sucursal' => $idSucursal, 'ficha' => $ficha ?: null,
                ]));
            }

            $accion = $this->postTexto('accion');
            $id = $this->postEntero('id_reserva');
            if ($id <= 0) {
                Flash::error('Selecciona una reserva válida.');
            } elseif ($accion === 'estado') {
                $nuevo = $this->postTexto('nuevo_estado');
                if (!in_array($nuevo, Reserva::ESTADOS, true)) {
                    Flash::error('Estado de reserva no válido.');
                } elseif (Reserva::cambiarEstado($id, $nuevo)) {
                    Flash::ok('Reserva #' . $id . ' marcada como ' . $nuevo . '.');
                } else {
                    Flash::error('No se pudo actualizar la reserva.');
                }
            } elseif ($accion === 'observacion') {
                $observaciones = $this->postTexto('observaciones');
                $v = Validate::make()->texto('observaciones', 'La observación', 1, 2000);
                if ($v->fallido()) {
                    Flash::error(implode(' ', $v->mensajes()));
                } elseif (Reserva::porId($id) !== null) {
                    Historial::guardarObservacion($id, $observaciones);
                    Flash::ok('Observación guardada en el historial.');
                }
            } elseif ($accion === 'pago_confirmar') {
                if (Reserva::confirmarPago($id, Auth::id())) {
                    Flash::ok('Anticipo de la reserva #' . $id . ' confirmado. Se actualizó el saldo.');
                } else {
                    Flash::error('No se pudo confirmar el pago. La reserva debe tener un comprobante por verificar.');
                }
            } elseif ($accion === 'pago_rechazar') {
                $motivo = $this->postTexto('motivo') ?: 'Comprobante rechazado por el personal.';
                $v = Validate::make()->texto('motivo', 'El motivo', 1, 500);
                if ($v->fallido()) {
                    Flash::error(implode(' ', $v->mensajes()));
                } elseif (Reserva::rechazarPago($id, $motivo, Auth::id())) {
                    Flash::ok('Comprobante de la reserva #' . $id . ' rechazado. El cliente puede enviar uno nuevo.');
                } else {
                    Flash::error('No se pudo rechazar el comprobante.');
                }
            } elseif ($accion === 'pago_efectivo') {
                if (Reserva::registrarPagoEfectivo($id, Auth::id())) {
                    Flash::ok('Pago en efectivo de la reserva #' . $id . ' registrado. Saldo en cero.');
                } else {
                    Flash::error('No se pudo registrar el pago en efectivo.');
                }
            }
            $this->redirigir('admin_citas', array_filter([
                'fecha' => $fecha, 'mes' => $mes, 'anio' => $anio,
                'estado' => $estado, 'sucursal' => $idSucursal, 'ficha' => $ficha ?: null,
            ]));
        }

        $reservas = Reserva::filtrar($fecha, $estado, $idSucursal, 100, '', $mes, $anio);
        $sucursales = Sucursal::lista();
        $anios = $this->aniosDisponibles(Reserva::anios());

        $fichaCliente = null;
        if ($ficha > 0) {
            $reservaFicha = Reserva::conCliente($ficha);
            if ($reservaFicha !== null) {
                $fichaCliente = [
                    'cliente'   => $reservaFicha,
                    'historial' => Historial::deUsuario((string)$reservaFicha['id_usuario']),
                    'compras'   => Compra::recientesDeUsuario((string)$reservaFicha['id_usuario'], 5),
                ];
            }
        }

        $this->vista('admin/citas.php', compact('reservas', 'sucursales', 'fecha', 'mes', 'anio', 'anios', 'estado', 'idSucursal', 'fichaCliente'));
    }

    public function inventario(): void
    {
        $q = $this->texto('q');
        $pagina = max(1, $this->entero('p', 1));

        if ($this->esPost()) {
            $accion = $this->texto('accion');
            if ($accion === 'eliminar' || $accion === 'reactivar') {
                $this->procesarBajaProducto($accion);
                return;
            }
            $this->guardarProducto();
        }

        $editar = null;
        $idEditar = $this->texto('editar');
        if ($idEditar !== '') {
            $editar = Producto::porId($idEditar);
            if ($editar === null) {
                Flash::error('El producto que intentas editar no existe.');
                $this->redirigir('admin_inventario', array_filter(['q' => $q]));
            }
        }

        ['filas' => $productos, 'total' => $total] = Producto::buscar($q, '', $pagina, self::POR_PAGINA, true);
        $categorias = Producto::categorias();

        $this->vista('admin/inventario.php', compact('productos', 'categorias', 'q', 'pagina', 'total', 'editar'));
    }


    private function procesarBajaProducto(string $accion): void
    {
        $q = $this->texto('q');
        if (!Auth::esAdmin()) {
            Flash::error('No tienes permiso para modificar productos.');
            $this->redirigir('admin_inventario', array_filter(['q' => $q]));
        }

        $id = $this->texto('id_producto');
        $producto = Producto::porId($id);
        if ($producto === null) {
            Flash::error('El producto ya no existe.');
            $this->redirigir('admin_inventario', array_filter(['q' => $q]));
        }

        if ($accion === 'reactivar') {
            if (Producto::activar($id)) {
                Flash::ok('Producto reactivado y disponible nuevamente.');
            } else {
                Flash::error('No se pudo reactivar el producto.');
            }
            $this->redirigir('admin_inventario', array_filter(['q' => $q]));
        }

        $relaciones = Producto::relaciones($id);
        $historial = array_sum($relaciones);
        if ($historial > 0) {

            $detalle = [];
            if ($relaciones['compras'] > 0) {
                $detalle[] = $relaciones['compras'] . ' compra(s)';
            }
            if ($relaciones['promociones'] > 0) {
                $detalle[] = $relaciones['promociones'] . ' promoción(es)';
            }
            if ($relaciones['servicios'] > 0) {
                $detalle[] = $relaciones['servicios'] . ' servicio(s)';
            }
            if (Producto::desactivar($id)) {
                Flash::ok('El producto tiene historial (' . implode(', ', $detalle)
                    . '), por eso se dio de baja en vez de eliminarse. Su información se conserva.');
            } else {
                Flash::error('No se pudo dar de baja el producto.');
            }
        } elseif (Producto::eliminar($id)) {
            Flash::ok('Producto eliminado correctamente.');
        } else {
            Flash::error('No se pudo eliminar el producto.');
        }
        $this->redirigir('admin_inventario', array_filter(['q' => $q]));
    }

    private function guardarProducto(): void
    {
        $idEditar = $this->postTexto('id_producto');
        $categorias = array_merge([''], array_column(Producto::categorias(), 'id_categoria'));
        $v = Validate::make()
            ->nombreArticulo('nombre_producto', 'El nombre del producto', 5, 80)
            ->texto('descripcion', 'La descripción', 0, 200)
            ->numero('precio', 'El precio', 0, 1000000)
            ->entero('cantidad', 'La cantidad', 0, 999999)
            ->opcion('id_categoria', 'categoría', $categorias, false);
        if ($idEditar !== '' && Producto::porId($idEditar) === null) {
            $v->fallo('id_producto', 'El producto que intentas editar no existe.');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_inventario', ['q' => $this->postTexto('q')]);
        }

        $imagen = null;
        if (!empty($_FILES['imagen']['name'] ?? '')) {
            $errorUp = null;
            $prefijo = 'uploads/productos/prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));
            $imagen = Upload::imagen($_FILES['imagen'], $prefijo, $errorUp);
            if ($imagen === null) {
                Flash::error($errorUp ?? 'No se pudo subir la imagen.');
                $this->redirigir('admin_inventario');
            }
        }

        try {
            $datos = [
                'nombre_producto' => preg_replace('/\s+/u', ' ', $this->postTexto('nombre_producto')),
                'descripcion'     => $this->postTexto('descripcion'),
                'precio'          => round((float)str_replace(',', '.', $this->postTexto('precio')), 2),
                'cantidad'        => $this->postEntero('cantidad'),
                'id_categoria'    => $this->postTexto('id_categoria') !== '' ? $this->postTexto('id_categoria') : null,
            ];
            if ($imagen !== null) {
                $datos['imagen_url'] = $imagen;
            }
            [$id, $creado] = Producto::guardar($idEditar !== '' ? $idEditar : null, $datos);
            Flash::ok($creado ? 'Producto registrado correctamente.' : 'Producto actualizado.');
        } catch (\Throwable $e) {
            error_log('[ADMIN-INV] ' . $e->getMessage());
            Flash::error('No se pudo guardar el producto.');
        }
        $this->redirigir('admin_inventario', ['q' => $this->postTexto('q')]);
    }

    public function ventas(): void
    {
        $fecha = $this->texto('fecha');
        $mes = $this->texto('mes');
        $anio = $this->texto('anio');
        $pagina = max(1, $this->entero('p', 1));

        if ($this->esPost()) {
            $v = Validate::make()
                ->opcion('accion', 'acción', ['pago_confirmar', 'pago_rechazar', 'registrar'])
                ->fecha('fecha', 'de la venta')
                ->opcion('mes', 'mes', array_map('strval', range(1, 12)), false)
                ->opcion('anio', 'año', array_map('strval', range(2000, (int)date('Y') + 5)), false);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('admin_ventas', array_filter([
                    'fecha' => $fecha, 'mes' => $mes, 'anio' => $anio,
                ]));
            }

            $accion = $this->postTexto('accion');
            if ($accion === 'pago_confirmar' || $accion === 'pago_rechazar') {
                $id = $this->postEntero('id_compra');
                if ($id <= 0) {
                    Flash::error('Selecciona una venta válida.');
                } elseif ($accion === 'pago_confirmar') {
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
                    } elseif (Compra::rechazarPago($id, $motivo, Auth::id())) {
                        Flash::ok('Comprobante de la compra #' . $id . ' rechazado. El stock fue devuelto.');
                    } else {
                        Flash::error('No se pudo rechazar el comprobante de esa compra.');
                    }
                }
            } else {
                $this->registrarVenta();
            }
            $this->redirigir('admin_ventas', array_filter([
                'fecha' => $fecha, 'mes' => $mes, 'anio' => $anio,
            ]));
        }

        ['filas' => $ventas, 'total' => $total] = Compra::ventas($fecha, $pagina, self::POR_PAGINA, $mes, $anio);
        $totales = Compra::totales($fecha, $mes, $anio);
        $productos = Producto::lista();
        $clientes = Usuario::listaClientes();
        $metodos = MetodoPago::activos();
        $anios = $this->aniosDisponibles(Compra::anios());

        $this->vista('admin/ventas.php', compact('ventas', 'productos', 'clientes', 'metodos', 'fecha', 'mes', 'anio', 'anios', 'pagina', 'total', 'totales'));
    }

    private function registrarVenta(): void
    {
        $idCliente = $this->postTexto('id_usuario');
        $idProducto = $this->postTexto('id_producto');
        $cantidad = $this->postEntero('cantidad');
        $idMetodo = $this->postTexto('id_metodoPago');

        $v = Validate::make()
            ->texto('id_usuario', 'El cliente', 1, 20)
            ->texto('id_producto', 'El producto', 1, 20)
            ->entero('cantidad', 'La cantidad', 1, 999)
            ->opcion('id_metodoPago', 'método de pago', array_merge([''], array_column(MetodoPago::activos(), 'id_metodoPago')), false);
        $cliente = Usuario::porId($idCliente);
        if ($cliente === null || ($cliente['id_rol'] ?? '') !== 'ROL03') {
            $v->fallo('id_usuario', 'Selecciona un cliente registrado.');
        }
        $producto = Producto::paraCarrito($idProducto);
        if ($producto === null) {
            $v->fallo('id_producto', 'El producto seleccionado no está disponible.');
        } elseif ((int)$producto['stock'] < $cantidad) {
            $v->fallo('cantidad', 'Solo hay ' . (int)$producto['stock'] . ' unidades de ' . $producto['nombre_producto'] . '.');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_ventas');
        }

        try {
            $compra = Compra::crear($idCliente, $idMetodo !== '' ? $idMetodo : null, [
                ['id' => $idProducto, 'precio' => (float)$producto['precio'], 'cantidad' => $cantidad],
            ]);
            Flash::ok('Venta registrada: ' . $compra['nro'] . ' por ' . bs($compra['total']) . '.');
        } catch (\Throwable $e) {
            error_log('[ADMIN-VENTAS] ' . $e->getMessage());
            Flash::error('No se pudo registrar la venta.');
        }
        $this->redirigir('admin_ventas', ['fecha' => date('Y-m-d')]);
    }

    public function servicios(): void
    {
        $q = $this->texto('q');
        $pagina = max(1, $this->entero('p', 1));

        if ($this->esPost()) {
            $accion = $this->postTexto('accion', 'servicio');
            $acciones = Validate::make()->opcion('accion', 'acción', ['servicio', 'categoria', 'eliminar', 'reactivar']);
            if ($acciones->fallido()) {
                Flash::error(implode(' ', $acciones->mensajes()));
                $this->redirigir('admin_servicios', ['q' => $q]);
            }
            if ($accion === 'categoria') {
                $this->guardarCategoriaServicio();
            } elseif ($accion === 'eliminar' || $accion === 'reactivar') {
                $this->procesarBajaServicio($accion);
                return;
            } else {
                $this->guardarServicio();
            }
        }

        ['filas' => $servicios, 'total' => $total] = Servicio::buscar($q, $pagina, self::POR_PAGINA, true);
        $categorias = Servicio::categorias();

        $idEditar = $this->texto('editar');
        $editar = $idEditar !== '' ? Servicio::porId($idEditar, true) : null;

        $this->vista('admin/servicios.php', compact('servicios', 'categorias', 'q', 'pagina', 'total', 'editar'));
    }

    private function guardarServicio(): void
    {
        $idEditar = $this->postTexto('id_servicio');
        $categorias = array_merge([''], array_column(Servicio::categorias(), 'id_categoriaS'));
        $v = Validate::make()
            ->nombreArticulo('nombre', 'El nombre del servicio', 5, 80)
            ->texto('descripcion', 'La descripción', 0, 200)
            ->numero('precio', 'El precio', 0, 1000000)
            ->entero('duracion_minutos', 'La duración', 5, 480)
            ->opcion('id_categoriaS', 'categoría', $categorias, false)
            ->opcion('quitar_imagen', 'imagen', ['', '1'], false);
        if ($idEditar !== '' && Servicio::porId($idEditar, true) === null) {
            $v->fallo('id_servicio', 'El servicio que intentas editar no existe.');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_servicios', array_filter([
                'editar' => $idEditar,
                'q'      => $this->postTexto('q'),
            ]));
        }

        $imagen = null;
        if (!empty($_FILES['imagen']['name'] ?? '')) {
            $errorUp = null;
            $prefijo = 'uploads/servicios/serv_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));
            $imagen = Upload::imagen($_FILES['imagen'], $prefijo, $errorUp);
            if ($imagen === null) {
                Flash::error($errorUp ?? 'No se pudo subir la imagen.');
                $this->redirigir('admin_servicios', array_filter([
                    'editar' => $idEditar,
                    'q'      => $this->postTexto('q'),
                ]));
            }
        }

        try {
            $datos = [
                'nombre'           => preg_replace('/\s+/u', ' ', $this->postTexto('nombre')),
                'descripcion'      => $this->postTexto('descripcion'),
                'precio'           => round((float)str_replace(',', '.', $this->postTexto('precio')), 2),
                'duracion_minutos' => $this->postEntero('duracion_minutos'),
                'id_categoriaS'    => $this->postTexto('id_categoriaS') !== '' ? $this->postTexto('id_categoriaS') : null,
            ];
            if ($imagen !== null) {
                $datos['imagen_url'] = $imagen;
            } elseif ($this->postTexto('quitar_imagen') === '1') {
                $datos['imagen_url'] = null;
            }
            [$id, $creado] = Servicio::guardar($idEditar !== '' ? $idEditar : null, $datos);
            Flash::ok($creado ? 'Servicio registrado correctamente.' : 'Servicio actualizado.');
        } catch (\Throwable $e) {
            error_log('[ADMIN-SERV] ' . $e->getMessage());
            Flash::error('No se pudo guardar el servicio.');
        }
        $this->redirigir('admin_servicios', array_filter([
            'editar' => $idEditar,
            'q'      => $this->postTexto('q'),
        ]));
    }

    private function procesarBajaServicio(string $accion): void
    {
        $q = $this->postTexto('q');
        if (!Auth::esAdmin()) {
            Flash::error('No tienes permiso para modificar servicios.');
            $this->redirigir('admin_servicios', array_filter(['q' => $q]));
        }

        $id = $this->postTexto('id_servicio');
        $servicio = Servicio::porId($id, true);
        if ($servicio === null) {
            Flash::error('El servicio ya no existe.');
            $this->redirigir('admin_servicios', array_filter(['q' => $q]));
        }

        if ($accion === 'reactivar') {
            if (Servicio::activar($id)) {
                Flash::ok('Servicio reactivado y disponible nuevamente.');
            } else {
                Flash::error('No se pudo reactivar el servicio.');
            }
            $this->redirigir('admin_servicios', array_filter(['q' => $q]));
        }

        $relaciones = Servicio::relaciones($id);
        $historial = array_sum($relaciones);
        if ($historial > 0) {
            $detalle = [];
            if ($relaciones['reservas'] > 0) {
                $detalle[] = $relaciones['reservas'] . ' reserva(s)';
            }
            if ($relaciones['promociones'] > 0) {
                $detalle[] = $relaciones['promociones'] . ' promoción(es)';
            }
            if ($relaciones['productos'] > 0) {
                $detalle[] = $relaciones['productos'] . ' producto(s) relacionado(s)';
            }
            if (Servicio::desactivar($id)) {
                Flash::ok('El servicio tiene historial (' . implode(', ', $detalle)
                    . '), por eso se dio de baja en vez de eliminarse. Su información se conserva.');
            } else {
                Flash::error('No se pudo dar de baja el servicio.');
            }
        } elseif (Servicio::eliminar($id)) {
            Flash::ok('Servicio eliminado correctamente.');
        } else {
            Flash::error('No se pudo eliminar el servicio.');
        }
        $this->redirigir('admin_servicios', array_filter(['q' => $q]));
    }


    private function aniosDisponibles(array $anios): array
    {
        $lista = array_merge([(int)date('Y')], array_map('intval', $anios));
        $lista = array_values(array_unique(array_filter($lista, static fn ($a) => $a > 0)));
        rsort($lista);
        return $lista;
    }

    private function guardarCategoriaServicio(): void
    {
        $nombre = $this->postTexto('nombre_cservicio');
        $v = Validate::make()->texto('nombre_cservicio', 'El nombre de la categoría', 2, 100);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
        } elseif (Servicio::existeCategoria($nombre)) {
            Flash::error('Ya existe una categoría con ese nombre.');
        } else {
            try {
                Servicio::crearCategoria($nombre);
                Flash::ok('Categoría creada: ' . $nombre);
            } catch (\Throwable $e) {
                error_log('[ADMIN-CATS] ' . $e->getMessage());
                Flash::error('No se pudo crear la categoría.');
            }
        }
        $this->redirigir('admin_servicios');
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Core\Upload;
use App\Core\Validate;
use App\Models\Compra;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Sucursal;

final class CatalogoController extends Controller
{
    private const POR_PAGINA = 8;

    public function index(): void
    {
        $q = $this->texto('q');
        $cat = $this->texto('cat');
        $pagina = max(1, $this->entero('p', 1));

        $categorias = Producto::categorias();
        ['filas' => $productos, 'total' => $total] = Producto::buscar($q, $cat, $pagina, self::POR_PAGINA);

        $this->vista('catalogo/index.php', compact('productos', 'categorias', 'q', 'cat', 'pagina', 'total'));
    }

    public function detalle(): void
    {
        $id = $this->texto('id');
        $producto = Producto::porId($id);
        if ($producto === null) {
            (new ErroresController())->noEncontrado();
            return;
        }
        $relacionados = Producto::relacionados((string)$producto['id_categoria'], $id);
        $this->vista('catalogo/detalle.php', compact('producto', 'relacionados'));
    }

    public function agregar(): void
    {
        if (!$this->esPost()) {
            $this->redirigir('catalogo');
        }
        $id = $this->postTexto('id_producto');
        $cantidad = $this->postEntero('cantidad', 1);
        $v = Validate::make()
            ->texto('id_producto', 'El producto', 1, 20)
            ->entero('cantidad', 'La cantidad', 1, 999);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('catalogo');
        }
        $producto = Producto::paraCarrito($id);

        if ($producto === null) {
            Flash::error('El producto ya no está disponible.');
            $this->redirigir('catalogo');
        }
        if ((int)$producto['stock'] < $cantidad) {
            Flash::error('Solo hay ' . (int)$producto['stock'] . ' unidades disponibles de ' . $producto['nombre_producto'] . '.');
            $this->redirigir('producto', ['id' => $id]);
        }

        $carrito = $_SESSION['carrito'] ?? [];
        $actual = (int)($carrito[$id]['cantidad'] ?? 0);
        $nueva = $actual + $cantidad;
        if ($nueva > (int)$producto['stock']) {
            $nueva = (int)$producto['stock'];
        }
        $carrito[$id] = [
            'id'       => $id,
            'nombre'   => $producto['nombre_producto'],
            'precio'   => (float)$producto['precio'],
            'cantidad' => $nueva,
            'stock'    => (int)$producto['stock'],
        ];
        $_SESSION['carrito'] = $carrito;
        Flash::ok('Añadido al carrito: ' . $producto['nombre_producto'] . '.');
        $this->redirigir('carrito');
    }

    public function actualizar(): void
    {
        if (!$this->esPost()) {
            $this->redirigir('carrito');
        }
        $carrito = is_array($_SESSION['carrito'] ?? null) ? $_SESSION['carrito'] : [];
        $id = $this->postTexto('id_producto');
        $delta = $this->postEntero('delta', 0);
        $v = Validate::make();

        if ($id !== '' && $delta !== 0) {
            $v->texto('id_producto', 'El producto', 1, 20)
              ->entero('delta', 'El cambio de cantidad', -999, 999);
            if (!$v->fallido() && !isset($carrito[$id])) {
                $v->fallo('id_producto', 'Ese producto no está en tu carrito.');
            }
        } else {
            $cantidades = $_POST['cantidad'] ?? [];
            if (!is_array($cantidades) || $cantidades === []) {
                $v->fallo('cantidad', 'No se enviaron cantidades para actualizar.');
            } else {
                foreach ($cantidades as $idItem => $cant) {
                    $idItem = (string)$idItem;
                    if (!isset($carrito[$idItem]) || !is_scalar($cant) || preg_match('/^\d+$/', trim((string)$cant)) !== 1 || (int)$cant > 999) {
                        $v->fallo('cantidad', 'Las cantidades del carrito no son válidas.');
                        break;
                    }
                }
            }
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('carrito');
        }

        if ($id !== '' && $delta !== 0) {
            $producto = Producto::paraCarrito($id);
            $stock = $producto !== null ? (int)$producto['stock'] : 0;
            $nueva = (int)($carrito[$id]['cantidad'] ?? 0) + $delta;
            if ($nueva <= 0 || $stock <= 0) {
                unset($carrito[$id]);
            } else {
                $carrito[$id]['cantidad'] = min($nueva, $stock);
            }
        } else {
            foreach ($cantidades as $idItem => $cant) {
                $idItem = (string)$idItem;
                if (!isset($carrito[$idItem])) {
                    continue;
                }
                $producto = Producto::paraCarrito($idItem);
                $stock = $producto !== null ? (int)$producto['stock'] : 0;
                $cant = (int)$cant;
                if ($cant <= 0 || $stock <= 0) {
                    unset($carrito[$idItem]);
                } else {
                    $carrito[$idItem]['cantidad'] = min($cant, $stock);
                }
            }
        }
        $_SESSION['carrito'] = $carrito;
        Flash::ok('Carrito actualizado.');
        $this->redirigir('carrito');
    }

    public function quitar(): void
    {
        if (!$this->esPost()) {
            $this->redirigir('carrito');
        }
        $id = $this->postTexto('id_producto');
        $v = Validate::make()->texto('id_producto', 'El producto', 1, 20);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('carrito');
        }
        $carrito = $_SESSION['carrito'] ?? [];
        unset($carrito[$id]);
        $_SESSION['carrito'] = $carrito;
        Flash::ok('Producto retirado del carrito.');
        $this->redirigir('carrito');
    }

    public function carrito(): void
    {
        $items = $this->itemsDesdeSesion();
        $errores = $_SESSION['carrito_errores'] ?? [];
        unset($_SESSION['carrito_errores']);
        $this->vista('catalogo/carrito.php', compact('items', 'errores'));
    }


    private function itemsDesdeSesion(): array
    {
        $sesion = is_array($_SESSION['carrito'] ?? null) ? $_SESSION['carrito'] : [];
        $items = [];
        $reconstruido = [];
        $cambio = false;

        foreach ($sesion as $id => $dato) {
            $producto = Producto::paraCarrito((string)$id);
            if ($producto === null || (int)$producto['stock'] <= 0) {
                $cambio = true;
                continue;
            }
            $cantidad = max(1, (int)($dato['cantidad'] ?? 1));
            if ($cantidad > (int)$producto['stock']) {
                $cantidad = (int)$producto['stock'];
                $cambio = true;
            }
            $precio = (float)$producto['precio'];
            $items[] = [
                'id'          => (string)$producto['id_producto'],
                'nombre'      => (string)$producto['nombre_producto'],
                'descripcion' => (string)($producto['descripcion'] ?? ''),
                'precio'      => $precio,
                'cantidad'    => $cantidad,
                'stock'       => (int)$producto['stock'],
                'imagen_url'  => (string)($producto['imagen_url'] ?? ''),
                'subtotal'    => round($precio * $cantidad, 2),
            ];
            $reconstruido[(string)$producto['id_producto']] = [
                'id'       => (string)$producto['id_producto'],
                'nombre'   => (string)$producto['nombre_producto'],
                'precio'   => $precio,
                'cantidad' => $cantidad,
                'stock'    => (int)$producto['stock'],
            ];
        }

        if ($cambio || count($reconstruido) !== count($sesion)) {
            $_SESSION['carrito'] = $reconstruido;
        }
        return $items;
    }






    public function checkout(): void
    {
        $items = $this->itemsDesdeSesion();
        if ($items === []) {
            Flash::error('Tu carrito está vacío.');
            $this->redirigir('catalogo');
        }

        $total = 0.0;
        foreach ($items as $item) {
            $total += (float)$item['subtotal'];
        }
        $total = round($total, 2);

        $metodosPago = MetodoPago::activos();
        $digitales = array_values(array_filter(
            $metodosPago,
            static fn (array $m): bool => (string)$m['id_metodoPago'] !== 'MP01'
        ));
        $sucursales = Sucursal::todas();

        $idMetodo = $this->texto('id_metodoPago');
        if ($idMetodo === '' && $digitales !== []) {
            $idMetodo = (string)$digitales[0]['id_metodoPago'];
        }
        $idSucursal = $this->texto('sucursal_retiro');
        if ($idSucursal === '' && $sucursales !== []) {
            $idSucursal = (string)$sucursales[0]['id_sucursal'];
        }

        $errores = [];
        if ($this->esPost()) {
            $idMetodo = $this->postTexto('id_metodoPago');
            $idSucursal = $this->postTexto('sucursal_retiro');
            $v = Validate::make()
                ->opcion('id_metodoPago', 'método de pago', array_column($digitales, 'id_metodoPago'))
                ->opcion('sucursal_retiro', 'sucursal', array_column($sucursales, 'id_sucursal'));
            if ($v->fallido()) {
                $errores = array_merge($errores, $v->errores());
            }
            if (empty($_FILES['comprobante']['name'] ?? '')) {
                $errores['comprobante'][] = 'Adjunta la captura de tu pago.';
            }

            if (!$errores) {
                $errorUp = null;
                $archivo = Upload::imagenConDatos(
                    $_FILES['comprobante'],
                    'uploads/comprobantes/cmp_' . Auth::id() . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)),
                    $errorUp
                );
                if ($archivo === null) {
                    $errores['comprobante'][] = $errorUp ?? 'No se pudo guardar el comprobante.';
                } else {
                    try {
                        $compra = Compra::crear(
                            Auth::id(),
                            $idMetodo,
                            $items,
                            $idSucursal,
                            'por_verificar',
                            $archivo
                        );
                        unset($_SESSION['carrito']);
                        Flash::ok('Comprobante enviado. El personal verificará tu pago antes de entregar el pedido.');
                        $this->redirigir('detalle_compra', ['id' => $compra['id']]);
                    } catch (\RuntimeException | \DomainException $e) {
                        @unlink(BASE_PATH . '/public/' . ltrim((string)$archivo['ruta'], '/'));
                        error_log('[CHECKOUT] ' . $e->getMessage());
                        $errores['_general'][] = $e->getMessage();
                    } catch (\Throwable $e) {
                        @unlink(BASE_PATH . '/public/' . ltrim((string)$archivo['ruta'], '/'));
                        error_log('[CHECKOUT] ' . $e->getMessage());
                        $errores['_general'][] = 'No se pudo procesar la compra. Intenta nuevamente.';
                    }
                }
            }
        }

        $this->vista('catalogo/pago.php', [
            'items'       => $items,
            'total'       => $total,
            'digitales'   => $digitales,
            'sucursales'  => $sucursales,
            'errores'     => $errores,
            'idMetodo'    => $idMetodo,
            'idSucursal'  => $idSucursal,
        ]);
    }
}

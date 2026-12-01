<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Flash;
use App\Core\Upload;
use App\Core\Validate;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\Servicio;

final class PromocionController extends Controller
{
    private const POR_PAGINA = 10;


    public function index(): void
    {
        $promociones = Promocion::activas();
        $porVencer = Promocion::porVencer();
        $this->vista('home/promociones.php', compact('promociones', 'porVencer'));
    }


    public function admin(): void
    {
        if ($this->esPost()) {
            $v = Validate::make()->opcion('accion', 'acción', ['guardar', 'estado', 'eliminar']);
            if ($v->fallido()) {
                Flash::error(implode(' ', $v->mensajes()));
                $this->redirigir('admin_promociones');
            }
            $accion = $this->postTexto('accion');
            if ($accion === 'estado') {
                $this->cambiarEstado();
            } elseif ($accion === 'eliminar') {
                $this->eliminar();
            } else {
                $this->guardar();
            }
        }

        $q = $this->texto('q');
        $estadoFiltro = $this->texto('estado');
        if (!in_array($estadoFiltro, array_merge([''], Promocion::ESTADOS), true)) {
            $estadoFiltro = '';
        }
        $pagina = max(1, $this->entero('p', 1));

        ['filas' => $promociones, 'total' => $total] = Promocion::buscar($q, $estadoFiltro, $pagina, self::POR_PAGINA);
        $resumen = Promocion::resumen();
        $editar = $this->texto('editar') !== '' ? Promocion::porId($this->texto('editar')) : null;
        $productos = Producto::lista();
        $servicios = Servicio::todos();

        $this->vista('admin/promociones.php', compact(
            'promociones', 'total', 'pagina', 'q', 'estadoFiltro', 'resumen', 'editar', 'productos', 'servicios'
        ));
    }

    private function guardar(): void
    {
        $idEditar = $this->postTexto('id_promocion');
        $idProducto = $this->postTexto('id_producto');
        $idServicio = $this->postTexto('id_servicio');
        $precioOriginal = (float)str_replace(',', '.', $this->postTexto('precio_original'));
        $precioPromo = (float)str_replace(',', '.', $this->postTexto('precio_promocional'));
        $fechaInicio = $this->postTexto('fecha_inicio');
        $fechaFin = $this->postTexto('fecha_fin');
        $estado = $this->postTexto('estado', 'activa');

        $productosValidos = array_merge([''], array_column(Producto::lista(), 'id_producto'));
        $serviciosValidos = array_merge([''], array_column(Servicio::todos(), 'id_servicio'));
        $v = Validate::make()
            ->texto('nombre', 'El nombre', 3, 100)
            ->texto('descripcion', 'La descripción', 0, 255)
            ->opcion('id_producto', 'producto', $productosValidos, false)
            ->opcion('id_servicio', 'servicio', $serviciosValidos, false)
            ->numero('precio_original', 'El precio original', 0, 1000000)
            ->numero('precio_promocional', 'El precio promocional', 0, 1000000)
            ->fechaRango('fecha_inicio', 'fecha_fin', 'la promoción')
            ->opcion('estado', 'estado', Promocion::ESTADOS);
        if ($idProducto === '' && $idServicio === '') {
            $v->fallo('id_producto', 'Asocia la promoción a un producto o a un servicio.');
        }
        if ($idProducto !== '' && $idServicio !== '') {
            $v->fallo('id_servicio', 'Asocia la promoción solo a un producto o solo a un servicio.');
        }
        if ($idEditar !== '' && Promocion::porId($idEditar) === null) {
            $v->fallo('id_promocion', 'La promoción que intentas editar no existe.');
        }
        if ($precioOriginal <= 0) {
            $v->fallo('precio_original', 'El precio original debe ser mayor a 0.');
        } elseif ($precioPromo > $precioOriginal) {
            $v->fallo('precio_promocional', 'El precio promocional no puede ser mayor que el precio original.');
        }
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_promociones');
        }

        $imagen = null;
        if (!empty($_FILES['imagen']['name'] ?? '')) {
            $errorUp = null;
            $prefijo = 'uploads/promociones/promo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));
            $imagen = Upload::imagen($_FILES['imagen'], $prefijo, $errorUp);
            if ($imagen === null) {
                Flash::error($errorUp ?? 'No se pudo subir la imagen.');
                $this->redirigir('admin_promociones');
            }
        }

        try {
            $datos = [
                'nombre'             => $this->postTexto('nombre'),
                'descripcion'        => $this->postTexto('descripcion') !== '' ? $this->postTexto('descripcion') : null,
                'id_producto'        => $idProducto !== '' ? $idProducto : null,
                'id_servicio'        => $idServicio !== '' ? $idServicio : null,
                'precio_original'    => round($precioOriginal, 2),
                'precio_promocional' => round($precioPromo, 2),
                'fecha_inicio'       => $fechaInicio,
                'fecha_fin'          => $fechaFin,
                'estado'             => $estado,
            ];
            if ($imagen !== null) {
                $datos['imagen_url'] = $imagen;
            }
            [$id, $creado] = Promocion::guardar($idEditar !== '' ? $idEditar : null, $datos);
            Flash::ok($creado ? 'Promoción registrada correctamente.' : 'Promoción actualizada.');
        } catch (\Throwable $e) {
            error_log('[ADMIN-PROMO] ' . $e->getMessage());
            Flash::error('No se pudo guardar la promoción.');
        }
        $this->redirigir('admin_promociones');
    }

    private function cambiarEstado(): void
    {
        $id = $this->postTexto('id_promocion');
        $v = Validate::make()
            ->texto('id_promocion', 'La promoción', 1, 20)
            ->opcion('nuevo_estado', 'estado', Promocion::ESTADOS);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_promociones');
        }
        $nuevo = $this->postTexto('nuevo_estado');
        if (Promocion::porId($id) === null) {
            Flash::error('La promoción no existe.');
        } elseif (Promocion::cambiarEstado($id, $nuevo)) {
            Flash::ok('Promoción ' . ($nuevo === 'activa' ? 'activada' : 'desactivada') . '.');
        } else {
            Flash::error('No se pudo cambiar el estado de la promoción.');
        }
        $this->redirigir('admin_promociones');
    }

    private function eliminar(): void
    {
        $id = $this->postTexto('id_promocion');
        $v = Validate::make()->texto('id_promocion', 'La promoción', 1, 20);
        if ($v->fallido()) {
            Flash::error(implode(' ', $v->mensajes()));
            $this->redirigir('admin_promociones');
        }
        if (Promocion::porId($id) === null) {
            Flash::error('La promoción no existe.');
        } elseif (Promocion::eliminar($id)) {
            Flash::ok('Promoción eliminada.');
        } else {
            Flash::error('No se pudo eliminar la promoción.');
        }
        $this->redirigir('admin_promociones');
    }

    private static function fechaValida(string $fecha): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) !== 1) {
            return false;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        return $d !== false && $d->format('Y-m-d') === $fecha;
    }
}

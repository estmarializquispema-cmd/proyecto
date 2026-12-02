<?php
declare(strict_types=1);

namespace App\Models;

final class Servicio extends Model
{
    private const SELECT = 'SELECT s.*, cs.nombre_cservicio AS categoria
                FROM servicio s
                LEFT JOIN categoria_servicio cs ON cs.id_categoriaS = s.id_categoriaS';

    public static function categorias(): array
    {
        return self::all('SELECT * FROM categoria_servicio ORDER BY nombre_cservicio');
    }

    public static function total(): int
    {
        return (int)self::value('SELECT COUNT(*) FROM servicio');
    }

    public static function porId(string $id, bool $incluirInactivo = false): ?array
    {
        $where = $incluirInactivo ? '' : ' AND activo = 1';
        return self::one('SELECT * FROM servicio WHERE id_servicio = ?' . $where, [$id]);
    }

    public static function todos(bool $incluirInactivos = false): array
    {
        $where = $incluirInactivos ? '' : ' WHERE s.activo = 1';
        return self::all(self::SELECT . $where . ' ORDER BY s.nombre');
    }

    public static function primeros(int $limite = 6): array
    {
        return self::all(self::SELECT . ' WHERE s.activo = 1 ORDER BY s.nombre LIMIT ' . $limite);
    }

    public static function filtrar(string $categoria, string $q): array
    {
        [$sql, $params] = self::filtro($categoria, $q);
        return self::all($sql . ' ORDER BY s.nombre', $params);
    }

    public static function buscar(string $q, int $pagina, int $porPagina, bool $incluirInactivos = false): array
    {
        [$sql, $params] = self::filtro('', $q, $incluirInactivos);
        $total = self::contar($sql, $params);
        $sql .= ' ORDER BY s.nombre LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina);
        return ['filas' => self::all($sql, $params), 'total' => $total];
    }

    private static function filtro(string $categoria, string $q, bool $incluirInactivos = false): array
    {
        $sql = self::SELECT . ' WHERE ' . ($incluirInactivos ? '1' : 's.activo = 1');
        $params = [];
        if ($categoria !== '') {
            $sql .= ' AND s.id_categoriaS = ?';
            $params[] = $categoria;
        }
        if ($q !== '') {
            $sql .= ' AND (s.nombre LIKE ? OR s.descripcion LIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        return [$sql, $params];
    }

    public static function relaciones(string $id): array
    {
        return [
            'reservas'     => (int)self::value('SELECT COUNT(*) FROM detalle_reserva WHERE id_servicio = ?', [$id]),
            'promociones'  => (int)self::value('SELECT COUNT(*) FROM promocion WHERE id_servicio = ?', [$id]),
            'productos'    => (int)self::value('SELECT COUNT(*) FROM servicio_producto WHERE id_servicio = ?', [$id]),
        ];
    }

    public static function tieneHistorial(string $id): bool
    {
        return array_sum(self::relaciones($id)) > 0;
    }

    public static function desactivar(string $id): bool
    {
        return self::run('UPDATE servicio SET activo = 0 WHERE id_servicio = ? AND activo = 1', [$id]) > 0;
    }

    public static function activar(string $id): bool
    {
        return self::run('UPDATE servicio SET activo = 1 WHERE id_servicio = ? AND activo = 0', [$id]) > 0;
    }

    public static function eliminar(string $id): bool
    {
        if (self::tieneHistorial($id)) {
            return false;
        }
        return self::transaccion(function () use ($id) {
            return self::run('DELETE FROM servicio WHERE id_servicio = ?', [$id]) > 0;
        });
    }

    public static function guardar(?string $idEditar, array $datos): array
    {
        return self::transaccion(function () use ($idEditar, $datos) {
            if ($idEditar !== null) {
                self::run('UPDATE servicio SET ' . self::sets($datos) . ' WHERE id_servicio = ?', [...array_values($datos), $idEditar]);
                return [$idEditar, false];
            }
            return [Ids::insertarConCodigo('servicio', 'id_servicio', 'SERV', 2, $datos), true];
        });
    }

    public static function existeCategoria(string $nombre): bool
    {
        return self::one('SELECT id_categoriaS FROM categoria_servicio WHERE nombre_cservicio = ?', [$nombre]) !== null;
    }

    public static function crearCategoria(string $nombre): string
    {
        return Ids::insertarConCodigo('categoria_servicio', 'id_categoriaS', 'CS', 2, ['nombre_cservicio' => $nombre]);
    }





    public static function tipoTratamiento(array $servicio): string
    {
        $categoria = (string)($servicio['id_categoriaS'] ?? $servicio['categoria'] ?? '');
        $nombre = mb_strtolower((string)($servicio['nombre'] ?? ''));
        if ($categoria === 'CS01' || str_contains($nombre, 'depil')) {
            return 'depilacion';
        }
        return 'facial';
    }


    public static function zonasDepilacion(): array
    {
        return [
            'axilas'  => 'Axilas',
            'piernas' => 'Piernas',
            'brazos'  => 'Brazos',
            'rostro'  => 'Rostro',
            'bozo'    => 'Bozo',
            'cejas'   => 'Cejas',
            'pies'    => 'Pies',
            'otras'   => 'Otras',
        ];
    }

    public static function preguntasZona(string $zona): array
    {
        return match ($zona) {
            'axilas'  => ['axilas_desodorante' => '¿Usas desodorante o antitranspirante?', 'axilas_irritacion' => '¿Tienes irritación en las axilas?'],
            'piernas' => ['piernas_exfoliacion' => '¿Exfolias la zona regularmente?', 'piernas_reseca' => '¿Sientes la piel reseca?'],
            'brazos'  => ['brazos_exfoliacion' => '¿Exfolias la zona regularmente?', 'brazos_reseca' => '¿Sientes la piel reseca?'],
            'rostro'  => ['rostro_acidos' => '¿Usaste retinoides o ácidos en los últimos 7 días?', 'rostro_sensible' => '¿Tu rostro es sensible?'],
            'bozo'    => ['bozo_acidos' => '¿Usaste retinoides o ácidos en los últimos 7 días?', 'bozo_sensible' => '¿La zona es sensible?'],
            'cejas'   => ['cejas_acidos' => '¿Usaste retinoides o ácidos en los últimos 7 días?', 'cejas_sensible' => '¿La zona es sensible?'],
            'pies'    => ['pies_hongos' => '¿Tienes hongos en los pies?', 'pies_heridas' => '¿Tienes heridas o grietas?'],
            'otras'   => ['otras_sensibilidad' => '¿La zona es sensible?'],
            default   => [],
        };
    }

    public static function mapaPreguntasZona(): array
    {
        $mapa = [];
        foreach (array_keys(self::zonasDepilacion()) as $zona) {
            $mapa[$zona] = self::preguntasZona($zona);
        }
        return $mapa;
    }


    public static function productosRelacionados(string $idServicio, int $limite = 6): array
    {
        return self::all(
            'SELECT p.id_producto, p.nombre_producto, p.descripcion, p.precio, p.cantidad, p.imagen_url,
                    c.nombre_categoria
             FROM servicio_producto sp
             JOIN producto p ON p.id_producto = sp.id_producto
             LEFT JOIN categoria_producto c ON c.id_categoria = p.id_categoria
             WHERE sp.id_servicio = ?
             ORDER BY sp.recomendado DESC, p.nombre_producto
             LIMIT ' . $limite,
            [$idServicio]
        );
    }
}

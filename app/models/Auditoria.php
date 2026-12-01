<?php
declare(strict_types=1);

namespace App\Models;

final class Auditoria extends Model
{
    public const POR_PAGINA = 15;

    /**
     * @return array<string,string>
     */
    public static function tipos(): array
    {
        return [
            'seguridad'   => 'Accesos y seguridad',
            'inventario'  => 'Productos e inventario',
            'negocio'     => 'Ventas y citas',
        ];
    }

    /**
     * Une los tres registros de auditoría en una sola lista con columnas comunes.
     */
    private static function base(): string
    {
        return '
            SELECT \'seguridad\' AS area, a.id AS registro_id, a.creado_en,
                   a.evento, NULL AS campo, NULL AS entidad, NULL AS id_entidad,
                   a.correo, a.id_usuario, NULL AS nombre_producto,
                   a.detalle, NULL AS valor_anterior, NULL AS valor_nuevo, a.ip
            FROM auditoria_seguridad a
            UNION ALL
            SELECT \'inventario\', a.id, a.creado_en,
                   \'INVENTARIO\', a.campo, \'producto\', a.id_producto,
                   NULL, NULL, a.nombre_producto,
                   NULL, a.valor_anterior, a.valor_nuevo, NULL
            FROM auditoria_inventario a
            UNION ALL
            SELECT \'negocio\', a.id, a.creado_en,
                   a.evento, NULL, a.entidad, a.id_entidad,
                   NULL, NULL, NULL,
                   a.detalle, NULL, NULL, NULL
            FROM auditoria_negocio a
        ';
    }

    /**
     * @param array<int,mixed> $params
     */
    private static function filtros(string $desde, string $hasta, string $q, array &$params): string
    {
        $sql = '';
        if ($desde !== '') {
            $sql .= ' AND DATE(creado_en) >= ?';
            $params[] = $desde;
        }
        if ($hasta !== '') {
            $sql .= ' AND DATE(creado_en) <= ?';
            $params[] = $hasta;
        }
        if ($q !== '') {
            $sql .= ' AND LOWER(CONCAT_WS(CHAR(32), evento, campo, detalle, correo, id_usuario, nombre_producto, entidad, id_entidad)) LIKE ?';
            $params[] = '%' . mb_strtolower($q, 'UTF-8') . '%';
        }
        return $sql;
    }

    /**
     * @return array{total:int,seguridad:int,inventario:int,negocio:int}
     */
    public static function resumen(string $desde, string $hasta, string $q): array
    {
        $params = [];
        $sql = 'SELECT area, COUNT(*) AS n FROM (' . self::base() . ') t WHERE 1=1'
            . self::filtros($desde, $hasta, $q, $params)
            . ' GROUP BY area';

        $resultado = ['total' => 0, 'seguridad' => 0, 'inventario' => 0, 'negocio' => 0];
        foreach (self::all($sql, $params) as $fila) {
            $area = (string)$fila['area'];
            if (isset($resultado[$area])) {
                $resultado[$area] = (int)$fila['n'];
                $resultado['total'] += (int)$fila['n'];
            }
        }
        return $resultado;
    }

    /**
     * @return array{filas:array<int,array<string,string>>,total:int}
     */
    public static function listado(
        string $tipo,
        string $desde,
        string $hasta,
        string $q,
        int $limite,
        int $offset
    ): array {
        $params = [];
        $filtroTipo = '';
        if ($tipo !== 'todas' && isset(self::tipos()[$tipo])) {
            $filtroTipo = ' AND area = ?';
            $params[] = $tipo;
        }

        $where = ' WHERE 1=1' . $filtroTipo . self::filtros($desde, $hasta, $q, $params);
        $total = self::contar('SELECT * FROM (' . self::base() . ') t' . $where, $params);

        $sql = 'SELECT * FROM (' . self::base() . ') t' . $where
            . ' ORDER BY creado_en DESC, registro_id DESC'
            . ' LIMIT ' . max(1, $limite) . ' OFFSET ' . max(0, $offset);

        $filas = [];
        foreach (self::all($sql, $params) as $fila) {
            $filas[] = self::normalizar($fila);
        }
        return ['filas' => $filas, 'total' => $total];
    }

    /**
     * @param array<string,mixed> $fila
     * @return array<string,string>
     */
    private static function normalizar(array $fila): array
    {
        $area = (string)$fila['area'];
        $evento = (string)($fila['evento'] ?? '');
        $campo = (string)($fila['campo'] ?? '');
        $detalle = trim((string)($fila['detalle'] ?? ''));
        $relacionado = '';

        if ($area === 'inventario') {
            $accion = match ($campo) {
                'cantidad' => 'Stock actualizado',
                'precio'   => 'Precio actualizado',
                'activo'   => 'Estado actualizado',
                default    => 'Producto actualizado',
            };
            $detalle = trim((string)($fila['valor_anterior'] ?? '') . ' → ' . (string)($fila['valor_nuevo'] ?? ''));
            $relacionado = (string)($fila['nombre_producto'] ?? '');
        } elseif ($area === 'seguridad') {
            $accion = match ($evento) {
                'RECUPERACION_SOLICITADA' => 'Recuperación solicitada',
                'RECUPERACION_USADA'      => 'Recuperación completada',
                'PASSWORD_CAMBIADA'       => 'Contraseña actualizada',
                'LOGIN_BLOQUEADO'         => 'Acceso bloqueado',
                default                   => 'Acceso registrado',
            };
            $relacionado = (string)($fila['correo'] ?? '') !== ''
                ? (string)$fila['correo']
                : (string)($fila['id_usuario'] ?? '');
        } else {
            $accion = match ($evento) {
                'PROMOCION_CREADA'         => 'Promoción creada',
                'PROMOCION_ESTADO'         => 'Promoción actualizada',
                'PROMOCION_ELIMINADA'      => 'Promoción eliminada',
                'COMPRA_PAGO_ACTUALIZADO'  => 'Pago de venta actualizado',
                'RESERVA_ESTADO'           => 'Estado de cita actualizado',
                'RESERVA_PAGO'             => 'Pago de cita actualizado',
                default                    => 'Movimiento registrado',
            };
            $detalle = str_replace('->', '→', $detalle);
            $entidad = (string)($fila['entidad'] ?? '');
            $id = (string)($fila['id_entidad'] ?? '');
            $prefijo = match ($entidad) {
                'reserva'   => 'Reserva',
                'compra'    => 'Venta',
                'promocion' => 'Promoción',
                default     => ucfirst($entidad),
            };
            $relacionado = $prefijo . ($id !== '' ? (is_numeric($id) ? ' #' . $id : ' ' . $id) : '');
        }

        return [
            'area'        => $area,
            'area_label'  => self::tipos()[$area] ?? 'Otros registros',
            'fecha'       => (string)($fila['creado_en'] ?? ''),
            'accion'      => $accion,
            'detalle'     => $detalle !== '' ? $detalle : 'Sin detalles adicionales',
            'relacionado' => $relacionado !== '' ? $relacionado : '—',
            'origen'      => (string)($fila['ip'] ?? ''),
            'badge'       => $area === 'seguridad' ? 'st-confirmada' : ($area === 'inventario' ? 'st-activo' : 'st-pendiente'),
        ];
    }
}

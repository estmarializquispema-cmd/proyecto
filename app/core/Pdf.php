<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Generador PDF ligero con gráficos vectoriales.
 * No depende de librerías externas ni de extensiones de imagen.
 */
final class Pdf
{
    private array $pages = [''];
    private int $pageIndex = 0;
    private float $width;
    private float $height;

    private const FONTS = [
        'F1' => 'Helvetica',
        'F2' => 'Helvetica-Bold',
        'F3' => 'Helvetica-Oblique',
    ];

    public function __construct(string $orientacion = 'landscape')
    {
        if ($orientacion === 'portrait') {
            $this->width = 595.28;
            $this->height = 841.89;
        } else {
            $this->width = 841.89;
            $this->height = 595.28;
        }
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->pageIndex = count($this->pages) - 1;
    }

    public function ancho(): float
    {
        return $this->width;
    }

    public function alto(): float
    {
        return $this->height;
    }

    public function texto(
        float $x,
        float $y,
        string $texto,
        float $tam = 10,
        string $color = '#2F2750',
        string $fuente = 'F1',
        string $alinea = 'left'
    ): void {
        $bytes = $this->codificar($texto);
        $ancho = $this->anchoTexto($texto, $tam);
        if ($alinea === 'right') {
            $x -= $ancho;
        } elseif ($alinea === 'center') {
            $x -= $ancho / 2;
        }
        $this->comando(sprintf(
            "BT /%s %.2f Tf %s rg %.2f %.2f Td <%s> Tj ET\n",
            $fuente,
            $tam,
            $this->color($color),
            $x,
            $this->yPdf($y),
            bin2hex($bytes)
        ));
    }

    public function recuadro(float $x, float $y, float $w, float $h, string $relleno, ?string $borde = null, float $grosor = 1): void
    {
        $cmd = $this->color($relleno) . " rg\n";
        if ($borde !== null) {
            $cmd .= $this->color($borde) . " RG\n" . sprintf('%.2f w ', $grosor);
        }
        $cmd .= sprintf("%.2f %.2f %.2f %.2f re ", $x, $this->yPdf($y + $h), $w, $h);
        $cmd .= ($borde !== null ? "B" : "f") . "\n";
        $this->comando($cmd);
    }

    public function tarjeta(float $x, float $y, float $w, float $h, string $relleno = '#FFFFFF', string $borde = '#E6D9EA'): void
    {
        $this->recuadro($x + 2, $y + 3, $w, $h, '#F3EDF7');
        $this->trazoRedondeado(
            $x,
            $y,
            $w,
            $h,
            12,
            $relleno,
            $borde,
            0.8
        );
    }

    public function linea(float $x1, float $y1, float $x2, float $y2, string $color, float $grosor = 1): void
    {
        $this->comando(sprintf(
            "%s RG %.2f w %.2f %.2f m %.2f %.2f l S\n",
            $this->color($color),
            $grosor,
            $x1,
            $this->yPdf($y1),
            $x2,
            $this->yPdf($y2)
        ));
    }

    public function circulo(float $cx, float $cy, float $radio, string $relleno): void
    {
        $k = $radio * 0.5522847498;
        $py = $this->yPdf($cy);
        $this->comando(
            $this->color($relleno) . " rg\n" . sprintf(
                "%.2f %.2f m %.2f %.2f %.2f %.2f %.2f %.2f c " .
                "%.2f %.2f %.2f %.2f %.2f %.2f c " .
                "%.2f %.2f %.2f %.2f %.2f %.2f c " .
                "%.2f %.2f %.2f %.2f %.2f %.2f c h f\n",
                $cx + $radio, $py,
                $cx + $radio, $py + $k, $cx + $k, $py + $radio, $cx, $py + $radio,
                $cx - $k, $py + $radio, $cx - $radio, $py + $k, $cx - $radio, $py,
                $cx - $radio, $py - $k, $cx - $k, $py - $radio, $cx, $py - $radio,
                $cx + $k, $py - $radio, $cx + $radio, $py - $k, $cx + $radio, $py
            )
        );
    }

    public function kpi(float $x, float $y, float $w, float $h, string $etiqueta, string $valor, string $color): void
    {
        $this->tarjeta($x, $y, $w, $h);
        $this->recuadro($x, $y, 4, $h, $color);
        $this->circulo($x + 24, $y + 24, 10, $this->mezclar($color, '#FFFFFF', 0.78));
        $this->texto($x + 42, $y + 28, $this->cortar($etiqueta, $w - 56, 8.5), 8.5, '#6E6490', 'F1');
        $this->texto($x + 16, $y + 54, $this->cortar($valor, $w - 32, 17), 17, $color, 'F2');
    }

    /**
     * @param array<int,array{label:string,value:float,display:string}> $items
     * @param array<int,array{label:string,value:float,display:string}> $itemsSegunda
     */
    public function barras(
        float $x,
        float $y,
        float $w,
        float $h,
        array $items,
        string $color,
        string $maximoTexto = '',
        array $itemsSegunda = [],
        string $colorSegunda = '#D18A5C'
    ): void {
        $this->linea($x + 10, $y + 30, $x + $w - 10, $y + 30, '#E6D9EA', 0.7);
        if ($items === []) {
            $this->texto($x + $w / 2, $y + $h / 2 + 6, 'Sin datos en este período', 9, '#6E6490', 'F3', 'center');
            return;
        }

        $items = array_slice($items, -16);
        $segunda = array_slice($itemsSegunda, -16);
        $totales = [];
        foreach ($items as $i => $item) {
            $base = max(0.0, (float)$item['value']);
            $extra = max(0.0, (float)($segunda[$i]['value'] ?? 0));
            $totales[] = [$base, $extra, $base + $extra];
        }

        $n = count($items);
        $plotX = $x + 12;
        $plotY = $y + 38;
        $plotW = $w - 24;
        $plotH = $h - 58;
        $max = max(array_merge([1.0], array_map(static fn (array $t): float => $t[2], $totales)));

        for ($g = 0; $g <= 3; $g++) {
            $gy = $plotY + ($plotH / 3) * $g;
            $this->linea($plotX, $gy, $plotX + $plotW, $gy, $g === 3 ? '#CBB2D2' : '#F1EAF4', 0.6);
        }
        if ($maximoTexto !== '') {
            $this->texto($plotX + $plotW, $plotY + 2, $maximoTexto, 7, '#8C82A8', 'F1', 'right');
        }

        $slot = $plotW / $n;
        $anchoBarra = min(20, max(3, $slot * 0.62));
        $pasoEtiqueta = max(1, (int)ceil($n / 8));
        foreach ($totales as $i => [$base, $extra, $total]) {
            $alturaBase = ($base / $max) * $plotH;
            $alturaExtra = ($extra / $max) * $plotH;
            $bx = $plotX + $slot * $i + ($slot - $anchoBarra) / 2;
            $by = $plotY + $plotH - $alturaBase - $alturaExtra;
            if ($base > 0) {
                $this->recuadro($bx, $plotY + $plotH - $alturaBase, $anchoBarra, $alturaBase, $color);
            }
            if ($extra > 0) {
                $this->recuadro($bx, $by, $anchoBarra, $alturaExtra, $colorSegunda);
            }
            if ($total > 0) {
                $this->texto($bx + $anchoBarra / 2, $by - 5, (string)$items[$i]['display'], 6.4, '#54458E', 'F2', 'center');
            }
            if ($i % $pasoEtiqueta === 0 || $i === $n - 1) {
                $this->texto(
                    $plotX + $slot * $i + $slot / 2,
                    $plotY + $plotH + 15,
                    $this->cortar((string)$items[$i]['label'], max(28, $slot * 1.6), 6.6),
                    6.6,
                    '#6E6490',
                    'F1',
                    'center'
                );
            }
        }
    }

    /**
     * @param array<int,array{label:string,value:float,display:string,color?:string}> $segmentos
     */
    public function dona(float $x, float $y, float $w, float $h, array $segmentos): void
    {
        $total = 0.0;
        foreach ($segmentos as $s) {
            $total += max(0.0, (float)$s['value']);
        }
        $this->linea($x + 10, $y + 30, $x + $w - 10, $y + 30, '#E6D9EA', 0.7);

        $cx = $x + 64;
        $cy = $y + 32 + ($h - 40) / 2;
        $r = min(48, ($h - 44) / 2);
        $paleta = ['#54458E', '#9B6FB5', '#D18A5C', '#3F8F6B', '#3D7FA6', '#B8801F'];

        if ($total <= 0) {
            $this->circulo($cx, $cy, $r, '#EDE6F1');
            $this->circulo($cx, $cy, $r * 0.58, '#FFFFFF');
            $this->texto($cx, $cy + 3, 'Sin pagos', 8, '#6E6490', 'F1', 'center');
            return;
        }

        $angulo = -90.0;
        foreach ($segmentos as $i => $s) {
            $valor = max(0.0, (float)$s['value']);
            if ($valor <= 0) {
                continue;
            }
            $porcion = ($valor / $total) * 360.0;
            $color = (string)($s['color'] ?? $paleta[$i % count($paleta)]);
            if ($porcion >= 359.9) {
                $this->circulo($cx, $cy, $r, $color);
                $this->circulo($cx, $cy, $r * 0.58, '#FFFFFF');
                $angulo += $porcion;
                continue;
            }
            $this->arco($cx, $cy, $r, $r * 0.58, $angulo, $angulo + $porcion, $color);
            $angulo += $porcion;
        }
        $this->circulo($cx, $cy, $r * 0.58, '#FFFFFF');
        $this->texto($cx, $cy - 3, number_format($total, 0), 13, '#54458E', 'F2', 'center');
        $this->texto($cx, $cy + 10, 'TOTAL Bs.', 6.5, '#8C82A8', 'F1', 'center');

        $leyendaX = $x + 132;
        $leyendaY = $y + 42;
        $maxFilas = max(1, (int)floor(($h - 50) / 20));
        foreach (array_slice($segmentos, 0, $maxFilas) as $i => $s) {
            $color = (string)($s['color'] ?? $paleta[$i % count($paleta)]);
            $ly = $leyendaY + $i * 20;
            $this->recuadro($leyendaX, $ly + 1, 7, 7, $color);
            $this->texto($leyendaX + 13, $ly + 8, $this->cortar((string)$s['label'], $w - 210, 8), 8, '#2F2750', 'F1');
            $this->texto($x + $w - 12, $ly + 8, (string)$s['display'], 7.6, '#54458E', 'F2', 'right');
        }
    }

    /**
     * @param array<int,array{label:string,value:float,display:string}> $items
     */
    public function barrasHorizontales(float $x, float $y, float $w, float $h, array $items, string $color): void
    {
        if ($items === []) {
            $this->texto($x + $w / 2, $y + $h / 2 + 6, 'Sin datos en este período', 9, '#6E6490', 'F3', 'center');
            return;
        }
        $items = array_slice($items, 0, 5);
        $max = max(array_merge([1.0], array_map(static fn (array $i): float => (float)$i['value'], $items)));
        $fila = $h / count($items);
        $etiquetaW = min(120, $w * 0.34);
        $valorW = 66;
        $pistaX = $x + $etiquetaW + 8;
        $pistaW = max(20, $w - $etiquetaW - $valorW - 12);

        foreach ($items as $i => $item) {
            $ry = $y + $fila * $i;
            $cy = $ry + $fila / 2 + 3;
            $this->texto($x, $cy, $this->cortar((string)$item['label'], $etiquetaW, 7.6), 7.6, '#2F2750', 'F1');
            $this->recuadro($pistaX, $cy - 4, $pistaW, 8, '#F1EAF4');
            $ancho = max(2, ((float)$item['value'] / $max) * $pistaW);
            $this->recuadro($pistaX, $cy - 4, $ancho, 8, $color);
            $this->texto($x + $w, $cy, (string)$item['display'], 7.4, '#54458E', 'F2', 'right');
        }
    }

    /**
     * @param array<int,string> $anchos
     * @param array<int,array<int,string>> $filas
     */
    public function tabla(float $x, float $y, float $w, array $anchos, array $cabeceras, array $filas, float $altoFila = 16): void
    {
        $totalAnchos = array_sum($anchos);
        $escala = $w / max(1.0, $totalAnchos);
        $this->recuadro($x, $y, $w, $altoFila, '#54458E');
        $cursor = $x;
        foreach ($cabeceras as $i => $cabecera) {
            $ancho = $anchos[$i] * $escala;
            $this->texto($cursor + 6, $y + $altoFila - 5, (string)$cabecera, 7.2, '#FFFFFF', 'F2');
            $cursor += $ancho;
        }
        foreach ($filas as $f => $fila) {
            $fy = $y + $altoFila * ($f + 1);
            if ($f % 2 === 1) {
                $this->recuadro($x, $fy, $w, $altoFila, '#F8F5FA');
            }
            $this->linea($x, $fy + $altoFila, $x + $w, $fy + $altoFila, '#EDE6F1', 0.5);
            $cursor = $x;
            foreach ($fila as $i => $valor) {
                $ancho = $anchos[$i] * $escala;
                $alinea = $i === 0 ? 'left' : 'right';
                $px = $alinea === 'right' ? $cursor + $ancho - 6 : $cursor + 6;
                $this->texto($px, $fy + $altoFila - 5, $this->cortar((string)$valor, $ancho - 12, 7), 7, '#2F2750', 'F1', $alinea);
                $cursor += $ancho;
            }
        }
        if ($filas === []) {
            $this->texto($x + $w / 2, $y + $altoFila * 2, 'Sin registros en este período', 8, '#6E6490', 'F3', 'center');
        }
    }

    public function pie(string $texto): void
    {
        $this->linea(28, $this->height - 28, $this->width - 28, $this->height - 28, '#D9C9E1', 0.8);
        $this->texto(28, $this->height - 14, $texto, 7.2, '#8C82A8', 'F1');
        $this->texto($this->width - 28, $this->height - 14, 'Página ' . ($this->pageIndex + 1), 7.2, '#8C82A8', 'F1', 'right');
    }

    public function descargar(string $nombre): void
    {
        $nombre = preg_replace('/[^A-Za-z0-9_.-]/', '_', $nombre) ?: 'reporte.pdf';
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        echo $this->construir();
        exit;
    }

    private function construir(): string
    {
        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [] /Count 0 >>',
        ];
        foreach (self::FONTS as $clave => $base) {
            $objetos[] = '<< /Type /Font /Subtype /Type1 /BaseFont /' . $base . ' /Encoding /WinAnsiEncoding >>';
        }

        $kids = [];
        $siguiente = count($objetos) + 1;
        foreach ($this->pages as $contenido) {
            $idContenido = $siguiente++;
            $idPagina = $siguiente++;
            $objetos[$idContenido] = "<< /Length " . strlen($contenido) . " >>\nstream\n" . $contenido . "endstream";
            $objetos[$idPagina] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents %d 0 R >>',
                $this->width,
                $this->height,
                $idContenido
            );
            $kids[] = $idPagina . ' 0 R';
        }
        $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objetos);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objetos as $numero => $objeto) {
            $offsets[$numero] = strlen($pdf);
            $pdf .= $numero . " 0 obj\n" . $objeto . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $total = count($objetos);
        $pdf .= "xref\n0 " . ($total + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $total; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($total + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }

    private function arco(float $cx, float $cy, float $radio, float $interno, float $inicio, float $fin, string $color): void
    {
        $pasos = max(8, (int)ceil(($fin - $inicio) / 6));
        $puntos = [];
        for ($i = 0; $i <= $pasos; $i++) {
            $ang = deg2rad($inicio + ($fin - $inicio) * $i / $pasos);
            $puntos[] = [$cx + cos($ang) * $radio, $this->yPdf($cy + sin($ang) * $radio)];
        }
        for ($i = $pasos; $i >= 0; $i--) {
            $ang = deg2rad($inicio + ($fin - $inicio) * $i / $pasos);
            $puntos[] = [$cx + cos($ang) * $interno, $this->yPdf($cy + sin($ang) * $interno)];
        }
        $cmd = $this->color($color) . " rg\n";
        foreach ($puntos as $i => [$px, $py]) {
            $cmd .= sprintf('%.2f %.2f %s ', $px, $py, $i === 0 ? 'm' : 'l');
        }
        $this->comando($cmd . "h f\n");
    }

    private function trazoRedondeado(float $x, float $y, float $w, float $h, float $radio, string $relleno, string $borde, float $grosor): void
    {
        $r = min($radio, $w / 2, $h / 2);
        $k = $r * 0.5522847498;
        $izq = $x;
        $der = $x + $w;
        $arriba = $this->yPdf($y);
        $abajo = $this->yPdf($y + $h);
        $ruta = sprintf(
            "%.2f %.2f m %.2f %.2f l " .
            "%.2f %.2f %.2f %.2f %.2f %.2f c " .
            "%.2f %.2f l " .
            "%.2f %.2f %.2f %.2f %.2f %.2f c " .
            "%.2f %.2f l " .
            "%.2f %.2f %.2f %.2f %.2f %.2f c " .
            "%.2f %.2f l " .
            "%.2f %.2f %.2f %.2f %.2f %.2f c h\n",
            $izq + $r, $arriba,
            $der - $r, $arriba,
            $der - $r + $k, $arriba, $der, $arriba - $r + $k, $der, $arriba - $r,
            $der, $abajo + $r,
            $der, $abajo + $r - $k, $der - $r + $k, $abajo, $der - $r, $abajo,
            $izq + $r, $abajo,
            $izq + $r - $k, $abajo, $izq, $abajo + $r - $k, $izq, $abajo + $r,
            $izq, $arriba - $r,
            $izq, $arriba - $r + $k, $izq + $r - $k, $arriba, $izq + $r, $arriba
        );
        $this->comando($this->color($relleno) . " rg\n" . $this->color($borde) . " RG\n" . sprintf('%.2f w ', $grosor) . $ruta . "B\n");
    }

    private function comando(string $cmd): void
    {
        $this->pages[$this->pageIndex] .= $cmd;
    }

    private function yPdf(float $y): float
    {
        return $this->height - $y;
    }

    private function color(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec(substr($hex, 0, 2)) / 255;
        $g = hexdec(substr($hex, 2, 2)) / 255;
        $b = hexdec(substr($hex, 4, 2)) / 255;
        return sprintf('%.3f %.3f %.3f', $r, $g, $b);
    }

    private function mezclar(string $a, string $b, float $peso): string
    {
        $canales = [];
        foreach ([$a, $b] as $hex) {
            $hex = ltrim($hex, '#');
            $canales[] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        }
        $salida = '';
        for ($i = 0; $i < 3; $i++) {
            $valor = (int)round($canales[0][$i] * (1 - $peso) + $canales[1][$i] * $peso);
            $salida .= str_pad(dechex(max(0, min(255, $valor))), 2, '0', STR_PAD_LEFT);
        }
        return '#' . $salida;
    }

    private function codificar(string $texto): string
    {
        $texto = str_replace(
            ['‘', '’', '“', '”', '–', '—', '•', '…'],
            ["'", "'", '"', '"', '-', '-', '-', '...'],
            $texto
        );
        $bytes = @iconv('UTF-8', 'Windows-1252', $texto);
        if ($bytes === false) {
            $bytes = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texto);
        }
        if ($bytes === false) {
            $bytes = mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
        }
        return $bytes;
    }

    private function anchoTexto(string $texto, float $tam): float
    {
        return mb_strlen($texto, 'UTF-8') * $tam * 0.53;
    }

    private function cortar(string $texto, float $maximo, float $tam): string
    {
        if ($this->anchoTexto($texto, $tam) <= $maximo) {
            return $texto;
        }
        $salida = '';
        foreach (mb_str_split($texto) as $caracter) {
            if ($this->anchoTexto($salida . $caracter . '...', $tam) > $maximo) {
                break;
            }
            $salida .= $caracter;
        }
        return rtrim($salida) . '...';
    }
}

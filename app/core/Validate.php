<?php
declare(strict_types=1);

namespace App\Core;

final class Validate
{
    private array $errores = [];

    public static function make(): self
    {
        return new self();
    }

    public function texto(string $campo, string $etiqueta, int $min = 1, int $max = 255): self
    {
        $raw = $_POST[$campo] ?? '';
        if (!is_scalar($raw)) {
            $this->fallo($campo, "El campo {$etiqueta} no es válido.");
            return $this;
        }
        $v = trim((string)$raw);
        if ($v === '' && $min > 0) {
            $this->fallo($campo, "El campo {$etiqueta} es obligatorio.");
        } elseif (mb_strlen($v) < $min) {
            $this->fallo($campo, "{$etiqueta} debe tener al menos {$min} caracteres.");
        } elseif (mb_strlen($v) > $max) {
            $this->fallo($campo, "{$etiqueta} no puede superar {$max} caracteres.");
        }
        return $this;
    }

    public function correo(string $campo = 'correo'): self
    {
        $v = self::textoPost($campo);
        if ($v === '') {
            $this->fallo($campo, 'El correo electrónico es obligatorio.');
        } elseif (mb_strlen($v) > 100) {
            $this->fallo($campo, 'El correo electrónico no puede superar 100 caracteres.');
        } elseif (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $this->fallo($campo, 'Ingresa un correo electrónico válido.');
        }
        return $this;
    }





    public function nombrePersona(string $campo, string $etiqueta, int $min = 2, int $max = 60, bool $obligatorio = true): self
    {
        $v = self::textoPost($campo);
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        if ($v === '') {
            if ($obligatorio) {
                $this->fallo($campo, "El campo {$etiqueta} es obligatorio.");
            }
            return $this;
        }
        if (mb_strlen($v) < $min) {
            $this->fallo($campo, "{$etiqueta} debe tener al menos {$min} caracteres.");
        } elseif (mb_strlen($v) > $max) {
            $this->fallo($campo, "{$etiqueta} no puede superar {$max} caracteres.");
        } elseif (!preg_match("/^[\p{L}\s'’\-]+$/u", $v)) {
            $this->fallo($campo, "{$etiqueta} solo puede contener letras, espacios, apóstrofes o guiones (sin números ni símbolos).");
        }
        return $this;
    }


    public function nombreArticulo(string $campo, string $etiqueta, int $min = 5, int $max = 80): self
    {
        $v = preg_replace('/\s+/u', ' ', self::textoPost($campo)) ?? '';
        if ($v === '') {
            $this->fallo($campo, "El campo {$etiqueta} es obligatorio.");
            return $this;
        }
        preg_match_all('/\p{L}/u', $v, $coincidencias);
        $letras = count($coincidencias[0] ?? []);
        if ($letras < $min) {
            $this->fallo($campo, "{$etiqueta} debe tener al menos {$min} letras.");
        } elseif (mb_strlen($v) > $max) {
            $this->fallo($campo, "{$etiqueta} no puede superar {$max} caracteres.");
        } elseif (!preg_match("/^[\p{L}\s'’\-]+$/u", $v)) {
            $this->fallo($campo, "{$etiqueta} solo puede contener letras, espacios, apóstrofes o guiones (sin números ni símbolos).");
        }
        return $this;
    }

    public static function normalizarTelefono(string $valor): string
    {
        $v = preg_replace('/[\s\-\(\)\.]/', '', trim($valor)) ?? '';
        if (str_starts_with($v, '+591')) {
            $v = substr($v, 4);
        } elseif (str_starts_with($v, '591') && strlen($v) === 11) {
            $v = substr($v, 3);
        }
        return preg_replace('/\D/', '', $v) ?? '';
    }

    public function telefonoBolivia(string $campo = 'telefono', bool $obligatorio = true): self
    {
        $v = self::normalizarTelefono(self::textoPost($campo));
        if ($v === '') {
            if ($obligatorio) {
                $this->fallo($campo, 'El teléfono es obligatorio.');
            }
            return $this;
        }
        if (!preg_match('/^\d{8}$/', $v)) {
            $this->fallo($campo, 'El teléfono debe tener exactamente 8 dígitos, sin el prefijo +591. Ejemplo: 71234567.');
        }
        return $this;
    }


    public function fechaNacimiento(string $campo = 'fecha_nacimiento', bool $obligatoria = true, int $edadMinima = 18): self
    {
        $v = self::textoPost($campo);
        if ($v === '') {
            if ($obligatoria) {
                $this->fallo($campo, 'La fecha de nacimiento es obligatoria.');
            }
            return $this;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) {
            $this->fallo($campo, 'La fecha de nacimiento no es válida.');
            return $this;
        }
        $hoy = new \DateTime('today');
        if ($d > $hoy) {
            $this->fallo($campo, 'La fecha de nacimiento no puede ser futura.');
            return $this;
        }
        if ($d->diff($hoy)->y < $edadMinima) {
            $this->fallo($campo, "Debes tener al menos {$edadMinima} años para registrarte.");
        }
        return $this;
    }

    public function passwordSegura(string $campo = 'password', int $min = 8): self
    {
        $v = self::textoPost($campo, false);
        if ($v === '') {
            $this->fallo($campo, 'La contraseña es obligatoria.');
            return $this;
        }
        if (strlen($v) < $min) {
            $this->fallo($campo, "La contraseña debe tener al menos {$min} caracteres.");
        } elseif (!preg_match('/[A-Z]/', $v)) {
            $this->fallo($campo, 'La contraseña debe incluir al menos una letra mayúscula.');
        } elseif (!preg_match('/[a-z]/', $v)) {
            $this->fallo($campo, 'La contraseña debe incluir al menos una letra minúscula.');
        } elseif (!preg_match('/\d/', $v)) {
            $this->fallo($campo, 'La contraseña debe incluir al menos un número.');
        }
        return $this;
    }

    public function coincide(string $campo, string $otroCampo, string $mensaje): self
    {
        if (self::textoPost($campo, false) !== self::textoPost($otroCampo, false)) {
            $this->fallo($campo, $mensaje);
        }
        return $this;
    }


    public function opcionesRequeridas(string $campo, string $etiqueta, array $permitidas, bool $obligatorio = true): self
    {
        $valores = array_values(array_filter((array)($_POST[$campo] ?? []), 'is_string'));
        if ($valores === []) {
            if ($obligatorio) {
                $this->fallo($campo, "Selecciona al menos una opción en {$etiqueta}.");
            }
            return $this;
        }
        foreach ($valores as $v) {
            if (!in_array($v, $permitidas, true)) {
                $this->fallo($campo, "Valor no permitido en {$etiqueta}.");
                return $this;
            }
        }
        return $this;
    }

    public function telefono(string $campo = 'telefono'): self
    {
        $v = self::textoPost($campo);
        if ($v !== '' && !preg_match('/^[0-9+\-\s]{6,20}$/', $v)) {
            $this->fallo($campo, 'El teléfono solo puede contener números, espacios, + o -.');
        }
        return $this;
    }

    public function fecha(string $campo, string $etiqueta, bool $obligatoria = false): self
    {
        $v = self::textoPost($campo);
        if ($v === '') {
            if ($obligatoria) {
                $this->fallo($campo, "La fecha {$etiqueta} es obligatoria.");
            }
            return $this;
        }
        if (!self::fechaValida($v)) {
            $this->fallo($campo, "La fecha {$etiqueta} no es válida.");
        }
        return $this;
    }

    public function fechaFutura(string $campo, string $etiqueta, bool $obligatoria = true, ?string $min = null): self
    {
        $v = self::textoPost($campo);
        if ($v === '') {
            if ($obligatoria) {
                $this->fallo($campo, "La fecha {$etiqueta} es obligatoria.");
            }
            return $this;
        }
        if (!self::fechaValida($v)) {
            $this->fallo($campo, "La fecha {$etiqueta} no es válida.");
            return $this;
        }
        $limite = $min ?? date('Y-m-d');
        if ($v < $limite) {
            $this->fallo($campo, "La fecha {$etiqueta} no puede ser anterior a " . self::fechaLegible($limite) . ".");
        }
        return $this;
    }

    public function fechaRango(string $campoInicio, string $campoFin, string $etiqueta): self
    {
        $this->fecha($campoInicio, 'de inicio de ' . $etiqueta, true);
        $this->fecha($campoFin, 'de fin de ' . $etiqueta, true);
        $inicio = trim((string)($_POST[$campoInicio] ?? ''));
        $fin = trim((string)($_POST[$campoFin] ?? ''));
        if (self::fechaValida($inicio) && self::fechaValida($fin) && $inicio > $fin) {
            $this->fallo($campoFin, "La fecha de fin de {$etiqueta} debe ser posterior a la de inicio.");
        }
        return $this;
    }

    public function hora(string $campo, string $etiqueta, bool $obligatoria = true): self
    {
        $v = self::textoPost($campo);
        if ($v === '') {
            if ($obligatoria) {
                $this->fallo($campo, "La hora {$etiqueta} es obligatoria.");
            }
            return $this;
        }
        if (!self::horaValida($v)) {
            $this->fallo($campo, "La hora {$etiqueta} no es válida.");
        }
        return $this;
    }

    public function enteros(string $campo, string $etiqueta, int $min = 0, int $max = PHP_INT_MAX, bool $obligatorio = true, int $maxElementos = 50): self
    {
        $valores = $_POST[$campo] ?? [];
        if (!is_array($valores)) {
            $this->fallo($campo, "{$etiqueta} debe ser una lista de valores.");
            return $this;
        }
        if ($valores === []) {
            if ($obligatorio) {
                $this->fallo($campo, "Selecciona al menos un valor en {$etiqueta}.");
            }
            return $this;
        }
        if (count($valores) > $maxElementos) {
            $this->fallo($campo, "{$etiqueta} no puede tener más de {$maxElementos} valores.");
            return $this;
        }
        foreach ($valores as $valor) {
            if (!is_scalar($valor) || !ctype_digit(trim((string)$valor))) {
                $this->fallo($campo, "{$etiqueta} solo puede contener números enteros.");
                return $this;
            }
            $n = (int)$valor;
            if ($n < $min || $n > $max) {
                $this->fallo($campo, "Cada valor de {$etiqueta} debe estar entre {$min} y {$max}.");
                return $this;
            }
        }
        return $this;
    }

    public function horarioDias(string $campoDia, string $campoApertura, string $campoCierre, array $diasPermitidos): self
    {
        $listas = [
            $campoDia     => $_POST[$campoDia] ?? [],
            $campoApertura => $_POST[$campoApertura] ?? [],
            $campoCierre   => $_POST[$campoCierre] ?? [],
        ];
        foreach ($listas as $campo => $lista) {
            if (!is_array($lista)) {
                $this->fallo($campo, 'El horario enviado no es válido.');
                return $this;
            }
            foreach (array_keys($lista) as $clave) {
                if (!in_array((string)$clave, $diasPermitidos, true)) {
                    $this->fallo($campo, 'Día de la semana no permitido.');
                    return $this;
                }
            }
        }

        $dias = $listas[$campoDia];
        foreach ($diasPermitidos as $dia) {
            if (!isset($dias[$dia])) {
                continue;
            }
            $apertura = trim((string)($listas[$campoApertura][$dia] ?? ''));
            $cierre = trim((string)($listas[$campoCierre][$dia] ?? ''));
            if (!self::horaValida($apertura) || !self::horaValida($cierre)) {
                $this->fallo($campoApertura, "Ingresa un horario válido para {$dia}.");
                return $this;
            }
            if ($apertura >= $cierre) {
                $this->fallo($campoCierre, "La hora de cierre de {$dia} debe ser posterior a la de apertura.");
                return $this;
            }
        }
        return $this;
    }

    public static function horaValida(string $hora): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:00)?$/', $hora) === 1;
    }

    public static function fechaValida(string $fecha): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        return $d !== false && $d->format('Y-m-d') === $fecha;
    }

    private static function fechaLegible(string $fecha): string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        return $d === false ? $fecha : $d->format('d/m/Y');
    }

    public function numero(string $campo, string $etiqueta, float $min = 0, ?float $max = null, bool $obligatorio = true): self
    {
        $raw = $_POST[$campo] ?? '';
        if (!is_scalar($raw)) {
            $this->fallo($campo, "{$etiqueta} debe ser un número.");
            return $this;
        }
        if ($raw === '' || $raw === null) {
            if ($obligatorio) {
                $this->fallo($campo, "El campo {$etiqueta} es obligatorio.");
            }
            return $this;
        }
        if (!is_numeric($raw)) {
            $this->fallo($campo, "{$etiqueta} debe ser un número.");
            return $this;
        }
        $n = (float)$raw;
        if ($n < $min) {
            $this->fallo($campo, "{$etiqueta} no puede ser menor a {$min}.");
        } elseif ($max !== null && $n > $max) {
            $this->fallo($campo, "{$etiqueta} no puede superar {$max}.");
        }
        return $this;
    }

    public function entero(string $campo, string $etiqueta, int $min = 0, ?int $max = null, bool $obligatorio = true): self
    {
        $raw = $_POST[$campo] ?? '';
        if (!is_scalar($raw)) {
            $this->fallo($campo, "{$etiqueta} debe ser un número entero.");
            return $this;
        }
        if ($raw === '' || $raw === null) {
            if ($obligatorio) {
                $this->fallo($campo, "El campo {$etiqueta} es obligatorio.");
            }
            return $this;
        }
        if (!preg_match('/^-?\d+$/', (string)$raw)) {
            $this->fallo($campo, "{$etiqueta} debe ser un número entero.");
            return $this;
        }
        $n = (int)$raw;
        if ($n < $min) {
            $this->fallo($campo, "{$etiqueta} no puede ser menor a {$min}.");
        } elseif ($max !== null && $n > $max) {
            $this->fallo($campo, "{$etiqueta} no puede superar {$max}.");
        }
        return $this;
    }

    public function opcion(string $campo, string $etiqueta, array $permitidas, bool $obligatoria = true): self
    {
        $raw = $_POST[$campo] ?? '';
        if (!is_scalar($raw)) {
            $this->fallo($campo, "Valor no permitido en {$etiqueta}.");
            return $this;
        }
        $v = trim((string)$raw);
        if ($v === '') {
            if ($obligatoria) {
                $this->fallo($campo, "Selecciona {$etiqueta}.");
            }
            return $this;
        }
        if (!in_array($v, array_map('strval', $permitidas), true)) {
            $this->fallo($campo, "Valor no permitido en {$etiqueta}.");
        }
        return $this;
    }

    public function unico(string $tabla, string $columna, string $campo, string $etiqueta, ?string $excluirValor = null, ?string $excluirColumna = null): self
    {
        $v = self::textoPost($campo);
        if ($v === '') {
            return $this;
        }
        if (\App\Models\Model::existeValor($tabla, $columna, $v, $excluirColumna, $excluirValor)) {
            $this->fallo($campo, "Ya existe un registro con ese valor de {$etiqueta}.");
        }
        return $this;
    }

    public function fallo(string $campo, string $msg): void
    {
        $this->errores[$campo][] = $msg;
    }

    public function falloGeneral(string $msg): void
    {
        $this->errores['_general'][] = $msg;
    }

    public function fallido(): bool
    {
        return $this->errores !== [];
    }

    public function errores(): array
    {
        return $this->errores;
    }

    public function mensajes(): array
    {
        $todos = [];
        foreach ($this->errores as $lista) {
            foreach ($lista as $m) {
                $todos[] = $m;
            }
        }
        return $todos;
    }

    public function errorDe(string $campo): string
    {
        return $this->errores[$campo][0] ?? '';
    }

    public static function viejo(string $campo, string $def = ''): string
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            return trim((string)($_POST[$campo] ?? $def));
        }
        return $def;
    }

    private static function textoPost(string $campo, bool $recortar = true): string
    {
        $raw = $_POST[$campo] ?? '';
        if (!is_scalar($raw)) {
            return '';
        }
        return $recortar ? trim((string)$raw) : (string)$raw;
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

final class ErroresController extends Controller
{
    public function noEncontrado(): void
    {
        http_response_code(404);
        $this->vista('errores/404.php');
    }

    public function denegado(): void
    {
        http_response_code(403);
        $this->vista('errores/403.php');
    }

    public function error(?\Throwable $e = null): void
    {
        http_response_code(500);
        if ($e !== null) {
            error_log('[ERROR] ' . $e->getMessage() . ' — ' . $e->getFile() . ':' . $e->getLine());
        }
        $this->vista('errores/500.php');
    }
}

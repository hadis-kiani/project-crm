<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DomainException;
use App\Core\View;

class Controller
{
    protected function view(string $template, array $data = [], bool $layout = true): void
    {
        echo View::render($template, $data, $layout);
    }

    protected function redirect(string $path): void
    {
        redirect_to($path);
    }

    protected function backWithError(string $message, array $input = []): void
    {
        flash('error', $message);
        if ($input) old_input($input);
        $ref = $_SERVER['HTTP_REFERER'] ?? '/';
        // Only redirect to same-host paths
        $path = parse_url((string)$ref, PHP_URL_PATH) ?: '/';
        redirect_to(internal_path($path));
    }

    protected function verifyCsrfOrBack(array $input = []): void
    {
        try {
            Csrf::verifyRequest();
        } catch (DomainException $e) {
            $this->backWithError($e->getMessage(), $input);
        }
    }

    /** Run a closure, converting DomainException to flash+redirect-back. Returns closure result or null. */
    protected function guard(callable $fn, array $inputForOld = [])
    {
        try {
            return $fn();
        } catch (DomainException $e) {
            $this->backWithError($e->getMessage(), $inputForOld);
            return null;
        }
    }

    protected function requireRoles(string ...$roles): array
    {
        return Auth::requireRoles(...$roles);
    }

    protected function actorId(): ?int
    {
        $u = Auth::user();
        return $u ? (int)$u['id'] : null;
    }
}

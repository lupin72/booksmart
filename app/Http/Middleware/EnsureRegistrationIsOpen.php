<?php

namespace App\Http\Middleware;

use App\Identity\Registration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Hides Fortify's registration routes once registration is closed.
 */
class EnsureRegistrationIsOpen
{
    public function __construct(private readonly Registration $registration) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('register', 'register.store') && ! $this->registration->isOpen()) {
            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}

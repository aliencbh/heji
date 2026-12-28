<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false], 200);
        }

        $destination = redirect()
            ->intended(Fortify::redirects('login'))
            ->getTargetUrl();

        return $request->header('X-Inertia') === 'true'
            ? Inertia::location($destination)
            : redirect()->to($destination);
    }
}

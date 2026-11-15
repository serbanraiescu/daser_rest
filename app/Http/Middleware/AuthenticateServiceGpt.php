<?php

namespace App\Http\Middleware;

use App\Modules\Service\Models\ServiceGptCredential;
use App\Modules\Settings\Models\CompanySetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateServiceGpt
{
    public function handle(Request $request, Closure $next, string ...$requiredScopes): Response
    {
        $request->headers->set('Accept', 'application/json');
        $headers = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache'];

        if (! CompanySetting::first()?->enable_service_module) {
            return response()->json(['message' => 'Modulul Service este dezactivat.'], 404, $headers);
        }

        $token = $request->bearerToken();
        $credential = $token ? ServiceGptCredential::where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')->first() : null;

        if (! $credential) {
            return response()->json(['message' => 'Cheie GPT invalidă.'], 401, $headers + ['WWW-Authenticate' => 'Bearer']);
        }

        if (! $requiredScopes || array_diff($requiredScopes, $credential->scopes ?? [])) {
            return response()->json(['message' => 'Cheia GPT nu are permisiunea necesară.'], 403, $headers);
        }

        $request->attributes->set('service_gpt_credential', $credential);
        $response = $next($request);
        $response->headers->add($headers);

        return $response;
    }
}

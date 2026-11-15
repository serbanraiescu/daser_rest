<?php

namespace App\Http\Middleware;

use App\Modules\Service\Models\ServiceGptCredential;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordServiceGptChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = $request->json('request_id');
        abort_unless($request->isJson() && is_string($requestId) && Str::isUuid($requestId), 422, 'Trimite request_id (UUID) în corpul JSON.');
        abort_if($request->query->count() > 0, 422, 'Parametrii modificării se trimit în corpul JSON.');

        $fingerprint = hash('sha256', json_encode([
            $request->method(), $request->path(), $this->canonical($request->json()->all()),
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $next, $requestId, $fingerprint) {
            $authenticated = $request->attributes->get('service_gpt_credential');
            // Serialize retries from this key, including two simultaneous first attempts.
            $credential = ServiceGptCredential::lockForUpdate()->findOrFail($authenticated->id);
            abort_if($credential->revoked_at || $credential->token_hash !== $authenticated->token_hash, 401);
            abort_if($credential->scopes !== $authenticated->scopes, 403, 'Permisiunile s-au schimbat. Reia cererea.');

            $previous = DB::table('service_gpt_changes')
                ->where('credential_id', $credential->id)->where('request_id', $requestId)->first();
            if ($previous) {
                abort_unless(hash_equals($previous->request_hash, $fingerprint), 409, 'Acest request_id aparține unei alte modificări.');
                return response(Crypt::decryptString($previous->response_body), $previous->response_status)
                    ->header('Content-Type', 'application/json');
            }

            $response = $next($request);
            if (! $response->isSuccessful()) {
                throw new HttpResponseException($response);
            }

            DB::table('service_gpt_changes')->insert([
                'credential_id' => $credential->id,
                'request_id' => $requestId,
                'operation' => $request->route()->getName(),
                'request_hash' => $fingerprint,
                'response_status' => $response->getStatusCode(),
                'response_body' => Crypt::encryptString($response->getContent()),
                'change_data' => json_encode($request->attributes->get('gpt_change', []), JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            return $response;
        });
    }

    private function canonical(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->canonical($value);
            }
        }
        return $values;
    }
}

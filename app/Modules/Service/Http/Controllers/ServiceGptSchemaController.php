<?php

namespace App\Modules\Service\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Models\CompanySetting;
use Illuminate\Http\JsonResponse;

class ServiceGptSchemaController extends Controller
{
    public function __invoke(): JsonResponse
    {
        abort_unless(CompanySetting::first()?->enable_service_module, 404);
        $schema = json_decode(file_get_contents(resource_path('gpt/service-openapi.json')), false, flags: JSON_THROW_ON_ERROR);
        $schema->servers = [['url' => url('/api/v1/service/gpt')]];

        return response()->json($schema);
    }
}

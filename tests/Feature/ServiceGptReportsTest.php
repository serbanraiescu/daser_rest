<?php

namespace Tests\Feature;

use App\Modules\Service\Models\ServiceGptCredential;
use App\Modules\Service\Services\ServiceBillingService;
use App\Modules\Settings\Models\CompanySetting;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\ServiceTestCase;

class ServiceGptReportsTest extends ServiceTestCase
{
    private const API = '/api/v1/service/gpt';

    public function test_private_gpt_can_report_each_section_with_the_same_numbers_as_admin_and_n8n(): void
    {
        $token = Str::random(64);
        ServiceGptCredential::create(['name' => 'Rapoarte test', 'token_hash' => hash('sha256', $token), 'scopes' => ['reports.read']]);
        $this->withToken($token);
        $client = $this->customer();
        $billed = $this->accountOrder($client, '45.50');
        app(ServiceBillingService::class)->recordInvoice([$billed->id], [
            'number' => 'GPT-TEST', 'issued_on' => '2026-10-30', 'amount' => '40.00',
        ]);
        $pending = $this->accountOrder($client, '55.00');
        $cash = $this->order();
        $cash->update(['status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash', 'completed_at' => now()]);
        $summary = $this->getJson(self::API.'/reports/monthly?month=2026-10')->assertOk()
            ->assertJsonPath('meta.period', 'monthly')->assertJsonPath('summary.total_orders', 3)
            ->assertJsonPath('summary.total_revenue', 125.5)->assertJsonPath('invoices.count', 1)
            ->assertJsonPath('invoices.amount', 40)->assertJsonPath('uninvoiced.current.amount', 55)
            ->assertJsonMissingPath('orders')->assertJsonMissingPath('invoices.records');
        $day = self::API.'/reports/daily?date=2026-10-30';
        $this->getJson($day)->assertOk()->assertJsonPath('summary', $summary->json('summary'));
        $this->getJson($day.'&section=orders&per_page=1&page=2')->assertOk()
            ->assertJsonPath('current_page', 2)->assertJsonPath('last_page', 3)->assertJsonPath('total', 3)
            ->assertJsonPath('data.0.id', $pending->id)->assertJsonPath('data.0.items.0.line_total', 55);
        $this->getJson($day.'&section=staff')->assertOk()->assertJsonPath('data.0.orders_count', 3);
        $this->getJson($day.'&section=services')->assertOk()->assertJsonPath('data.0.revenue', 226)
            ->assertJsonPath('data.0.unit', 'buc');
        $this->getJson($day.'&section=clients')->assertOk()->assertJsonPath('data.0.id', $client->id)
            ->assertJsonPath('data.0.amount', 55)->assertJsonMissingPath('data.0.phone');
        $this->getJson($day.'&section=invoices')->assertOk()->assertJsonPath('data.0.number', 'GPT-TEST');
        $this->getJson($day.'&section=clients&page=2')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('total', 1);
        $this->getJson($day.'&section=raw')->assertUnprocessable();
        $this->getJson(self::API.'/reports/monthly?date=2026-02-30')->assertUnprocessable();
        $this->getJson(self::API.'/reports/daily?date=2026-02-30')->assertUnprocessable();
    }

    public function test_public_import_schema_exposes_exactly_the_scoped_actions_and_marks_writes_for_confirmation(): void
    {
        $schema = $this->getJson(self::API.'/openapi.json')->assertOk()->json();
        $this->assertSame('3.1.0', $schema['openapi']);
        $this->assertSame(url(self::API), $schema['servers'][0]['url']);
        $operations = [];
        foreach ($schema['paths'] as $path => $methods) {
            foreach ($methods as $verb => $definition) {
                $route = Route::getRoutes()->match(\Illuminate\Http\Request::create(self::API.str_replace(['{category}', '{item}'], '1', $path), strtoupper($verb)));
                $this->assertContains($definition['operationId'], [
                    'listServiceCategories', 'createServiceCategory', 'updateServiceCategory', 'listServiceItems',
                    'createServiceItem', 'updateServiceItem', 'getDailyServiceReport', 'getMonthlyServiceReport',
                ]);
                $scope = str_contains($path, '/reports/') ? 'reports.read' : ($verb === 'get' ? 'catalog.read' : 'catalog.write');
                $this->assertContains(\App\Http\Middleware\AuthenticateServiceGpt::class.':'.$scope, $route->gatherMiddleware());
                if ($verb !== 'get') {
                    $this->assertTrue($definition['x-openai-isConsequential']);
                    $this->assertContains(\App\Http\Middleware\RecordServiceGptChange::class, $route->gatherMiddleware());
                }
                $operations[] = $definition['operationId'];
            }
        }
        $this->assertCount(8, array_unique($operations));
        CompanySetting::first()->update(['enable_service_module' => false]);
        $this->getJson(self::API.'/openapi.json')->assertNotFound();
    }
}

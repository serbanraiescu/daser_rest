<?php

namespace Tests\Feature;

use App\Filament\Pages\ServiceGptSettings;
use App\Models\User;
use App\Modules\Service\Models\ServiceGptCredential;
use App\Modules\Settings\Models\CompanySetting;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\ServiceTestCase;

class ServiceGptSettingsTest extends ServiceTestCase
{
    private const ADMIN = '/admin/service-gpt-settings';
    private const ITEMS = '/api/v1/service/gpt/items';
    private const REPORT = '/api/v1/service/gpt/reports/daily';

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_operator_cannot_manage_credentials_and_disabling_service_revokes_admin_page_access(): void
    {
        $this->get(self::ADMIN)->assertRedirect('/admin/login');
        $this->asServiceOperator()->get(self::ADMIN)->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create());
        $this->get(self::ADMIN)->assertOk()->assertSee('/api/v1/service/gpt/openapi.json');
        $page = Livewire::test(ServiceGptSettings::class)->fillForm(['name' => 'Test', 'scopes' => ['catalog.read']]);
        CompanySetting::first()->update(['enable_service_module' => false]);
        $this->get(self::ADMIN)->assertForbidden();
        $page->call('save')->assertForbidden();
        $this->assertDatabaseCount('service_gpt_credentials', 0);
    }

    public function test_credentials_are_isolated_revocable_and_never_redisplay_the_secret(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        $page = Livewire::test(ServiceGptSettings::class)->assertFormSet(['scopes' => ['catalog.read']]);
        $page->fillForm(['name' => 'Adi', 'scopes' => ['reports.read']])->call('save')->assertHasNoFormErrors();
        $firstToken = $this->issuedToken($page);
        $first = ServiceGptCredential::where('name', 'Adi')->firstOrFail();
        $this->assertSame(hash('sha256', $firstToken), $first->token_hash);
        $this->assertArrayNotHasKey('token_hash', $first->toArray());
        $this->assertEquals($admin->id, $first->created_by);
        $this->get(self::ADMIN)->assertOk()->assertDontSee($firstToken)->assertDontSee($first->token_hash);

        $page->fillForm(['name' => 'Atelier', 'scopes' => ['catalog.write']])->call('save')->assertHasNoFormErrors();
        $secondToken = $this->issuedToken($page);
        $second = ServiceGptCredential::where('name', 'Atelier')->firstOrFail();
        $this->assertEqualsCanonicalizing(['catalog.write', 'catalog.read'], $second->scopes);

        $this->withToken($firstToken)->getJson(self::REPORT)->assertOk();
        $this->withToken($firstToken)->getJson(self::ITEMS)->assertForbidden();
        $this->withToken($secondToken)->getJson(self::ITEMS)->assertOk();
        $this->withToken($secondToken)->getJson(self::REPORT)->assertForbidden();

        $page->call('editCredential', $first->id)
            ->fillForm(['name' => 'Adi', 'scopes' => ['catalog.read']])
            ->call('save')->assertHasNoFormErrors()->assertNotDispatched('service-gpt-key-issued');
        $this->withToken($firstToken)->getJson(self::ITEMS)->assertOk();
        $this->withToken($firstToken)->getJson(self::REPORT)->assertForbidden();

        $page->call('editCredential', $first->id);
        $first->refresh()->update(['scopes' => ['reports.read']]);
        $page->fillForm(['name' => 'Adi nou', 'scopes' => ['catalog.write']])
            ->call('save')->assertHasFormErrors(['scopes']);
        $this->assertSame(['reports.read'], $first->refresh()->scopes);
        $page->call('editCredential', $first->id)->fillForm(['name' => 'Adi', 'scopes' => ['catalog.read']])
            ->call('save')->assertHasNoFormErrors();

        $page->call('rotate', $first->id);
        $replacement = $this->issuedToken($page);
        $this->withToken($firstToken)->getJson(self::ITEMS)->assertUnauthorized();
        $this->withToken($replacement)->getJson(self::ITEMS)->assertOk();
        $page->call('revoke', $first->id);
        $this->assertNull($first->refresh()->token_hash);
        $this->assertNotNull($first->revoked_at);
        $this->withToken($replacement)->getJson(self::ITEMS)->assertUnauthorized();
        $this->withToken($secondToken)->getJson(self::ITEMS)->assertOk();
        CompanySetting::first()->update(['enable_service_module' => false]);
        $this->withToken($secondToken)->getJson(self::ITEMS)->assertNotFound();
    }

    public function test_report_token_and_unknown_scopes_are_rejected(): void
    {
        $n8n = str_repeat('abc', 20);
        config(['service_reporting.api_token' => $n8n]);
        $this->getJson(self::ITEMS)->assertUnauthorized();
        $this->withToken($n8n)->getJson(self::ITEMS)->assertUnauthorized();
        $this->withToken($n8n)->getJson('/api/v1/service/reports/daily')->assertOk();

        $this->actingAs(User::factory()->create());
        Livewire::test(ServiceGptSettings::class)
            ->fillForm(['name' => 'Test', 'scopes' => ['catalog.read', 'orders.write']])
            ->call('save')->assertHasErrors(['data.scopes.1'])
            ->assertNotDispatched('service-gpt-key-issued');
        $this->assertDatabaseCount('service_gpt_credentials', 0);
    }

    public function test_admin_can_read_the_actor_and_price_change_without_exposing_response_body(): void
    {
        $this->actingAs(User::factory()->create());
        $credential = ServiceGptCredential::create(['name' => 'GPT privat', 'scopes' => ['catalog.write']]);
        DB::table('service_gpt_changes')->insert([
            'credential_id' => $credential->id, 'request_id' => Str::uuid()->toString(),
            'operation' => 'api.service.gpt.items.update', 'request_hash' => hash('sha256', 'test request'),
            'response_status' => 200, 'response_body' => 'test-response-marker',
            'change_data' => json_encode(['before' => ['id' => 7, 'price' => 30],
                'after' => ['id' => 7, 'name' => 'Curățat jantă', 'price' => 35]]),
            'created_at' => now(),
        ]);
        $this->get(self::ADMIN)->assertOk()->assertSee('GPT privat')->assertSee('Curățat jantă')
            ->assertSee('Serviciu modificat')->assertSee('30,00 → 35,00 lei')->assertDontSee('test-response-marker');
    }

    private function issuedToken($page): string
    {
        $token = null;
        $page->assertDispatched('service-gpt-key-issued', function ($event, $params) use (&$token) {
            $token = $params['token'];
            return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1;
        });

        return $token;
    }
}

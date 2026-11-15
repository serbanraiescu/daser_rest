<?php

namespace Tests\Feature;

use App\Modules\Service\Models\ServiceCategory;
use App\Modules\Service\Models\ServiceGptCredential;
use App\Modules\Service\Models\ServiceItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\ServiceTestCase;

class ServiceGptCatalogTest extends ServiceTestCase
{
    private const API = '/api/v1/service/gpt';

    private function signIn(array $scopes = ['catalog.read', 'catalog.write']): void
    {
        $token = Str::random(64);
        ServiceGptCredential::create([
            'name' => 'Test catalog', 'token_hash' => hash('sha256', $token), 'scopes' => $scopes,
        ]);
        $this->withToken($token);
    }

    public function test_only_permitted_catalog_operations_are_available_and_name_search_is_literal(): void
    {
        $this->signIn(['catalog.read']);
        $carpets = ServiceCategory::where('slug', 'spalatorie-covoare')->firstOrFail();
        $archived = $carpets->items()->create(['name' => 'Spălat 50%_special', 'price' => 3, 'unit' => 'm²', 'is_active' => false]);
        $url = self::API.'/items?'.http_build_query(['service_category_id' => $carpets->id, 'q' => '%_', 'is_active' => 'false']);
        $this->getJson($url)->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $archived->id)->assertJsonPath('data.0.category_name', 'Covoare');
        $this->getJson(self::API.'/items?service_category_id='.$carpets->id.'&is_active=true&per_page=2&page=2')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('total', 4)->assertJsonPath('current_page', 2);
        $this->getJson(self::API.'/categories?q=Covoare')->assertOk()->assertJsonPath('data.0.parent_id', $carpets->parent_id);
        $this->getJson(self::API.'/items?per_page=101')->assertUnprocessable();
        $this->postJson(self::API.'/items', ['request_id' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_item_repricing_preserves_recorded_orders_and_rejects_a_stale_second_editor(): void
    {
        $this->signIn();
        $order = $this->accountOrder();
        $snapshot = $order->items()->first();
        $item = $snapshot->serviceItem;
        $initial = $this->getJson(self::API.'/items?q=Montaj%20test')->assertOk()->json('data.0');
        $url = self::API.'/items/'.$item->id;
        $request = [
            'request_id' => (string) Str::uuid(), 'expected_version' => $initial['version'], 'price' => '144.99',
        ];
        $saved = $this->patchJson($url, $request)->assertOk()->assertJsonPath('data.price', 144.99)->json('data');
        $this->assertNotSame($initial['version'], $saved['version']);
        $this->patchJson($url, $request)->assertOk()->assertJsonPath('data.version', $saved['version']);
        $log = json_decode(DB::table('service_gpt_changes')->where('request_id', $request['request_id'])->value('change_data'), true);
        $this->assertEquals($initial['price'], $log['before']['price']);
        $this->assertEquals(144.99, $log['after']['price']);

        $this->signIn();
        $this->patchJson($url, ['request_id' => (string) Str::uuid(), 'expected_version' => $initial['version'], 'price' => 150])
            ->assertConflict();
        $this->assertDatabaseHas('service_items', ['id' => $item->id, 'price' => 144.99]);
        $this->assertDatabaseHas('service_order_items', [
            'id' => $snapshot->id, 'unit_price' => 125.50, 'line_total' => 125.50,
        ]);
    }

    public function test_create_move_and_archive_an_item_and_keep_the_former_receipt(): void
    {
        $this->signIn();
        $root = ServiceCategory::where('slug', 'spalatorie')->firstOrFail();
        $category = $root->children()->firstOrFail();
        $input = ['request_id' => (string) Str::uuid(), 'service_category_id' => $category->id,
            'name' => 'Covor nou', 'unit' => 'm²', 'price' => '4.01'];
        $item = $this->postJson(self::API.'/items', $input)->assertCreated()->json('data');
        $this->postJson(self::API.'/items', $input)->assertCreated()->assertJsonPath('data.id', $item['id']);
        $this->assertSame(1, ServiceItem::where('name', $input['name'])->count());

        $stored = $this->asServiceOperator()->postJson('/service/orders', [
            'items' => [['service_item_id' => $item['id'], 'quantity' => 2.5]],
        ])->assertOk()->assertJsonPath('order.total', 10.03)->json('order.id');
        $url = self::API.'/items/'.$item['id'];
        $moved = $this->patchJson($url, ['request_id' => (string) Str::uuid(), 'expected_version' => $item['version'],
            'service_category_id' => $root->id])->assertOk()
            ->assertJsonPath('data.category_name', $root->name)->json('data');
        $this->get('/service')->assertOk()->assertSee('Servicii generale');
        $this->patchJson($url, ['request_id' => (string) Str::uuid(), 'expected_version' => $moved['version'], 'is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson(self::API.'/items?q=Covor%20nou&is_active=true')->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseHas('service_order_items', ['service_order_id' => $stored, 'service_item_id' => $item['id'], 'line_total' => 10.03]);
    }

    public function test_categories_enforce_two_levels_and_unique_slugs_and_keep_children_on_deactivation(): void
    {
        $this->signIn();
        $url = self::API.'/categories';
        $root = $this->postJson($url, ['name' => 'Categorie test', 'request_id' => (string) Str::uuid()])->assertCreated()
            ->assertJsonPath('data.slug', 'categorie-test')->json('data');
        $this->postJson($url, ['name' => 'Categorie test', 'request_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $child = $this->postJson($url, ['name' => 'Subcategorie test', 'parent_id' => $root['id'], 'request_id' => (string) Str::uuid()])
            ->assertCreated()->json('data');
        $this->postJson($url, ['name' => 'Prea adânc', 'parent_id' => $child['id'], 'request_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        foreach ([$root['id'], $child['id'], ServiceCategory::where('slug', 'spalatorie')->firstOrFail()->id] as $invalidParent) {
            $this->patchJson($url.'/'.$root['id'], ['request_id' => (string) Str::uuid(), 'expected_version' => $root['version'],
                'parent_id' => $invalidParent])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        }
        $this->patchJson($url.'/'.$root['id'], ['request_id' => (string) Str::uuid(), 'expected_version' => $root['version'],
            'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('service_categories', ['id' => $child['id'], 'parent_id' => $root['id'], 'is_active' => true]);
    }

    public function test_invalid_money_units_and_unexpected_fields_are_rejected_without_writing(): void
    {
        $this->signIn();
        $item = ServiceItem::where('name', 'Covoare MP 5')->firstOrFail();
        $version = $this->getJson(self::API.'/items?q=Covoare%20MP%205&per_page=1')->assertOk()->json('data.0.version');
        foreach ([['price' => '0.001'], ['price' => -1], ['price' => '100000000'], ['unit' => str_repeat('a', 256)],
            ['service_category_id' => 999999], ['service_order_id' => 7], []] as $change) {
            $this->patchJson(self::API.'/items/'.$item->id, ['request_id' => (string) Str::uuid(), 'expected_version' => $version] + $change)
                ->assertUnprocessable();
        }
        $this->assertDatabaseHas('service_items', ['id' => $item->id, 'price' => 5, 'unit' => 'm²']);
        $this->assertDatabaseCount('service_gpt_changes', 0);
    }

    public function test_a_request_id_cannot_apply_a_different_change_even_if_the_new_version_matches(): void
    {
        config(['app.debug' => true]);
        $this->signIn();
        $payload = ['name' => 'Categorie unică', 'request_id' => (string) Str::uuid()];
        $url = self::API.'/categories';
        $created = $this->postJson($url, $payload)->assertCreated()->json('data');
        $this->postJson($url, array_reverse($payload))->assertCreated()->assertJsonPath('data.id', $created['id']);
        $this->patchJson($url.'/'.$created['id'], [
            'name' => 'Alt nume', 'request_id' => $payload['request_id'], 'expected_version' => $created['version'],
        ])->assertConflict()->assertJsonMissingPath('trace')->assertJsonMissingPath('file');
        $this->assertDatabaseHas('service_categories', ['id' => $created['id'], 'name' => 'Categorie unică']);
        $this->assertDatabaseCount('service_gpt_changes', 1);
    }
}

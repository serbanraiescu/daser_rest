<?php

namespace Tests\Feature;

use App\Modules\Licensing\Http\Middleware\CheckLicenseStatus;
use App\Modules\Menu\Models\Allergen;
use App\Modules\Menu\Models\Menu;
use App\Modules\Menu\Models\Product;
use App\Modules\Settings\Models\CompanySetting;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicAllergenInformationTest extends TestCase
{
    use RefreshDatabase;

    private CompanySetting $settings;

    protected function beforeRefreshingDatabase(): void
    {
        // Always isolate migrations and fixtures from the configured restaurant database.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(CheckLicenseStatus::class);

        $this->settings = CompanySetting::create([
            'site_name' => 'Restaurant test alergeni',
            'currency' => 'RON',
            'default_language' => 'ro',
            'enable_ordering' => false,
            'enable_allergens' => true,
            'public_menu_layout' => 'app_cards',
            'about_content' => 'Bucătărie pregătită cu grijă.',
        ]);
        $menu = Menu::create(['name' => 'Meniul zilei', 'is_active' => true]);
        $category = $menu->categories()->create(['name' => 'Preparate', 'is_active' => true]);
        $product = $category->products()->create([
            'name' => 'Paste cu brânză',
            'description' => 'Paste proaspete cu sos cremos.',
            'price' => 42,
            'is_active' => true,
            'is_available' => true,
        ]);
        $allergen = Allergen::create(['name' => 'Lapte de vacă', 'is_active' => true]);
        $product->allergenRelations()->attach($allergen);
        $category->products()->create([
            'name' => 'Limonadă proaspătă',
            'description' => 'Lămâie, apă și mentă.',
            'price' => 18,
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    public static function layouts(): array
    {
        return [
            'listă clasică' => ['classic_list'],
            'grilă cu imagini' => ['image_grid'],
            'carduri' => ['app_cards'],
        ];
    }

    #[DataProvider('layouts')]
    public function test_every_product_links_to_allergen_information_in_each_layout(string $layout): void
    {
        $this->settings->update(['public_menu_layout' => $layout]);

        $response = $this->get('/menu')->assertOk()
            ->assertSeeText('Meniul zilei')
            ->assertSeeText('Paste proaspete cu sos cremos.')
            ->assertSeeText('Lapte de vacă')
            ->assertSeeText('42.00')
            ->assertSeeText('18.00');

        $this->assertProductInformationLinks($response);
        $this->assertFooterInformationLink($response);
    }

    #[DataProvider('layouts')]
    public function test_disabling_product_allergens_keeps_the_general_information_accessible(string $layout): void
    {
        $this->settings->update(['public_menu_layout' => $layout, 'enable_allergens' => false]);

        $response = $this->get('/menu')->assertOk()
            ->assertSeeText('Paste cu brânză')
            ->assertSeeText('Limonadă proaspătă')
            ->assertDontSeeText('Lapte de vacă')
            ->assertSeeText('INFORMAȚII PRIVIND ALERGENII');

        $this->assertProductInformationLinks($response);
        $this->assertFooterInformationLink($response);
    }

    public function test_fallback_page_contains_the_requested_romanian_notice_even_with_another_language_selected(): void
    {
        $response = $this->get('/alergeni?lang=en')->assertOk()
            ->assertSeeText('INFORMAȚII PRIVIND ALERGENII')
            ->assertSeeText('Stimați clienți,')
            ->assertSeeText('Conform Regulamentului (UE) nr. 1169/2011, vă informăm că produsele comercializate de unitatea noastră pot conține următorii alergeni:')
            ->assertSeeText('Pentru informații despre alergenii specifici fiecărui preparat, vă rugăm să solicitați detalii personalului nostru înainte de plasarea comenzii.')
            ->assertSeeText('Alergenii prezenți în fiecare produs sunt evidențiați în lista ingredientelor disponibilă la cerere.');

        $categories = $this->xpath($response)->query('//main//ol/li');
        $this->assertSame([
            'Cereale care conțin gluten (grâu, secară, orz, ovăz)',
            'Crustacee',
            'Ouă',
            'Pește',
            'Arahide',
            'Soia',
            'Lapte și produse derivate (inclusiv lactoză)',
            'Fructe cu coajă lemnoasă (nuci, migdale, alune, caju, fistic etc.)',
            'Țelină',
            'Muștar',
            'Semințe de susan',
            'Dioxid de sulf și sulfiți',
            'Lupin',
            'Moluște',
        ], array_map(fn ($category) => trim($category->textContent), iterator_to_array($categories)));
    }

    public function test_translated_products_retain_access_to_the_romanian_notice(): void
    {
        Product::where('name', 'Paste cu brânză')->firstOrFail()->translations()->create([
            'locale' => 'en', 'name' => 'Cheese pasta', 'description' => 'Fresh pasta with cheese sauce.',
        ]);

        $response = $this->get('/menu?lang=en')->assertOk()
            ->assertSeeText('Cheese pasta')
            ->assertSeeText('Fresh pasta with cheese sauce.')
            ->assertSeeText('INFORMAȚII PRIVIND ALERGENII');

        $this->assertProductInformationLinks($response, ['Cheese pasta', 'Limonadă proaspătă']);
    }

    public function test_general_information_is_available_from_other_public_pages(): void
    {
        foreach (['/', '/despre-noi'] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertFooterInformationLink($response);
        }
    }

    private function assertProductInformationLinks(TestResponse $response, array $names = ['Paste cu brânză', 'Limonadă proaspătă']): void
    {
        $xpath = $this->xpath($response);
        $url = route('allergens');
        foreach ($names as $name) {
            // Locate the product by its heading; another card's link must not satisfy this check.
            $cards = $xpath->query("//h3[normalize-space(.) = '{$name}']/ancestor::*[count(.//h3) = 1 and .//a[@href = '{$url}']][1]");
            $this->assertSame(1, $cards->length, "Lipsește accesul la informarea despre alergeni pentru {$name}.");
            $links = $xpath->query(".//a[@href = '{$url}']", $cards->item(0));
            $this->assertStringContainsString('alergen', mb_strtolower($links->item(0)->textContent));
        }
    }

    private function assertFooterInformationLink(TestResponse $response): void
    {
        $links = $this->xpath($response)->query("//footer//a[@href = '".route('allergens')."']");
        $this->assertSame(1, $links->length);
        $this->assertStringContainsString('alergen', mb_strtolower($links->item(0)->textContent));
    }

    private function xpath(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($document);
    }
}

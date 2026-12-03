<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Property;
use App\Services\Advisor\ContentGuard;
use App\Services\Viewing\ContactLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ThaiAndTaiwanLocaleTest extends TestCase
{
    use RefreshDatabase;

    private Agency $agency;

    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.local_llm' => ['base_url' => 'http://llm.test', 'api_key' => 'test-key', 'model' => 'test-model']]);

        $this->agency = Agency::create([
            'name' => 'Demo', 'slug' => 'demo', 'public_status' => 'published', 'default_locale' => 'id',
            'city' => 'Tangerang', 'country' => 'Indonesia', 'currency' => 'IDR', 'whatsapp' => '6281234567890', 'email' => 'hi@demo.test',
        ]);
        $this->property = $this->agency->properties()->create([
            'name' => 'Garden House', 'slug' => 'garden-house', 'price' => 1_850_000_000, 'is_active' => true, 'units_available' => 1,
            'listing_type' => 'sale', 'property_type' => 'house', 'bedrooms' => 3, 'bathrooms' => 2,
            'translations' => ['th' => ['name' => 'บ้านการ์เด้น'], 'zh' => ['name' => '花園透天厝']],
        ]);
        $this->agency->knowledgeItems()->create([
            'category' => 'neighbourhood', 'title' => 'Park', 'body' => 'Green.', 'is_active' => true,
            'translations' => ['th' => ['title' => 'สวนสาธารณะ', 'body' => 'ร่มรื่น'], 'zh' => ['title' => '公園', 'body' => '綠意盎然']],
        ]);
    }

    public function test_every_page_renders_in_thai_and_taiwan_chinese_with_the_right_html_lang(): void
    {
        $paths = ['/demo', '/demo/listings', '/demo/listings/garden-house', '/demo/area', '/demo/guide', '/demo/agents', '/demo/viewing'];

        foreach ($paths as $path) {
            $this->get("{$path}?lang=th")->assertOk()->assertSee('<html lang="th">', false);
            $this->get("{$path}?lang=zh")->assertOk()->assertSee('<html lang="zh-TW">', false);
        }

        $this->get('/?lang=th')->assertOk()->assertSee('<html lang="th">', false)->assertSee(__('site.opening.headline', [], 'th'));
        $this->get('/?lang=zh')->assertOk()->assertSee('<html lang="zh-TW">', false)->assertSee(__('site.opening.headline', [], 'zh'));
    }

    public function test_admin_translations_are_shown_and_prices_are_identical_in_every_language(): void
    {
        $this->get('/demo/listings?lang=th')->assertSee('บ้านการ์เด้น');
        $this->get('/demo/listings?lang=zh')->assertSee('花園透天厝');
        $this->get('/demo/area?lang=th')->assertSee('สวนสาธารณะ');
        $this->get('/demo/area?lang=zh')->assertSee('公園');

        // One currency per agency: the amount is the same number in all five languages.
        foreach (['id', 'en', 'ja', 'th', 'zh'] as $lang) {
            $this->get("/demo/listings/garden-house?lang={$lang}")->assertOk()->assertSee('IDR 1.850.000.000', false);
        }
    }

    public function test_the_language_switcher_lists_all_five_languages(): void
    {
        $this->get('/demo/listings?lang=en')->assertOk()
            ->assertSee('?lang=th', false)->assertSee('?lang=zh', false)
            ->assertSee('ภาษาไทย')->assertSee('繁體中文');
        $this->get('/?lang=en')->assertOk()->assertSee('ภาษาไทย')->assertSee('繁體中文');
    }

    public function test_th_and_zh_language_files_mirror_the_english_keys_and_placeholders(): void
    {
        foreach (['site', 'admin'] as $file) {
            $english = Arr::dot(require lang_path("en/{$file}.php"));

            foreach (['th', 'zh'] as $locale) {
                $other = Arr::dot(require lang_path("{$locale}/{$file}.php"));

                $this->assertEqualsCanonicalizing(array_keys($english), array_keys($other), "{$locale}/{$file} keys");

                foreach ($english as $key => $text) {
                    preg_match_all('/:[a-z_]+/', (string) $text, $en);
                    preg_match_all('/:[a-z_]+/', (string) $other[$key], $translated);
                    $this->assertEqualsCanonicalizing($en[0], $translated[0], "{$locale}/{$file}.{$key} placeholders");
                }
            }
        }
    }

    public function test_numbers_in_the_copy_are_the_same_in_every_language(): void
    {
        $english = Arr::dot(require lang_path('en/site.php'));

        foreach (['th', 'zh'] as $locale) {
            $other = Arr::dot(require lang_path("{$locale}/site.php"));

            foreach ($english as $key => $text) {
                // Chinese counts in 萬/億 (2.5 billion = 25億): the amount is the same, only the unit grouping differs.
                // The same goes for 三房 (3 bedrooms) and 全天候 (24/7), which are spoken as words, not digits.
                if (preg_match('/[萬億]/u', (string) $other[$key]) || ($locale === 'zh' && $key === 'advisor.subtitle')) {
                    continue;
                }

                $numbers = fn (string $value) => collect(preg_match_all('/\d+(?:[.,]\d+)?/', $value, $m) ? $m[0] : [])->sort()->values()->all();

                // Every figure in the English copy must appear unchanged in the translation.
                $this->assertSame([], array_values(array_diff($numbers((string) $text), $numbers((string) $other[$key]))), "{$locale} site.{$key} numbers");
            }
        }
    }

    public function test_the_ai_replies_in_the_language_the_visitor_writes_in(): void
    {
        $guard = new ContentGuard;

        $this->assertSame('th', $guard->detectLocale('มีสระว่ายน้ำไหมคะ', 'en'));
        $this->assertSame('zh', $guard->detectLocale('請問社區有游泳池嗎', 'en'));
        $this->assertSame('zh', $guard->detectLocale('請問有哪些選擇？請告訴我名稱。', 'en'), 'Taiwanese text ending in 。 is not Japanese.');
        $this->assertSame('ja', $guard->detectLocale('部屋はありますか。', 'en'));
        $this->assertSame('ja', $guard->detectLocale('プールはありますか', 'en'));
        $this->assertStringContainsString('ขออภัย', $guard->refusal('th'));
        $this->assertStringContainsString('很抱歉', $guard->refusal('zh'));
    }

    public function test_conversations_start_in_thai_and_taiwan_chinese_and_the_prompt_names_the_language(): void
    {
        $this->postJson('/demo/advisor/start', ['locale' => 'th'])->assertOk()->assertJsonPath('locale', 'th');
        $token = $this->postJson('/demo/advisor/start', ['locale' => 'zh'])->assertOk()->assertJsonPath('locale', 'zh')->json('visitor_token');

        Http::fake(['llm.test/*' => Http::response(['choices' => [['message' => ['content' => '您好'], 'finish_reason' => 'stop']]])]);

        $this->postJson('/demo/advisor/message', ['visitor_token' => $token, 'message' => '你好'])->assertOk();

        Http::assertSent(function ($request) {
            $system = $request['messages'][0]['content'];
            $messages = $request['messages'];
            $last = $messages[array_key_last($messages)]['content'];

            return str_contains($system, 'Traditional Chinese for Taiwan') && str_contains($last, 'Traditional Chinese for Taiwan (繁體中文)');
        });
    }

    public function test_the_error_message_follows_the_language(): void
    {
        $this->assertStringContainsString('ติดต่อ', __('site.advisor.error', [], 'th'));
        $this->assertStringContainsString('房仲', __('site.advisor.error', [], 'zh'));
    }

    public function test_viewing_validation_messages_are_thai_and_taiwan_chinese(): void
    {
        foreach (['th', 'zh'] as $locale) {
            $this->postJson('/demo/viewing/slots', ['locale' => $locale, 'property_slug' => 'unknown', 'date' => '2027-03-05'])
                ->assertStatus(422)
                ->assertJsonPath('errors.property_slug.0', __('site.viewing.errors.property_unknown', [], $locale));
        }
    }

    public function test_viewing_and_agent_hand_over_links_are_localised(): void
    {
        $links = app(ContactLinks::class);

        $this->assertStringContainsString(rawurlencode('您好，我想與房仲聯繫。'), $links->forAgent($this->agency, 'zh')['whatsapp_url']);
        $this->assertStringContainsString(rawurlencode('สวัสดีค่ะ ดิฉันต้องการพูดคุยกับเอเจนต์อสังหาริมทรัพย์'), $links->forAgent($this->agency, 'th')['whatsapp_url']);

        $viewing = $this->agency->viewings()->create([
            'reference' => 'SV-1', 'property_id' => $this->property->id, 'visitor_name' => 'Ann', 'contact_type' => 'whatsapp',
            'visitor_phone' => '0812', 'payment_plan' => 'mortgage', 'viewing_date' => '2027-03-05', 'viewing_time' => '10:00', 'party_size' => 2,
        ]);

        $zh = $links->forViewing($this->agency, $viewing, 'zh')['whatsapp_url'];
        $this->assertStringContainsString(rawurlencode('日期: 2027年3月5日'), $zh);
        $this->assertStringContainsString(rawurlencode('房貸（KPR）'), $zh);
        $this->assertStringContainsString(rawurlencode('花園透天厝'), $zh);
    }
}

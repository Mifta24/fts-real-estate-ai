<?php

namespace Tests\Feature;

use App\Models\Agency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoiceTest extends TestCase
{
    use RefreshDatabase;

    private function enableTts(array $overrides = []): void
    {
        config(['services.tts' => array_merge([
            'enabled' => true, 'base_url' => 'http://tts.test/v1', 'api_key' => 'k', 'model' => 'gpt-4o-mini-tts',
            'voice' => 'nova', 'max_chars' => 600, 'daily_limit' => 400,
        ], $overrides)]);
        Storage::fake('local');
        Cache::flush();
    }

    private function token(string $locale = 'en'): string
    {
        config(['services.local_llm' => ['base_url' => 'http://llm.test', 'api_key' => 'k', 'model' => 'm']]);
        Agency::create(['name' => 'Demo', 'slug' => 'demo', 'public_status' => 'published', 'city' => 'Tangerang', 'country' => 'Indonesia', 'default_locale' => 'en']);

        return $this->postJson('/demo/advisor/start', ['locale' => $locale])->assertOk()->json('visitor_token');
    }

    public function test_chat_has_mic_voice_and_call_buttons_and_the_page_says_whether_cloud_voice_is_on(): void
    {
        $this->token();
        config(['services.tts.enabled' => false]);
        $this->get('/demo?lang=en')->assertSee('data-advisor-mic', false)->assertSee('data-advisor-voice', false)->assertSee('data-advisor-call', false)->assertSee('data-tts-enabled="0"', false);

        config(['services.tts.enabled' => true, 'services.tts.api_key' => 'k']);
        $this->get('/demo?lang=en')->assertSee('data-tts-enabled="1"', false);
    }

    public function test_voice_labels_exist_in_every_language(): void
    {
        $this->token();
        $needles = [
            'id' => ['Bicara dengan advisor', 'Bacakan balasan advisor', 'Panggilan selesai.'],
            'en' => ['Speak to the advisor', 'Read the advisor', 'Call ended.'],
            'ja' => ['アドバイザーに話しかける', '音声で読み上げる', '通話を終了しました。'],
            'th' => ['พูดกับรูมิ', 'ให้รูมิอ่านคำตอบออกเสียง', 'จบการสนทนาแล้ว'],
            'zh' => ['對 Rumi 說話', '用語音朗讀 Rumi 的回覆', '通話已結束。'],
        ];

        foreach ($needles as $lang => $list) {
            $response = $this->get("/demo?lang={$lang}")->assertOk();
            foreach ($list as $needle) {
                // The labels travel in a JSON block, so non-ASCII text is \u-escaped there.
                $escaped = substr((string) json_encode($needle), 1, -1);
                $this->assertTrue(str_contains($response->getContent(), $needle) || str_contains($response->getContent(), $escaped), "{$lang}: {$needle}");
            }
        }
    }

    public function test_every_page_has_the_header_mic_and_voice_navigation_hooks_in_all_five_languages(): void
    {
        $this->token();
        $labels = ['en' => 'Voice navigation', 'id' => 'Navigasi suara', 'ja' => '音声ナビ', 'th' => 'นำทางด้วยเสียง', 'zh' => '語音導覽'];

        foreach ($labels as $lang => $label) {
            $response = $this->get("/demo?lang={$lang}")->assertOk()->assertSee('data-nav-mic', false)->assertSee($label);

            foreach (['home', 'listings', 'area', 'info', 'agents', 'viewing'] as $key) {
                $response->assertSee('data-menu-key="'.$key.'"', false);
            }
        }

        foreach (['listings', 'area', 'guide', 'agents', 'viewing'] as $path) {
            $this->get("/demo/{$path}?lang=th")->assertOk()->assertSee('data-nav-mic', false)->assertSee('data-menu-key="listings"', false);
        }
    }

    public function test_the_header_mic_and_the_call_button_are_hidden_until_the_browser_proves_support(): void
    {
        $this->token();
        $html = $this->get('/demo?lang=zh')->getContent();

        $this->assertMatchesRegularExpression('/<button[^>]*data-nav-mic[^>]*\shidden/', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*data-advisor-call[^>]*\shidden/', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*data-advisor-voice[^>]*\shidden/', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*data-advisor-mic[^>]*\shidden/', $html);
    }

    public function test_narrator_speaks_with_a_device_voice_tag_for_each_language(): void
    {
        $this->token();

        foreach (['id' => 'id-ID', 'en' => 'en-US', 'ja' => 'ja-JP', 'th' => 'th-TH', 'zh' => 'zh-TW'] as $lang => $tag) {
            $this->get("/demo/agents?lang={$lang}")->assertOk()->assertSee('data-lang="'.$tag.'"', false);
        }
    }

    public function test_the_voice_scripts_are_part_of_the_bundle(): void
    {
        foreach (['voice', 'voice-nav', 'nav-mic'] as $file) {
            $this->assertFileExists(resource_path("js/{$file}.js"));
        }

        $entry = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString("import './nav-mic';", $entry);
    }

    public function test_cloud_voice_is_not_available_while_it_is_off(): void
    {
        $this->enableTts(['enabled' => false]);
        $token = $this->token();
        Http::fake();

        $this->postJson('/demo/advisor/speech', ['visitor_token' => $token, 'text' => 'Hello'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_it_returns_mp3_strips_markdown_and_caches_the_audio(): void
    {
        $this->enableTts();
        $token = $this->token();
        Http::fake(['tts.test/*' => Http::response('MP3DATA', 200)]);

        $payload = ['visitor_token' => $token, 'text' => 'Hello **dear visitor**, see [the house](https://example.com/x) https://example.com/y', 'locale' => 'th'];
        $first = $this->postJson('/demo/advisor/speech', $payload)->assertOk();
        $this->assertSame('audio/mpeg', $first->headers->get('Content-Type'));
        $this->assertSame('MP3DATA', $first->getContent());
        $this->postJson('/demo/advisor/speech', $payload)->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'http://tts.test/v1/audio/speech'
                && $request['input'] === 'Hello dear visitor, see the house'
                && $request['voice'] === 'nova'
                && str_contains($request['instructions'], 'Thai')
                && str_contains($request['instructions'], 'property advisor');
        });
    }

    public function test_it_needs_a_real_conversation_of_a_published_agency(): void
    {
        $this->enableTts();
        $this->token();
        Agency::create(['name' => 'Draft', 'slug' => 'draft']);
        Http::fake();

        $this->postJson('/demo/advisor/speech', ['visitor_token' => (string) Str::uuid(), 'text' => 'Hi'])->assertStatus(422);
        $this->postJson('/demo/advisor/speech', ['text' => 'Hi'])->assertStatus(422);
        $this->postJson('/draft/advisor/speech', ['visitor_token' => (string) Str::uuid(), 'text' => 'Hi'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_long_text_is_cut_at_a_sentence_and_the_daily_cap_stops_new_audio(): void
    {
        $this->enableTts(['max_chars' => 60, 'daily_limit' => 1]);
        $token = $this->token();
        Http::fake(['tts.test/*' => Http::response('MP3', 200)]);

        $text = 'This is the first sentence of the answer. This second sentence is much longer and will be cut away.';
        $this->postJson('/demo/advisor/speech', ['visitor_token' => $token, 'text' => $text])->assertOk();
        Http::assertSent(fn (Request $r) => $r['input'] === 'This is the first sentence of the answer.');

        $this->postJson('/demo/advisor/speech', ['visitor_token' => $token, 'text' => 'Another reply today.'])->assertStatus(429);
        Http::assertSentCount(1);
    }

    public function test_a_provider_failure_is_a_502_so_the_page_falls_back_to_the_device_voice(): void
    {
        $this->enableTts();
        $token = $this->token();
        Http::fake(['tts.test/*' => Http::response('nope', 500)]);

        $this->postJson('/demo/advisor/speech', ['visitor_token' => $token, 'text' => 'Hello'])->assertStatus(502);
    }

    public function test_the_example_env_ships_cloud_voice_off_with_an_empty_key(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^TTS_ENABLED=false$/m', $env);
        $this->assertMatchesRegularExpression('/^TTS_API_KEY=$/m', $env);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Agency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdvisorPortraitTest extends TestCase
{
    use RefreshDatabase;

    public function test_showroom_pages_give_the_advisor_avatars_rumis_portrait_with_a_cache_busting_version(): void
    {
        Agency::create(['name' => 'Demo', 'slug' => 'demo', 'public_status' => 'published']);
        $version = filemtime(public_path('images/advisor/rumi-avatar.webp'));

        $response = $this->get('/demo')->assertOk();

        $response->assertSee('has-advisor-photo', false);
        $response->assertSee("images/advisor/rumi-avatar.webp?v={$version}", false);
        // The letter stays in the markup as the accessible fallback when the image cannot load.
        $response->assertSee('<span class="advisor-avatar" aria-hidden="true">R</span>', false);
    }

    public function test_the_portrait_file_is_a_square_image(): void
    {
        [$width, $height] = getimagesize(public_path('images/advisor/rumi-avatar.webp'));

        $this->assertSame($width, $height);
        $this->assertGreaterThanOrEqual(256, $width);
    }
}

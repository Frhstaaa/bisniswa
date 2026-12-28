<?php

namespace Tests\Feature;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DocumentationPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_docs_page_renders_inertia_documentation_component(): void
    {
        Plan::create([
            'name' => 'Starter Lite',
            'slug' => 'starter-lite',
            'price_monthly' => 99000,
            'price_annually' => 990000,
            'limits' => [
                'max_devices' => 1,
                'monthly_message_quota' => 5000,
            ],
            'features' => [
                'auto_reply' => true,
            ],
            'is_active' => true,
        ]);

        $response = $this->get('/docs');

        $response->assertOk()
            ->assertDontSee('admin@kirimwa.pro')
            ->assertDontSee('/admin/login')
            ->assertDontSee('X-Internal-Secret')
            ->assertDontSee('setup.php')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/Documentation')
                ->has('plans', 1)
                ->has('stats')
            );
    }

    public function test_doc_alias_redirects_permanently_to_docs(): void
    {
        $response = $this->get('/doc');

        $response->assertRedirect('/docs');
        $response->assertStatus(301);
    }

    public function test_sitemap_includes_docs_url(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk()
            ->assertSee('/docs', false);
    }
}

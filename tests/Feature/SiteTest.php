<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_open(): void
    {
        $this->seed(\Database\Seeders\OfficeSeeder::class);

        foreach (['', 'about', 'services', 'solutions', 'industries', 'insights', 'contact', 'sitemap.xml'] as $page) {
            $this->get("/{$page}")->assertOk();
        }
    }

    public function test_bots_are_ignored_and_the_form_is_limited(): void
    {
        $this->seed(\Database\Seeders\OfficeSeeder::class);
        $form = ['name' => 'A', 'email' => 'a@example.com', 'message' => 'Hi'];
        $this->post('/contact', [...$form, 'website' => 'http://spam'])->assertSessionHasNoErrors();
        $this->assertSame(0, Lead::count());
        $this->post('/contact', $form);
        $this->post('/contact', $form);
        $this->post('/contact', $form)->assertTooManyRequests();
        $this->assertSame(2, Lead::count());
    }

    public function test_drafts_stay_private(): void
    {
        $post = Post::create(['user_id' => User::factory()->create()->id, 'title' => 'Draft', 'slug' => 'draft', 'body' => 'x']);
        $this->get('/insights/draft')->assertNotFound();
        $post->update(['published_at' => now()->subMinute()]);
        $this->get('/insights/draft')->assertOk();
    }
}

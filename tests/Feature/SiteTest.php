<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\PortfolioProject;
use App\Models\Post;
use App\Models\User;
use App\Models\Vacancy;
use Database\Seeders\OfficeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_open(): void
    {
        $this->seed(OfficeSeeder::class);

        foreach (['', 'about', 'services', 'solutions', 'industries', 'insights', 'technologies', 'projects', 'careers', 'contact', 'sitemap.xml'] as $page) {
            $this->get("/{$page}")->assertOk();
        }
    }

    public function test_bots_are_ignored_and_the_form_is_limited(): void
    {
        $this->seed(OfficeSeeder::class);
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

    public function test_job_adverts_appear_until_they_close(): void
    {
        $this->seed(OfficeSeeder::class);
        $hr = User::factory()->create()->assignRole('HR');
        $advert = ['title' => 'Web Developer', 'location' => 'Dar es Salaam', 'type' => 'full_time', 'body' => 'Build things', 'closes_on' => today()->toDateString()];
        $this->actingAs($hr)->post('/office/vacancies', $advert)->assertSessionHasNoErrors();
        $vacancy = Vacancy::sole();
        $listed = fn (int $count) => $this->get('/careers')->assertInertia(fn ($page) => $page->has('vacancies', $count));

        $listed(0);
        $this->get('/careers/web-developer')->assertNotFound();
        $this->put("/office/vacancies/{$vacancy->id}", [...$advert, 'published' => true])->assertSessionHasNoErrors();
        $listed(1);

        $this->travel(1)->days();
        $listed(0);
        $this->get('/careers/web-developer')->assertInertia(fn ($page) => $page->where('vacancy.open', false));
    }

    public function test_portfolio_projects_and_their_pictures(): void
    {
        Storage::fake('public');
        $this->seed(OfficeSeeder::class);
        $manager = User::factory()->create()->assignRole('Manager');
        $picture = fn () => UploadedFile::fake()->image('shot.png', 40, 30);
        $data = ['title' => 'School Wallet', 'summary' => 'Payments', 'technologies' => 'Java, React,, Java'];
        $this->actingAs($manager)->post('/office/portfolio', [...$data, 'published' => true, 'image' => $picture()])->assertSessionHasNoErrors();
        $project = PortfolioProject::sole();
        $first = $project->image;
        $this->assertSame(['Java', 'React'], $project->technologies);
        $this->post('/office/portfolio', [...$data, 'color' => '#ffffff'])->assertSessionHasErrors('color');
        Storage::disk('public')->assertExists($first);
        $this->get('/')->assertInertia(fn ($page) => $page->has('projects', 1));
        $this->get('/projects/school-wallet')->assertOk();

        $this->put("/office/portfolio/{$project->id}", [...$data, 'published' => true])->assertSessionHasNoErrors();
        $this->assertSame($first, $project->refresh()->image);
        $this->post("/office/portfolio/{$project->id}", [...$data, '_method' => 'put', 'published' => false, 'image' => $picture()])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first)->assertExists($project->refresh()->image);
        $this->get('/projects/school-wallet')->assertNotFound();

        $this->post('/office/portfolio', [...$data, 'image' => UploadedFile::fake()->create('x.svg', 3, 'image/svg+xml')])->assertSessionHasErrors('image');
        $this->delete("/office/portfolio/{$project->id}");
        Storage::disk('public')->assertMissing($project->image);
    }
}

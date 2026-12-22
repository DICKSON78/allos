<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('office/posts', ['posts' => Post::with('author:id,name')->latest('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $base = Str::slug($data['title']) ?: 'post';
        $slug = $base;

        for ($n = 2; Post::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        Post::create([...$data, 'slug' => $slug, 'user_id' => $request->user()->id]);

        return $this->done('Article saved.');
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $post->update($this->validated($request, $post));

        return $this->done('Article saved.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->delete();

        return $this->done('Article deleted.');
    }

    private function validated(Request $request, ?Post $post = null): array
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:255'], 'excerpt' => ['nullable', 'string', 'max:300'], 'body' => ['required', 'string', 'max:100000'], 'published' => ['boolean']]);

        return [
            'title' => $data['title'], 'excerpt' => $data['excerpt'] ?? null, 'body' => $data['body'],
            'published_at' => ($data['published'] ?? false) ? ($post?->published_at ?? now()) : null,
        ];
    }
}

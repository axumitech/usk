<?php

namespace App\Modules\Blog\Application\Services;

use App\Modules\Blog\Application\DTO\CreatePostData;
use App\Modules\Blog\Domain\Entities\Post;
use App\Modules\Blog\Domain\Repositories\PostRepository;
use App\Modules\Blog\Domain\ValueObjects\ImageSet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class CreatePostService
{
    public function __construct(private PostRepository $posts) {}

    public function handle(CreatePostData $data): Post
    {
        $slug = $this->uniqueSlug($data->title);

        $post = new Post(
            id: null,
            uuid: (string) Str::uuid(),
            categoryId: $data->categoryId,
            authorId: $data->authorId,
            title: $data->title,
            slug: $slug,
            excerpt: $data->excerpt,
            content: $data->content,
            images: new ImageSet($data->mainImage1, $data->mainImage2, $data->gallery),
            readTime: $data->readTime,
            gradient: $data->gradient,
            featured: $data->featured,
            views: 0,
            likes: 0,
            commentsCount: 0,
            status: $data->status,
            publishedAt: $data->publishedAt,
            videoUrl: $data->videoUrl,
        );

        // Deux publications simultanées du même titre : la seconde prend simplement le suffixe suivant.
        return retry(3, fn () => $this->posts->save($post), 0, function ($exception) use ($post, $data) {
            $post->slug = $this->uniqueSlug($data->title);

            return $exception instanceof UniqueConstraintViolationException;
        });
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'actualite';
        for ($slug = $base, $suffix = 2; $this->posts->findBySlug($slug); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}

<?php

namespace App\Http\Resources\Article;

use App\Http\Resources\ArticleCategory\ArticleCategoryResource;
use App\Http\Resources\Media\FileResource;
use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An article as the public sees it: enough for a card. With withContent() also the SEO data,
 * sections and PDF, for its page.
 *
 * @mixin Article
 */
class PublishedArticleResource extends JsonResource
{
    /** @var array<string, mixed> */
    private array $content = [];

    /**
     * Not a constructor argument: collection() passes each item's key as the second one.
     *
     * @param  array<string, mixed>  $content  From SectionResolver::resolve().
     */
    public function withContent(array $content): static
    {
        $this->content = $content;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'slug' => $this->slug,
            'category' => $this->category === null ? null : new ArticleCategoryResource($this->category),
            'tags' => $this->tags,
            'author_name' => $this->author_name,
            'title' => $this->publishedVersion->title,
            'summary' => $this->publishedVersion->summary,
            'cover_image' => $this->publishedVersion->coverImage === null ? null : new FileResource($this->publishedVersion->coverImage),
            ...$this->content,
            'published_at' => $this->published_at,
            'updated_at' => $this->publishedVersion->published_at,
        ];
    }
}

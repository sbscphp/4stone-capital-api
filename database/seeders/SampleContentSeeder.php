<?php

namespace Database\Seeders;

use App\Enums\ContentStatusEnum;
use App\Enums\MediaKindEnum;
use App\Enums\PermissionEnum;
use App\Models\Admin;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Contracts\Publishable;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use App\Models\SectionType;
use App\Models\SiteBlock;
use App\Services\Article\ArticleService;
use App\Services\Content\ContentVersionService;
use App\Services\Content\PublicContentCache;
use App\Services\Content\SectionValidator;
use App\Services\Page\PageService;
use App\Services\SectionType\SectionTypeService;
use App\Services\SiteBlock\SiteBlockService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * A small working website for the frontend to build against: section types, four pages, articles,
 * and a filled-in header, footer and site settings, all live. Every text is a placeholder.
 *
 * Safe to run again: it adds what is missing and leaves what exists as it is. Never runs in
 * production.
 */
class SampleContentSeeder extends Seeder
{
    /** Cloudinary's public demo picture, cropped. */
    private const IMAGE = 'https://res.cloudinary.com/demo/image/upload/c_fill,w_1600,h_900/sample.jpg';

    public function __construct(
        private readonly SectionTypeService $sectionTypeService,
        private readonly PageService $pageService,
        private readonly ArticleService $articleService,
        private readonly SiteBlockService $siteBlockService,
        private readonly ContentVersionService $contentVersionService,
        private readonly SectionValidator $sectionValidator,
        private readonly PublicContentCache $publicContentCache,
    ) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Sample content is not for production.');

            return;
        }

        $author = Admin::query()->activeWithPermission(PermissionEnum::CONTENT_PUBLISH)->oldest('id')->first();

        if ($author === null) {
            $this->command?->error('Sample content needs an active admin who may publish content. Create one first.');

            return;
        }

        foreach ($this->sectionTypes() as $sectionType) {
            if (SectionType::query()->where('key', $sectionType['key'])->doesntExist()) {
                $this->sectionTypeService->create($author, $sectionType);
            }
        }

        $image = $this->image($author);

        foreach ($this->articles($image) as $article) {
            $this->add(Article::class, $article, fn (): Article => $this->articleService->create($author, $article));
        }

        // Home comes last, because it links to the others.
        foreach (['contact', 'about', 'research', 'home'] as $slug) {
            $page = ['slug' => $slug, ...$this->page($slug, $image)];
            $this->add(Page::class, $page, fn (): Page => $this->pageService->create($author, $page));
        }

        foreach ($this->siteBlocks($image) as $slug => $sections) {
            $this->fill($author, $slug, $sections);
        }

        // Runs without model events under db:seed, which would otherwise do this.
        $this->publicContentCache->flush();
    }

    /**
     * @param  class-string<Model&Publishable>  $model
     * @param  array<string, mixed>  $data
     * @param  Closure(): (Model&Publishable)  $create
     */
    private function add(string $model, array $data, Closure $create): void
    {
        if ($model::query()->where('slug', $data['slug'])->doesntExist() && $this->isValid($data['slug'], $data['sections'])) {
            $this->publish($create());
        }
    }

    /**
     * Only a block nobody has worked on yet.
     *
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function fill(Admin $author, string $slug, array $sections): void
    {
        $block = SiteBlock::query()->where('slug', $slug)->with('versions')->first();
        $isUntouched = $block !== null && $block->versions->count() === 1 && $block->versions->first()->status === ContentStatusEnum::DRAFT && $block->versions->first()->sections === [];

        if ($isUntouched && $this->isValid($slug, $sections)) {
            $this->publish($this->siteBlockService->update($author, $block, ['sections' => $sections]));
        }
    }

    /**
     * A section type that already existed may have other fields than the sample content expects.
     *
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function isValid(string $slug, array $sections): bool
    {
        try {
            $this->sectionValidator->validate($sections, true);

            return true;
        } catch (ValidationException $exception) {
            $this->command?->warn("Skipped the sample content \"{$slug}\": {$exception->getMessage()}");

            return false;
        }
    }

    /**
     * As if its publish date had come. That needs no second person and sends no emails.
     */
    private function publish(Model&Publishable $content): void
    {
        $content->workingVersion()->firstOrFail()->update(['status' => ContentStatusEnum::SCHEDULED, 'publish_at' => now()]);
        $this->contentVersionService->publishDue();
    }

    private function image(Admin $author): string
    {
        return Media::query()->library()->where('url', self::IMAGE)->value('uuid')
            ?? tap(new Media([
                'is_public' => true,
                'kind' => MediaKindEnum::IMAGE,
                'title' => 'Sample image',
                'alt_text' => 'Sample image',
                // Not a file in our own storage, so deleting this deletes nothing there.
                'retrieval_id' => 'sample-content/placeholder',
                'url' => self::IMAGE,
                'mime_type' => 'image/jpeg',
                'size' => 0,
                'width' => 1600,
                'height' => 900,
            ]), fn (Media $media) => $media->uploader()->associate($author)->save())->uuid;
    }

    /**
     * @return array<int, array{key: string, name: string, description: string, fields: array<int, array<string, mixed>>}>
     */
    private function sectionTypes(): array
    {
        $heading = ['key' => 'heading', 'type' => 'text', 'label' => 'Heading', 'max' => 150];
        $text = ['key' => 'text', 'type' => 'text', 'label' => 'Text', 'is_multiline' => true, 'max' => 500];
        $image = ['key' => 'image', 'type' => 'media', 'label' => 'Image', 'kinds' => ['image']];

        return [
            ['key' => 'hero', 'name' => 'Hero', 'description' => 'The large banner at the top of a page.', 'fields' => [
                [...$heading, 'is_required' => true], $text, $image,
                ['key' => 'buttons', 'type' => 'repeater', 'label' => 'Buttons', 'max_items' => 2, 'fields' => [
                    ['key' => 'link', 'type' => 'link', 'label' => 'Link', 'is_required' => true],
                ]],
            ]],
            ['key' => 'text_block', 'name' => 'Text', 'description' => 'Formatted text, e.g. the body of an article.', 'fields' => [
                $heading,
                ['key' => 'body', 'type' => 'rich_text', 'label' => 'Text', 'is_required' => true],
            ]],
            ['key' => 'cards', 'name' => 'Cards', 'description' => 'A row of short items, each with an optional image and link.', 'fields' => [
                $heading,
                ['key' => 'items', 'type' => 'repeater', 'label' => 'Cards', 'is_required' => true, 'min_items' => 1, 'max_items' => 12, 'fields' => [
                    ['key' => 'title', 'type' => 'text', 'label' => 'Title', 'max' => 100, 'is_required' => true], $text, $image,
                    ['key' => 'link', 'type' => 'link', 'label' => 'Link'],
                ]],
            ]],
            ['key' => 'faq', 'name' => 'Questions and answers', 'description' => 'Questions that open to show the answer.', 'fields' => [
                $heading,
                ['key' => 'items', 'type' => 'repeater', 'label' => 'Questions', 'is_required' => true, 'min_items' => 1, 'fields' => [
                    ['key' => 'question', 'type' => 'text', 'label' => 'Question', 'max' => 255, 'is_required' => true],
                    ['key' => 'answer', 'type' => 'rich_text', 'label' => 'Answer', 'is_required' => true],
                ]],
            ]],
            ['key' => 'featured_products', 'name' => 'Featured products', 'description' => 'Products picked by hand.', 'fields' => [
                $heading,
                ['key' => 'products', 'type' => 'reference', 'label' => 'Products', 'reference_types' => ['product'], 'is_multiple' => true, 'max_items' => 6],
            ]],
            ['key' => 'latest_articles', 'name' => 'Latest articles', 'description' => 'The website loads the newest articles itself, from one category or all.', 'fields' => [
                $heading,
                ['key' => 'category', 'type' => 'article_category', 'label' => 'Category', 'help' => 'Leave empty for all categories.'],
                ['key' => 'count', 'type' => 'number', 'label' => 'How many', 'min' => 1, 'max' => 24, 'is_required' => true],
            ]],
            ['key' => 'calculator', 'name' => 'Calculator', 'description' => 'One of the investment calculators.', 'fields' => [
                $heading,
                ['key' => 'calculator', 'type' => 'select', 'label' => 'Calculator', 'is_required' => true, 'choices' => [
                    ['value' => 'investment_projection', 'label' => 'Investment projection'],
                    ['value' => 'amortization', 'label' => 'Loan repayment'],
                ]],
            ]],
            ['key' => 'contact_form', 'name' => 'Contact form', 'description' => 'Shows the contact form here.', 'fields' => [$heading, $text]],
            ['key' => 'waitlist_form', 'name' => 'Waitlist form', 'description' => 'Lets visitors join the waitlist of a product that is not open yet.', 'fields' => [
                $heading, $text,
                ['key' => 'product', 'type' => 'reference', 'label' => 'Product', 'reference_types' => ['product'], 'is_required' => true],
            ]],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function articles(string $image): array
    {
        $categories = ArticleCategory::query()->orderBy('position')->orderBy('id')->pluck('uuid');

        return $categories->isEmpty() ? [] : collect([
            'Sample article: how a mutual fund works',
            'Sample article: understanding risk',
            'Sample article: starting an investment plan',
        ])->map(fn (string $title, int $index): array => [
            'slug' => str($title)->slug()->toString(),
            'category_id' => $categories[$index % $categories->count()],
            'author_name' => 'Sample Author',
            'tags' => ['sample'],
            'published_at' => now()->subDays($index)->toIso8601String(),
            'title' => $title,
            'summary' => 'A placeholder summary that shows how long a real one might be.',
            'cover_image_id' => $image,
            'sections' => [
                $this->section('text_block', ['body' => '<p>This is placeholder text for an article.</p><h2>A subheading</h2><p>Another paragraph, with a list:</p><ul><li>First point</li><li>Second point</li></ul>']),
            ],
        ])->all();
    }

    /**
     * @return array{title: string, summary: string, sections: array<int, array<string, mixed>>}
     */
    private function page(string $slug, string $image): array
    {
        return match ($slug) {
            'home' => [
                'title' => 'Home',
                'summary' => 'Sample home page.',
                'sections' => [
                    $this->section('hero', [
                        'heading' => 'Sample heading for the home page',
                        'text' => 'One or two sentences that introduce the company.',
                        'image' => $image,
                        'buttons' => [['link' => $this->linkTo('about', 'About us')], ['link' => $this->linkTo('contact', 'Contact us')]],
                    ]),
                    $this->section('cards', ['heading' => 'Why invest with us', 'items' => [
                        ['title' => 'First reason', 'text' => 'Placeholder text for the first reason.'],
                        ['title' => 'Second reason', 'text' => 'Placeholder text for the second reason.'],
                        ['title' => 'Third reason', 'text' => 'Placeholder text for the third reason.'],
                    ]]),
                    $this->section('featured_products', ['heading' => 'Our products', 'products' => $this->products()]),
                    ...$this->waitlist(),
                    $this->section('calculator', ['heading' => 'See how your money could grow', 'calculator' => 'investment_projection']),
                    $this->section('latest_articles', ['heading' => 'Latest research', 'count' => 3]),
                ],
            ],
            'about' => [
                'title' => 'About us',
                'summary' => 'Sample about page.',
                'sections' => [
                    $this->section('hero', ['heading' => 'About us', 'image' => $image]),
                    $this->section('text_block', ['heading' => 'Our story', 'body' => '<p>Placeholder text about the company.</p>']),
                    $this->section('faq', ['heading' => 'Common questions', 'items' => [
                        ['question' => 'A sample question?', 'answer' => '<p>A sample answer.</p>'],
                        ['question' => 'Another sample question?', 'answer' => '<p>Another sample answer.</p>'],
                    ]]),
                ],
            ],
            'research' => [
                'title' => 'Research',
                'summary' => 'Sample research page.',
                'sections' => [
                    $this->section('hero', ['heading' => 'Research and insights']),
                    $this->section('latest_articles', ['count' => 12]),
                ],
            ],
            'contact' => [
                'title' => 'Contact',
                'summary' => 'Sample contact page.',
                'sections' => [
                    $this->section('contact_form', ['heading' => 'Contact us', 'text' => 'Send us a message and we will get back to you.']),
                ],
            ],
        };
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function siteBlocks(string $image): array
    {
        $links = collect(['about' => 'About us', 'research' => 'Research', 'contact' => 'Contact'])
            ->map(fn (string $label, string $slug): array => ['link' => $this->linkTo($slug, $label)])->values()->all();
        $contact = $this->section('contact_details', ['email' => 'hello@example.com', 'phone' => '+234 000 000 0000', 'address' => 'Sample address, Lagos']);

        return [
            'header' => [$this->section('branding', ['logo' => $image]), $this->section('menu', ['items' => $links])],
            'footer' => [
                $this->section('menu', ['heading' => 'Company', 'items' => $links]),
                $contact,
                $this->section('social_links', ['links' => [['platform' => 'LinkedIn', 'link' => ['label' => 'LinkedIn', 'url' => 'https://www.linkedin.com']]]]),
                $this->section('branding', ['legal_text' => '<p>Placeholder for the legal text.</p>']),
            ],
            'site-settings' => [$contact],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, data: array<string, mixed>}
     */
    private function section(string $type, array $data): array
    {
        return ['type' => $type, 'data' => $data];
    }

    /**
     * @return array{label: string, reference: array{type: string, id: string}}|array{label: string, url: string}
     */
    private function linkTo(string $slug, string $label): array
    {
        $uuid = Page::query()->where('slug', $slug)->value('uuid');

        return $uuid === null ? ['label' => $label, 'url' => "/{$slug}"] : ['label' => $label, 'reference' => ['type' => 'page', 'id' => $uuid]];
    }

    /**
     * @return array<int, array{type: string, id: string}>
     */
    private function products(): array
    {
        return Product::query()->whereNotNull('published_version_id')->orderBy('position')->limit(3)->pluck('uuid')
            ->map(fn (string $uuid): array => ['type' => 'product', 'id' => $uuid])->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function waitlist(): array
    {
        $product = Product::query()->whereNotNull('published_version_id')->orderBy('position')->get()->first(fn (Product $product): bool => $product->isWaitlistOpen());

        return $product === null ? [] : [
            $this->section('waitlist_form', ['heading' => 'Be the first to know', 'text' => 'Leave your details and we will tell you when this product opens.', 'product' => ['type' => 'product', 'id' => $product->uuid]]),
        ];
    }
}

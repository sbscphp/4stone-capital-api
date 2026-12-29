<?php

namespace Database\Seeders;

use App\Enums\ContentStatusEnum;
use App\Models\SectionType;
use App\Models\SiteBlock;
use Illuminate\Database\Seeder;

/**
 * A starting point for the parts every website has: section types for a menu, contact details,
 * social links and footer text, and empty drafts of the blocks that use them. Staff fill these in
 * and publish them.
 *
 * Safe to run on every deploy: it does nothing once there has been any block, so what staff change
 * or delete stays that way.
 */
class SiteBlocksSeeder extends Seeder
{
    public function run(): void
    {
        if (SiteBlock::withTrashed()->exists()) {
            return;
        }

        foreach ($this->sectionTypes() as $sectionType) {
            SectionType::query()->firstOrCreate(['key' => $sectionType['key']], $sectionType);
        }

        foreach (['header' => 'Header', 'footer' => 'Footer', 'site-settings' => 'Site settings'] as $slug => $title) {
            SiteBlock::query()->create(['slug' => $slug])->versions()->create([
                'number' => 1,
                'title' => $title,
                'sections' => [],
                'contributor_ids' => [],
                'status' => ContentStatusEnum::DRAFT,
            ]);
        }
    }

    /**
     * @return array<int, array{key: string, name: string, description: string, fields: array<int, array<string, mixed>>}>
     */
    private function sectionTypes(): array
    {
        return [
            [
                'key' => 'menu',
                'name' => 'Menu',
                'description' => 'Links, each with an optional submenu.',
                'fields' => [
                    $this->field('heading', 'text', 'Heading', ['is_multiline' => false, 'max' => 100]),
                    $this->field('items', 'repeater', 'Items', ['fields' => [
                        $this->field('link', 'link', 'Link', isRequired: true),
                        $this->field('children', 'repeater', 'Submenu', ['fields' => [
                            $this->field('link', 'link', 'Link', isRequired: true),
                        ]]),
                    ]], isRequired: true),
                ],
            ],
            [
                'key' => 'contact_details',
                'name' => 'Contact details',
                'description' => 'How to reach the company.',
                'fields' => [
                    $this->field('email', 'text', 'Email', ['is_multiline' => false, 'max' => 255]),
                    $this->field('phone', 'text', 'Phone', ['is_multiline' => false, 'max' => 50]),
                    $this->field('address', 'text', 'Address', ['is_multiline' => true, 'max' => 500]),
                    $this->field('opening_hours', 'text', 'Opening hours', ['is_multiline' => true, 'max' => 500]),
                ],
            ],
            [
                'key' => 'social_links',
                'name' => 'Social links',
                'description' => 'Profiles on social networks.',
                'fields' => [
                    $this->field('links', 'repeater', 'Links', ['fields' => [
                        $this->field('platform', 'text', 'Platform', ['is_multiline' => false, 'max' => 50], isRequired: true),
                        $this->field('link', 'link', 'Link', isRequired: true),
                    ]], isRequired: true),
                ],
            ],
            [
                'key' => 'branding',
                'name' => 'Branding',
                'description' => 'Logo, and the legal text in the footer.',
                'fields' => [
                    $this->field('logo', 'media', 'Logo', ['kinds' => ['image'], 'is_multiple' => false]),
                    $this->field('logo_dark', 'media', 'Logo for dark backgrounds', ['kinds' => ['image'], 'is_multiple' => false]),
                    $this->field('legal_text', 'rich_text', 'Legal text'),
                ],
            ],
        ];
    }

    /**
     * In the exact shape SectionTypeService stores.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function field(string $key, string $type, string $label, array $settings = [], bool $isRequired = false): array
    {
        return ['key' => $key, 'type' => $type, 'label' => $label, 'help' => null, 'is_required' => $isRequired, ...$settings];
    }
}

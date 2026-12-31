<?php

namespace Database\Factories;

use App\Enums\MediaKindEnum;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A public image in the library.
 *
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->slug(3);

        return [
            'uploader_type' => (new Admin)->getMorphClass(),
            'uploader_id' => Admin::factory(),
            'is_public' => true,
            'kind' => MediaKindEnum::IMAGE,
            'title' => $name,
            'alt_text' => fake()->sentence(),
            'retrieval_id' => "content/{$name}",
            'url' => "https://res.cloudinary.com/demo/image/upload/content/{$name}.jpg",
            'mime_type' => 'image/jpeg',
            'size' => 20480,
            'width' => 1200,
            'height' => 800,
        ];
    }

    /**
     * A document only its uploader, and staff who view KYC, may open.
     */
    public function privateOf(Admin|Customer $uploader): static
    {
        return $this->document()->for($uploader, 'uploader')->state(fn (): array => ['is_public' => false, 'url' => null]);
    }

    public function document(): static
    {
        return $this->state(fn (): array => ['kind' => MediaKindEnum::DOCUMENT, 'mime_type' => 'application/pdf', 'width' => null, 'height' => null]);
    }
}

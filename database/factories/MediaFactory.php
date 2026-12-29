<?php

namespace Database\Factories;

use App\Enums\MediaKindEnum;
use App\Enums\MediaPurposeEnum;
use App\Models\Customer;
use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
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
            'purpose' => MediaPurposeEnum::CONTENT,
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
     * An onboarding document of this customer.
     */
    public function onboarding(Customer $customer): static
    {
        return $this->document()->for($customer, 'uploader')->state(fn (): array => ['purpose' => MediaPurposeEnum::ONBOARDING_DOCUMENT, 'url' => null]);
    }

    public function document(): static
    {
        return $this->state(fn (): array => ['kind' => MediaKindEnum::DOCUMENT, 'mime_type' => 'application/pdf', 'width' => null, 'height' => null]);
    }
}

<?php

namespace Database\Factories;

use App\Models\SectionType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A section with one required heading, unless given other fields.
 *
 * @extends Factory<SectionType>
 */
class SectionTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->regexify('[a-z]{10}'),
            'name' => fake()->words(2, true),
            'fields' => [['key' => 'heading', 'type' => 'text', 'label' => 'Heading', 'help' => null, 'is_required' => true, 'is_multiline' => false]],
        ];
    }
}

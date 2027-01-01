<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CollectionItem;
use App\Models\Play;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Play>
 */
class PlayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'collection_item_id' => CollectionItem::factory(),
            'idempotency_key' => fake()->unique()->uuid(),
            'played_at' => now(),
        ];
    }
}

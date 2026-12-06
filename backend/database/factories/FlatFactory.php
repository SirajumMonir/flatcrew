<?php

namespace Database\Factories;

use App\Models\Flat;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Flat>
 */
class FlatFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Flat ' . fake()->city(),
            'flat_code' => Flat::generateUniqueCode(),
        ];
    }
}


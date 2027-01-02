<?php

namespace Database\Factories\Master;

use App\Models\Master\IncomeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IncomeCategory>
 */
class IncomeCategoryFactory extends Factory
{
    protected $model = IncomeCategory::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('IC-#####'),
            'name' => 'Pendapatan ' . $this->faker->word(),
            'status' => 'active',
        ];
    }
}

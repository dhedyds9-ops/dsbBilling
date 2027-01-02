<?php

namespace Database\Factories\Master;

use App\Models\Master\ExpenseCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExpenseCategory>
 */
class ExpenseCategoryFactory extends Factory
{
    protected $model = ExpenseCategory::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('EC-#####'),
            'name' => 'Beban ' . $this->faker->word(),
            'status' => 'active',
            'affects_revenue_sharing' => false,
        ];
    }
}

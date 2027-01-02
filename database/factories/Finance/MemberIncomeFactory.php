<?php

namespace Database\Factories\Finance;

use App\Models\Finance\MemberIncome;
use App\Models\Master\IncomeCategory;
use App\Models\Master\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemberIncome>
 */
class MemberIncomeFactory extends Factory
{
    protected $model = MemberIncome::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('MI-#####'),
            'date' => now()->toDateString(),
            'period' => now()->format('Y-m'),
            'member_id' => Member::factory(),
            'income_category_id' => IncomeCategory::factory(),
            'amount' => $this->faker->numberBetween(100000, 5000000),
            'status' => 'draft',
        ];
    }
}

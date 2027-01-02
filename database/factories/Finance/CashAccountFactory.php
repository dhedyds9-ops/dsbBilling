<?php

namespace Database\Factories\Finance;

use App\Models\Finance\CashAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashAccount>
 */
class CashAccountFactory extends Factory
{
    protected $model = CashAccount::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('CA-#####'),
            'name' => 'Kas ' . $this->faker->word(),
            'type' => 'cash',
            'balance' => 0,
            'status' => 'active',
        ];
    }
}

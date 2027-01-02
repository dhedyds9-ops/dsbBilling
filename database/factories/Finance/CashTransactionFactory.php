<?php

namespace Database\Factories\Finance;

use App\Models\Finance\CashAccount;
use App\Models\Finance\CashTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashTransaction>
 */
class CashTransactionFactory extends Factory
{
    protected $model = CashTransaction::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('CT-#####'),
            'date' => now()->toDateString(),
            'type' => 'expense',
            'cash_account_id' => CashAccount::factory(),
            'amount' => $this->faker->numberBetween(10000, 1000000),
            'status' => 'draft',
        ];
    }
}

<?php

namespace Database\Factories\Master;

use App\Models\Master\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    protected $model = Member::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numerify('MEM-####'),
            'name' => $this->faker->name(),
            'phone' => $this->faker->unique()->numerify('08##########'),
            'email' => $this->faker->unique()->safeEmail(),
            'status' => 'active',
            'address' => $this->faker->address(),
        ];
    }
}

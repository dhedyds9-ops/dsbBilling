<?php

namespace Database\Seeders;

use App\Services\ACS\AcsParameterMapResolver;
use Illuminate\Database\Seeder;

class AcsParameterConfigSeeder extends Seeder
{
    public function run(): void
    {
        AcsParameterMapResolver::seedDefaultProfiles();
    }
}

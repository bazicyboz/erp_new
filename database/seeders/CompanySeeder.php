<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\NumberSeries;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        Company::current();

        foreach (config('erp.number_series') as $type => $cfg) {
            NumberSeries::firstOrCreate(['document_type' => $type], [
                'label' => $cfg['label'],
                'prefix' => $cfg['prefix'],
                'include_year' => $cfg['include_year'] ?? true,
                'padding' => $cfg['padding'] ?? 5,
                'next_number' => 1,
            ]);
        }
    }
}

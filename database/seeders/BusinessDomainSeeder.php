<?php

namespace Database\Seeders;

use App\Models\BusinessDomain;
use Illuminate\Database\Seeder;

class BusinessDomainSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'pharmacy' => 'Pharmacy',
            'diagnostic-center' => 'Diagnostic Center',
            'maternity-clinic' => 'Maternity Clinic',
            'general-clinic' => 'General Clinic',
            'hospital' => 'Hospital',
            'enterprise' => 'Enterprise',
        ] as $slug => $name) {
            BusinessDomain::query()->updateOrCreate(['slug' => $slug], ['name' => $name]);
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branches = [
            [
                'name' => 'Valencia',
                'address' => 'C.C Brisas del Valle, Nivel Terrazas, Remanso, San Diego, Valencia.',
                'phone' => '04126274276',
            ],
            [
                'name' => 'Maracay',
                'address' => 'C.C Las Americas, Nivel Feria, Av. Las Delicias, Maracay.',
                'phone' => '04126274276',
            ],
            [
                'name' => 'Caracas - Catia',
                'address' => '2da Avenida, Cruce con Calle Ecuador, Catia, Caracas.',
                'phone' => '04126274276',
            ],
            [
                'name' => 'Caracas - La Florida',
                'address' => 'Av. Los Jardines, Diagonal a Residencias Florida Suites, La Florida, Caracas.',
                'phone' => '04126274276',
            ],
            [
                'name' => 'Barquisimeto',
                'address' => 'C.C Sambil, Nivel Terrazas, Barquisimeto.',
                'phone' => '04126274276',
            ],
        ];

        foreach ($branches as $branch) {
            Branch::updateOrCreate(
                ['name' => $branch['name']],
                $branch
            );
        }
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        \App\Models\User::factory(1)->create();
        $this->call(TipousuarioSeeder::class);
        $this->call(GrupomenuSeeder::class);
        $this->call(OpcionmenuSeeder::class);
        $this->call(AccesoSeeder::class);
        $this->call(PermisoSeeder::class);
    }
}

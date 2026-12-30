<?php

namespace Database\Seeders;

use App\Models\Province;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * استان‌ها و شهرستان‌ها را از database/data/iran.php وارد می‌کند.
     * فقط موارد جاافتاده اضافه می‌شوند؛ تغییرها و حذف‌های انجام‌شده در پنل مدیریت دست نمی‌خورند
     * (مگر این‌که موردی حذف شده باشد که با اجرای دوباره برمی‌گردد).
     */
    public function run(): void
    {
        $data = require database_path('data/iran.php');

        foreach ($data['provinces'] as $name => $cities) {
            $province = Province::firstOrCreate(['name' => $name]);
            $existing = $province->cities()->pluck('name')->all();

            $province->cities()->createMany(
                array_map(fn ($city) => ['name' => $city], array_values(array_diff($cities, $existing)))
            );
        }
    }
}

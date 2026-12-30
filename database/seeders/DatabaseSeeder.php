<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * داده‌ی نمونه برای محیط توسعه. حساب‌های زیر فقط آزمایشی‌اند
     * و قبل از انتشار باید حذف یا رمزشان عوض شود.
     */
    public function run(): void
    {
        $admin = User::firstOrNew(['email' => 'admin@shop.test']);
        $admin->fill(['name' => 'مدیر فروشگاه', 'password' => 'password']);
        $admin->is_admin = true;
        $admin->save();

        User::firstOrCreate(
            ['email' => 'user@shop.test'],
            ['name' => 'مشتری نمونه', 'password' => 'password']
        );

        $catalog = [
            ['موبایل', 'mobile', [
                ['گوشی هوشمند مدل آلفا', 18500000, 12, 'نمایشگر ۶٫۵ اینچ، حافظه ۱۲۸ گیگابایت و باتری ۵۰۰۰ میلی‌آمپرساعت.'],
                ['گوشی هوشمند مدل بتا', 32900000, 5, 'دوربین سه‌گانه و شارژ سریع ۶۷ وات.'],
                ['قاب محافظ سیلیکونی', 180000, 80, 'قاب نرم و مقاوم در برابر ضربه.'],
            ]],
            ['لپ‌تاپ', 'laptop', [
                ['لپ‌تاپ ۱۵ اینچ اداری', 41500000, 7, 'پردازنده هشت‌هسته‌ای، رم ۱۶ گیگابایت و حافظه SSD.'],
                ['لپ‌تاپ ۱۴ اینچ سبک', 56000000, 3, 'وزن ۱٫۲ کیلوگرم با باتری تمام‌روز.'],
                ['کوله لپ‌تاپ', 950000, 40, 'ضدآب با محفظه‌ی ضربه‌گیر.'],
            ]],
            ['لوازم جانبی', 'accessories', [
                ['هدفون بی‌سیم', 2400000, 25, 'حذف نویز فعال و ۳۰ ساعت شارژدهی.'],
                ['ماوس بی‌سیم', 620000, 60, 'طراحی ارگونومیک و بی‌صدا.'],
                ['کیبورد مکانیکی', 3100000, 15, 'سوییچ قهوه‌ای با نور پس‌زمینه.'],
                ['پاوربانک ۲۰۰۰۰', 1350000, 0, 'دو خروجی با شارژ سریع.'],
            ]],
            ['خانه و آشپزخانه', 'home', [
                ['قهوه‌ساز خانگی', 7800000, 9, 'مخزن ۱٫۵ لیتری با تایمر.'],
                ['کتری برقی', 1250000, 30, 'بدنه‌ی استیل با قطع‌کن خودکار.'],
            ]],
        ];

        foreach ($catalog as [$name, $slug, $products]) {
            $category = Category::firstOrCreate(['slug' => $slug], ['name' => $name]);

            foreach ($products as $i => [$productName, $price, $stock, $description]) {
                Product::firstOrCreate(
                    ['slug' => $slug.'-'.($i + 1)],
                    [
                        'category_id' => $category->id,
                        'name' => $productName,
                        'price' => $price,
                        'stock' => $stock,
                        'description' => $description,
                    ]
                );
            }
        }
    }
}

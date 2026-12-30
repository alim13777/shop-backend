<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * شناسه‌ی ورود کاربر از ایمیل به شماره موبایل تغییر می‌کند.
     */
    public function up(): void
    {
        // حساب‌های آزمایشی قبلی شماره‌ی مشخص می‌گیرند؛ بقیه‌ی کاربرانِ بدون شماره
        // یک شماره‌ی موقت یکتا می‌گیرند تا ستون بتواند اجباری و یکتا شود.
        DB::table('users')->where('email', 'admin@shop.test')->update(['phone' => '09120000001']);
        DB::table('users')->where('email', 'user@shop.test')->update(['phone' => '09120000002']);

        $seen = [];
        foreach (DB::table('users')->orderBy('id')->get(['id', 'phone']) as $user) {
            if (! $user->phone || isset($seen[$user->phone])) {
                $user->phone = '0900'.str_pad((string) $user->id, 7, '0', STR_PAD_LEFT);
                DB::table('users')->where('id', $user->id)->update(['phone' => $user->phone]);
            }
            $seen[$user->phone] = true;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email', 'email_verified_at']);
            $table->string('phone', 20)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->change();
            $table->string('email')->nullable()->unique()->after('name');
            $table->timestamp('email_verified_at')->nullable()->after('email');
        });
    }
};

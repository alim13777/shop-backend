<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway')->default('aqayepardakht');
            $table->unsignedBigInteger('amount'); // تومان
            $table->string('authority')->unique();
            $table->string('status')->default('pending'); // pending | paid | failed
            $table->string('ref_id')->nullable();
            $table->string('card_pan')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('total');
            $table->string('ref_id')->nullable()->after('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['paid_at', 'ref_id']);
        });

        Schema::dropIfExists('payments');
    }
};

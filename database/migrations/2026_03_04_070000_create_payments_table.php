<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = config('duitku.table_name', 'payments');

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, function (Blueprint $table) {
            $table->id();
            $table->morphs('payable');
            $table->string('merchant_order_id')->unique();
            $table->string('duitku_order_id')->nullable();
            $table->string('payment_url')->nullable();
            $table->integer('amount');
            $table->string('product_details')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('status')->default('pending');
            $table->string('result_code')->nullable();
            $table->string('reference')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('duitku.table_name', 'payments'));
    }
};

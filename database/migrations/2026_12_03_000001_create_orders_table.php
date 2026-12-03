<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_id', 26)->unique();
            $table->unsignedInteger('amount');
            $table->unsignedInteger('tax')->default(0);
            $table->string('job_cd', 10)->default('AUTH');
            $table->string('status', 20)->default('pending')->index();
            $table->string('access_id', 64)->nullable()->index();
            // Encrypted cast output is longer than the raw AccessPass.
            $table->text('access_pass')->nullable();
            $table->string('tran_id', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

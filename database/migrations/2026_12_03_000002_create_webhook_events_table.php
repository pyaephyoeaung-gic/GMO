<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            // SHA-256 of OrderID|Status|TranID|TranDate|AccessID, unique per event.
            $table->string('event_key', 64)->unique();
            $table->string('order_id', 26)->nullable()->index();
            $table->string('status', 20)->nullable();
            $table->string('tran_id', 64)->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};

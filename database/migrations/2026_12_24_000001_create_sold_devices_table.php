<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which physical phones an order line handed over. The IMEI is unique:
     * a phone has one owner at a time, so a swapped or returned one is taken
     * off its old order before it can be sold again.
     */
    public function up(): void
    {
        Schema::create('sold_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->string('imei', 15)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sold_devices');
    }
};

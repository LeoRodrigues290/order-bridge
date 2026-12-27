<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            // Binary collation: "A-1" and "a-1" are different orders.
            $table->string('external_id', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->json('payload');
            $table->char('payload_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

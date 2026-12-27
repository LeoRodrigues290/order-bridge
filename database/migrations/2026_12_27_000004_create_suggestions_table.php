<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delivery_attempt_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('model');
            $table->string('cause', 30);
            $table->string('explanation', 500);
            $table->json('changes');
            $table->string('status', 10)->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            // What the ERP gets after an approved change. The order from the store stays in "payload".
            $table->json('corrected_payload')->nullable()->after('payload');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suggestions');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('corrected_payload'));
    }
};

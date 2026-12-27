<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_attempts', function (Blueprint $table) {
            $table->string('type', 10)->default('send')->after('order_id');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_attempts', fn (Blueprint $table) => $table->dropColumn('type'));
    }
};

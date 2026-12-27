<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 20);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            // A user with history cannot be deleted.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // The attempt that the person saw. It gives the true sequence when two steps have the same second.
            $table->unsignedBigInteger('last_attempt_id')->nullable();
            $table->string('action', 30);
            $table->json('details');
            $table->timestamp('created_at');
        });

        Schema::table('orders', function (Blueprint $table) {
            // Attempts up to this one do not count for the limits, because a person decided to try again.
            $table->unsignedBigInteger('retried_after_attempt_id')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('users');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('retried_after_attempt_id'));
    }
};

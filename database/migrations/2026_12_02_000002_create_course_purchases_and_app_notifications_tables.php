<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_purchases', function (Blueprint $table) {
            $table->id();
            $table->string('purchaser_email')->index();
            $table->string('kind', 30);
            $table->string('grade', 20)->nullable();
            $table->text('course_ids');
            $table->unsignedBigInteger('amount')->default(0);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('recipient_email')->index();
            $table->string('type', 30)->index();
            $table->string('title');
            $table->text('message');
            $table->string('course_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('course_purchases');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_feedback', function (Blueprint $table) {
            $table->id();
            $table->string('student_email')->index();
            $table->string('student_name', 100);
            $table->string('subject', 120);
            $table->text('message');
            $table->text('admin_reply')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_feedback');
    }
};

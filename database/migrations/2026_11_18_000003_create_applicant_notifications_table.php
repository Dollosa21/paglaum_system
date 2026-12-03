<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applicant_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('applicant_account_id')->constrained('applicant_accounts')->cascadeOnDelete();
            $table->string('application_reference', 32)->nullable()->index();
            $table->string('category', 40)->index();
            $table->string('title_en', 150);
            $table->text('message_en');
            $table->string('title_fil', 150);
            $table->text('message_fil');
            $table->timestamp('read_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applicant_notifications');
    }
};

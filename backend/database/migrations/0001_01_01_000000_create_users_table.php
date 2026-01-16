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
            $table->string('first_name');
            $table->string('last_name');
            $table->string('login')->unique(); // Login généré automatiquement
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable(); // Peut être NULL au début
            $table->string('phone')->nullable();
            $table->string('position')->nullable();
            $table->string('department')->nullable();
            $table->enum('role', ['admin', 'manager', 'employee'])->default('employee');
            $table->boolean('is_active')->default(false); // Inactif par défaut
            $table->boolean('first_login')->default(true); // Premier login
            $table->text('address')->nullable();
            $table->date('hire_date')->nullable();
            $table->json('login_suggestions')->nullable(); // Stocker les 5 suggestions
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
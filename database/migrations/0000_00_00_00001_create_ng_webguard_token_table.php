<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void {

        Schema::create('ng_webguard_token', function (Blueprint $table){
            $table->id();

            $table->string('token');
            $table->timestamp('expires_at');
            $table->longText('metadata')->nullable();
            
            $table->timestamps();

            $table->index(['token', 'expires_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('ng_webguard_token');
    }
};
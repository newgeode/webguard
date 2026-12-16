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


        Schema::create(config('webguard.panic_shield.js_challenge.table_name', 'ng_webguard_token'), function (Blueprint $table){
            $table->id();
            $table->string('token');
            $table->timestamp('expires_at')->index();
            $table->longText('metadata')->nullable();
            $table->timestamps();

            $table->index(['token', 'expires_at']);
        });

        Schema::create(config('webguard.package.log.database.table_name', 'ng_webguard_logs'), function (Blueprint $table){
            $table->id();

            $table->string('reason')->nullable();
            $table->longText('message')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->string('method', 10)->nullable();
            $table->text('path')->nullable();
            $table->text('useragent')->nullable();
            $table->integer('status')->nullable();
           
            $table->timestamp('created_at');
        });
        
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists(config('webguard.panic_shield.js_challenge.table_name', 'ng_webguard_token'));
        Schema::dropIfExists(config('webguard.package.log.database.table_name', 'ng_webguard_logs'));
    }
};
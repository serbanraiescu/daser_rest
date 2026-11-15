<?php

use Filament\Facades\Filament;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An update launched from the old cPanel admin may still have Filament's previous page list.
        $panel = Filament::getPanel('admin');
        if ($panel->hasCachedComponents()) {
            $panel->clearCachedComponents();
        }
        Schema::create('service_gpt_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credential_id')->constrained('service_gpt_credentials')->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('operation');
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status');
            $table->longText('response_body');
            $table->json('change_data')->nullable();
            $table->timestamp('created_at');
            $table->unique(['credential_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_gpt_changes');
    }
};

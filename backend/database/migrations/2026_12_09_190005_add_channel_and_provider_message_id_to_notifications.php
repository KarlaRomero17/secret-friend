<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('channel', 20)->default('whatsapp')->after('status');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->renameColumn('whatsapp_message_id', 'provider_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->renameColumn('provider_message_id', 'whatsapp_message_id');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
    }
};

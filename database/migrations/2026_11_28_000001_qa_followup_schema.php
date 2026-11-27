<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * QA follow-up: consent is only recorded when a customer actually agrees,
     * and the schema must match the WhatsappBotMessage model.
     */
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            if (! Schema::hasIndex('inquiries', 'inquiries_submitted_phone_index')) {
                $table->index('submitted_phone', 'inquiries_submitted_phone_index');
            }
            $table->timestamp('consent_at')->nullable()->change();
        });

        Schema::table('whatsapp_bot_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('whatsapp_bot_messages', 'media_id')) {
                $table->string('media_id', 255)->nullable()->after('message_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_bot_messages', function (Blueprint $table) {
            if (Schema::hasColumn('whatsapp_bot_messages', 'media_id')) {
                $table->dropColumn('media_id');
            }
        });

        Schema::table('inquiries', function (Blueprint $table) {
            $table->timestamp('consent_at')->change();
            if (Schema::hasIndex('inquiries', 'inquiries_submitted_phone_index')) {
                $table->dropIndex('inquiries_submitted_phone_index');
            }
        });
    }
};

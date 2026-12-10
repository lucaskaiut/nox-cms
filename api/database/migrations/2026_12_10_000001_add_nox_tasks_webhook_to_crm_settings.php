<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fatia 4: configuração por tenant para encaminhar leads ao CRM do nox-tasks via webhook HMAC.
 * Desligado por padrão (`nox_tasks_webhook_enabled = false`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_settings', function (Blueprint $table): void {
            $table->boolean('nox_tasks_webhook_enabled')->default(false)->after('email_signature');
            $table->string('nox_tasks_webhook_url', 255)->nullable()->after('nox_tasks_webhook_enabled');
            $table->text('nox_tasks_webhook_secret')->nullable()->after('nox_tasks_webhook_url');
            $table->string('nox_tasks_tenant_uuid', 64)->nullable()->after('nox_tasks_webhook_secret');
        });
    }

    public function down(): void
    {
        Schema::table('crm_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'nox_tasks_webhook_enabled',
                'nox_tasks_webhook_url',
                'nox_tasks_webhook_secret',
                'nox_tasks_tenant_uuid',
            ]);
        });
    }
};

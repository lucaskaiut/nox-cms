<?php

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\CrmSettings;
use App\Modules\Lead\Models\Lead;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Encaminha leads captados no nox-cms para o CRM do nox-tasks via webhook assinado com HMAC-SHA256.
 * Opcional por tenant e desligado por padrão.
 */
class NoxTasksLeadForwarder
{
    public function forward(Lead $lead): bool
    {
        $settings = CrmSettings::current($lead->tenant_id);

        if (! $settings->nox_tasks_webhook_enabled) {
            return false;
        }

        if (blank($settings->nox_tasks_webhook_url) || blank($settings->nox_tasks_webhook_secret) || blank($settings->nox_tasks_tenant_uuid)) {
            Log::warning('NoxTasksLeadForwarder: configuração incompleta para o tenant.', [
                'tenant_id' => $lead->tenant_id,
                'lead_uuid' => $lead->uuid,
            ]);

            return false;
        }

        $lead->loadMissing('post');

        $payload = $this->buildPayload($lead);
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $rawBody, (string) $settings->nox_tasks_webhook_secret);

        $response = Http::timeout(10)
            ->acceptJson()
            ->withHeaders([
                'X-Nox-Signature' => $signature,
                'X-Nox-Tenant' => (string) $settings->nox_tasks_tenant_uuid,
            ])
            ->withBody($rawBody, 'application/json')
            ->post((string) $settings->nox_tasks_webhook_url);

        if ($response->failed()) {
            Log::warning('NoxTasksLeadForwarder: falha ao enviar lead ao nox-tasks.', [
                'tenant_id' => $lead->tenant_id,
                'lead_uuid' => $lead->uuid,
                'status' => $response->status(),
            ]);

            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayload(Lead $lead): array
    {
        $attribution = array_filter([
            'channel' => $lead->channel,
            'utm_source' => $lead->utm_source,
            'utm_medium' => $lead->utm_medium,
            'utm_campaign' => $lead->utm_campaign,
            'utm_term' => $lead->utm_term,
            'utm_content' => $lead->utm_content,
            'gclid' => $lead->gclid,
            'gbraid' => $lead->gbraid,
            'wbraid' => $lead->wbraid,
            'landing_path' => $lead->landing_path,
            'click_path' => $lead->click_path,
            'post_slug' => $lead->post?->slug,
            'post_title' => $lead->post?->title,
            'cta' => $lead->cta,
            'consent' => $lead->consent,
        ], static fn ($v) => $v !== null && $v !== '');

        return array_filter([
            'external_ref' => $lead->ref ?: $lead->uuid,
            'name' => $lead->name,
            'company_name' => $lead->company,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'source' => $lead->source(),
            'notes' => $lead->message,
            'attribution' => $attribution !== [] ? $attribution : null,
        ], static fn ($v) => $v !== null && $v !== '');
    }
}

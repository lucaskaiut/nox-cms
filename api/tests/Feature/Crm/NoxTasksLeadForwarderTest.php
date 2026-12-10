<?php

namespace Tests\Feature\Crm;

use App\Modules\Crm\Models\CrmSettings;
use App\Modules\Crm\Services\NoxTasksLeadForwarder;
use App\Modules\Lead\Models\Lead;
use App\Modules\Tenant\Models\Tenant;
use App\Modules\Tenant\Support\Facades\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NoxTasksLeadForwarderTest extends TestCase
{
    use RefreshDatabase;

    public function test_forwarding_is_disabled_by_default(): void
    {
        Http::fake();

        $tenant = Tenant::factory()->create();
        TenantContext::set($tenant);

        $lead = Lead::create([
            'ref' => 'NX-OFF01',
            'channel' => 'form',
            'name' => 'Lead Desligado',
            'email' => 'off@example.com',
        ]);

        $sent = app(NoxTasksLeadForwarder::class)->forward($lead);

        $this->assertFalse($sent);
        Http::assertNothingSent();
    }

    public function test_forwarding_sends_signed_hmac_payload_with_attribution_when_enabled(): void
    {
        Http::fake([
            'https://tasks-api.noxtecnologias.com.br/api/crm/inbound/leads' => Http::response(['success' => true], 201),
        ]);

        $tenant = Tenant::factory()->create();
        TenantContext::set($tenant);

        $secret = 'cms-to-tasks-secret-xyz';
        $targetTenantUuid = '11111111-2222-4333-8444-555555555555';

        CrmSettings::create([
            'tenant_id' => $tenant->id,
            'nox_tasks_webhook_enabled' => true,
            'nox_tasks_webhook_url' => 'https://tasks-api.noxtecnologias.com.br/api/crm/inbound/leads',
            'nox_tasks_webhook_secret' => $secret,
            'nox_tasks_tenant_uuid' => $targetTenantUuid,
        ]);

        $lead = Lead::create([
            'ref' => 'NX-ON001',
            'channel' => 'form',
            'name' => 'Maria Lead',
            'company' => 'Empresa Teste',
            'email' => 'maria@teste.com',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'gclid' => 'GCLID-999',
            'cta' => 'hero-cta',
        ]);

        $sent = app(NoxTasksLeadForwarder::class)->forward($lead);

        $this->assertTrue($sent);
        Http::assertSent(function (Request $request) use ($secret, $targetTenantUuid): bool {
            $body = $request->body();
            $expectedSig = 'sha256='.hash_hmac('sha256', $body, $secret);
            $json = json_decode($body, true);

            return $request->url() === 'https://tasks-api.noxtecnologias.com.br/api/crm/inbound/leads'
                && $request->header('X-Nox-Signature')[0] === $expectedSig
                && $request->header('X-Nox-Tenant')[0] === $targetTenantUuid
                && ($json['external_ref'] ?? null) === 'NX-ON001'
                && ($json['attribution']['gclid'] ?? null) === 'GCLID-999'
                && ($json['attribution']['cta'] ?? null) === 'hero-cta';
        });
    }
}

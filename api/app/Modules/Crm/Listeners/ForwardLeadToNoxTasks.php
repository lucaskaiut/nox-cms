<?php

namespace App\Modules\Crm\Listeners;

use App\Modules\Crm\Services\NoxTasksLeadForwarder;
use App\Modules\Lead\Events\LeadCreated;
use Illuminate\Contracts\Queue\ShouldQueue;

class ForwardLeadToNoxTasks implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private readonly NoxTasksLeadForwarder $forwarder) {}

    public function handle(LeadCreated $event): void
    {
        $this->forwarder->forward($event->lead);
    }
}

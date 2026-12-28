<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class MarketplaceChanged implements ShouldBroadcastNow
{
    public function __construct(
        public readonly int $employeeId,
        public readonly string $change,
        public readonly ?string $requestId,
        public readonly ?string $offerId,
        public readonly bool $rosterChanged = false,
    ) {}

    public function broadcastOn(): array
    {
        if ($this->employeeId === 0) {
            return [new PrivateChannel('marketplace.employees')];
        }
        if ($this->employeeId < 0) {
            return [new PrivateChannel('marketplace.head-nurses')];
        }

        return [new PrivateChannel('marketplace.employee.'.$this->employeeId)];
    }

    public function broadcastAs(): string
    {
        return 'marketplace.changed';
    }

    /** @return array<string, bool|string|null> */
    public function broadcastWith(): array
    {
        return ['change' => $this->change, 'request_id' => $this->requestId, 'offer_id' => $this->offerId, 'roster_changed' => $this->rosterChanged];
    }
}

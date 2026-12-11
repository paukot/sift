<?php

namespace App\Modules\Notifications\Application\Contracts;

use App\Modules\Notifications\Application\Data\DeliveryReceipt;
use App\Modules\Notifications\Application\Data\NotificationMessage;
use App\Modules\Notifications\Domain\DeliveryFailed;

/**
 * Port to a delivery channel such as Discord (docs/07, sections 6 to 10).
 * The recipient and credentials belong to the gateway's own configuration, so
 * a message never carries a secret. A real Discord adapter must pass
 * tests/Contracts/NotificationGatewayContractTest.
 */
interface NotificationGateway
{
    /**
     * Deliver the message once. Sending the same idempotency key again must not
     * deliver a second copy and must return the original receipt.
     *
     * @throws DeliveryFailed The only failure a gateway may raise.
     */
    public function send(NotificationMessage $message): DeliveryReceipt;
}

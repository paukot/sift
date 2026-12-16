<?php

namespace App\Modules\Notifications\Domain;

/**
 * Sanitized classification of why a delivery failed (docs/07, section 10).
 */
enum DeliveryErrorCode: string
{
    case RateLimited = 'rate_limited';
    case ServerError = 'server_error';
    case NetworkError = 'network_error';
    case DmForbidden = 'dm_forbidden';
    case InvalidRecipient = 'invalid_recipient';
    case InvalidCredentials = 'invalid_credentials';
    case WebhookNotFound = 'webhook_not_found';
    case ChannelDisabled = 'channel_disabled';
    case ChannelUnverified = 'channel_unverified';
    case DeliveryInterrupted = 'delivery_interrupted';
    case ContentPurged = 'content_purged';
    case Unknown = 'unknown';
}

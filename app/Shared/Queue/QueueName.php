<?php

namespace App\Shared\Queue;

/**
 * The ten queues of docs/04, section 5. Every job names one of them so slow
 * browser and AI work can never occupy the workers that ingestion and
 * notifications need. config/horizon.php assigns each queue to exactly one
 * supervisor.
 */
enum QueueName: string
{
    case Poll = 'poll';
    case Fetch = 'fetch';
    case Browser = 'browser';
    case Normalize = 'normalize';
    case Deduplicate = 'deduplicate';
    case Match = 'match';
    case Ai = 'ai';
    case Notifications = 'notifications';
    case Analytics = 'analytics';
    case Maintenance = 'maintenance';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $queue): string => $queue->value, self::cases());
    }

    /**
     * Queue names of the given cases, in the order given.
     *
     * @param  list<self>  $queues
     * @return list<string>
     */
    public static function valuesOf(array $queues): array
    {
        return array_map(static fn (self $queue): string => $queue->value, $queues);
    }
}

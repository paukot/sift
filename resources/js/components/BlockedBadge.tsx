import { Ban } from 'lucide-react';
import { StatusPill } from '@/components/StatusBadges';

/** Marks a company the user has blocked, where it is shown anyway. */
export default function BlockedBadge() {
    return (
        <StatusPill tone="danger" icon={Ban}>
            Blocked
        </StatusPill>
    );
}

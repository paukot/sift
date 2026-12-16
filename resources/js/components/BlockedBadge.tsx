import { Ban } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

/** Marks a company the user has blocked, where it is shown anyway. */
export default function BlockedBadge() {
    return (
        <Badge variant="outline" className="bg-muted text-muted-foreground">
            <Ban aria-hidden="true" />
            Blocked
        </Badge>
    );
}

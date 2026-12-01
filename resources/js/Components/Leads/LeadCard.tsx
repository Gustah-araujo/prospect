import { usePage } from '@inertiajs/react';

import { formatCurrency } from '@/lib/format-currency';
import { cn } from '@/lib/utils';
import { isTerminalLeadStatus } from '@/types/lead';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    lead: Opportunity;
}

/**
 * Draggable leads-board card. `data-id`/`data-cycle` feed dragula's
 * moves/drop logic; the root carries the E2E selector `lead-card-{uuid}`.
 *
 * Read-only by design (LEAD-02): leads are created from the contact
 * checkbox and edited in the funnel after promotion — no action buttons
 * here. The contact name keeps showing even for soft-deleted contacts (it
 * arrives nested in the resource).
 *
 * While the agent config is pending (CONF-03 UI) the cursor stops
 * advertising a drag the board would refuse anyway; terminal cards
 * (reprovado) are anchored.
 */
export default function LeadCard({ lead }: Props) {
    const { id, title, lead_status, value, contact } = lead;
    const terminal = lead_status !== null && isTerminalLeadStatus(lead_status);
    const configComplete = usePage().props.agent_config.complete;

    return (
        <div
            data-cy={`lead-card-${id}`}
            data-id={id}
            data-cycle={lead_status}
            className={cn(
                'rounded-md border bg-card p-3 shadow-sm',
                terminal || !configComplete
                    ? 'cursor-default'
                    : 'cursor-grab active:cursor-grabbing',
            )}
        >
            <div data-cy="lead-card">
                <p className="min-w-0 truncate text-sm font-medium">{title}</p>
                <div className="mt-1 flex items-baseline justify-between gap-2">
                    <span className="text-xs text-muted-foreground">
                        {contact.name}
                    </span>
                    {value !== null && (
                        <span className="text-sm font-semibold">
                            {formatCurrency(value)}
                        </span>
                    )}
                </div>
            </div>
        </div>
    );
}

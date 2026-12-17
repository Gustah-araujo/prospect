import type { HTMLAttributes } from 'react';

import LeadCard from '@/Components/Leads/LeadCard';
import { cn } from '@/lib/utils';
import type { LeadCycleStatus } from '@/types/lead';
import type { Opportunity } from '@/types/opportunity';

interface Props extends HTMLAttributes<HTMLDivElement> {
    status: LeadCycleStatus;
    label: string;
    leads: Opportunity[];
    /**
     * Registers the card-list element as a dragula container. The empty
     * state lives OUTSIDE this element so dragula never treats it as an
     * item.
     */
    registerList: (element: HTMLDivElement | null) => void;
    /** Opens the read-only details dialog for one of this column's leads. */
    onShowDetails: (lead: Opportunity) => void;
}

/**
 * One leads-kanban column: header with the pt-BR cycle label + card count,
 * the dragula drop zone (card list) and a discrete empty state.
 */
export default function LeadCycleColumn({
    status,
    label,
    leads,
    registerList,
    onShowDetails,
    className,
}: Props) {
    return (
        <div
            data-cy={`column-${status}`}
            className={cn(
                'flex min-w-60 flex-1 flex-col rounded-lg border bg-card',
                className,
            )}
        >
            <div className="flex items-center justify-between border-b px-3 py-2">
                <h2 className="text-sm font-medium text-muted-foreground">
                    {label}
                </h2>
                <span className="text-xs font-medium text-muted-foreground">
                    {leads.length}
                </span>
            </div>

            <div
                ref={registerList}
                data-cycle={status}
                className="flex min-h-20 flex-1 flex-col gap-2 overflow-y-auto p-2"
            >
                {leads.map((lead) => (
                    <LeadCard
                        key={lead.id}
                        lead={lead}
                        onShowDetails={() => onShowDetails(lead)}
                    />
                ))}
            </div>

            {leads.length === 0 && (
                <p className="px-3 pb-3 text-center text-xs text-muted-foreground">
                    Solte cards aqui.
                </p>
            )}
        </div>
    );
}

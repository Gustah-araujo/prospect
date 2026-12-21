import type { HTMLAttributes } from 'react';

import OpportunityCard from '@/Components/Funnel/OpportunityCard';
import { cn } from '@/lib/utils';
import type { Opportunity, OpportunityStage } from '@/types/opportunity';

interface Props extends HTMLAttributes<HTMLDivElement> {
    stage: OpportunityStage;
    label: string;
    opportunities: Opportunity[];
    /**
     * Registers the card-list element as a dragula container. The empty state
     * lives OUTSIDE this element so dragula never treats it as an item.
     */
    registerList: (element: HTMLDivElement | null) => void;
    /** Card action handlers (T16 dialog integration) — passed through to cards. */
    onEdit?: (opportunity: Opportunity) => void;
    onDelete?: (opportunity: Opportunity) => void;
    /** Opens the read-only details dialog for one of this column's cards. */
    onShowDetails?: (opportunity: Opportunity) => void;
}

/**
 * One Kanban column: header with the pt-BR stage label + card count, the
 * dragula drop zone (card list) and a discrete empty state.
 */
export default function StageColumn({
    stage,
    label,
    opportunities,
    registerList,
    onEdit,
    onDelete,
    onShowDetails,
    className,
}: Props) {
    return (
        <div
            data-cy={`column-${stage}`}
            className={cn(
                'flex min-w-60 flex-1 flex-col rounded-2xl border bg-card shadow-elevation-1',
                className,
            )}
        >
            <div className="flex items-center justify-between px-4 py-3">
                <h2 className="text-sm font-semibold text-foreground">
                    {label}
                </h2>
                <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground">
                    {opportunities.length}
                </span>
            </div>

            <div
                ref={registerList}
                data-stage={stage}
                className="flex min-h-20 flex-1 flex-col gap-2.5 overflow-y-auto p-3"
            >
                {opportunities.map((opportunity) => (
                    <OpportunityCard
                        key={opportunity.id}
                        opportunity={opportunity}
                        onEdit={onEdit}
                        onDelete={onDelete}
                        onShowDetails={onShowDetails}
                    />
                ))}
            </div>

            {opportunities.length === 0 && (
                <p className="px-3 pb-3 text-center text-xs text-muted-foreground">
                    Solte cards aqui.
                </p>
            )}
        </div>
    );
}

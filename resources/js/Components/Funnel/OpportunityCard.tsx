import { Pencil, Trash2 } from 'lucide-react';
import { usePage } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import type { Opportunity } from '@/types/opportunity';
import { isTerminalStage } from '@/types/opportunity';
import { formatCurrency } from '@/lib/format-currency';
import { cn } from '@/lib/utils';

interface Props {
    opportunity: Opportunity;
    /** Opens the edit dialog (T16 — wired through FunnelBoard). */
    onEdit?: (opportunity: Opportunity) => void;
    /** Opens the delete confirmation (T16 — wired through FunnelBoard). */
    onDelete?: (opportunity: Opportunity) => void;
}

/**
 * Formats `closed_at` as dd/mm/yyyy (terminal-stage timestamp).
 */
function formatClosedAt(isoDate: string): string {
    const date = new Date(isoDate);
    const day = String(date.getDate()).padStart(2, '0');
    const month = String(date.getMonth() + 1).padStart(2, '0');
    return `${day}/${month}/${date.getFullYear()}`;
}

/**
 * Draggable board card. `data-id`/`data-stage` feed dragula's moves/drop
 * logic; the root carries the E2E selector `opportunity-card-{uuid}`.
 *
 * While the agent config is pending (CONF-03 UI) the card is read-only:
 * edit/delete are disabled and the cursor stops advertising a drag the
 * board would refuse anyway.
 */
export default function OpportunityCard({
    opportunity,
    onEdit,
    onDelete,
}: Props) {
    const { id, title, stage, lead_status, value, closed_at, contact } =
        opportunity;
    const terminal = isTerminalStage(stage);
    const actionsDisabled = !usePage().props.agent_config.complete;

    return (
        <div
            data-cy={`opportunity-card-${id}`}
            data-id={id}
            data-stage={stage}
            className={cn(
                'rounded-md border bg-card p-3 shadow-sm',
                terminal || actionsDisabled
                    ? 'cursor-default'
                    : 'cursor-grab active:cursor-grabbing',
            )}
        >
            <div data-cy="opportunity-card">
                <div className="flex items-start justify-between gap-2">
                    <p className="min-w-0 truncate text-sm font-medium">
                        {title}
                    </p>
                    <div className="flex shrink-0 gap-1">
                        <Button
                            variant="ghost"
                            size="sm"
                            className="size-6 p-0 text-muted-foreground"
                            disabled={actionsDisabled}
                            onClick={() => onEdit?.(opportunity)}
                            data-cy="card-edit-button"
                            aria-label="Editar oportunidade"
                        >
                            <Pencil className="size-3.5" />
                        </Button>
                        <Button
                            variant="ghost"
                            size="sm"
                            className="size-6 p-0 text-muted-foreground hover:text-destructive"
                            disabled={actionsDisabled}
                            onClick={() => onDelete?.(opportunity)}
                            data-cy="card-delete-button"
                            aria-label="Excluir oportunidade"
                        >
                            <Trash2 className="size-3.5" />
                        </Button>
                    </div>
                </div>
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
                {/* LEAD-03 promotion: a qualified lead joins the funnel
                    carrying this badge — a filled primary pill, visually
                    distinct from the plain emerald/rose terminal text. */}
                {lead_status === 'qualificado' && (
                    <span
                        data-cy="qualified-badge"
                        className="mt-2 inline-flex w-fit items-center rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary"
                    >
                        Qualificado
                    </span>
                )}
                {terminal && closed_at && (
                    <p
                        className={cn(
                            'mt-2 text-xs font-medium',
                            stage === 'won'
                                ? 'text-emerald-600'
                                : 'text-rose-600',
                        )}
                    >
                        Fechado em {formatClosedAt(closed_at)}
                    </p>
                )}
            </div>
        </div>
    );
}

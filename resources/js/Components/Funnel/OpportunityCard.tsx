import type { MouseEvent } from 'react';
import { Info, MessageCircle, Pencil, Star, Trash2 } from 'lucide-react';
import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import type { Opportunity } from '@/types/opportunity';
import { isTerminalStage } from '@/types/opportunity';
import type { WhatsappConversation } from '@/types/whatsapp';
import { formatCurrency } from '@/lib/format-currency';
import { dispatchToast } from '@/lib/toast';
import { cn } from '@/lib/utils';

interface Props {
    opportunity: Opportunity;
    /** Opens the edit dialog (T16 — wired through FunnelBoard). */
    onEdit?: (opportunity: Opportunity) => void;
    /** Opens the delete confirmation (T16 — wired through FunnelBoard). */
    onDelete?: (opportunity: Opportunity) => void;
    /** Opens the read-only details dialog (reason + enrichment dossier). */
    onShowDetails?: (opportunity: Opportunity) => void;
}

/**
 * Status pill for the lead's WhatsApp conversation. `rejected`/`failed` are
 * negative terminal states and show nothing; `escalated` is the agent handing
 * an interested lead to the human, surfaced as "Potencial" (the same label as
 * the LEAD-04 flag it sets).
 */
function whatsappStatusBadge(
    conversation: WhatsappConversation | null,
): { label: string; className: string } | null {
    if (conversation === null) {
        return null;
    }

    switch (conversation.status) {
        case 'queued':
            return {
                label: 'Contatando…',
                className: 'bg-amber-600/10 text-amber-600',
            };
        case 'active':
            return {
                label: 'Em conversa',
                className: 'bg-emerald-600/10 text-emerald-600',
            };
        case 'escalated':
            return {
                label: 'Potencial',
                className: 'bg-amber-600/10 text-amber-600',
            };
        case 'failed':
            return {
                label: 'Falhou',
                className: 'bg-rose-600/10 text-rose-600',
            };
        default:
            return null;
    }
}

/**
 * WA-01 gating for the "Contactar" action: a qualified, non-terminal lead,
 * a destination number (contact phone or the global override), **no
 * conversation at all** (the model is one conversation per opportunity —
 * a decided/failed conversation is never re-opened) and a completed agent
 * config.
 */
function canContactLead(
    leadStatus: Opportunity['lead_status'],
    terminal: boolean,
    phone: string | null,
    phoneOverrideConfigured: boolean,
    conversation: WhatsappConversation | null,
    agentConfigComplete: boolean,
): boolean {
    return (
        leadStatus === 'qualificado' &&
        !terminal &&
        (Boolean(phone) || phoneOverrideConfigured) &&
        conversation === null &&
        agentConfigComplete
    );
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
 * LEAD-04: qualified, non-terminal cards gain the Potencial toggle (star).
 * Marking persists through `leads.potential`, flashes a toast and
 * redirects back to the funnel — the fresh props carry the flag that
 * highlights the card (amber tint + badge).
 *
 * While the agent config is pending (CONF-03 UI) the card is read-only:
 * edit/delete/potential are disabled and the cursor stops advertising a
 * drag the board would refuse anyway.
 */
export default function OpportunityCard({
    opportunity,
    onEdit,
    onDelete,
    onShowDetails,
}: Props) {
    const {
        id,
        title,
        stage,
        lead_status,
        is_potential,
        value,
        closed_at,
        contact,
        whatsapp_conversation,
    } = opportunity;
    const terminal = isTerminalStage(stage);
    const { agent_config, whatsapp: whatsappShared } = usePage().props;
    const actionsDisabled = !agent_config.complete;
    // The Potencial action lives only on qualified cards still moving
    // through the funnel (terminal funnel stages are frozen history).
    const canTogglePotential = lead_status === 'qualificado' && !terminal;
    const whatsappBadge = whatsappStatusBadge(whatsapp_conversation);
    const canContact = canContactLead(
        lead_status,
        terminal,
        contact.phone,
        whatsappShared.phone_override_configured,
        whatsapp_conversation,
        agent_config.complete,
    );

    function handleContact(event: MouseEvent<HTMLButtonElement>): void {
        // Keep the click from bubbling into the draggable card.
        event.stopPropagation();

        const options = {
            preserveScroll: true,
            onError: () => {
                // 422 (validation) / 403 (config flipped pending since
                // render) / 404: Inertia surfaces them here — the backend
                // flashes only on the success path, so the error toast is
                // dispatched locally.
                const message =
                    'Não foi possível iniciar o contato. Tente novamente.';
                toast.error(message);
                dispatchToast('error', message);
            },
        };

        router.post(
            route('opportunities.whatsapp-contact', { opportunity: id }),
            {},
            options,
        );
    }

    function togglePotential(): void {
        const options = {
            preserveScroll: true,
            onError: () => {
                // 403 (config flipped pending since render) / 404: Inertia
                // surfaces them here — the backend does NOT flash on the
                // mutation, so the error toast is dispatched locally.
                const message =
                    'Não foi possível atualizar o Potencial. Tente novamente.';
                toast.error(message);
                dispatchToast('error', message);
            },
        };

        if (is_potential) {
            router.delete(
                route('leads.unpotential', { opportunity: id }),
                options,
            );
            return;
        }

        router.post(route('leads.potential', { opportunity: id }), {}, options);
    }

    return (
        <div
            data-cy={`opportunity-card-${id}`}
            data-id={id}
            data-stage={stage}
            className={cn(
                'rounded-2xl border bg-card p-3.5 shadow-elevation-1 transition-transform duration-150',
                is_potential && 'border-amber-600/50 bg-amber-600/5',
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
                        {onShowDetails && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className="size-6 p-0 text-muted-foreground"
                                onClick={(event) => {
                                    event.stopPropagation();
                                    onShowDetails(opportunity);
                                }}
                                data-no-drag=""
                                data-cy={`opportunity-card-details-button-${id}`}
                                aria-label="Ver detalhes da oportunidade"
                            >
                                <Info className="size-3.5" />
                            </Button>
                        )}
                        {canTogglePotential && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className={cn(
                                    'size-6 p-0',
                                    is_potential
                                        ? 'text-amber-600'
                                        : 'text-muted-foreground',
                                )}
                                disabled={actionsDisabled}
                                onClick={togglePotential}
                                data-cy="card-potential-button"
                                aria-label={
                                    is_potential
                                        ? 'Desmarcar Potencial'
                                        : 'Marcar como Potencial'
                                }
                            >
                                <Star
                                    className={cn(
                                        'size-3.5',
                                        is_potential && 'fill-current',
                                    )}
                                />
                            </Button>
                        )}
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
                    distinct from the plain emerald/rose terminal text.
                    The Potencial highlight (LEAD-04) stacks next to it as
                    an amber pill. */}
                {lead_status === 'qualificado' && (
                    <div className="mt-2 flex flex-wrap items-center gap-1.5">
                        <span
                            data-cy="qualified-badge"
                            className="inline-flex w-fit items-center rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary"
                        >
                            Qualificado
                        </span>
                        {is_potential && (
                            <span
                                data-cy="potential-badge"
                                className="inline-flex w-fit items-center gap-1 rounded-full bg-amber-600/10 px-2 py-0.5 text-xs font-medium text-amber-600"
                            >
                                <Star className="size-3 fill-current" />
                                Potencial
                            </span>
                        )}
                        {whatsappBadge && (
                            <span
                                data-cy="card-whatsapp-status"
                                className={cn(
                                    'inline-flex w-fit items-center rounded-full px-2 py-0.5 text-xs font-medium',
                                    whatsappBadge.className,
                                )}
                            >
                                {whatsappBadge.label}
                            </span>
                        )}
                    </div>
                )}
                {canContact && (
                    <Button
                        variant="outline"
                        size="sm"
                        className="mt-2 w-full"
                        onClick={handleContact}
                        data-no-drag=""
                        data-cy="card-contact-button"
                    >
                        <MessageCircle className="size-3.5" />
                        Contactar
                    </Button>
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

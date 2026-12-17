import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import dragula from 'dragula';

import LeadCycleColumn from '@/Components/Leads/LeadCycleColumn';
import LeadDetailsDialog from '@/Components/Leads/LeadDetailsDialog';
import { dispatchToast } from '@/lib/toast';
import {
    groupOpportunitiesByLeadStatus,
    isTerminalLeadStatus,
    LEAD_CYCLE_STATUSES,
    LEAD_STATUS_LABELS,
} from '@/types/lead';
import type { LeadColumns, LeadCycleStatus } from '@/types/lead';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    /** FLAT list ordered by lead status + position (backend `scopeForLeadsBoard`). */
    leads: Opportunity[];
    /**
     * CONF-03 UI drag gate: cards can't start a drag while the agent
     * config is pending (the backend transition route 403s anyway).
     */
    agentConfigComplete: boolean;
}

function isKnownCycleStatus(status: string): status is LeadCycleStatus {
    return (LEAD_CYCLE_STATUSES as readonly string[]).includes(status);
}

function cloneColumns(columns: LeadColumns): LeadColumns {
    const clone = {
        nao_enriquecido: [],
        enriquecido: [],
        qualificado: [],
        reprovado: [],
    } as LeadColumns;
    for (const status of LEAD_CYCLE_STATUSES) {
        clone[status] = [...columns[status]];
    }
    return clone;
}

/**
 * Leads kanban (LEAD-02/03) — same engine as FunnelBoard, adapted to the
 * lead-cycle columns: the optimistic source of truth lives HERE (state),
 * not in the Inertia props. dragula mutates the DOM immediately on drop,
 * the local columns state is rebuilt from the DOM, and the transition is
 * persisted via `router.patch(..., { cycle_status, position }, ...)`.
 * Fresh props (the PATCH redirects back to leads.index) reconcile the
 * state; `onError` rolls back to the pre-drag snapshot. Dropping into
 * "Qualificado" is the PROMOTION: the card also enters the funnel (it
 * shows there carrying the qualified badge) while staying on this board
 * as a read-only record of the decision — terminal cards cannot start
 * another drag.
 */
export default function LeadsBoard({ leads, agentConfigComplete }: Props) {
    const [columns, setColumns] = useState<LeadColumns>(() =>
        groupOpportunitiesByLeadStatus(leads),
    );

    // Read-only details dialog: the lead whose card icon was clicked.
    const [selectedLeadId, setSelectedLeadId] = useState<string | null>(null);
    const selectedLead = useMemo(
        () =>
            Object.values(columns)
                .flat()
                .find((lead) => lead.id === selectedLeadId) ?? null,
        [columns, selectedLeadId],
    );

    const handleShowDetails = useCallback((lead: Opportunity): void => {
        setSelectedLeadId(lead.id);
    }, []);

    // Drop handlers read state through a ref so dragula's listeners can be
    // registered once without re-subscribing on every state change.
    const columnsRef = useRef(columns);
    columnsRef.current = columns;

    const listRefs = useRef<
        Partial<Record<LeadCycleStatus, HTMLDivElement | null>>
    >({});
    const drakeRef = useRef<ReturnType<typeof dragula> | null>(null);

    // Reconcile with server truth whenever fresh props arrive — the
    // transition PATCH redirects to leads.index, re-delivering the full
    // ordered list (neighbor positions may have shifted server-side, and
    // promoted/terminal cards enter or leave the board).
    useEffect(() => {
        setColumns(groupOpportunitiesByLeadStatus(leads));
    }, [leads]);

    const registerList = useCallback(
        (status: LeadCycleStatus, element: HTMLDivElement | null): void => {
            listRefs.current[status] = element;
        },
        [],
    );

    const handleDrop = useCallback((el: Element, target: Element): void => {
        // Spilling outside a column: dragula already reverted the DOM.
        if (!target) return;

        const cardId = (el as HTMLElement).dataset['id'];
        const targetStatus = (target as HTMLElement).dataset['cycle'];
        if (!cardId || !targetStatus || !isKnownCycleStatus(targetStatus)) {
            return;
        }

        const current = columnsRef.current;
        const byId = new Map<string, Opportunity>();
        for (const list of Object.values(current)) {
            for (const lead of list) {
                byId.set(lead.id, lead);
            }
        }

        // dragula already moved the DOM node — rebuild every column from
        // the live container order so neighbor positions stay consistent.
        const next: LeadColumns = {
            nao_enriquecido: [],
            enriquecido: [],
            qualificado: [],
            reprovado: [],
        };
        for (const status of LEAD_CYCLE_STATUSES) {
            const container = listRefs.current[status];
            if (!container) {
                next[status] = current[status];
                continue;
            }
            next[status] = Array.from(container.children)
                .map((child) =>
                    byId.get((child as HTMLElement).dataset['id'] ?? ''),
                )
                .filter((lead): lead is Opportunity => lead !== undefined);
        }

        const newIndex = next[targetStatus].findIndex(
            (lead) => lead.id === cardId,
        );
        if (newIndex === -1) {
            setColumns(next);
            return;
        }

        const previousStatus = LEAD_CYCLE_STATUSES.find((status) =>
            current[status].some((lead) => lead.id === cardId),
        );
        const previousIndex = previousStatus
            ? current[previousStatus].findIndex((lead) => lead.id === cardId)
            : -1;
        if (previousStatus === targetStatus && previousIndex === newIndex) {
            return; // dropped back into the same slot — nothing to persist
        }

        const snapshot = cloneColumns(current);

        // Restore the dragged node to its ORIGINAL slot before letting
        // React re-render: dragula already moved the node across
        // containers, but React owns this DOM — its commit would
        // `removeChild` the node from the source container (where it no
        // longer lives) and throw NotFoundError, killing the whole render.
        // React re-applies the move right after from `next` (deletion +
        // insertion against the restored order is deterministic).
        // Intra-column reorders stay in the same container, which React
        // reconciles safely on its own.
        const sourceContainer = listRefs.current[previousStatus];
        if (previousStatus !== undefined && sourceContainer) {
            sourceContainer.insertBefore(
                el,
                sourceContainer.children[previousIndex] ?? null,
            );
        }

        setColumns(next);

        router.patch(
            route('leads.transition', { opportunity: cardId }),
            { cycle_status: targetStatus, position: newIndex },
            {
                preserveState: true,
                preserveScroll: true,
                onError: (errors) => {
                    // 422 (terminal-card rule, validation) / 403 / offline:
                    // Inertia surfaces them here as a plain errors object —
                    // the backend does NOT flash on the PATCH, so the error
                    // toast is dispatched locally (E2E L6 asserts it).
                    setColumns(snapshot);
                    const message =
                        Object.values(errors).find(Boolean) ??
                        'Não foi possível mover o lead. Tente novamente.';
                    toast.error(message);
                    dispatchToast('error', message);
                },
            },
        );
    }, []);

    useEffect(() => {
        const containers = LEAD_CYCLE_STATUSES.map(
            (status) => listRefs.current[status],
        ).filter(
            (element): element is HTMLDivElement =>
                element !== undefined && element !== null,
        );

        const drake = dragula(containers, {
            moves: (el, _container, handle) => {
                // Double protection with the backend: terminal cards
                // (reprovado on this board) are anchored to their column —
                // the drag never starts. While the agent config is
                // pending (CONF-03), no card may start a drag — the
                // transition route 403s anyway.
                if (!el || !agentConfigComplete) return false;

                // The details button must open the dialog, not drag the card.
                if (
                    handle instanceof Element &&
                    handle.closest('[data-no-drag]') !== null
                ) {
                    return false;
                }

                const cycle = (el as HTMLElement).dataset['cycle'];
                return (
                    cycle !== undefined &&
                    !isTerminalLeadStatus(cycle as LeadCycleStatus)
                );
            },
        });

        // The mirror is a cloneNode of the card — it duplicates data-cy
        // selectors while dragging. Strip them for E2E hygiene and keep
        // the clone out of the accessibility tree.
        drake.on('cloned', (clone, _original, type) => {
            if (type !== 'mirror') return;
            clone.removeAttribute('data-cy');
            clone.setAttribute('aria-hidden', 'true');
        });

        drake.on('drop', handleDrop);
        drakeRef.current = drake;

        return () => {
            drake.destroy();
            drakeRef.current = null;
        };
    }, [handleDrop, agentConfigComplete]);

    return (
        <>
            <div
                data-cy="leads-board"
                className="flex min-h-0 flex-1 gap-4 overflow-x-auto pb-2"
            >
                {LEAD_CYCLE_STATUSES.map((status) => (
                    <LeadCycleColumn
                        key={status}
                        status={status}
                        label={LEAD_STATUS_LABELS[status]}
                        leads={columns[status]}
                        registerList={(element) =>
                            registerList(status, element)
                        }
                        onShowDetails={handleShowDetails}
                    />
                ))}
            </div>

            <LeadDetailsDialog
                lead={selectedLead}
                open={selectedLead !== null}
                onOpenChange={(open) => {
                    if (!open) setSelectedLeadId(null);
                }}
            />
        </>
    );
}

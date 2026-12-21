import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import dragula from 'dragula';

import StageColumn from '@/Components/Funnel/StageColumn';
import LeadDetailsDialog from '@/Components/Leads/LeadDetailsDialog';
import { dispatchToast } from '@/lib/toast';
import {
    groupOpportunitiesByStage,
    isTerminalStage,
    OPPORTUNITY_STAGES,
    STAGE_LABELS,
} from '@/types/opportunity';
import type {
    Opportunity,
    OpportunityColumns,
    OpportunityStage,
} from '@/types/opportunity';

interface Props {
    /** FLAT list ordered by stage + position (backend `scopeForBoard`). */
    opportunities: Opportunity[];
    /** Card action handlers (T16 dialog integration) — passed through to cards. */
    onEdit?: (opportunity: Opportunity) => void;
    onDelete?: (opportunity: Opportunity) => void;
    /**
     * CONF-03 UI drag gate: cards can't start a drag while the agent
     * config is pending (the backend move route 403s anyway).
     */
    agentConfigComplete: boolean;
}

function isKnownStage(stage: string): stage is OpportunityStage {
    return (OPPORTUNITY_STAGES as readonly string[]).includes(stage);
}

function cloneColumns(columns: OpportunityColumns): OpportunityColumns {
    const clone = {
        new: [],
        contacted: [],
        proposal: [],
        won: [],
        lost: [],
    } as OpportunityColumns;
    for (const stage of OPPORTUNITY_STAGES) {
        clone[stage] = [...columns[stage]];
    }
    return clone;
}

/**
 * Kanban board — the optimistic source of truth lives HERE (state), not in
 * the Inertia props: dragula mutates the DOM immediately on drop, the local
 * columns state is rebuilt from the DOM, and the move is persisted via
 * `router.patch(..., { stage, position }, { preserveState: true })`.
 * Fresh props (the PATCH redirects back to funnel.index) reconcile the
 * state; `onError` rolls back to the pre-drag snapshot (design TD3/TD4).
 */
export default function FunnelBoard({
    opportunities,
    onEdit,
    onDelete,
    agentConfigComplete,
}: Props) {
    const [columns, setColumns] = useState<OpportunityColumns>(() =>
        groupOpportunitiesByStage(opportunities),
    );

    // Read-only details dialog (decision reason + enrichment dossier).
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const selectedOpportunity = useMemo(
        () =>
            Object.values(columns)
                .flat()
                .find((opportunity) => opportunity.id === selectedId) ?? null,
        [columns, selectedId],
    );

    const handleShowDetails = useCallback((opportunity: Opportunity): void => {
        setSelectedId(opportunity.id);
    }, []);

    // Drop handlers read state through a ref so dragula's listeners can be
    // registered once without re-subscribing on every state change.
    const columnsRef = useRef(columns);
    columnsRef.current = columns;

    const listRefs = useRef<
        Partial<Record<OpportunityStage, HTMLDivElement | null>>
    >({});
    const drakeRef = useRef<ReturnType<typeof dragula> | null>(null);

    // Reconcile with server truth whenever fresh props arrive — the move
    // PATCH redirects to funnel.index, re-delivering the full ordered list
    // (neighbor positions may have shifted server-side).
    useEffect(() => {
        setColumns(groupOpportunitiesByStage(opportunities));
    }, [opportunities]);

    const registerList = useCallback(
        (stage: OpportunityStage, element: HTMLDivElement | null): void => {
            listRefs.current[stage] = element;
        },
        [],
    );

    const handleDrop = useCallback((el: Element, target: Element): void => {
        // Spilling outside a column: dragula already reverted the DOM.
        if (!target) return;

        const cardId = (el as HTMLElement).dataset['id'];
        const targetStage = (target as HTMLElement).dataset['stage'];
        if (!cardId || !targetStage || !isKnownStage(targetStage)) return;

        const current = columnsRef.current;
        const byId = new Map<string, Opportunity>();
        for (const list of Object.values(current)) {
            for (const opportunity of list) {
                byId.set(opportunity.id, opportunity);
            }
        }

        // dragula already moved the DOM node — rebuild every column from the
        // live container order so neighbor positions stay consistent.
        const next: OpportunityColumns = {
            new: [],
            contacted: [],
            proposal: [],
            won: [],
            lost: [],
        };
        for (const stage of OPPORTUNITY_STAGES) {
            const container = listRefs.current[stage];
            if (!container) {
                next[stage] = current[stage];
                continue;
            }
            next[stage] = Array.from(container.children)
                .map((child) =>
                    byId.get((child as HTMLElement).dataset['id'] ?? ''),
                )
                .filter(
                    (opportunity): opportunity is Opportunity =>
                        opportunity !== undefined,
                );
        }

        const newIndex = next[targetStage].findIndex(
            (opportunity) => opportunity.id === cardId,
        );
        if (newIndex === -1) {
            setColumns(next);
            return;
        }

        const previousStage = OPPORTUNITY_STAGES.find((stage) =>
            current[stage].some((opportunity) => opportunity.id === cardId),
        );
        const previousIndex = previousStage
            ? current[previousStage].findIndex(
                  (opportunity) => opportunity.id === cardId,
              )
            : -1;
        if (previousStage === targetStage && previousIndex === newIndex) {
            return; // dropped back into the same slot — nothing to persist
        }

        const snapshot = cloneColumns(current);

        // Restore the dragged node to its ORIGINAL slot before letting React
        // re-render: dragula already moved the node across containers, but
        // React owns this DOM — its commit would `removeChild` the node from
        // the source container (where it no longer lives) and throw
        // NotFoundError, killing the whole render. React re-applies the move
        // right after from `next` (deletion + insertion against the restored
        // order is deterministic). Intra-column reorders stay in the same
        // container, which React reconciles safely on its own.
        const sourceContainer = listRefs.current[previousStage];
        if (previousStage !== undefined && sourceContainer) {
            sourceContainer.insertBefore(
                el,
                sourceContainer.children[previousIndex] ?? null,
            );
        }

        setColumns(next);

        router.patch(
            route('opportunities.move', { opportunity: cardId }),
            { stage: targetStage, position: newIndex },
            {
                preserveState: true,
                preserveScroll: true,
                onError: (errors) => {
                    // 422 (terminal-card rule, validation) / 404 / offline:
                    // Inertia surfaces them here as a plain errors object —
                    // the backend does NOT flash on the PATCH, so the error
                    // toast is dispatched locally (E2E F5 asserts it).
                    setColumns(snapshot);
                    const message =
                        Object.values(errors).find(Boolean) ??
                        'Não foi possível mover a oportunidade. Tente novamente.';
                    toast.error(message);
                    dispatchToast('error', message);
                },
            },
        );
    }, []);

    useEffect(() => {
        const containers = OPPORTUNITY_STAGES.map(
            (stage) => listRefs.current[stage],
        ).filter(
            (element): element is HTMLDivElement =>
                element !== undefined && element !== null,
        );

        const drake = dragula(containers, {
            moves: (el, _container, handle) => {
                // Double protection with the backend: terminal cards are
                // anchored to their column (drag never starts). While the
                // agent config is pending (CONF-03), no card may start a
                // drag — the move route 403s anyway.
                if (!el || !agentConfigComplete) return false;

                // The details button must open the dialog, not drag the card.
                if (
                    handle instanceof Element &&
                    handle.closest('[data-no-drag]') !== null
                ) {
                    return false;
                }

                const stage = (el as HTMLElement).dataset['stage'];
                return (
                    stage !== undefined &&
                    !isTerminalStage(stage as OpportunityStage)
                );
            },
        });

        // The mirror is a cloneNode of the card — it duplicates data-cy
        // selectors and action buttons while dragging. Strip them for E2E
        // hygiene and keep the clone out of the accessibility tree.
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
                data-cy="funnel-board"
                className="scrollbar-none flex min-h-0 flex-1 gap-4 overflow-x-auto pb-2"
            >
                {OPPORTUNITY_STAGES.map((stage) => (
                    <StageColumn
                        key={stage}
                        stage={stage}
                        label={STAGE_LABELS[stage]}
                        opportunities={columns[stage]}
                        registerList={(element) => registerList(stage, element)}
                        onEdit={onEdit}
                        onDelete={onDelete}
                        onShowDetails={handleShowDetails}
                    />
                ))}
            </div>

            <LeadDetailsDialog
                lead={selectedOpportunity}
                open={selectedOpportunity !== null}
                onOpenChange={(open) => {
                    if (!open) setSelectedId(null);
                }}
            />
        </>
    );
}

import type { Opportunity } from '@/types/opportunity';

export type LeadCycleStatus =
    'nao_enriquecido' | 'enriquecido' | 'qualificado' | 'reprovado';

/** Column order on the board — mirrors `LeadCycleStatus` (app/Enums). */
export const LEAD_CYCLE_STATUSES: readonly LeadCycleStatus[] = [
    'nao_enriquecido',
    'enriquecido',
    'qualificado',
    'reprovado',
] as const;

/** pt-BR labels for the UI — mirrors `LeadCycleStatus::label()`. */
export const LEAD_STATUS_LABELS: Record<LeadCycleStatus, string> = {
    nao_enriquecido: 'Não enriquecido',
    enriquecido: 'Enriquecido',
    qualificado: 'Qualificado',
    reprovado: 'Reprovado',
};

/**
 * Terminal statuses (qualificado/reprovado) anchor their cards — drag out
 * is blocked (the backend transition rejects them with 422 anyway).
 */
export function isTerminalLeadStatus(status: LeadCycleStatus): boolean {
    return status === 'qualificado' || status === 'reprovado';
}

export type LeadColumns = Record<LeadCycleStatus, Opportunity[]>;

/**
 * Groups the FLAT list delivered by the backend (ordered by lead status +
 * position) into the four board columns, each sorted by position
 * ascending. Non-lead cards (`lead_status` null) are kept out — the
 * backend `scopeForLeadsBoard` never delivers them; this is defense in
 * depth.
 */
export function groupOpportunitiesByLeadStatus(
    opportunities: Opportunity[],
): LeadColumns {
    const columns: LeadColumns = {
        nao_enriquecido: [],
        enriquecido: [],
        qualificado: [],
        reprovado: [],
    };

    for (const opportunity of [...opportunities].sort(
        (a, b) => a.position - b.position,
    )) {
        if (opportunity.lead_status === null) {
            continue;
        }
        columns[opportunity.lead_status].push(opportunity);
    }

    return columns;
}

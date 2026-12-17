import type { LeadCycleStatus } from '@/types/lead';
import type { Contact } from '@/types/contact';
import type { LeadEnrichmentRun } from '@/types/enrichment';
import type { WhatsappConversation } from '@/types/whatsapp';

export type OpportunityStage =
    'new' | 'contacted' | 'proposal' | 'won' | 'lost';

/** Column order on the board — mirrors `OpportunityStage` (app/Enums). */
export const OPPORTUNITY_STAGES: readonly OpportunityStage[] = [
    'new',
    'contacted',
    'proposal',
    'won',
    'lost',
] as const;

/** pt-BR labels for the UI — mirrors `OpportunityStage::label()`. */
export const STAGE_LABELS: Record<OpportunityStage, string> = {
    new: 'Novo',
    contacted: 'Contatado',
    proposal: 'Proposta',
    won: 'Ganho',
    lost: 'Perdido',
};

/** Terminal stages (won/lost) anchor their cards — drag out is blocked. */
export function isTerminalStage(stage: OpportunityStage): boolean {
    return stage === 'won' || stage === 'lost';
}

/** Shape delivered by `OpportunityResource` as the flat board prop. */
export interface OpportunityNote {
    id: string;
    author: 'agent' | 'system' | 'user';
    body: string;
    created_at: string;
}

export interface Opportunity {
    id: string; // UUID
    title: string;
    stage: OpportunityStage;
    // Lead-cycle fields (LEAD-02): null / false for plain funnel cards.
    lead_status: LeadCycleStatus | null;
    // Motivo da decisão de qualificação/reprovação (agente). Null até haver
    // uma decisão registrada — nunca é editado manualmente.
    lead_reason: string | null;
    is_potential: boolean;
    value: number | null;
    position: number;
    closed_at: string | null;
    created_at: string;
    contact: Contact;
    latest_enrichment_run: LeadEnrichmentRun | null;
    // WhatsApp conversation started from the card (WA-01/WA-07); null until the
    // lead is contacted. Drives the "Contactar" button and the status badge.
    whatsapp_conversation: WhatsappConversation | null;
    whatsapp_conversations_count: number | null;
    /** The agent's dossier thread (what it did, what is pending). */
    notes: OpportunityNote[];
}

export type OpportunityColumns = Record<OpportunityStage, Opportunity[]>;

/**
 * Groups the FLAT list delivered by the backend (ordered by stage + position)
 * into the five board columns, each sorted by position ascending.
 */
export function groupOpportunitiesByStage(
    opportunities: Opportunity[],
): OpportunityColumns {
    const columns: OpportunityColumns = {
        new: [],
        contacted: [],
        proposal: [],
        won: [],
        lost: [],
    };

    for (const opportunity of [...opportunities].sort(
        (a, b) => a.position - b.position,
    )) {
        columns[opportunity.stage].push(opportunity);
    }

    return columns;
}

import type { OnboardingMessage } from '@/types/onboarding';

/** The lead simulator stores its transcript in the same shape as onboarding. */
export type LeadSimulationMessage = OnboardingMessage;

export interface LeadSimulationSummary {
    id: string;
    title: string | null;
    created_at: string;
}

export interface LeadPublicPersona {
    site?: string;
    digital?: string;
    resumo?: string;
}

export interface LeadPrivatePersona {
    dores?: string[];
    necessidades?: string[];
    etapa?: string;
    tom?: string;
}

export interface LeadPersona {
    nome: string;
    empresa: string;
    area: string;
    /** Optional because legacy conversations predate the two-layer persona. */
    publico?: LeadPublicPersona;
    privado?: LeadPrivatePersona;
}

export interface LeadSimulation {
    id: string;
    persona: LeadPersona | null;
}

export interface LeadSkillLoad {
    id: string;
    slug: string;
    loaded_at: string | null;
}

export type LeadSignal = 'interesse' | 'qualificado' | 'nao_interessado';

export interface LeadSimulationSignal {
    id: string;
    signal: LeadSignal;
    excerpt: string | null;
    created_at: string;
}

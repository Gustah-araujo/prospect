/**
 * Dossiê da última run de enriquecimento exibido na modal de detalhes do
 * lead. Shape entregue por LeadEnrichmentRunResource.
 */
export interface LeadEnrichmentRun {
    id: string;
    status: string;
    verdict: 'faz_sentido' | 'nao_faz_sentido' | null;
    fit_score: number | null;
    company_size: string | null;
    summary: string | null;
    pains: string[];
    signals: string[];
    sources: string[];
    attempts: number;
    error: string | null;
    started_at: string | null;
    finished_at: string | null;
}

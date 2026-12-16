/** Scraper parameters persisted with the prospecting configuration. */
export interface ProspectParams {
    depth: number;
    email: boolean;
    fast_mode: boolean;
    extra_reviews: boolean;
    max_time: number;
    lang: string;
}

/** Shape delivered by `ProspectConfigResource` as the `config` prop. */
export interface ProspectConfigData {
    city: string;
    keywords: string[];
    params: ProspectParams;
}

/** One prospecting run, as delivered by `ProspectRunResource`. */
export interface ProspectRun {
    id: string;
    city: string;
    keywords: string[];
    params: Record<string, unknown> | null;
    status: ProspectRunStatus;
    status_label: string;
    scraper_job_id: string | null;
    imported_count: number;
    skipped_count: number;
    error: string | null;
    next_check_at: string | null;
    created_at: string | null;
}

export type ProspectRunStatus =
    'running' | 'awaiting_scrape' | 'completed' | 'failed';

/** pt-BR labels for the run list — mirrors `ProspectRunStatus::label()`. */
export const PROSPECT_STATUS_LABELS: Record<ProspectRunStatus, string> = {
    running: 'Em andamento',
    awaiting_scrape: 'Aguardando scraper',
    completed: 'Concluída',
    failed: 'Falhou',
};

/** Non-terminal runs keep the Agents screen polling. */
export function isActiveProspectStatus(status: string): boolean {
    return status === 'running' || status === 'awaiting_scrape';
}

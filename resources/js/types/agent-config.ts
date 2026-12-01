/** One rehearsal recorded during onboarding (ONB-02). */
export interface StyleExample {
    scenario: string;
    response: string;
}

/**
 * Shape delivered by `AgentConfigResource` as the `config` prop of the
 * Settings/Agent page. Pending users receive the empty-resource variant
 * (null identity fields, no completion timestamp).
 */
export interface AgentConfigData {
    service_description: string | null;
    niches: string | null;
    tone_summary: string | null;
    style_examples: StyleExample[];
    config_completed_at: string | null;
}

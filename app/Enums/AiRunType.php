<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The run-like rows that accumulate AI usage. Each case maps to the model that
 * stores the totals (see AiUsageRecorder).
 */
enum AiRunType: string
{
    case ProspectRun = 'prospect_run';
    case LeadEnrichmentRun = 'lead_enrichment_run';
    case WhatsappConversation = 'whatsapp_conversation';
    case LeadSimulation = 'lead_simulation';
}

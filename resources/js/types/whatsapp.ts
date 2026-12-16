/** QR code pendente entregue pelo `agent-config.edit` (prop `whatsapp_qr`). */
export interface WhatsappQr {
    number_id: string;
    label: string;
    base64: string;
}

/** Lifecycle of a WhatsApp conversation — mirrors `WhatsappConversationStatus`. */
export type WhatsappConversationStatus =
    'queued' | 'active' | 'escalated' | 'rejected' | 'failed';

/** pt-BR labels for the UI — mirrors `WhatsappConversationStatus::label()`. */
export const WHATSAPP_STATUS_LABELS: Record<
    WhatsappConversationStatus,
    string
> = {
    queued: 'Enfileirada',
    active: 'Em conversa',
    escalated: 'Escalada',
    rejected: 'Reprovada',
    failed: 'Falhou',
};

/**
 * Terminal statuses: the human took over (escalated) or the conversation
 * ended (rejected/failed). No new turns run and the card offers a new contact.
 */
export function isTerminalWhatsappStatus(
    status: WhatsappConversationStatus,
): boolean {
    return (
        status === 'escalated' || status === 'rejected' || status === 'failed'
    );
}

/** Shape delivered by `WhatsappConversationResource` (nested in `Opportunity`). */
export interface WhatsappConversation {
    status: WhatsappConversationStatus;
    decision_reason: string | null;
    decided_at: string | null;
}

/** Shape delivered by `WhatsappNumberResource` (prop `whatsapp_numbers`). */
export interface WhatsappNumberData {
    id: string;
    label: string;
    instance_name: string;
    integration: string;
    integration_label: string;
    status: string;
    status_label: string;
    badge_variant: 'default' | 'secondary' | 'outline' | 'destructive';
    remote_number: string | null;
    connected_at: string | null;
}

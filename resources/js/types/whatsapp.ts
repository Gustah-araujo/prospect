/** QR code pendente entregue pelo `agent-config.edit` (prop `whatsapp_qr`). */
export interface WhatsappQr {
    number_id: string;
    label: string;
    base64: string;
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

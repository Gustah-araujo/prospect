import { Link } from '@inertiajs/react';

import AgentConfigForm from '@/Components/Settings/AgentConfigForm';
import WhatsappNumbersCard from '@/Components/Settings/WhatsappNumbersCard';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { AgentConfigData } from '@/types/agent-config';
import type { WhatsappNumberData, WhatsappQr } from '@/types/whatsapp';

interface Props {
    /** Delivered by `AgentConfigResource` (empty resource while pending). */
    config: AgentConfigData;
    /** Seção WhatsApp: números do usuário (setup via Evolution API). */
    whatsapp_numbers: WhatsappNumberData[];
    /** QR code do primeiro número pendente (null quando tudo conectado). */
    whatsapp_qr: WhatsappQr | null;
}

/**
 * Agent settings (CONF-01): manual edit of the identity the agent uses to
 * represent the user. Editable even while the config is pending — this is
 * the manual unlock path for the CONF-03 read-only gate.
 */
export default function AgentSettings({
    config,
    whatsapp_numbers,
    whatsapp_qr,
}: Props) {
    return (
        <AuthenticatedLayout>
            <div className="space-y-6">
                <div className="flex items-center justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Configurações do agente
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Identidade que o agente usa para representar você
                            nas conversas com leads.
                        </p>
                    </div>

                    {/* CONF-04: the conversational adjustment path — a
                        plain link, nothing blocking. */}
                    <Button asChild variant="outline">
                        <Link
                            href={route('config-adjust.show')}
                            data-cy="adjust-config-button"
                        >
                            Ajustar configurações
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-lg font-semibold">
                            Identidade do agente
                        </CardTitle>
                        <CardDescription>
                            Edite os campos abaixo e salve — preencher tudo
                            manualmente também completa a configuração.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <AgentConfigForm config={config} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-lg font-semibold">
                            Exemplos de estilo
                        </CardTitle>
                        <CardDescription>
                            Simulações gravadas no onboarding que o agente imita
                            ao conversar com seus leads.
                        </CardDescription>
                    </CardHeader>
                    <CardContent data-cy="style-examples">
                        {config.style_examples.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Nenhum exemplo de estilo registrado ainda.
                            </p>
                        ) : (
                            <ul className="space-y-3">
                                {config.style_examples.map((example) => (
                                    <li
                                        key={example.scenario}
                                        data-cy="style-example"
                                        className="rounded-md border p-3"
                                    >
                                        <p className="text-sm font-medium">
                                            {example.scenario}
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {example.response}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <WhatsappNumbersCard
                    numbers={whatsapp_numbers}
                    qr={whatsapp_qr}
                />
            </div>
        </AuthenticatedLayout>
    );
}

import AgentConfigForm from '@/Components/Settings/AgentConfigForm';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { AgentConfigData } from '@/types/agent-config';

interface Props {
    /** Delivered by `AgentConfigResource` (empty resource while pending). */
    config: AgentConfigData;
}

/**
 * Agent settings (CONF-01): manual edit of the identity the agent uses to
 * represent the user. Editable even while the config is pending — this is
 * the manual unlock path for the CONF-03 read-only gate.
 */
export default function AgentSettings({ config }: Props) {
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

                    <Tooltip>
                        {/* Span wrapper: a disabled button swallows pointer
                            events, which would also swallow the tooltip
                            hover. Wired by the onboarding feature (T7). */}
                        <TooltipTrigger asChild>
                            <span>
                                <Button
                                    variant="outline"
                                    disabled
                                    data-cy="restart-onboarding-button"
                                >
                                    Refazer onboarding
                                </Button>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent>Em breve</TooltipContent>
                    </Tooltip>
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
            </div>
        </AuthenticatedLayout>
    );
}

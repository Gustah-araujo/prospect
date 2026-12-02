import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { LeadPersona } from '@/types/testing';
import { LoaderCircle, UserRound } from 'lucide-react';

interface Props {
    persona: LeadPersona | null;
    pending: boolean;
}

interface PersonaTextFieldProps {
    label: string;
    value: string | null;
    dataCy: string;
}

interface PersonaListProps {
    label: string;
    items: string[];
    dataCy: string;
}

function normalizedText(value: string | undefined): string | null {
    const normalized = value?.trim() ?? '';

    return normalized === '' ? null : normalized;
}

function normalizedList(values: string[] | undefined): string[] {
    return (values ?? [])
        .map((value) => value.trim())
        .filter((value) => value !== '');
}

function PersonaTextField({ label, value, dataCy }: PersonaTextFieldProps) {
    if (value === null) return null;

    return (
        <div className="space-y-1">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd data-cy={dataCy} className="whitespace-pre-line">
                {value}
            </dd>
        </div>
    );
}

function PersonaList({ label, items, dataCy }: PersonaListProps) {
    if (items.length === 0) return null;

    return (
        <div className="space-y-2">
            <h4 className="text-xs font-medium text-muted-foreground">
                {label}
            </h4>
            <ul data-cy={dataCy} className="list-disc space-y-1 pl-5 text-sm">
                {items.map((item, index) => (
                    <li key={`${index}-${item}`}>{item}</li>
                ))}
            </ul>
        </div>
    );
}

/** Display the agent's public research separately from the user's lead script. */
export default function PersonaCard({ persona, pending }: Props) {
    if (persona === null) {
        return (
            <Card data-cy={pending ? 'persona-card-pending' : 'persona-card'}>
                <CardContent className="flex items-start gap-3">
                    {pending ? (
                        <LoaderCircle className="mt-0.5 size-5 shrink-0 animate-spin text-muted-foreground" />
                    ) : (
                        <UserRound className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                    )}
                    <div className="space-y-1">
                        <h2 className="text-sm font-medium">
                            {pending
                                ? 'Gerando persona…'
                                : 'Persona indisponível'}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {pending
                                ? 'A persona e a primeira mensagem estão sendo preparadas.'
                                : 'Esta conversa não tem persona gerada.'}
                        </p>
                    </div>
                </CardContent>
            </Card>
        );
    }

    const publicSite = normalizedText(persona.publico?.site);
    const publicDigital = normalizedText(persona.publico?.digital);
    const publicSummary = normalizedText(persona.publico?.resumo);
    const hasPublicResearch =
        publicSite !== null || publicDigital !== null || publicSummary !== null;

    const privatePains = normalizedList(persona.privado?.dores);
    const privateNeeds = normalizedList(persona.privado?.necessidades);
    const privateStage = normalizedText(persona.privado?.etapa);
    const privateTone = normalizedText(persona.privado?.tom);
    const hasPrivateScript =
        privatePains.length > 0 ||
        privateNeeds.length > 0 ||
        privateStage !== null ||
        privateTone !== null;

    return (
        <Card data-cy="persona-card">
            <CardHeader className="pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                    Persona do lead
                </CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
                <div>
                    <h2
                        className="text-lg font-semibold"
                        data-cy="persona-name"
                    >
                        {persona.nome}
                    </h2>
                    <dl className="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Empresa
                            </dt>
                            <dd data-cy="persona-company">{persona.empresa}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Área
                            </dt>
                            <dd data-cy="persona-area">{persona.area}</dd>
                        </div>
                    </dl>
                </div>

                <section
                    aria-labelledby="persona-public-title"
                    data-cy="persona-public"
                    className="space-y-3 border-t pt-4"
                >
                    <div className="space-y-1">
                        <p className="text-[10px] font-semibold tracking-wider text-muted-foreground uppercase">
                            Pesquisa pública
                        </p>
                        <h3
                            id="persona-public-title"
                            className="text-sm font-medium"
                        >
                            O que o agente já sabe
                        </h3>
                    </div>

                    {hasPublicResearch ? (
                        <dl className="space-y-3 text-sm">
                            <PersonaTextField
                                label="Site"
                                value={publicSite}
                                dataCy="persona-public-site"
                            />
                            <PersonaTextField
                                label="Presença digital"
                                value={publicDigital}
                                dataCy="persona-public-digital"
                            />
                            <PersonaTextField
                                label="Resumo"
                                value={publicSummary}
                                dataCy="persona-public-resumo"
                            />
                        </dl>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Nenhum achado público registrado.
                        </p>
                    )}
                </section>

                <section
                    aria-labelledby="persona-private-title"
                    data-cy="persona-private"
                    className="space-y-3 rounded-md border border-dashed bg-muted/30 p-4"
                >
                    <div className="space-y-1">
                        <h3
                            id="persona-private-title"
                            className="text-sm font-medium"
                        >
                            Roteiro do lead — o agente NÃO sabe
                        </h3>
                        <p className="text-xs text-muted-foreground">
                            Use este roteiro para assumir o papel; só revele na
                            conversa se fizer sentido.
                        </p>
                    </div>

                    {hasPrivateScript ? (
                        <div className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <PersonaList
                                    label="Dores"
                                    items={privatePains}
                                    dataCy="persona-private-pains"
                                />
                                <PersonaList
                                    label="Necessidades"
                                    items={privateNeeds}
                                    dataCy="persona-private-needs"
                                />
                            </div>
                            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                                <PersonaTextField
                                    label="Etapa"
                                    value={privateStage}
                                    dataCy="persona-private-stage"
                                />
                                <PersonaTextField
                                    label="Tom"
                                    value={privateTone}
                                    dataCy="persona-private-tone"
                                />
                            </dl>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Sem roteiro registrado para esta conversa.
                        </p>
                    )}
                </section>
            </CardContent>
        </Card>
    );
}

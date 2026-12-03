import { Badge } from '@/components/ui/badge';
import type { LeadSkillLoad } from '@/types/testing';

interface Props {
    skills: LeadSkillLoad[];
}

const TIME_FORMATTER = new Intl.DateTimeFormat('pt-BR', {
    hour: '2-digit',
    minute: '2-digit',
});
const SHORT_DATE_FORMATTER = new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
});
const SKILL_LABELS: Record<string, string> = {
    'active-listening': 'Escuta ativa',
    'building-rapport': 'Rapport',
    discovery: 'Abertura de descoberta',
    'asking-effective-questions': 'Perguntas eficazes',
    'qualifying-leads': 'Qualificação de leads',
    'objection-handling': 'Tratamento de objeções',
    closing: 'Fechamento',
    storytelling: 'Narrativa de vendas',
    'micro-commitment-stacking': 'Microcompromissos',
    'social-proof-injection': 'Prova social',
    'competitor-mention-handling': 'Menção a concorrentes',
    'pricing-discussion-logic': 'Discussão de preço',
    'disqualification-messaging': 'Desqualificação',
    'handoff-detection': 'Transferência para humano',
};

function formatShortDate(isoDate: string): string {
    const date = new Date(isoDate);
    const isToday = date.toDateString() === new Date().toDateString();

    return isToday
        ? TIME_FORMATTER.format(date)
        : SHORT_DATE_FORMATTER.format(date);
}

export default function SkillLoadPanel({ skills }: Props) {
    const latestSkill = skills[0];

    return (
        <section
            aria-labelledby="skill-loads-title"
            className="space-y-4 rounded-lg border bg-card p-4"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="skill-loads-title" className="text-sm font-medium">
                    Habilidades carregadas
                </h2>
                <Badge
                    data-cy="skill-load-badge"
                    variant={latestSkill ? 'secondary' : 'outline'}
                >
                    {latestSkill?.slug ?? 'Nenhuma habilidade ainda'}
                </Badge>
            </div>

            <div data-cy="skill-load-history">
                {skills.length === 0 ? (
                    <div className="space-y-2">
                        <p className="text-xs text-muted-foreground">
                            Nenhuma habilidade carregada ainda.
                        </p>
                        <p className="text-xs text-muted-foreground">
                            O agente carrega habilidades conforme a conversa
                            pede. No modo de simulação fake, não há cargas de
                            habilidades.
                        </p>
                    </div>
                ) : (
                    <ul className="divide-y divide-border">
                        {skills.map((skill) => {
                            const label = SKILL_LABELS[skill.slug];

                            return (
                                <li
                                    key={skill.id}
                                    className="flex flex-wrap items-center justify-between gap-2 py-3 first:pt-0 last:pb-0"
                                >
                                    <p className="min-w-0 text-sm">
                                        <span className="font-medium">
                                            {label ?? skill.slug}
                                        </span>
                                        {label && (
                                            <span className="text-xs break-all text-muted-foreground">
                                                {' '}
                                                · {skill.slug}
                                            </span>
                                        )}
                                    </p>
                                    {skill.loaded_at === null ? (
                                        <span className="text-xs text-muted-foreground">
                                            Horário indisponível
                                        </span>
                                    ) : (
                                        <time
                                            dateTime={skill.loaded_at}
                                            className="shrink-0 text-xs text-muted-foreground"
                                        >
                                            {formatShortDate(skill.loaded_at)}
                                        </time>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </section>
    );
}

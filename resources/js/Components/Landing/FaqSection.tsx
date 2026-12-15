import { ChevronDown } from 'lucide-react';

import Reveal from '@/Components/Landing/Reveal';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

const FAQ: { question: string; answer: string }[] = [
    {
        question: 'Posso cancelar quando quiser?',
        answer: 'Sim. Você cancela quando quiser e mantém o acesso até o fim do período pago. Sem multa.',
    },
    {
        question: 'O que acontece quando eu atinjo o limite de leads?',
        answer: 'Os agentes pausam e você recebe um aviso. Dá para fazer upgrade ou esperar o próximo ciclo.',
    },
    {
        question: 'Vocês oferecem reembolso?',
        answer: 'Sim, nos primeiros 7 dias. Se o produto não fizer sentido para você, devolvemos o valor integral, sem perguntas.',
    },
    {
        question: 'Meus dados estão seguros?',
        answer: 'Cada conta vê só os próprios dados, com isolamento por usuário no banco. Suas conversas e contatos não são compartilhados.',
    },
    {
        question: 'E se eu precisar fazer upgrade ou downgrade?',
        answer: 'Você pode trocar de plano a qualquer momento. O upgrade vale imediatamente e o downgrade passa a valer no próximo ciclo de cobrança.',
    },
];

/** The five objections that stop a purchase, answered up front. */
export default function FaqSection() {
    return (
        <section id="faq" className="mx-auto max-w-3xl px-4 py-24">
            <Reveal>
                <div className="max-w-2xl space-y-4">
                    <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                        Perguntas frequentes
                    </h2>
                    <p className="text-base text-muted-foreground">
                        O que as pessoas perguntam antes de começar.
                    </p>
                </div>
            </Reveal>

            <div data-cy="faq-section" className="mt-12 space-y-3">
                {FAQ.map((item, index) => (
                    <Collapsible
                        key={item.question}
                        data-cy={`faq-item-${index}`}
                        className="rounded-xl border bg-card px-5"
                    >
                        <CollapsibleTrigger className="flex w-full items-center justify-between gap-4 py-4 text-left text-sm font-medium">
                            {item.question}
                            <ChevronDown className="size-4 shrink-0 text-muted-foreground transition-transform duration-300 data-[state=open]:rotate-180" />
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <p className="pb-4 text-sm text-muted-foreground">
                                {item.answer}
                            </p>
                        </CollapsibleContent>
                    </Collapsible>
                ))}
            </div>
        </section>
    );
}

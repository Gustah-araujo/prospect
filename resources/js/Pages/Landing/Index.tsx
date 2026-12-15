import { Link } from '@inertiajs/react';
import { Bot, MessageCircle, Target } from 'lucide-react';

import FaqSection from '@/Components/Landing/FaqSection';
import FeatureComparison from '@/Components/Landing/FeatureComparison';
import PricingSection from '@/Components/Landing/PricingSection';
import ProductVisual from '@/Components/Landing/ProductVisual';
import Reveal from '@/Components/Landing/Reveal';
import TaglineReveal from '@/Components/Landing/TaglineReveal';
import { Button } from '@/components/ui/button';
import LandingLayout from '@/Layouts/LandingLayout';
import type { LandingFeature, LandingTier } from '@/types/landing';

interface Props {
    tiers: LandingTier[];
    features: LandingFeature[];
}

const STEPS = [
    {
        icon: MessageCircle,
        number: '01',
        title: 'Conecte seu WhatsApp',
        description:
            'Vincule seu número e defina seu serviço, nichos e tom de conversa em uma conversa de onboarding.',
    },
    {
        icon: Bot,
        number: '02',
        title: 'Os agentes trabalham',
        description:
            'Eles enriquecem os leads, descartam quem não tem potencial e conversam com eles no WhatsApp.',
    },
    {
        icon: Target,
        number: '03',
        title: 'Você fecha o negócio',
        description:
            'Quando o lead esquenta, ele vira Potencial e você recebe uma notificação para assumir a conversa.',
    },
];

const FACTS = [
    { value: '1', label: 'número WhatsApp no Starter' },
    { value: '400', label: 'leads processados/mês no Pro' },
    { value: 'ZDR', label: 'retenção zero de dados na IA' },
];

export default function LandingIndex({ tiers, features }: Props) {
    return (
        <LandingLayout>
            {/* Hero */}
            <section
                data-cy="landing-hero"
                className="bg-sidebar text-sidebar-foreground"
            >
                <div className="mx-auto grid max-w-6xl items-center gap-12 px-4 pb-24 pt-36 lg:grid-cols-[1.1fr_0.9fr] lg:pb-32">
                    <div>
                        <span className="inline-flex items-center gap-2 rounded-full border border-sidebar-border bg-sidebar-accent px-3 py-1 text-xs font-medium text-sidebar-accent-foreground">
                            <Bot className="size-3.5" />
                            Agentes de IA no WhatsApp
                        </span>

                        <h1 className="mt-7 text-4xl font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl">
                            A IA prospecta e qualifica leads no WhatsApp.{' '}
                            <span className="text-emerald-300">
                                Você fecha o negócio.
                            </span>
                        </h1>

                        <p className="mt-6 max-w-xl text-lg text-pretty text-sidebar-foreground/75">
                            O Prospect encontra, qualifica e conversa com seus
                            leads no WhatsApp. Quando um deles mostra interesse,
                            você recebe um Potencial e assume a conversa.
                        </p>

                        <div className="mt-9 flex flex-wrap items-center gap-3">
                            <Button asChild size="lg">
                                <Link
                                    href={route('register')}
                                    data-cy="hero-cta-primary"
                                >
                                    Começar grátis
                                </Link>
                            </Button>
                            <Button
                                asChild
                                size="lg"
                                variant="outline"
                                className="border-sidebar-border bg-transparent text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                            >
                                <a href="#planos" data-cy="hero-cta-secondary">
                                    Ver planos
                                </a>
                            </Button>
                        </div>

                        <p className="mt-5 text-sm text-sidebar-foreground/60">
                            Feito para gestores de tráfego e devs freelance.
                        </p>
                    </div>

                    <ProductVisual />
                </div>
            </section>

            {/* Facts */}
            <section className="border-b">
                <div className="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:grid-cols-3">
                    {FACTS.map((fact) => (
                        <Reveal key={fact.label}>
                            <p className="text-3xl font-semibold tracking-tight">
                                {fact.value}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {fact.label}
                            </p>
                        </Reveal>
                    ))}
                </div>
            </section>

            {/* How it works */}
            <section
                id="como-funciona"
                className="mx-auto max-w-6xl px-4 py-24"
            >
                <Reveal>
                    <p className="text-xs font-semibold tracking-widest text-muted-foreground uppercase">
                        Como funciona
                    </p>
                    <h2 className="mt-3 max-w-2xl text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                        Três passos entre você e um funil cheio de leads
                        qualificados.
                    </h2>
                </Reveal>

                <div
                    data-cy="how-it-works"
                    className="mt-14 grid gap-px overflow-hidden rounded-2xl border bg-border md:grid-cols-3"
                >
                    {STEPS.map((step, index) => (
                        <Reveal
                            key={step.title}
                            delay={index * 120}
                            className="bg-background"
                        >
                            <div className="flex h-full flex-col gap-4 p-7">
                                <div className="flex items-center justify-between">
                                    <step.icon className="size-6 text-primary" />
                                    <span className="text-sm font-semibold text-muted-foreground">
                                        {step.number}
                                    </span>
                                </div>
                                <h3 className="text-lg font-semibold">
                                    {step.title}
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    {step.description}
                                </p>
                            </div>
                        </Reveal>
                    ))}
                </div>
            </section>

            {/* Tagline reveal */}
            <section className="border-y bg-accent/40">
                <div className="mx-auto max-w-4xl px-4 py-28">
                    <TaglineReveal
                        text="A prospecção que trabalha enquanto você vende."
                        className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl lg:text-5xl"
                    />
                </div>
            </section>

            <PricingSection tiers={tiers} />

            <FeatureComparison tiers={tiers} features={features} />

            <FaqSection />

            {/* Final CTA */}
            <section className="bg-sidebar text-sidebar-foreground">
                <div className="mx-auto max-w-3xl px-4 py-24 text-center">
                    <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                        Comece a prospectar hoje.
                    </h2>
                    <p className="mx-auto mt-4 max-w-xl text-base text-sidebar-foreground/75">
                        Crie sua conta, conecte seu WhatsApp e veja o primeiro
                        Potencial chegar.
                    </p>
                    <div className="mt-8 flex flex-wrap items-center justify-center gap-3">
                        <Button asChild size="lg">
                            <Link href={route('register')} data-cy="final-cta">
                                Começar grátis
                            </Link>
                        </Button>
                    </div>
                </div>
            </section>
        </LandingLayout>
    );
}

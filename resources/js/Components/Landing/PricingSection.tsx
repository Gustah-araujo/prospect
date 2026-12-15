import { useState } from 'react';

import Reveal from '@/Components/Landing/Reveal';
import { formatCurrency } from '@/lib/format-currency';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Check } from 'lucide-react';
import type { LandingTier } from '@/types/landing';

interface PricingSectionProps {
    tiers: LandingTier[];
}

/**
 * Pricing cards with a monthly/annual toggle. Annual is the default
 * (2 months free). The Pro card is visually promoted (dark surface,
 * raised) instead of relying on a colored border.
 */
export default function PricingSection({ tiers }: PricingSectionProps) {
    const [annual, setAnnual] = useState(true);

    return (
        <section id="planos" className="mx-auto max-w-6xl px-4 py-24">
            <Reveal>
                <div className="mx-auto max-w-2xl space-y-4 text-center">
                    <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                        Planos e preços
                    </h2>
                    <p className="text-base text-muted-foreground">
                        Comece pequeno e escale quando a prospecção der retorno.
                        Sem fidelidade. Cancele quando quiser.
                    </p>
                </div>
            </Reveal>

            <div
                className="mt-10 flex items-center justify-center gap-3"
                data-cy="billing-toggle"
            >
                <div className="inline-flex rounded-full border bg-muted p-1">
                    <button
                        type="button"
                        onClick={() => setAnnual(false)}
                        aria-pressed={!annual}
                        data-cy="billing-monthly"
                        className={
                            !annual
                                ? 'rounded-full bg-background px-4 py-1.5 text-sm font-medium shadow-sm'
                                : 'rounded-full px-4 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground'
                        }
                    >
                        Mensal
                    </button>
                    <button
                        type="button"
                        onClick={() => setAnnual(true)}
                        aria-pressed={annual}
                        data-cy="billing-annual"
                        className={
                            annual
                                ? 'rounded-full bg-background px-4 py-1.5 text-sm font-medium shadow-sm'
                                : 'rounded-full px-4 py-1.5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground'
                        }
                    >
                        Anual
                    </button>
                </div>
                <span className="text-xs font-medium text-emerald-600">
                    2 meses grátis
                </span>
            </div>

            <div className="mt-14 grid items-stretch gap-6 lg:grid-cols-3">
                {tiers.map((tier, index) => {
                    const custom = tier.monthly === null;
                    const monthlyEquivalent =
                        tier.annual !== null ? tier.annual / 12 : null;
                    const featured = tier.highlight;

                    return (
                        <Reveal
                            key={tier.id}
                            delay={index * 120}
                            className="h-full"
                        >
                            <div
                                data-cy={`plan-card-${tier.id}`}
                                className={
                                    featured
                                        ? 'relative flex h-full flex-col gap-7 rounded-2xl bg-sidebar p-8 text-sidebar-foreground shadow-xl lg:-translate-y-4'
                                        : 'relative flex h-full flex-col gap-7 rounded-2xl border bg-card p-8'
                                }
                            >
                                {featured && (
                                    <Badge className="absolute -top-3 left-1/2 -translate-x-1/2">
                                        Mais popular
                                    </Badge>
                                )}

                                <div className="space-y-1.5">
                                    <h3 className="text-lg font-semibold">
                                        {tier.name}
                                    </h3>
                                    <p
                                        className={
                                            featured
                                                ? 'text-sm text-sidebar-foreground/70'
                                                : 'text-sm text-muted-foreground'
                                        }
                                    >
                                        {tier.tagline}
                                    </p>
                                </div>

                                <div className="space-y-1.5">
                                    {custom ? (
                                        <p
                                            className="text-4xl font-semibold tracking-tight"
                                            data-cy={`plan-price-${tier.id}`}
                                        >
                                            Sob consulta
                                        </p>
                                    ) : (
                                        <>
                                            <p
                                                className="text-4xl font-semibold tracking-tight"
                                                data-cy={`plan-price-${tier.id}`}
                                            >
                                                {formatCurrency(
                                                    annual
                                                        ? (monthlyEquivalent ??
                                                              tier.monthly ??
                                                              0)
                                                        : (tier.monthly ?? 0),
                                                )}
                                                <span
                                                    className={
                                                        featured
                                                            ? 'text-base font-normal text-sidebar-foreground/60'
                                                            : 'text-base font-normal text-muted-foreground'
                                                    }
                                                >
                                                    /mês
                                                </span>
                                            </p>
                                            <p
                                                className={
                                                    featured
                                                        ? 'text-xs text-sidebar-foreground/60'
                                                        : 'text-xs text-muted-foreground'
                                                }
                                            >
                                                {annual
                                                    ? `Cobrado anualmente (${formatCurrency(tier.annual ?? 0)}/ano)`
                                                    : 'Cobrado mensalmente'}
                                            </p>
                                        </>
                                    )}
                                </div>

                                <Button
                                    asChild
                                    variant={featured ? 'default' : 'outline'}
                                    className="w-full"
                                >
                                    <a
                                        href={tier.cta_href}
                                        data-cy={`plan-cta-${tier.id}`}
                                    >
                                        {tier.cta_label}
                                    </a>
                                </Button>

                                <ul className="space-y-2.5">
                                    {tier.highlights.map((item) => (
                                        <li
                                            key={item}
                                            className="flex items-start gap-2 text-sm"
                                        >
                                            <Check className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                                            <span
                                                className={
                                                    featured
                                                        ? 'text-sidebar-foreground/85'
                                                        : ''
                                                }
                                            >
                                                {item}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </Reveal>
                    );
                })}
            </div>

            <p className="mt-10 text-center text-sm text-muted-foreground">
                Cada plano tem um limite de leads processados por mês. Se
                estourar, o agente pausa até você fazer upgrade.
            </p>
        </section>
    );
}

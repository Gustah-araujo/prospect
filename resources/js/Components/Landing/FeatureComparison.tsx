import { Check, X } from 'lucide-react';

import Reveal from '@/Components/Landing/Reveal';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { LandingFeature, LandingTier } from '@/types/landing';

interface FeatureComparisonProps {
    tiers: LandingTier[];
    features: LandingFeature[];
}

function ValueCell({ value }: { value: boolean | string }) {
    if (value === true) {
        return (
            <span className="inline-flex items-center gap-1.5 text-sm">
                <Check className="size-4 text-emerald-600" />
                <span className="sr-only">sim</span>
            </span>
        );
    }

    if (value === false) {
        return (
            <span className="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                <X className="size-4" />
                <span className="sr-only">não</span>
            </span>
        );
    }

    return <span className="text-sm font-medium">{value}</span>;
}

/** Full feature comparison matrix — the tier table from the controller,
 *  rendered as a scannable table with checks/dashes/literals. */
export default function FeatureComparison({
    tiers,
    features,
}: FeatureComparisonProps) {
    return (
        <section className="border-b bg-muted/30">
            <div className="mx-auto max-w-6xl px-4 py-24">
                <Reveal>
                    <div className="max-w-2xl space-y-4">
                        <h2 className="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">
                            Compare os planos
                        </h2>
                        <p className="text-base text-muted-foreground">
                            Tudo o que está incluído em cada tier, lado a lado.
                        </p>
                    </div>
                </Reveal>

                <Reveal delay={120}>
                    <div
                        data-cy="feature-comparison"
                        className="mt-12 overflow-x-auto rounded-2xl border bg-card"
                    >
                        <Table>
                            <TableHeader>
                                <TableRow className="hover:bg-transparent">
                                    <TableHead className="w-1/2 text-base">
                                        Recurso
                                    </TableHead>
                                    {tiers.map((tier) => (
                                        <TableHead
                                            key={tier.id}
                                            className="text-center text-base"
                                            data-cy={`comparison-col-${tier.id}`}
                                        >
                                            {tier.name}
                                        </TableHead>
                                    ))}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {features.map((feature, index) => (
                                    <TableRow key={feature.label}>
                                        <TableCell className="font-medium">
                                            {feature.label}
                                        </TableCell>
                                        {feature.values.map(
                                            (value, valueIndex) => (
                                                <TableCell
                                                    key={valueIndex}
                                                    className="text-center"
                                                    data-cy={`comparison-cell-${index}-${valueIndex}`}
                                                >
                                                    <ValueCell value={value} />
                                                </TableCell>
                                            ),
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </Reveal>
            </div>
        </section>
    );
}

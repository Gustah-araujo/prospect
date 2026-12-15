/** Pricing model handed over by `LandingController` — see the controller
 *  for the single source of truth (tier table, no credits). */
export interface LandingTier {
    id: string;
    name: string;
    tagline: string;
    /** Monthly price in BRL; null means "custom" (Enterprise). */
    monthly: number | null;
    /** Full annual price in BRL (2 months free); null means custom. */
    annual: number | null;
    /** Renders the "Mais popular" badge and visual emphasis. */
    highlight: boolean;
    /** 3-5 bullet differentiators shown on the card. */
    highlights: string[];
    cta_label: string;
    cta_href: string;
}

/** One row of the feature comparison matrix. `values` follows the tier
 *  order (Starter, Pro, Enterprise): `true` renders a check, `false` a
 *  dash, and a string renders literally (limits, support levels, ...). */
export interface LandingFeature {
    label: string;
    values: (boolean | string)[];
}

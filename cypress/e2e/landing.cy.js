// Landing page (/lp) — public marketing surface, standalone layout.
// Smoke coverage: renders without crash, pricing toggle works, the
// comparison matrix and FAQ are present.
//
// Price assertions match the numeric part only: Intl's pt-BR currency
// format inserts a non-breaking space after "R$", so a literal
// `contain 'R$ 332,50'` would never match.

describe('Landing page (/lp)', () => {
    it('renders the landing page without crashing', () => {
        cy.visit('/lp');

        cy.get('[data-cy="landing-header"]').should('exist');
        cy.get('[data-cy="landing-hero"]').should('be.visible');
        cy.get('[data-cy="how-it-works"]').should('exist');
        cy.get('[data-cy="feature-comparison"]').should('exist');
        cy.get('[data-cy="faq-section"]').should('exist');
        cy.get('[data-cy="final-cta"]').should('exist');
    });

    it('exposes the three pricing tiers', () => {
        cy.visit('/lp');

        cy.get('[data-cy="plan-card-starter"]').should('exist');
        cy.get('[data-cy="plan-card-pro"]').should('exist');
        cy.get('[data-cy="plan-card-enterprise"]').should('exist');
    });

    it('switches between monthly and annual billing', () => {
        cy.visit('/lp');

        // Annual is the default (2 months free).
        cy.get('[data-cy="billing-annual"]').should(
            'have.attr',
            'aria-pressed',
            'true',
        );
        cy.get('[data-cy="plan-price-pro"]').should('contain', '332,50');

        cy.get('[data-cy="billing-monthly"]').click();
        cy.get('[data-cy="billing-monthly"]').should(
            'have.attr',
            'aria-pressed',
            'true',
        );
        cy.get('[data-cy="plan-price-pro"]').should('contain', '399,00');

        cy.get('[data-cy="billing-annual"]').click();
        cy.get('[data-cy="plan-price-pro"]').should('contain', '332,50');
    });

    it('shows the annual saving note on the Pro card', () => {
        cy.visit('/lp');

        cy.get('[data-cy="plan-card-pro"]').should('contain', '3.990,00/ano');
    });

    it('opens a FAQ answer', () => {
        cy.visit('/lp');

        cy.get('[data-cy="faq-item-0"]').within(() => {
            cy.get('button').click();
            cy.contains('Você cancela quando quiser').should('be.visible');
        });
    });
});

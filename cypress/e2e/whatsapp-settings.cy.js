// WhatsApp setup E2E. The served app runs with EVOLUTION_FAKE=true, so the
// Evolution API is simulated in-process: adding a number returns a fake QR
// code and the connection stays "connecting" (no HTTP, no real WhatsApp).
//
// Cada teste cria seu próprio usuário com e-mail único.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

/**
 * Register a user, consume the verification e-mail from Mailpit and open the
 * settings page — where the WhatsApp section lives.
 */
const registerVerifiedAndOpenSettings = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes/);
    });
};

describe('WhatsApp settings — smoke', () => {
    it('renders the WhatsApp section without crashing', () => {
        registerVerifiedAndOpenSettings(uniqueEmail());

        cy.get('[data-cy="whatsapp-card"]').should('be.visible');
        cy.get('[data-cy="whatsapp-empty"]').should('be.visible');
        cy.get('[data-cy="whatsapp-add-button"]').should('be.visible');
    });
});

describe('WhatsApp settings — add number', () => {
    it('adds a number and shows the QR code to pair it', () => {
        registerVerifiedAndOpenSettings(uniqueEmail());

        cy.get('[data-cy="whatsapp-add-button"]').click();
        cy.get('[data-cy="whatsapp-label-input"]').should('be.visible');
        cy.get('[data-cy="whatsapp-label-input"]').type('WhatsApp pessoal');
        cy.get('[data-cy="whatsapp-submit-button"]').click();

        cy.assertToast('success', 'Número adicionado');
        cy.get('[data-cy="whatsapp-qr"]').should('be.visible');
        cy.get('[data-cy="whatsapp-qr-label"]').should(
            'contain',
            'WhatsApp pessoal',
        );
        cy.get('[data-cy="whatsapp-qr-image"]')
            .should('have.attr', 'src')
            .and('match', /^data:image\/png;base64,/);

        // O número aparece na lista como "Conectando" (QR aguardando scan).
        cy.get('[data-cy="whatsapp-number-status"]').should(
            'contain',
            'Conectando',
        );
    });
});

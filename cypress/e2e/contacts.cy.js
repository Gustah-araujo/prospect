// Contacts E2E (spec C1–C6): smoke, create via dialog, search by name and
// e-mail, empty state, edit and delete with confirmation.
//
// Each test registers its own user and creates its own contacts — no shared
// state between tests (unique e-mails via `e2e-${Date.now()}@example.com`).

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

/**
 * Register a user, consume the verification e-mail from Mailpit and open the
 * contacts page. The signed link verifies, logs the user in and redirects to
 * /funnel — then we navigate to /contacts for the scenarios below.
 */
const registerVerifiedAndOpenContacts = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link); // verifies + logs in → /funnel
        cy.url().should('match', /\/funnel/);
        cy.visit('/contacts');
    });
};

/**
 * Create a contact through the backend while the session is active (faster
 * than driving the UI when the creation itself is not the subject). Reload
 * afterwards so the Inertia list picks the row up.
 */
const seedContact = (fields) => {
    cy.get('meta[name="csrf-token"]').then((meta) => {
        cy.request({
            method: 'POST',
            url: '/contacts',
            followRedirect: false,
            headers: { 'X-CSRF-TOKEN': meta.attr('content') },
            form: true,
            body: { phone: '', company: '', notes: '', ...fields },
        });
    });
};

describe('Contacts — smoke', () => {
    it('renders the contacts page without crashing', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenContacts(email);

        cy.get('main').should('exist');
        cy.contains('h1', 'Contatos').should('be.visible');
    });
});

describe('Contacts — create (CNT-01)', () => {
    it('creates a contact through the dialog and lists it', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenContacts(email);
        // The agent-config gate (CONF-03) blocks mutations while the
        // config is pending — complete it through the testing route.
        cy.completeAgentConfig();
        // cy.request does not refresh the Inertia props, and T5 keeps
        // the create button disabled while the page still sees a pending
        // config — reload so the fresh `agent_config.complete` prop
        // re-enables the UI actions.
        cy.reload();

        const contactName = `Ana Silva ${Date.now()}`;
        cy.get('[data-cy="new-contact-button"]').click();
        cy.get('[data-cy="contact-dialog"]').should('be.visible');
        cy.get('[data-cy="contact-name-input"]').type(contactName);
        cy.get('[data-cy="contact-email-input"]').type(
            `ana-${Date.now()}@example.com`,
        );
        cy.get('[data-cy="contact-phone-input"]').type('11999990000');
        cy.get('[data-cy="contact-company-input"]').type('Acme Ltda');
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Contato criado');
        cy.get('[data-cy="contact-dialog"]').should('not.exist');
        cy.get('[data-cy="contact-table"]').should('contain', contactName);
    });
});

describe('Contacts — search (CNT-02)', () => {
    it('filters the list by name and by e-mail', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenContacts(email);
        // Seeding contacts is a mutation — open the gate first.
        cy.completeAgentConfig();

        const ts = Date.now();
        const contactA = `Bruno Costa ${ts}`;
        const contactB = `Carla Dias ${ts}`;
        seedContact({ name: contactA, email: `bruno-${ts}@example.com` });
        seedContact({ name: contactB, email: `carla-${ts}@example.com` });

        // By name. The debounced partial reload resolves while the
        // assertions retry — no fixed wait.
        cy.get('[data-cy="search-input"]').type(contactA);
        cy.get('[data-cy="contact-table"]')
            .should('contain', contactA)
            .and('not.contain', contactB);

        // Clear, wait for the full list to come back, then filter by e-mail.
        cy.get('[data-cy="search-input"]').clear();
        cy.get('[data-cy="contact-table"]').should('contain', contactB);
        cy.get('[data-cy="search-input"]').type(`carla-${ts}@example.com`);
        cy.get('[data-cy="contact-table"]')
            .should('contain', contactB)
            .and('not.contain', contactA);
    });

    it('shows the empty state with a CTA for the first contact', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenContacts(email);

        cy.get('[data-cy="empty-state"]')
            .should('be.visible')
            .and('contain', 'Nenhum contato ainda');
        cy.get('[data-cy="empty-state-cta"]').click();
        cy.get('[data-cy="contact-dialog"]').should('be.visible');
    });
});

describe('Contacts — edit (CNT-03)', () => {
    it('edits a contact and reflects the change in the list', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenContacts(email);
        // Seeding + editing are mutations — open the gate first.
        cy.completeAgentConfig();

        const ts = Date.now();
        const originalName = `Diego Ramos ${ts}`;
        const updatedName = `Diana Prado ${ts}`;
        seedContact({ name: originalName, email: `diego-${ts}@example.com` });
        cy.reload(); // seed ran outside Inertia — refresh the list

        cy.contains('[data-cy="contact-row"]', originalName)
            .find('[data-cy="edit-contact-button"]')
            .click();
        cy.get('[data-cy="contact-dialog"]').should('be.visible');
        cy.get('[data-cy="contact-name-input"]').should(
            'have.value',
            originalName,
        );
        cy.get('[data-cy="contact-name-input"]').clear().type(updatedName);
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Contato atualizado');
        cy.get('[data-cy="contact-table"]')
            .should('contain', updatedName)
            .and('not.contain', originalName);
    });
});

describe('Contacts — delete (CNT-03)', () => {
    it('deletes a contact after confirmation and it leaves the list', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenContacts(email);
        // Seeding + deleting are mutations — open the gate first.
        cy.completeAgentConfig();

        const ts = Date.now();
        const contactName = `Eduarda Lima ${ts}`;
        seedContact({ name: contactName, email: `eduarda-${ts}@example.com` });
        cy.reload(); // seed ran outside Inertia — refresh the list

        cy.contains('[data-cy="contact-row"]', contactName)
            .find('[data-cy="delete-contact-button"]')
            .click();
        cy.get('[data-cy="delete-contact-dialog"]').should('be.visible');
        cy.get('[data-cy="confirm-delete-button"]').click();

        cy.assertToast('success', 'Contato excluído');
        cy.get('[data-cy="delete-contact-dialog"]').should('not.exist');
        cy.contains('[data-cy="contact-row"]', contactName).should('not.exist');
    });
});

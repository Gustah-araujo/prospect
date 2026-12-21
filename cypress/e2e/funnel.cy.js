// Funnel E2E (spec F1–F7): smoke, create via dialog, empty state per column,
// drag-and-drop persistence, optimistic rollback, terminal stage and delete
// with confirmation.
//
// Each test registers its own user and creates its own data — no shared state
// between tests (unique e-mails via `e2e-${Date.now()}@example.com`).
//
// Drag strategy (dragula): real DOM mouse events. dragula starts the drag on
// the first `mousemove` after a left `mousedown` on a card and resolves the
// drop target with document.elementFromPoint at the `mousemove`/`mouseup`
// coordinates, so both events are triggered on the destination column's card
// list (`[data-stage="<stage>"]`) — climbing from `elementFromPoint` hits up
// to the nearest container only goes through parents, and the column wrapper
// is NOT a container. The board horizontally scrolls (sidebar + 5 columns of
// 240px min exceed the 1280px viewport), so the destination is scrolled into
// view first; Cypress computes the event coordinates at trigger time, after
// the scroll settled, and `force: true` skips actionability checks without
// auto-scrolling between mousedown and mousemove.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

const STAGES = ['new', 'contacted', 'proposal', 'won', 'lost'];

const columnSelector = (stage) => `[data-cy="column-${stage}"]`;

// The dragula container (card list) inside a column — drop coordinates must
// land on it (see file header).
const columnListSelector = (stage) =>
    `${columnSelector(stage)} [data-stage="${stage}"]`;

const cardByTitle = (title) =>
    cy.contains('[data-cy="opportunity-card"]', title);

/**
 * Register a user, consume the verification e-mail from Mailpit and open the
 * funnel page. T8: the verification link lands a pending-config user on
 * /onboarding — the board is opened explicitly afterwards (specs that need
 * the config gate open call `cy.completeAgentConfig()` themselves).
 */
const registerVerifiedAndOpenFunnel = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/onboarding/);
        cy.visit('/funnel');
        cy.url().should('match', /\/funnel/);
    });
};

/**
 * Create a contact through the backend while the session is active (faster
 * than driving the UI when the creation itself is not the subject). Reload
 * afterwards so the Inertia props (board + contact combobox) pick the row up.
 */
const seedContact = (fields) => {
    cy.get('meta[name="csrf-token"]').then((meta) => {
        cy.request({
            method: 'POST',
            url: '/contacts',
            followRedirect: false,
            headers: { 'X-CSRF-TOKEN': meta.attr('content') },
            form: true,
            body: { email: '', phone: '', company: '', notes: '', ...fields },
        });
    });
};

/**
 * Create an opportunity through the dialog (PIPE-01 user path). The board
 * re-renders with the new card once the redirect delivers fresh props.
 */
const createOpportunityViaDialog = (contactName, title, value = '1500.50') => {
    cy.get('[data-cy="new-opportunity-button"]').click();
    cy.get('[data-cy="opportunity-dialog"]').should('be.visible');
    cy.get('[data-cy="opportunity-title-input"]').type(title);
    cy.selectCombobox('[data-cy="opportunity-contact-select"]', contactName);
    if (value !== '') {
        cy.get('[data-cy="opportunity-value-input"]').type(value);
    }
    cy.get('[data-cy="submit-button"]').click();

    cy.assertToast('success', 'Oportunidade criada');
    cy.get('[data-cy="opportunity-dialog"]').should('not.exist');
};

/**
 * Full setup for board-interaction tests: verified user, one contact and one
 * opportunity (born in "Novo"). Kept as one helper so every drag test starts
 * from the same state with unique data.
 */
const setupOpportunityInNew = (title) => {
    const email = uniqueEmail();
    const ts = Date.now();
    const contactName = `Contato ${ts}`;

    registerVerifiedAndOpenFunnel(email);
    // The agent-config gate (CONF-03) blocks mutations while the config
    // is pending — complete it through the testing route (T4). Applies to
    // every spec that starts from this helper (drag/rollback/terminal/
    // delete — all mutate data).
    cy.completeAgentConfig();
    seedContact({ name: contactName, email: `contato-${ts}@example.com` });
    cy.reload(); // board + combobox props now include the contact

    createOpportunityViaDialog(contactName, title);
    cy.get(columnSelector('new')).should('contain', title);
};

/**
 * Drag a card into another column with dragula's real event sequence: left
 * mousedown on the card, then mousemove + mouseup on the destination list.
 * The destination is scrolled into view first (board scrolls horizontally —
 * see the file header). `buttons: 1` keeps dragula's `whichMouseButton` happy:
 * a 0-valued `buttons` makes it release the drag mid-move.
 */
const dragCardToColumn = (title, targetStage) => {
    cy.get(columnListSelector(targetStage)).scrollIntoView();
    cardByTitle(title).trigger('mousedown', {
        which: 1,
        button: 0,
        buttons: 1,
        force: true,
    });
    cy.get(columnListSelector(targetStage))
        .trigger('mousemove', {
            which: 1,
            button: 0,
            buttons: 1,
            force: true,
        })
        .trigger('mouseup', {
            which: 1,
            button: 0,
            buttons: 1,
            force: true,
        });
};

describe('Funnel — smoke (PIPE-02)', () => {
    it('renders the board with the five fixed columns', () => {
        registerVerifiedAndOpenFunnel(uniqueEmail());

        cy.get('main').should('exist');
        cy.get('[data-cy="funnel-board"]').should('exist');
        for (const stage of STAGES) {
            cy.get(columnSelector(stage)).should('exist');
        }
    });
});

describe('Funnel — create (PIPE-01)', () => {
    it('creates an opportunity through the dialog and the card is born in "Novo"', () => {
        const email = uniqueEmail();
        const ts = Date.now();
        const contactName = `Ana Silva ${ts}`;
        const title = `Landing page ${ts}`;

        registerVerifiedAndOpenFunnel(email);
        // Seeding the contact + creating the opportunity are mutations —
        // open the agent-config gate first (T4).
        cy.completeAgentConfig();
        seedContact({ name: contactName, email: `ana-${ts}@example.com` });
        cy.reload();

        createOpportunityViaDialog(contactName, title);
        cy.get(columnSelector('new')).should('contain', title);
        // Intl's pt-BR currency inserts a non-breaking space after "R$".
        cy.get('[data-cy="funnel-board"]').should('contain', '1.500,50');
    });
});

describe('Funnel — empty state (PIPE-02)', () => {
    it('shows the empty state on every column without cards', () => {
        registerVerifiedAndOpenFunnel(uniqueEmail());

        for (const stage of STAGES) {
            cy.get(columnSelector(stage)).should(
                'contain',
                'Solte cards aqui.',
            );
        }
    });
});

describe('Funnel — drag persists (PIPE-02)', () => {
    it('drags a card to another column and the position persists after a reload', () => {
        const title = `Landing page ${Date.now()}`;
        setupOpportunityInNew(title);

        cy.intercept('PATCH', '**/opportunities/*/move').as('moveRequest');

        dragCardToColumn(title, 'contacted');

        // Await the persist call before reloading — the stage must survive.
        // The PATCH itself answers 303 (Laravel redirect); Inertia follows it
        // and the final GET re-delivers the board.
        cy.wait('@moveRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('contacted')).should('contain', title);

        cy.reload(); // persistence check — a full page reload re-fetches the board
        cy.get(columnSelector('contacted')).should('contain', title);
        cy.get(columnSelector('new')).should('not.contain', title);
    });
});

describe('Funnel — rollback (PIPE-02)', () => {
    it('rolls the optimistic move back when the persist request fails', () => {
        const title = `Landing page ${Date.now()}`;
        setupOpportunityInNew(title);

        // Force the persist failure through the REAL backend: the intercept
        // rewrites the outgoing `stage` to an invalid value, the backend
        // rejects the move (validation) and redirects with flashed errors,
        // and Inertia surfaces them as page `errors` — exactly the production
        // failure path. A stubbed raw 500 would instead open Inertia 2's
        // error DIALOG, which never reaches the board's `onError`/rollback.
        cy.intercept('PATCH', '**/opportunities/*/move', (req) => {
            const isStringBody = typeof req.body === 'string';
            const body = isStringBody ? JSON.parse(req.body) : req.body;
            body.stage = 'invalid-stage';
            req.body = isStringBody ? JSON.stringify(body) : body;
        }).as('moveRequest');

        dragCardToColumn(title, 'contacted');

        cy.wait('@moveRequest');
        cy.assertToast('error', 'Estágio inválido');

        // The card is back in its original column.
        cy.get(columnSelector('new')).should('contain', title);
        cy.get(columnSelector('contacted')).should('not.contain', title);
    });
});

describe('Funnel — terminal stage (PIPE-03)', () => {
    it('marks the opportunity as closed when dropped into "Ganho"', () => {
        const title = `Landing page ${Date.now()}`;
        setupOpportunityInNew(title);

        cy.intercept('PATCH', '**/opportunities/*/move').as('moveRequest');

        dragCardToColumn(title, 'won');

        cy.wait('@moveRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('won')).should('contain', title);
        // Terminal-stage timestamp is stamped server-side on the move.
        cy.get(columnSelector('won')).contains('Fechado em').should('be.visible');

        cy.reload(); // terminal stage survives the reload
        cy.get(columnSelector('won')).should('contain', title);
        cy.get(columnSelector('won')).contains('Fechado em').should('be.visible');
    });
});

describe('Funnel — delete (PIPE-03)', () => {
    it('deletes an opportunity after confirmation and it leaves the board', () => {
        const title = `Landing page ${Date.now()}`;
        setupOpportunityInNew(title);

        cardByTitle(title).find('[data-cy="card-delete-button"]').click();
        cy.get('[data-cy="delete-opportunity-dialog"]').should('be.visible');
        cy.get('[data-cy="confirm-delete-button"]').click();

        cy.assertToast('success', 'Oportunidade excluída');
        cy.get('[data-cy="delete-opportunity-dialog"]').should('not.exist');
        cy.get('[data-cy="funnel-board"]').should('not.contain', title);
    });
});

describe('Funnel — atualizar', () => {
    it('recarrega o board ao clicar em Atualizar', () => {
        registerVerifiedAndOpenFunnel(uniqueEmail());

        cy.intercept('GET', '/funnel').as('funnelReload');
        cy.get('[data-cy="funnel-refresh-button"]').click();
        cy.wait('@funnelReload')
            .its('response.statusCode')
            .should('eq', 200);
    });
});

// Cypress 16 removed `Cypress.env()`; reading the env through the config
// works on both 15 and 16. `MAILPIT_HOST` lets containerized runs point at
// the compose service name (default: localhost).
const CYPRESS_ENV = Cypress.config('env') ?? {};
const MAILPIT_API = `http://${CYPRESS_ENV.MAILPIT_HOST || 'localhost'}:${CYPRESS_ENV.MAILPIT_PORT || '8025'}/api/v1`;

Cypress.Commands.add(
    'register',
    (email, name = 'Test User', password = 'password123') => {
        cy.visit('/register');
        cy.get('[data-cy="name-input"]').type(name);
        cy.get('[data-cy="email-input"]').type(email);
        cy.get('[data-cy="password-input"]').type(password);
        cy.get('[data-cy="password-confirmation-input"]').type(password);
        cy.get('[data-cy="submit-button"]').click();
        // Wait for the form POST to settle: the SPA redirect only happens
        // after the user row is committed, so a following `login` request
        // cannot race the registration.
        cy.url().should('match', /\/verify-email$/);
    },
);

/**
 * Establish an authenticated session via cy.request instead of the login UI.
 *
 * Why: on Electron, Set-Cookie from XHR responses (a UI form submit) is
 * stored in the browser session but never reaches the proxy cookie jar used
 * by cy.visit/cy.request, so the session is invisible to the next document
 * navigation. cy.request responses DO update the shared jar, which both the
 * browser and cy.visit use. The verification-link document visit (which sets
 * its own session cookie) keeps working the same as before.
 */
Cypress.Commands.add('login', (email, password = 'password123') => {
    cy.clearCookies();
    cy.request('/login').then((resp) => {
        const match = String(resp.body).match(
            /name="csrf-token" content="([^"]+)"/,
        );
        expect(match, 'csrf token found in /login html').to.be.ok;
        cy.request({
            method: 'POST',
            url: '/login',
            followRedirect: false,
            headers: { 'X-CSRF-TOKEN': match[1] },
            form: true,
            body: { email, password },
        });
    });
});

Cypress.Commands.add('getVerificationLink', (email) => {
    return cy
        .request(
            `${MAILPIT_API}/search?kind=to&query=${encodeURIComponent(email)}`,
        )
        .then((resp) => {
            const msg = (resp.body.messages || [])[0];
            if (!msg)
                throw new Error(`No verification email found for ${email}`);
            return cy.request(`${MAILPIT_API}/message/${msg.ID}`);
        })
        .then((resp) => {
            const html = resp.body.HTML || resp.body.Text || '';
            // Laravel's signed route is `/email/verify/{id}/{hash}`.
            const match = html.match(/href="([^"]*\/email\/verify\/[^"]*)"/i);
            if (!match)
                throw new Error('Verification link not found in email body');
            return match[1].replace(/&amp;/g, '&');
        });
});

/**
 * Poll Mailpit until an e-mail containing a link matching `linkRegex`
 * arrives, then return the link.
 *
 * Uses recursive cy.then() chaining (not Cypress.Promise) so retries stay
 * inside Cypress's command queue. Each cy.request() uses failOnStatusCode: false
 * so HTTP errors become retry conditions rather than fatal failures.
 *
 * Fixes flakiness caused by Mailpit being slow under CI load.
 */
const pollMailpitForLink = (email, linkRegex, label, timeoutMs = 30000) => {
    const start = Date.now();

    const extractLink = (html) => {
        const match = html.match(linkRegex);
        return match ? match[1].replace(/&amp;/g, '&') : null;
    };

    const attempt = () => {
        if (Date.now() - start > timeoutMs) {
            throw new Error(
                `E-mail with a ${label} link for ${email} not received within ${timeoutMs}ms`,
            );
        }

        return cy
            .request({
                url: `${MAILPIT_API}/search?kind=to&query=${encodeURIComponent(email)}`,
                failOnStatusCode: false,
                timeout: 10000,
            })
            .then((searchResp) => {
                const msg =
                    searchResp.status === 200 &&
                    (searchResp.body.messages || [])[0];

                if (!msg) {
                    return cy.wait(1000).then(() => attempt());
                }

                return cy
                    .request({
                        url: `${MAILPIT_API}/message/${msg.ID}`,
                        failOnStatusCode: false,
                        timeout: 10000,
                    })
                    .then((msgResp) => {
                        if (msgResp.status !== 200) {
                            return cy.wait(1000).then(() => attempt());
                        }

                        const html =
                            msgResp.body.HTML || msgResp.body.Text || '';
                        const link = extractLink(html);

                        if (!link) {
                            return cy.wait(1000).then(() => attempt());
                        }

                        return link;
                    });
            });
    };

    return attempt();
};

Cypress.Commands.add('waitForVerificationLink', (email, timeoutMs) =>
    pollMailpitForLink(
        email,
        /href="([^"]*\/email\/verify\/[^"]*)"/i,
        'verification',
        timeoutMs,
    ),
);

/**
 * Same polling strategy as waitForVerificationLink, but matches the password
 * reset route in the e-mail body and returns the reset link.
 */
Cypress.Commands.add('waitForPasswordResetLink', (email, timeoutMs) =>
    pollMailpitForLink(email, /href="([^"]*reset-password[^"]*)"/i, 'password reset', timeoutMs),
);

/**
 * Open a Radix combobox (Popover + cmdk Select primitive), click an option,
 * and wait for the popover to fully close.
 *
 * Radix keeps [data-radix-popper-content-wrapper] in the DOM until the close
 * animation finishes, then restores focus to the trigger. Waiting for it to
 * unmount guarantees the focus-return already happened, so a following
 * .type() cannot have its keystrokes stolen by the popover.
 */
Cypress.Commands.add('selectCombobox', (triggerSelector, optionText) => {
    cy.get(triggerSelector).click();
    cy.contains('[role="option"]', optionText).click();
    cy.get('[data-radix-popper-content-wrapper]').should('not.exist');
});

Cypress.Commands.add(
    'assertToast',
    (expectedType = 'success', expectedMessage = null) => {
        cy.window({ timeout: 15000 }).then({ timeout: 15000 }, (win) => {
            // Check the buffer first — catches toasts dispatched before listener attaches.
            // This fixes the race condition where Inertia SPA navigation fires the event
            // before Cypress can register its listener.
            const buffer = win.__toastBuffer || [];
            const alreadyDispatched = buffer.find(
                (t) =>
                    t.type === expectedType &&
                    (!expectedMessage || t.message.includes(expectedMessage)),
            );
            if (alreadyDispatched) {
                return; // Toast was already dispatched — assertion passes immediately.
            }

            // Toast not yet dispatched — listen for it.
            // 12s to accommodate slow actions in heavy DB transactions.
            return new Cypress.Promise((resolve, reject) => {
                const timeout = setTimeout(() => {
                    win.removeEventListener('toast', handler);
                    reject(
                        new Error(
                            `Toast of type "${expectedType}" not found within 12s`,
                        ),
                    );
                }, 12000);

                const handler = (event) => {
                    const { type, message } = event.detail;
                    if (
                        type === expectedType &&
                        (!expectedMessage || message.includes(expectedMessage))
                    ) {
                        clearTimeout(timeout);
                        win.removeEventListener('toast', handler);
                        resolve();
                    }
                };
                win.addEventListener('toast', handler);
            });
        });
    },
);

/**
 * Complete the CURRENTLY LOGGED-IN user's agent config through the
 * testing-only route (T4), bypassing the onboarding chat. After this call
 * the CONF-03 read-only gate is open for the session, so business
 * mutations (create/edit/delete/move) succeed again — Fase 1 setups use
 * it to recover from the gate regression.
 *
 * Must run while an app page is open (auth + verified): the CSRF token is
 * read from the current document's meta tag, the same cy.request pattern
 * as `login`/`seedNotifications`.
 */
Cypress.Commands.add('completeAgentConfig', () => {
    cy.get('meta[name="csrf-token"]').then((meta) => {
        return cy.request({
            method: 'POST',
            url: '/testing/agent-config',
            headers: {
                'X-CSRF-TOKEN': meta.attr('content'),
            },
        });
    });
});

Cypress.Commands.add('seedNotifications', (count = 3, title = null) => {
    return cy.get('meta[name="csrf-token"]').then((meta) => {
        return cy.request({
            method: 'POST',
            url: '/testing/notifications',
            headers: {
                'X-CSRF-TOKEN': meta.attr('content'),
            },
            body: { count, title },
        });
    });
});

Cypress.Commands.add('clearNotifications', () => {
    return cy.get('meta[name="csrf-token"]').then((meta) => {
        return cy.request({
            method: 'DELETE',
            url: '/testing/notifications',
            headers: {
                'X-CSRF-TOKEN': meta.attr('content'),
            },
        });
    });
});

/**
 * WhatsApp E2E setup (T9): the testing-only routes that stand in for the
 * Evolution side. All of them need an app page open (auth + verified) so
 * the CSRF token is read from the document meta tag.
 */

/** Ensure the user has a connected WhatsApp number; returns { instance, number }. */
Cypress.Commands.add('connectWhatsappNumber', () => {
    return cy.get('meta[name="csrf-token"]').then((meta) => {
        return cy
            .request({
                method: 'POST',
                url: '/testing/whatsapp/connect-number',
                headers: {
                    'X-CSRF-TOKEN': meta.attr('content'),
                },
            })
            .then((response) => response.body);
    });
});

/**
 * Inject a lead reply through the real webhook service (T9). The payload
 * mirrors the Evolution `messages.upsert` shape; `remote_jid` must match the
 * conversation's normalized `target_jid` (plain digits, `@s.whatsapp.net`
 * optional) so the service resolves the conversation.
 */
Cypress.Commands.add('seedWhatsappWebhook', (payload) => {
    return cy.get('meta[name="csrf-token"]').then((meta) =>
        cy.request({
            method: 'POST',
            url: '/testing/whatsapp/webhook',
            headers: { 'X-CSRF-TOKEN': meta.attr('content') },
            body: payload,
        }),
    );
});

/** Introspect the Evolution fake: the outbound messages it recorded (T9). */
Cypress.Commands.add('whatsappSentMessages', () => {
    return cy
        .request({ method: 'GET', url: '/testing/whatsapp/sent' })
        .then((response) => response.body.messages);
});

/**
 * Seed a qualified lead (contact + qualificado opportunity) for the current
 * user. Used by the WhatsApp specs whose setup cannot go through the UI: the
 * CONF-03 gate blocks contact/lead creation while the agent config is
 * pending (W6).
 */
Cypress.Commands.add('seedQualifiedLead', ({ name, phone }) => {
    return cy.get('meta[name="csrf-token"]').then((meta) => {
        return cy
            .request({
                method: 'POST',
                url: '/testing/leads',
                headers: {
                    'X-CSRF-TOKEN': meta.attr('content'),
                },
                body: { name, phone },
            })
            .then((response) => response.body);
    });
});

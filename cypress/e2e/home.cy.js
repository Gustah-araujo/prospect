describe('Home', () => {
    it('renders the empty shell without crashing', () => {
        cy.visit('/');

        cy.get('header').should('exist');
        cy.get('main').should('exist');
    });
});

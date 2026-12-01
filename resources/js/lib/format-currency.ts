const BRL_FORMATTER = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});

/** Formats a numeric value as Brazilian currency (e.g. R$ 1.250,00). */
export function formatCurrency(value: number): string {
    return BRL_FORMATTER.format(value);
}

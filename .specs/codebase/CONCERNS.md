# Concerns

## Áreas de atenção

1. **Isolamento multi-conta (crítico)** — nenhum domínio existe ainda; todo model de negócio nasce com user_id + Policy. Testes de cross-user leakage desde o primeiro model.
2. **Sem routes/api.php** — o padrão do projeto é Inertia; decidir cedo se haverá endpoints API ou se tudo fica web (padrão atual: tudo Inertia).
3. **E-mails de verificação em queue** — prod tem worker dedicado; não enviar e-mail sync no request.
4. **Cobertura com baseline** — coverage:check exige manter cobertura acima da baseline; novas features elevam a exigência.
5. **Debt débil**: `Home` é shell vazio — Fase 1 deve substituí-la por destino pós-login (funil ou redirect).

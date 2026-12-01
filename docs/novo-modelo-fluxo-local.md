# Novo modelo de associação — fluxo local de testes

Runbook de validação local das frentes da Fase 1 do novo modelo de associação
(issue #326): wizard de cadastro (2.4), consumo de créditos na inscrição
(2.3/2.1), área da associada (2.5), mudança de plano (2.4) e regras híbridas
de acesso/sync (3.3). **Sem credenciais reais** — usa a conta de teste do
sandbox do CRM (`docs/api-plano-associacao.md` no plugin Dynamics).

Documentação complementar:

- Camada de APIs e contratos do CRM: `plugins/EthosDynamics365IntegrationPlugin/ethos-dynamics-365-integration/docs/api-plano-associacao.md`
- Fluxo Getnet (2.2): `docs/getnet-fluxo-local.md` (runbook próprio)
- Sincronização: `docs/sincronizacao-crm.md`
- Checklist de entregáveis: issue #326

## Estado das validações que originaram este runbook (26–27/11/2026)

| Frente | Validação | Resultado |
|---|---|---|
| 2.4 wizard | render dos planos reais do CRM, clique/estado, submit criando e atualizando grupo (nível neutro 11), restore da escolha, janela de transição via meta (`my-plan` → "Ethos Agir") | ✅ E2E local (browser + curl) |
| 2.3/2.1 inscrição | gate liberado, cortesia NÃO, participante com parceria + empresa + `Pago`/`CREDITO` + qtd 1, sem checkout, dedup | ✅ E2E real no sandbox; **débito automático não observável — DEV-0007 em desenvolvimento** |
| 2.4 mudança de plano | incident com área/tipo/descrição estruturada ("Plano desejado: X") via POST real; hardening de sanitização (tags/CRLF/limites) | ✅ E2E real |
| 3.3 híbrido | `get_pmpro_plan()` pela parceria real; meta de interesse na janela; dual-read com Entity sintética (lookup/string/legado) | ✅ |
| 3.3 vigência | funções puras + guard de login | ✅ (mensagem completa de expiração depende de parceria vencida no sandbox) |

## Pré-requisitos

1. `docker compose up -d` (wordpress, mariadb, mailhog, watcher) na raiz do repo.
2. Plugin **EthosDynamics365IntegrationPlugin** ativo com credenciais do
   sandbox no painel (opção `msdyncrm_options`).
3. CRM sandbox acessível — a conta de teste "Hacklab v2" (CNPJ
   `81.312.005/0001-51`) com parceria ativa e saldos por faixa.
4. Dump de produção carregado (eventos com `entity_fut_projeto`) — ao menos
   um evento **pago com faixa** (ex.: `/evento/due-diligence-em-direitos-humanos-2026/`, faixa C).

## Setup do cenário

O script monta org + gestor + colaborador apontando para a conta de teste e
imprime URLs e credenciais (idempotente; GUIDs resolvidos no sandbox a cada
execução):

```bash
docker cp dev-scripts/test-cenario-novo-modelo.php ethos-site-wordpress-1:/tmp/
docker compose exec -T -e MODE=setup   wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
docker compose exec -T -e MODE=status  wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
docker compose exec -T -e MODE=cleanup wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root   # quando terminar
```

Credenciais do cenário: gestor `e2e.nm.gestor` · colaborador `e2e.nm.colab` ·
senha `testes-novo-modelo`. Login: `http://localhost:8090/wp-login.php`.

## C1 — Wizard de cadastro com os planos do CRM (2.4)

> **Atenção**: a página pública `/associar-se/` NÃO é o wizard — é o fluxo
> legado do plugin `ethos-associados` (SOAP, planos antigos hardcoded,
> "CNPJ + Plano + Solicitar"). O wizard do novo modelo começa em
> `/dados-da-empresa/`.

1. **Sem login** (wizard é para novos cadastros): abrir
   `http://localhost:8090/dados-da-empresa/` e completar os steps 1–2 com
   um e-mail **novo** (dados quaisquer; guarda o `?transaction=` da URL).
2. Step 3 (`/confirme-o-plano-selecionado/?transaction=…`): esperar **3
   cards** (ETHOS AGIR / AVANÇAR / TRANSFORMAR, com créditos por faixa e
   desconto) + card **Institucional** com "Fale com a gente" (sem seleção).
3. Selecionar um plano → "Continuar" → step 4 (pagamento — opcional, skip).
4. Verificação pós-submit:

```bash
docker compose exec -T -e MODE=wizard-check wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

   Esperado: `interesse: <guid>` (o plano escolhido), `grupo: N`,
   `nivel do grupo: 11 (esperado 11 = neutro)` e `plano correspondente:
   ETHOS …`.
5. **Restore**: voltar ao step 3 pela URL com o `transaction` → o card
   escolhido volta marcado (meta de interesse).
6. **Pré-seleção de campanha**: `/confirme-o-plano-selecionado/?kit=ethos-transformar`
   → TRANSFORMAR pré-selecionado.
7. **Fail-closed**: limpar o cache dos planos e simular CRM fora → aviso
   "não foi possível carregar os planos" no lugar dos cards:

```bash
docker compose exec -T -e MODE=caches-limpar wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

   (com o CRM no ar o aviso só aparece se a action falhar; o comportamento
   é o esperado — nenhum card com dados vazios.)

## C2 — Inscrição em evento pago coberta por crédito (2.3/2.1)

1. Logar como `e2e.nm.gestor` → abrir o evento elegível
   (`/evento/due-diligence-em-direitos-humanos-2026/`).
2. Inscrever-se: o formulário passa pelo gate (saldo na faixa + vigência) e,
   no envio, a inscrição é confirmada **sem checkout** ("Inscrição realizada
   com sucesso!") — o crédito da parceria cobre a vaga.
3. Verificar a participante no CRM (parceria vinculada, Pago/CREDITO, qtd 1):

```bash
docker compose exec -T -e MODE=inscricao-check wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

4. **Cleanup da participante de teste** (não deixar sujeira no sandbox):

```bash
docker compose exec -T -e MODE=inscricao-check -e DELETE=1 wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

Notas:
- **Débito automático (DEV-0007): VALIDADO (30/11)** — os plugins da I4D
  estão ativos no sandbox (`ContabilizacaoInscricaoPlugin` na criação da
  `fut_participante`, PostOp/assíncrono; transação criada pelo próprio CRM
  em ~20s, vinculada à inscrição via `_i4d_inscricao_value`). O consumo
  assíncrono **não bloqueia** a criação: **reconsultar o saldo/saldo após
  um intervalo**, não esperar mudança imediata (resposta I4D 30/11 +
  validação empírica). Estorno via `estornar_transacao()` testado contra
  transação gerada pelo plugin (RQ-0005 OK).
- **Evento elegível pago**: os elegíveis do dump "expiram" — o TEC filtra
  queries de `tribe_events` por `end_date >= hoje`, e o runbook original
  apontava o due-diligence (encerrado). Se `MODE=status` listar "nenhum",
  criar um evento pago novo com projeto válido no sandbox (como o "Evento
  Teste (Sem Faixa)" foi criado para o gratuito).
- Associada **legada** (sem parceria no CRM) e público geral seguem o fluxo
  atual (cortesia legada / checkout) — reproduzível com um user cuja org não
  tenha CNPJ de parceria. Confirmado pela I4D (30/11): o consumo assíncrono
  **não bloqueia** criações sem parceria.
- Bloqueios (sem saldo na faixa / vigência encerrada): verificação assistida
  em C5; o E2E completo exige parceria vencida/sem saldo no sandbox.

## C2b — Inscrição em evento gratuito de associada (2.3)

> Implementado em 30/11: o site envia `fut_int_quantidade_adquirida=1`
> para gratuitas de associadas com parceria vigente
> (`get_event_gratuita_context()` em `form.php` + ramo gratuito do
> `crm.php`) — é esse campo que dispara a transação **"Atividade Gratuita"**
> (coeficiente 0, sem consumo) no CRM; a parceria é resolvida lá pela
> empresa da participante. Visitantes e legadas seguem sem o campo.

1. Logar como `e2e.nm.gestor` → abrir o evento gratuito elegível — o slug
   é impresso pelo `MODE=gratuita-check` abaixo (ex.: "Evento Teste (Sem
   Faixa)" ou um evento de teste criado recentemente; precisa ser gratuito,
   não-legado e com projeto existente no sandbox).
2. Inscrever-se (formulário comum, sem checkout): "Inscrição realizada com
   sucesso!".
3. Verificar ~30s depois a participante (quantidade 1) e a transação
   "Atividade Gratuita" vinculada:

```bash
docker compose exec -T -e MODE=gratuita-check wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

   Esperado: participante com `qtd_adquirida: 1` e `transacao: Atividade
   Gratuita (coef 0)` — e o **saldo inalterado** em `MODE=status`.

4. **Cleanup da participante de teste**:

```bash
docker compose exec -T -e MODE=gratuita-check -e DELETE=1 wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

   (a transação gratuita fica no ledger como registro de teste — sem
   impacto no saldo; mesma prática da I4D nos testes deles.)

## C3 — Área da associada (2.5)

Logado como `e2e.nm.gestor`:

1. `http://localhost:8090/associados/` → bloco **my-balance**: saldo por
   faixa, total consumido (derivado da composição do plano) e vigência
   (`dataFim` da parceria).
2. Bloco **my-plan**: "Ethos Transformar" (nome do plano da parceria) +
   botão **"Alterar plano"** (só para gestores — confirmar que o
   colaborador `e2e.nm.colab` não o vê).

## C4 — Mudança de plano (2.4)

1. No my-plan (gestor), clicar **"Alterar plano"** → formulário de
   solicitações com assunto **pré-selecionado** ("Mudança de plano") e o
   campo **"Plano desejado"** visível (3 planos + "Quero orientação").
2. Escolher um plano, título e descrição → enviar → redirect para
   `/solicitacao-enviada/`.
3. Verificar o incident no CRM (área Relacionamento e Captação, tipo
   Associação, descrição encabeçada por "Plano desejado: X"):

```bash
docker compose exec -T -e MODE=incident-check wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

4. **Cleanup** do incident de teste — copie o `incidentid` listado acima
   (o seu, criado há instantes) e substitua no comando:

```bash
docker compose exec -T -e MODE=incident-check -e INCIDENT_ID=<guid> wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

Hardening (opcional, validado em 27/11): título com tags `<b>` → chega limpo;
título com 250 caracteres → "Title is too long". Payload agressivo
(`<script>`, `BCC:`) é bloqueado pelo WAF (403) antes do WP.

## C5 — Vigência e regras híbridas (3.3)

1. **Login** do gestor: entra sem bloqueio (parceria vigente até 31/12/2026).
2. Verificação assistida das funções puras de bloqueio (sem depender de
   dado vencido no sandbox):

```bash
docker compose exec -T -e MODE=regras wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

3. `MODE=status` do cenário confirma o híbrido: `get_pmpro_plan` →
   `ethos-transformar` (parceria prevalece; membros sem parceria caem no
   legado por nível).

## C6 — Dual-read do sync (3.3)

Verificação assistida com Entity sintética (contas reais do sync chegam via
FetchXML com todas as colunas):

```bash
docker compose exec -T -e MODE=dual-read wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
```

## Caches relevantes

| O quê | Chave transient | TTL |
|---|---|---|
| Saldo da parceria | `saldo_associacao_<sha1(cnpj)>` | curto (~60s; gate consulta com bypass) |
| Planos disponíveis | `assoc_planos_disponiveis` | 12h (filtro `hacklabr/composicao_plano_cache_ttl`) |
| Faixas | `assoc_faixas` | 12h |
| Composição por plano | `assoc_composicao_plano_<sha1>` | 12h |
| Faixa do projeto (evento) | `assoc_faixa_projeto_<sha1>` | longo |

Limpar todos de uma vez: `MODE=caches-limpar` (recbem o comando no C1-7).
Listar: `docker compose exec -T wordpress wp transient list --search=assoc_ --allow-root`.

## Troubleshooting (achados reais)

- **Testes via `wp eval`**: `filter_input()` ignora `$_POST`/`$_GET`
  modificados em runtime — para E2E de submit usar **POST HTTP real**
  (curl com cookie de login, ver histórico da issue #326). Além disso,
  `docker compose exec` **expande `$variavel` PHP** em `wp eval '...'`
  inline (quebra o código) — por isso as verificações deste runbook são
  modos do script de cenário, não one-liners.
- **WAF (Wordfence)**: payloads agressivos (`<script>`, `BCC:`) retornam
  403 antes do WP — para exercitar a sanitização do código, usar tags
  neutras (`<b>`).
- **WP 6.6.12 local**: `get_user()` só existe no WP ≥ 6.7 — sempre
  `get_userdata()` (funções novas do core: conferir `wp core version`).
- **OData**: strings no `$filter` exigem aspas simples (`eq '81312...'`);
  datetime idem; `get_crm_entities` (QueryByAttribute) não aceita campos de
  lookup `_value` — usar `executeWebRequest` direto.
- **CRM fora do ar**: wizard mostra aviso (fail-closed), gate libera o fluxo
  legado, `my-balance`/`my-plan` não renderizam — nenhum erro fatal.
- **Eventos do dump**: GUIDs de `entity_fut_projeto` podem não existir no
  sandbox ("Entity Does Not Exist" na inscrição) — usar os elegíveis do
  `MODE=status`.

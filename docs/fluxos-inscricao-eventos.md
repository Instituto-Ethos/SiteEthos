# Fluxos de inscrição em eventos - regras e resultados

Referência dos fluxos de inscrição conforme implementado (09/12/2026): as regras de decisão e o resultado de cada combinação de
**tipo de evento × perfil da pessoa**.

## 1. Fontes de verdade

| Regra | Fonte | Leitura |
|---|---|---|
| Vigência da associação | parceria no CRM (`dataFim`) | API de saldo, por CNPJ |
| Saldo por faixa | API de saldo (`i4d_consultar_saldo`) | por CNPJ, cache ~60s |
| "Consumir créditos" | **`i4d_consumircreditos`** do projeto ("consumir faixa" no cadastro) | 1 consulta com a faixa, cache 12h |
| Faixa da atividade | `i4d_faixa` do projeto (A/B/C) | idem |
| Exclusivo de associadas | meta do evento `i4d_apenas_para_associados` | espelho local |
| Evento pago | meta do evento `fut_pago` | espelho local |
| Legado (SOAP) | evento criado antes de 02/06/2026 | fluxo antigo, fora deste doc |

**Importante**: ter faixa **não basta** para consumir - o switch `i4d_consumircreditos` governa o universo de créditos (existem projetos com faixa e consumir=Não, e 1090 legados sem faixa).

## 2. Como o site identifica quem está se inscrevendo

1. **Logada**: usuário WP → organização (`_pmpro_group`) → CNPJ → saldo/parceria.
2. **Deslogada - identificada pelo formulário** (em regra, afeta bloqueios;
   há exceção específica para cobertura por crédito, detalhada abaixo):
   - CNPJ declarado no formulário → saldo direto;
   - CPF → usuário WP espelhado (meta `cpf`) → organização;
   - CPF → contato no CRM (`fut_st_cpf` → `parentcustomerid`) → organização local.
3. **Deslogada não identificável**: tratada como público geral.

Na criação da inscrição, quando ainda não há contato vinculado ao usuário WP, `resolve_registration_contact()` seleciona a pessoa no CRM nesta ordem efetiva:

1. **CPF**, com ou sem máscara; em duplicidade, vence o `modifiedon` mais recente;
2. **E-mail + nome exato normalizado** (acentos, caixa e espaços são ignorados);
3. **Somente e-mail**, sem similaridade de nome; vence o `modifiedon` mais recente.

O caminho por e-mail aceita apenas contatos sem CPF: um contato com CPF divergente é descartado tanto pelo filtro da consulta quanto pela defesa em `resolve_registration_contact()`. **CNPJ não participa da seleção da pessoa**; ele pertence à verificação da organização/associação, incluindo vínculo, vigência e saldo.

CNPJ/CPF do formulário são autodeclarados e, em regra, **só bloqueiam, nunca liberam** benefícios. A exceção aprovada é a cobertura por crédito em evento **pago, consumir=Sim e com faixa**: quando há match com a empresa, parceria vigente e saldo na faixa, a inscrição do visitante nasce `Pago` + `CREDITO`, com parceria e sem checkout. Sem saldo ou sem match, o fluxo atual é preservado. Essa exceção **não libera desconto do plano nem demais benefícios** para visitantes.

## 3. Ordem dos porteiros (gates)

### 3.1 Renderização da página do evento (`wrap_event_registration_form`)

1. **Já inscrita** (logada, inscrição confirmada) → resumo da inscrição no lugar do formulário;
2. **Exclusividade proativa** (evento exclusivo): deslogada ou logada sem vínculo com empresa (org/conta) → **formulário oculto** + "Este evento é exclusivo para associados.";
3. **Gate de associação** (evento exclusivo **ou** consumir=Sim): vigência encerrada → formulário oculto + aviso de vigência; vigente sem saldo na faixa em **gratuito** consumir=Sim → formulário oculto + "Saldo insuficiente... Faixa X";
4. **Disponibilidade** (datas de inscrição, vagas, inativo, web) → "Registrations are closed";
5. Senão: formulário (+ dica de login para deslogada; + **aviso de créditos esgotados** em pago consumir=Sim sem saldo na faixa: "Seus créditos da Faixa X acabaram: a inscrição seguirá para o pagamento." — com o desconto do plano somado quando houver).

### 3.2 Submit (`validate_event_registration_form` → `create_registration`)

1. Validação de campos (CPF, e-mails, endereço em pago, captcha);
2. Voucher preenchido (pago) → validação do voucher;
3. **Gate de associação** (mesmas regras do render, saldo consultado fresh + identidade do formulário para deslogadas) → bloqueia com form preservado;
4. Criação (`create_registration`): exclusividade (contato com user WP), situação financeira "Adimplente Congelada" (exclusivos), duplicidade (reabertura/replace de pendências), vagas em tempo real;
5. Cobertura/desconto: crédito → voucher → cortesia legada → checkout.

## 4. Matriz de resultados

### 4.1 Evento **pago**, consumir=Sim (com faixa)

| Perfil | Resultado |
|---|---|
| Logada, vigente, **com saldo na faixa** | Inscrição `Pago` + `CREDITO`, parceria vinculada, **sem checkout**; DEV-0007 debita 1 crédito (assíncrono) |
| Logada, vigente, **sem saldo na faixa** | Formulário + **aviso** "Seus créditos da Faixa X acabaram: a inscrição seguirá para o pagamento." (com o desconto do plano somado ao aviso quando houver) → checkout com desconto (Fase 2) ou preço cheio — o valor só aparece na etapa de pagamento |
| Logada **vencida** | Bloqueio de vigência (render e submit) |
| Logada legada (PMPro) | Cortesia (dentro do limite do plano/tipo) ou checkout com desconto hardcoded |
| Deslogada identificada **vencida** | Bloqueio de vigência no submit (CNPJ/CPF do form) |
| Deslogada identificada, vigente | Sem crédito/desconto (benefícios exigem login) → checkout a preço cheio |
| Deslogada não identificável / público | Checkout a preço cheio (ou com desconto estudante/professor) |

### 4.2 Evento **pago**, consumir=Não (ou sem faixa)

Fora do universo de créditos - nenhum gate de associação, sem cobertura por crédito, sem badge. Checkout com desconto do plano para associadas vigentes
(benefício do plano, não do crédito) ou preço cheio. Vencida paga cheio (sem desconto - exige vigência).

### 4.3 Evento **gratuito**, consumir=Sim (com faixa)

| Perfil | Resultado |
|---|---|
| Logada, vigente, **com saldo na faixa** | Sucesso + `qtd_adquirida=1` → transação "Atividade Gratuita" no CRM (coeficiente: pendência I4D) |
| Logada, vigente, **sem saldo na faixa** | **Bloqueio** "Saldo insuficiente... Faixa X" (render e submit - sem checkout de fallback) |
| Logada **vencida** | Bloqueio de vigência (render e submit) |
| Deslogada identificada, vigente, com saldo | Sucesso + `qtd_adquirida=1` + `fut_lk_empresa` → mesma transação da logada (simetria) |
| Deslogada identificada, sem saldo/vencida | Bloqueio (saldo/vigência) no submit |
| Deslogada não identificável / público | Sucesso sem transação (C-01) |
| Logada legada | Sucesso sem transação |

### 4.4 Evento **gratuito**, consumir=Não (ou sem faixa)

Fluxo aberto a todos: sucesso sem exigência de saldo/vigência, sem transação (exceto associadas vigentes identificadas, que levam `qtd_adquirida` - o CRM decide o registro pela empresa).

### 4.5 Evento **exclusivo de associadas** (gratuito ou pago, combinável)

1. **Render**: deslogada ou logada sem vínculo com empresa → formulário oculto ("exclusivo para associados") - não-vinculadas nem visualizam a possibilidade;
2. **Submit**: mesmo com acesso direto ao link, não-vinculadas são barradas (exclusividade da criação + gates de vigência/saldo);
3. Vinculadas: seguem as regras de 4.1–4.4 conforme pago/gratuito e consumir - vencida vê o bloqueio de vigência (não o de exclusividade); situação financeira "Adimplente Congelada" também bloqueia.

## 5. Pagamento e desconto (eventos pagos)

- **Preço**: ponto único `calculate_event_price()` (plugin de pagamentos): cortesia → desconto do plano (novo modelo via API de saldo, % máximo `i4d_desconto`; legado hardcoded por slug PMPro; override por evento) → estudante (default 50%);
- **Desconto do novo modelo** aplica-se a associada **vigente** (exige vigência), independente de consumir créditos; o **aviso no formulário** aparece apenas em pago consumir=Sim sem saldo na faixa — informa que os créditos acabaram e que a inscrição seguirá para o pagamento, somando o desconto do plano quando houver (dados com cache curto ~60s, sem chamada de API por page view; o preço em si só aparece na etapa de pagamento);
- **Checkout Getnet**: participante nasce "Sem status" com campos financeiros; webhook fecha o ciclo (idempotente, downgrade bloqueado); re-checkout pela página de status com valor gravado.

## 6. Funções-chave

| Função | Onde | Papel |
|---|---|---|
| `event_requires_association_or_credits()` | tema `events/form.php` | escopo do gate: exclusivo OU consumir=Sim+faixa |
| `get_event_project_credit_data()` | tema | faixa + switch do projeto (cache) |
| `obter_credito_do_projeto()` | plugin Dynamics | leitura única de `i4d_faixa` + `i4d_consumircreditos` |
| `get_user_association_context()` | tema | associação da logada (org → CNPJ → saldo) |
| `get_form_association_context()` | tema | associação da deslogada pelo formulário (3 camadas) |
| `check_event_membership_availability()` | tema | bloqueio de vigência e de saldo (render + submit) |
| `check_event_exclusivity_availability()` | tema | exclusividade proativa (render) |
| `get_event_balance_context()` | tema | cobertura por crédito (pago consumir=Sim) |
| `get_event_gratuita_context()` | tema | transação gratuita (logada ou identificada vigente) |
| `parceria_esta_vigente()` / `tem_saldo_na_faixa()` | plugin Dynamics | funções puras de decisão |

## 7. Pendências externas (I4D)

1. **Coeficiente da transação gratuita**: debitar 1 crédito em atividades consumir=Sim ou manter coeficiente 0 (hoje "Atividade Gratuita" não debita). O gate de saldo do site é a linha de frente de UX de qualquer forma;
2. **DEV-0007 respeitar `i4d_consumircreditos`**: confirmar que o consumo automático segue o switch do projeto (revalidar o E2E de cobertura com evento consumir=Sim).

## 8. Caches

| Dado | TTL |
|---|---|
| Saldo/parceria (por CNPJ) | ~60s (bypass no submit) |
| Faixa + consumir do projeto | 12h (`hacklabr/composicao_plano_cache_ttl`) |
| Contagem de vagas | 2min (stale de 1h em degradação) |
| Contato CRM por CPF | 6h (compartilhado com a criação) |

## 9. Diagnóstico (debug on-demand)

Sem logs permanentes em page view — para investigar "por que o aviso/bloqueio
(não) apareceu?", rodar no pod/staging (padrão heredoc + `wp eval-file`):

```bash
POST_ID=185134 CNPJ=88882222000100 wp eval-file dev-scripts/diag-gate-inscricao.php --allow-root
# ou SLUG=evento-teste-faixa-b-i4d-pago CNPJ=88.882.222/0001-51 ...
```

Imprime, por evento × usuárias da organização: o projeto (faixa + switch
`consumir`), a associação (parceria/vigência/saldos por faixa), o desconto do
plano, os vereditos dos gates e se o aviso de créditos esgotados renderizaria
(lógica idêntica ao render). As causas comuns que ele revela: plugin Dynamics
< 0.16.0 (`credito NULL` — fail-open), `consome=false`/sem faixa, saldo na
faixa > 0 (sem aviso, o submit cobre por crédito), vigência encerrada ou
`association NULL` (sem vínculo/API fora).

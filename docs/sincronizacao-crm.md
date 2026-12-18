# Sincronização CRM → WordPress (Migração Incremental)

Este documento descreve o comportamento da sincronização incremental entre o
Dynamics 365 (fonte de verdade) e o WordPress: contas, contatos **e eventos**
(`fut_projeto`). Escopo: **apenas o caminho incremental** — o delta sync
horário e a reconciliação semanal (ambos no tema, `library/crm/cron.php`)
estão planejados para remoção e não são cobertos aqui. A importação de
eventos que antes vivia só no delta legado agora faz parte do ciclo
incremental.

## Visão geral

O CRM espelha três tipos de registro para o WP:

| Registro no CRM | Espelho no WP |
|---|---|
| Conta (organização) | Post `organizacao` + dados + grupo de associação (PMPro) |
| Contato (pessoa) | Usuário + dados + vínculo ao grupo da organização |
| Evento (`fut_projeto`) | Post `tribe_events` (The Events Calendar) + metas `_ethos_crm:*` |

## Quando roda

| Mecanismo | Gatilho |
|---|---|
| Migração incremental diária | Todo dia às **02:00** (fuso de Brasília), via cron do servidor: inicia o ciclo e processa a primeira página |
| Avanço do ciclo | Evento recorrente a cada **5 minutos** (`ethos_migration\run_chunk`): processa **uma página do ciclo** por execução — contas + contatos (20 por página) na fase de contas, `fut_projeto` (100 por página) na fase de eventos — até completar o ciclo |
| Execução manual | `wp incremental-migration` (ou `wp incremental-migration --force`) — processa o ciclo inteiro em um único processo, chunk por chunk |
| Proteção contra sobreposição | Bloqueio por chunk (15 min); um tick que encontra o anterior em andamento é ignorado |

O agendamento dos eventos (início diário e tick de chunks) é feito pelo tema
(`library/cron.php`); o plugin executa.

## Ciclos, chunks e o cursor de páginas

A migração roda em **ciclos** com **duas fases**: primeiro uma iteração
completa pelas contas ativas do CRM (e seus contatos), depois uma iteração
pelos eventos (`fut_projeto`). Cada fase é dividida em **chunks** de uma
página. O estado do ciclo — fase atual, página, contadores e lista de contas
ativas já vistas — fica persistido na opção `_ethos_migration_cycle`, e a
página é um **cursor numérico estável** (paginação FetchXML por número de
página, sem cookie opaco): ele sobrevive entre execuções e pode ser repetido a
qualquer momento.

Comportamentos importantes:

- **Continuação automática**: se um chunk morre no meio (fatal, reinício), o
  próximo tick retoma da última página persistida (da fase em que o ciclo
  estava); páginas parcialmente processadas são refeitas sem risco (a
  importação é idempotente).
- **Falhas de leitura do CRM**: a mesma página é tentada até 3 vezes
  seguidas; esgotadas as tentativas, o ciclo é **abortado sem executar a
  limpeza** e a próxima janela diária começa um ciclo novo.
- **Ciclo travado**: ciclos com mais de 20 horas são descartados pelo tick.
- **Mudança de formato da consulta**: um deploy que altere filtros, ordem ou
  tamanho de página de **qualquer uma das fases** muda a assinatura da
  consulta; o ciclo em andamento é reiniciado da página 1 (fase de contas) em
  vez de continuar sobre offsets inconsistentes.
- **Pré-filtro no CRM**: a consulta de contas já filtra
  `statecode = 0` e `fut_pl_associacao ∈ {Associado (969830000), Grupo
  Econômico (969830006)}` (enum `AccountAssociation`, no tema); a verificação
  PHP (`is_active_account`) permanece como guarda adicional. A consulta de
  eventos **não filtra nada** de propósito: eventos inativos (`statuscode = 2`)
  precisam chegar ao importer para que seus posts sejam removidos no WP (ver
  regras de eventos abaixo).

## O que é "ativo"

- **Conta ativa:** conta ativa no CRM **e** com status de associação = *Associado* ou *Grupo Econômico*.
- **Contato ativo:** contato ativo no CRM **e** que pertence a uma conta ativa.

Contas ou contatos que deixam de atender a essas condições são tratados como
"inativos" e seguem para remoção (ver regras abaixo).

## Regras — Contas (organizações)

| Situação | Ação |
|---|---|
| Não existe no WP e é ativa | **Criar** a organização (post, dados e grupo de associação) |
| Existe no WP, é ativa e houve alteração no CRM desde a última sincronização (ou o post não está publicado) | **Atualizar** dados — publica novamente posts que foram para a lixeira — e ajusta o grupo (contato primário, alternativos, aprovador, usuários vinculados) |
| Existe no WP, é ativa e **nada mudou** no CRM | **Nada** (pula) |
| Existe no WP mas não é mais ativa | **Remover**: a organização, o grupo de associação e os usuários vinculados são excluídos definitivamente |
| Não existe no WP e não é ativa | Nada |
| Sem CNPJ cadastrado no CRM | Pula com aviso no log — a conta conta como ativa, portanto **nunca é removida** pela limpeza. O CNPJ vem de `fut_st_cnpjsemmascara`; se vazio, de `fut_st_cnpj` sem a máscara (contas cadastradas direto no CRM, sem qualificação de lead, podem ter só o campo mascarado). Posts importados antes desse fallback ficaram com a meta `cnpj` vazia: `wp ethos-crm repair-cnpj --dry-run` lista e `wp ethos-crm repair-cnpj` repara, sem roundtrip ao CRM |

## Regras — Contatos (usuários)

| Situação | Ação |
|---|---|
| Não existe no WP e é ativo | **Criar** o usuário e vinculá-lo ao grupo da organização |
| Existe no WP, é ativo e houve alteração no CRM desde a última sincronização | **Atualizar** os dados — **a senha nunca é alterada** |
| Existe no WP, é ativo e **nada mudou** no CRM | **Nada** (pula) |
| Existe no WP mas não é mais ativo | **Remover** o usuário e seu vínculo ao grupo (exclusão definitiva) |
| Não existe no WP e não é ativo | Nada |

Cada usuário é identificado pelo seu contato e conta de origem no CRM
(metas `_ethos_crm_contact_id` e `_ethos_crm_account_id`).

## Regras — Eventos (`tribe_events`)

Cada evento do CRM é identificado no WP pela meta `entity_fut_projeto`. A
consulta da fase de eventos não filtra nada — os casos abaixo cobrem
inclusive registros inativos.

| Situação | Ação |
|---|---|
| Não existe no WP, tem datas de realização/término e não está inativo | **Criar** o post `tribe_events` (publicado) com datas, URL e valor de inscrição mapeados para o TEC |
| Existe no WP, houve alteração no CRM desde a última sincronização | **Atualizar** dados — título e conteúdo editados manualmente no WP **não são sobrescritos** (metas `_ethos_title_updated` / `_ethos_content_updated`) |
| Existe no WP e **nada mudou** no CRM | **Nada** (pula) |
| Ficou inativo no CRM (`statuscode = 2`) | **Remover** o post do WP (exclusão definitiva) quando o evento passa pelo ciclo |
| Sem datas de realização/término no CRM | Pula com aviso no log — o TEC não tem como montar a agenda sem elas |
| Sem `statuscode` inativo, mas sem datas e já existente no WP | Pula com aviso no log (as datas do post não são tocadas) |

**Não há limpeza de eventos ao fim do ciclo**: a remoção de eventos
inativos acontece inline, quando o evento inativo passa pela fase de eventos
(update encontra `statuscode = 2` e exclui o post). Eventos que deixam de ser
retornados pela consulta (excluídos de vez no CRM) não são rastreados —
comportamento herdado do delta legado.

## Como o sistema sabe que algo mudou

Ao sincronizar um registro, o WP guarda a data da última alteração que o CRM
informa para ele. Na execução seguinte, se essa data for a mesma, o registro é
pulado: nada mudou desde a última sincronização. Essa data fica gravada
automaticamente na meta `_ethos_crm:modifiedon` — não exige configuração nem
preparação do banco.

A execução com `--force` (`wp incremental-migration --force`) ignora essa
verificação e re-sincroniza tudo: dados, grupos e vínculos de usuários e
dados dos eventos (título/conteúdo editados manualmente continuam
protegidos).

### Runbook: mudanças de mapeamento

Após qualquer deploy que altere como os dados do CRM são gravados no WP — o
que muda os parse functions ou seus helpers de transformação (`CompanySize`,
`Plan`, `compute_contact_role`, `generate_unique_email`,
`is_subsidiary_company`, `format_meta_value`, `format_iso8601_to_events`,
`format_currency_value`) — rodar **uma vez**:

```bash
wp incremental-migration --force
```

Sem isso, registros já sincronizados mantêm os dados no formato antigo até que
o CRM os altere.

## Limpeza de organizações inativas e travas de segurança

Ao fim de cada **ciclo**, as organizações publicadas no WP são comparadas com as
contas ativas vistas ao longo do ciclo. O que não apareceu como ativo é removido. Para
evitar remoções indevidas, a limpeza **é cancelada automaticamente** quando:

- nenhuma conta ativa foi encontrada na rodada (indício de falha de conexão
  com o CRM); ou
- o número de contas ativas cair mais de **50%** em relação à última execução
  bem-sucedida (indício de leitura incompleta do CRM — a paginação pode falhar
  de forma silenciosa).

Os identificadores dos registros são comparados sem diferenciar
maiúsculas/minúsculas, pois o CRM pode retorná-los com caixa diferente entre
consultas.

## Fluxogramas

### Contas

```mermaid
flowchart TD
    A[Conta no CRM] --> B{Conta ativa e associada?}
    B -- "Não" --> N[Nada — elegível para remoção na limpeza]
    B -- Sim --> C[Entra na lista de contas ativas]
    C --> D{CNPJ vazio?}
    D -- Sim --> E[Pula com aviso — protegida da limpeza]
    D -- Não --> F{Organização existe no WP? qualquer status}
    F -- "Não" --> G[Criar post + dados + grupo de associação + contato primário]
    F -- Sim --> H{"--force OU alterada no CRM OU post não publicado?"}
    H -- Sim --> I[Atualizar post + dados — restaura lixeira/rascunho — + ajusta grupo]
    H -- "Não" --> J[Pula — nada mudou no CRM]
```

### Contatos

```mermaid
flowchart TD
    A[Contato de uma conta ativa] --> B{Usuário existe no WP?}
    B -- "Não" --> C{Contato ativo?}
    C -- Sim --> D[Criar usuário + dados + vínculo ao grupo]
    C -- "Não" --> E[Nada]
    B -- Sim --> F{Contato ativo?}
    F -- "Não" --> G[Remover usuário + vínculo]
    F -- Sim --> H{"--force OU alterado no CRM?"}
    H -- Sim --> I[Atualizar usuário — senha nunca alterada]
    H -- "Não" --> J[Pula — nada mudou no CRM]
```

### Eventos

```mermaid
flowchart TD
    A[fut_projeto no CRM] --> B{Post existe no WP? meta entity_fut_projeto}
    B -- "Não" --> C{Inativo? statuscode = 2}
    C -- Sim --> D[Nada]
    C -- "Não" --> E{Datas de realização/término?}
    E -- "Não" --> F[Pula com aviso no log]
    E -- Sim --> G[Criar post tribe_events publicado + metas _ethos_crm:*]
    B -- Sim --> H{Inativo? statuscode = 2}
    H -- Sim --> I[Remover post — exclusão definitiva]
    H -- "Não" --> J{Datas de realização/término?}
    J -- "Não" --> K[Pula com aviso — datas do post intactas]
    J -- Sim --> L{"--force OU alterado no CRM? modifiedon"}
    L -- Sim --> M[Atualizar dados TEC — título/conteúdo editados no WP preservados]
    L -- "Não" --> N[Pula — nada mudou no CRM]
```

## Mapa do código

| Arquivo | Papel |
|---|---|
| `plugins/EthosMigrationPlugin/includes/crm.php` | Máquina de estados do ciclo e suas fases (`start_cycle` / `run_migration_chunk` / `process_accounts_page` / `process_events_page` / `finalize_cycle` / `abort_cycle`), comando `incremental-migration` (`--force`), travas dos 50%, contadores, estatísticas |
| `plugins/EthosMigrationPlugin/includes/incremental-cron.php` | Execução do início diário (02:00) e do tick de 5 min, bloqueio por chunk, estado do ciclo, logs em arquivo |
| `plugins/EthosMigrationPlugin/includes/cleanup.php` | Limpeza de organizações inativas + travas de segurança |
| `themes/hacklab-theme/library/crm/enums.php` | Enum `AccountAssociation` (valores de `fut_pl_associacao` usados no pré-filtro) |
| `themes/hacklab-theme/library/crm/importer.php` | Regras de importação (`import_account` / `import_contact` / `import_fut_projeto`), verificação de alterações (`is_post_synced` / `is_user_synced`) |
| `plugins/EthosDynamics365IntegrationPlugin/.../includes/events.php` | Espelho TEC dos eventos (`create_event_on_wp` / `update_event_on_wp`: criação, update protegido, exclusão de inativos, guard de datas ausentes) |
| `themes/hacklab-theme/library/cron.php` | Agendamentos (início diário às 02:00 e tick de chunks a cada 5 min) |
| `plugins/EthosDynamics365IntegrationPlugin/.../includes/helpers.php` | Consulta paginada por número de página (`get_crm_entities_page`) |
| `plugins/EthosDynamics365IntegrationPlugin/.../includes/admin-menu.php` | Painel admin. Ferramentas → **Ethos Dynamics Sync** (hub operacional com abas: Fila de cadastros, Migração incremental com logs, Ações manuais com resultados, Sync manual (debug) para importar entidade pontual — conta/contato/evento, com force e diagnóstico de falhas — e lote de eventos). Configurações → Configurações de Sync fica só com os settings (usuário do sistema e frequência da reconciliação) |

# Changelog

Todas as mudanças desse projeto serão documentadas neste arquivo.

O formato é baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.0.0/)

## [Unreleased]

### Added

### Changed

- Página **Termo de Associação** (`/termo-de-associacao/`) atualizada para a Reformulação do Plano Associativo (vigente a partir de jan/2027), com base no conteúdo da página Novo Plano de Associação: seção 1.1 reescrita — 1.1.1 Base Comum (identidade/visibilidade, rede, Indicadores Ethos + Help Desk, conhecimento, advocacy; itens de Diretório de Associadas e banner mantidos), 1.1.2 faixas A/B/C com regras de consumo de créditos, 1.1.3 categorias Ethos Agir/Avançar/Transformar (tabela de créditos por faixa, portfólio completo, desconto em novos serviços 5/10/15%), 1.1.4 Diagnóstico Simplificado (orientador, níveis Consciência/Consistência/Influência); nova seção 1.3 Elegibilidade (CNPJ ativo, ausência no CEIS e na Lista do Trabalho Análogo ao Escravo, contato em até 5 dias úteis); seção 4 com a tabela de valores 2027 (Pequena/Média/Grande × Agir/Avançar/Transformar: R$ 4.300/6.800/9.500, R$ 17.000/25.000/30.000, R$ 27.000/50.000/76.000; Institucional por negociação), faixas de faturamento preservadas e cabeçalhos só em texto (ícones dos planos antigos removidos); nova seção 5 Vigência e Transição (enquadramento provisório Conexão→Agir, Essencial→Avançar, Vivência→Transformar até a renovação anual); cross-ref do banner em 1.2 passa a apontar para 1.1.1; botão "Aceitar" → `/dados-da-empresa/`. Aplicada em DEV via WP-CLI (post 51758, markup validado por round-trip `parse_blocks`/`serialize_blocks`) e versionada em `docs/page-content/termo-de-associacao.html` para colar no editor de código por ambiente. A versão até 2026 permanece em `/termo-de-associacao-ate-2026/`
- Página **Termo de Associação** ganha componente fixo de estilo (`6-components/_page-termo-associacao.scss`, escopado em `.page-termo-de-associacao .post-content`), seguindo a linguagem visual da página Novo Plano de Associação: títulos em negrito — a tipografia global dá `font-weight: regular` e `text-wrap: balance` a `h4–h6`, e o `balance` divide o título em duas linhas iguais mesmo quando a primeira caberia na coluna; agora `text-wrap: initial`. Níveis de heading espelham a numeração do documento (`1.` → h4 com a barra da marca, `1.1.` → h5 20px, `1.1.1.` → h6 16px). Tabelas sem a moldura preta: o bloco carrega `border-width:1px` inline e o WordPress aplica `border-style: solid` com a cor do texto; `border-color: branco` no `<table>` propaga para as células (mesma correção do Novo Plano), cabeçalhos alinhados com o corpo, `table-layout: fixed` com larguras por coluna (`termo-table-faixas` / `termo-table-creditos` / `termo-table-valores`) e rolagem horizontal no mobile (`min-width: 48rem`, sem transbordo da página). Notas de rodapé das tabelas com padding e raio, links de conteúdo sublinhados (Código de Conduta, CEIS, Lista do Trabalho Análogo ao Escravo — o tema remove o sublinhado global) e marcadores de lista na cor da marca. Markup de entrega atualizado em `docs/page-content/termo-de-associacao.html` (todos os títulos com `<strong>`, níveis h4/h5/h6, classes nas tabelas) e reaplicado em DEV

### Fixed

### Removed

## [Releases]

## [v1.17.11] - 2026-12-21

### Fixed

- Cobertura por crédito na inscrição em eventos passa a exigir parceria vigente por `dataInicio` e `dataFim`: início futuro não gera contexto de cobertura nem inscrição `CREDITO`; o gate apresenta mensagem específica de vigência ainda não iniciada, enquanto parcerias vencidas mantém a mensagem anterior. Visitantes sem identificação continuam fail-open na renderização e parcerias vigentes preservam o payload anterior
- O gate reutiliza `parceria_parse_data()` do **Ethos Dynamics 365 Integration 0.16.1**, com guarda de compatibilidade para versões anteriores, evitando divergência entre vigência e mensagem; datas ausentes ou inválidas preservam o comportamento legado. Documentação e testes da vigência atualizados

## [v1.17.9] - 2026-12-18

### Fixed

- Resolução da conta na inscrição em eventos por CNPJ: a consulta passa a usar `fut_st_cnpjsemmascara` **ou** `fut_st_cnpj` (mascarado e em dígitos) — contas cadastradas direto no CRM, sem qualificação de lead, podem ter só o campo mascarado; antes o site não resolvia a conta, criava um lead e a regra de duplicidade do CRM barrava a inscrição inteira ("Já existe uma conta com o mesmo CNPJ no Dynamics CRM"); mesmo fallback em `get_registration_account()` (caminho do checkout), que além disso comparava o CNPJ mascarado do formulário com o campo sem máscara e nunca casava — o preço do checkout era recalculado sem a conta (sem cortesia/desconto de associada)
- Meta `cnpj` das organizações importadas: o importer cai para `fut_st_cnpj` sem formatação quando `fut_st_cnpjsemmascara` está vazio (a meta nascia vazia e a resolução local por CNPJ nunca encontrava a organização); `update_account` passa a enviar `fut_st_cnpj` mascarado em vez dos dígitos da meta, sem sobrescrever o campo no CRM
- `get_registration_lead_local()` (Case 2): `post_type` explícito e comparação do CNPJ nos dois formatos (mesmo ajuste já feito em `get_registration_account_local()`)
- Inscrição em eventos: a mensagem técnica de falha do lote do CRM (e exceções) deixa de ir crua para a tela — fica em `ethos_crm:log` (nível `error`) e o usuário vê sempre "A inscrição falhou." (NF-041); mensagem renderizada com `esc_html()`

### Added

- `wp ethos-crm repair-cnpj [--dry-run]`: repara a meta `cnpj` de organizações importadas antes do fallback (lê o espelho `_ethos_crm:fut_st_cnpj`, sem roundtrip ao CRM); `dev-scripts/diag-cnpj-conta.php` com modos `check` / `resync` / `inscricao` para diagnosticar e validar a resolução de conta por CNPJ no sandbox

## [v1.17.8] - 2026-12-14

### Changed

- Cobertura por cr�dito em eventos pagos com `consome=Sim`: visitantes identificados pelo CNPJ/CPF do formul�rio, com parceria vigente e saldo na faixa, passam a seguir como `Pago` + `CREDITO` + parceria, sem checkout e sem campos financeiros; associa��o da usu�ria logada mant�m preced�ncia, cache � segregado por usu�rio/evento/par�metros e novo log registra a decis�o sem CPF, CNPJ, identidades, GUIDs ou valores monet�rios

## [v1.17.7] - 2026-12-14

### Changed

- Identificação de contato na inscrição em eventos na ordem CPF → e-mail + nome exato normalizado → somente e-mail; removida a similaridade de nome (Levenshtein), mantido o `modifiedon` mais recente como desempate e preservada a proteção contra CPF divergente; CNPJ permanece restrito à verificação da organização/associação

## [v1.17.5] - 2026-12-11

### Changed

- Página Novo Plano de Associação, refinamentos pós-v1.17.4 (mesmo componente `_page-novo-plano.scss`): borda branca das tabelas restaurada (ajuste que existia no antigo patch do `_post-content.scss`); seções `alignwide` com `width: calc(100vw - 2rem)` entre 768 e 1199px — antes tinham largura fixa de 1200px e ficavam cortadas/coladas nas laterais; markup dos blocos levado à forma canônica do editor (comentários com `--` escapado, wrappers dos cards conforme o `save()` dos blocos hacklabr, classes do botão normalizadas) — elimina os avisos "conteúdo inesperado ou inválido"; tabelas com `table-layout: fixed` (colunas controladas por CSS: 4ª coluna da tabela de faixas mais estreita, colunas de categoria iguais na comparativa), cabeçalhos alinhados com o corpo e `<br>` solto do primeiro cabeçalho removido; pass de espaçamento (seções 64px, blocos 40px, texto→tabela 32px no desktop; 40/24px no mobile); linha do tempo do cronograma em largura `alignwide` no desktop; links dentro dos parágrafos com sublinhado e cor própria (`primary-dark`, hover `primary-pure`) — o tema remove o sublinhado e herda a cor do texto, deixando links de conteúdo indistinguíveis do texto corrido. Markup de entrega atualizado em `docs/page-content/novo-plano-de-associacao.html` (colar no editor de código por ambiente).

## [v1.17.3] - 2026-12-11

### Added

- Reformulação visual da página Novo Plano de Associação (novo componente SCSS `6-components/_page-novo-plano.scss`, escopado em `.page-novo-plano-de-associacao`): grid da Base Comum redistribuído (3 + 2 centralizadas com larguras iguais), Cronograma como linha do tempo (horizontal no desktop, vertical no mobile), cards de categoria e Base Comum com ícones servidos do tema via SCSS (`assets/images/icon-plan-*.svg` e `icon-base-*.svg`, sem dependência da biblioteca de mídia), níveis de maturidade em cards com indicador de progressão, caixas de passos com badges numeradas, FAQ com rótulos de grupo e cantos arredondados, banner de CTA final e tabelas com rolagem horizontal no mobile (substitui `hide-mobile`); markup final versionado em `docs/page-content/novo-plano-de-associacao.html` para colar no editor de código em DEV/PROD (texto do conteúdo preservado integralmente, verificado programaticamente)

## [v1.17.2] - 2026-12-11

### Changed

- Estilo inicial da página do novo plano de associação (patch em `_post-content.scss`; absorvido pela v1.17.3 no componente dedicado)

## [v1.17.1] - 2026-12-10

### Changed

- Aviso de vigência encerrada no bloco "Meu saldo" (`my-balance`): passa a ser um aviso único com o nome do plano ("Sua associação no plano X está encerrada desde Y. Entre em contato para renovar.") e a linha "Seus créditos disponíveis no plano" deixa de aparecer quando a associação está encerrada — evita anunciar créditos disponíveis para uma associação encerrada; sem nome de plano na resposta da API, as duas frases omitem a menção ao plano

## [v1.17.0] - 2026-12-09

### Added

- Endereço do contato no perfil "Meus dados" + prefill do evento pago (metas end_*, fallback espelho CRM; organização não é mais fonte de cobrança); sincronização WP > CRM em map_contact_attributes (só campos preenchidos) e atualização do contato no re-checkout (fecha o botão de pagamento que não renderizava, cenário E-07); autocomplete de municípios por UF (IBGE, datalist) com Estado antes de Cidade; atalho de login no formulário de inscrição com retorno ao evento.

### Changed

- Login_redirect/pmpro_login_redirect_url respeitam redirect_to interno; iframe Getnet fixado + body sem rolagem (e os itens do commit 4, se mantido).

### Fixed

- `get_registration_account_local()` Case 2 (conta por CNPJ em organizações locais): nunca resolvia — `get_posts` sem `post_type` consultava apenas posts comuns e comparava o CNPJ mascarado do formulário com a meta sem máscara da organização; agora consulta a CPT `organizacao` nos dois formatos (a conta passava a depender sempre do roundtrip ao CRM)

## [v1.16.0] - 2026-12-09

### Added
- Gate de vigência estendido (RQ-0004): eventos que exigem crédito (com faixa, pagos **ou gratuitos**) ou associação (exclusivos de associados) bloqueiam proativamente a associada do novo modelo com vigência encerrada — o formulário não renderiza e o aviso aparece no lugar (render e submit); resolve o gap de parceria vencida com saldos vazios (a vigência é avaliada pela parceria, não pelos saldos)
- Bloqueio por saldo em **gratuitos que consomem crédito** (projeto com faixa): associada vigente sem saldo na faixa não vê o formulário (e o submit bloqueia) com a mensagem "Saldo insuficiente: ... Faixa X" - sem fallback de checkout (decisão do Ethos 09/12). Pagos com faixa seguem para o checkout sem saldo (Fase 2)
- **Exclusividade proativa** em eventos exclusivos de associadas: deslogadas e logadas sem vínculo com empresa associada **não veem o formulário** (mensagem de exclusividade no lugar); o submit com acesso direto ao link mantém o bloqueio
- Gate de vigência para pessoas **deslogadas** no submit: a inscrição é bloqueada quando o formulário identifica a empresa com vigência encerrada — CNPJ declarado no form, ou CPF → usuária WP espelhada → organização, ou CPF → contato no CRM (`parentcustomerid`) → organização local. Dados do formulário só bloqueiam - nunca liberam crédito ou desconto (cobertura por crédito segue exigindo login com organização)
- **Simetria de consumo para deslogadas identificadas** (gratuitos consumir=Sim): quem o site identifica pelo formulário (CNPJ/CPF) dispara a mesma transação da logada — `qtd_adquirida=1` no ramo gratuito (`get_event_gratuita_context` com `$params`) e `fut_lk_empresa` no payload (`get_registration_account_local` com fallback por CPF → usuária espelhada → organização / contato CRM → conta pai), fechando o bypass de consumo via logout se o coeficiente da gratuita virar 1 (pendência I4D)
- **Aviso de créditos esgotados** no formulário de eventos pagos que consomem crédito: associada vigente sem saldo na faixa vê "Seus créditos da Faixa X acabaram: a inscrição seguirá para o pagamento." (com o desconto do plano somado ao aviso quando houver) - antes só havia o aviso de desconto (silencioso para planos sem desconto). Dados com cache curto (~60s), sem chamada de API por page view (o aviso usava consulta fresh)
- Aviso de vigência encerrada no bloco "Meu saldo" da área da associada (`my-balance`): quando a `dataFim` da parceria passou, a linha de vigência é substituída por "Sua associação está encerrada desde ..."; o bloco passa a renderizar mesmo sem saldos quando há parceria

### Changed
- O universo de créditos passou a ser governado pelo switch **"consumir créditos"** do projeto no CRM (`i4d_consumircreditos` — "consumir faixa" no cadastro): ter faixa **não basta** — o gate de vigência/saldo e a cobertura por crédito em pagos exigem `consumir=Sim` (com faixa de classificação para a consulta de saldo); eventos `consumir=Não` (mesmo com faixa) e sem faixa seguem o fluxo normal. Nova `obter_credito_do_projeto()` no plugin **Dynamics** (uma consulta, faixa + switch, cache longo) — **deploy do plugin junto com o tema** (sem ela o tema degrada com fail-open: gate silenciado)
- Login de associada do novo modelo com vigência encerrada: deixou de ser bloqueado no `wp_authenticate_user` (a associada entra e vê o aviso no bloco de saldo; o bloqueio efetivo passa a ser o gate da inscrição em eventos)
- Contexto de associação do novo modelo unificado em `get_user_association_context()` (user → org → CNPJ → saldo/parceria do CRM, com cache estático por request), agora compartilhado pelo gate de vigência, pelo contexto de créditos (`get_event_balance_context`) e pelo gratuito (`get_event_gratuita_context`)

## [v1.15.0] - 2026-12-07

### Added
- Add role `manager_associates`
- Adiciona menu de conta do usuário no header para usuários logados

### Changed
- Oculta o formulário de inscrição para usuárias com inscrição confirmada, exibindo o resumo da inscrição (número, data e status) no lugar

## [v1.14.3] - 2026-12-02

### Changed

- Simplifica o bloco "Meu plano" para exibir apenas o botão "Alterar plano" (removido o texto "Seu plano atual: X"); o bloco não renderiza nada quando não há URL de troca de plano

### Fixed

- Corrige chamada `_ex()` do botão do bloco "Meu plano" com assinatura inválida (text domain ausente) que impedia a tradução do rótulo; strings de tradução atualizadas (.po/.pot/.mo)

## [v1.14.2] - 2026-12-02

### Changed

- Refatora os menus do header para serem renderizados via action `hacklabr/header/menus` (menu principal e menu de conta do usuário), substituindo o hook `hacklabr/header/menus-end`
- Adiciona efeito de rotação na seta do menu de conta do usuário, igual aos itens com submenu do header

### Fixed

- Corrige dropdown do menu de conta do usuário exibido sempre aberto (conflito de especificidade com as regras genéricas de `ul`/`li` do header; seletores qualificados com `.main-header-lateral`)

## [v1.14.1] - 2026-12-02

### Changed

- Ajusta ícones dos planos de associação para serem definidos pelo nome do plano (classe CSS derivada de `sanitize_title`) em vez de seletores `:nth-child`

## [v1.14.0] - 2026-12-02

### Added

- Adiciona menu de conta do usuário no header para usuários logados, com os itens "Minha conta" e "Sair" (filtrável via `hacklabr\user_account_menu_items`)

## [v1.13.2] - 2026-12-02

### Fixed

- Corrige avisos de "preloaded but not used" no console: URLs dos scripts pré-carregados agora incluem a versão do build (igual às enfileiradas), preload restrito aos scripts realmente enfileirados na requisição e atributo `crossorigin` nos preloads de fontes

## [v1.2.0] - 2025-09-17

### Added

- Adiciona novo formulário de inscrição para eventos não pagos

### Fixed

- Remove margem negativa do topo da página de login
- Ajustes CSS no formulário de login

## [v1.1.17] - 2025-06-06

- Adiciona parâmetros GET `import_account`, `import_contact` e `import_fut_projeto` para manualmente importar entidade do CRM (experimental)

## [v1.1.16] - 2025-04-17

### Changed

- Ajustes CSS no formulário de download do plugin DOIFD

## [v1.1.9] - 2024-11-13

### Added

- Adiciona Google ReCaptcha no formulário de download do plugin DOIFD

- Corrige CSS do formulário de login

### Fixed

- Corrige recuperação dos atributos da conta na função update_from_account

- Correção dos metadados ao atualizar um usuário a partir de um contato

- Correção de bug na sincronização dos contatos adicionasi da organização

### Removed

- Remove do código a exibição do Google ReCaptcha duplicado do formulário de login

## [v1.1.8] - 2024-11-08

## [v1.1.7] - 2024-10-16

### Added

- Adiciona função para atualizar contagem de termos de uma taxonomia

- Pagina de associados - Inclusão de logos e tabelas, via blocos ( Replicados do shortcode CRM )

### Fixed

- Fix: Remove a margem superior de elementos vazios para garantir espaçamento consistente

## [v1.1.3] - 2024-09-13

### Changed

- Ajuste de formulário de inscrição (#183)

### Fixed

- Correção de imagem destacada na agenda (#187)

## [v1.1.2] - 2024-09-09

### Added

- Estilização do certificado (#166)

### Changed

- Ajuste no bloco de avatar na página da Equipe (#182)

### Fixed

- Correção de Bug no envio do formulário de contato (#172)
- Links de inscrição gerado no CRM não direcionam para o evento corretamente (#180)

## [v1.1.1] - 2024-09-02

### Added

- Formulário de contato – inclusão da aceitação dos termos e configuração do recaptcha. (#12)

### Changed

- Atualização de estilos e responsividade (#140)
- Funcionamento de links, formulário, imagens e direcionamento (#137)

# Changelog

Todas as mudanças desse projeto serão documentadas neste arquivo.

O formato é baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.0.0/)

## [Unreleased]

### Added
- Add role `manager_associates`
- Adiciona menu de conta do usuário no header para usuários logados

### Changed

- Ajusta ícones dos planos de associação para serem definidos pelo nome do plano (classe CSS) em vez da ordem dos elementos

### Fixed

### Removed

## [Releases]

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

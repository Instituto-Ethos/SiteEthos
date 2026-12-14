# Identificação de contato na inscrição em eventos — escopo e design técnico

Documento de trabalho do ajuste pontual na identificação de contatos durante a
inscrição em eventos. Escopo aprovado e implementação concluída em 14/12/2026.

Documentação relacionada:

- Regras vigentes dos fluxos: `docs/fluxos-inscricao-eventos.md`
- Cenários manuais: `docs/cenarios-inscricao-eventos-staging.md`
- Sincronização CRM → WordPress: `docs/sincronizacao-crm.md`
- Código do fluxo: `themes/hacklab-theme/library/events/crm.php`

## 1. Estado atual

Para uma pessoa deslogada sem contato resolvido no WordPress,
`create_registration()` consulta candidatos no CRM e entrega o resultado a
`resolve_registration_contact()`.

A consulta de candidatos (`build_registration_contact_filters()`) reúne:

- contatos cujo CPF corresponde ao informado, com ou sem máscara;
- contatos com o e-mail informado e **sem CPF cadastrado**.

A escolha do contato segue hoje esta precedência:

1. CPF correspondente;
2. e-mail + nome completo exato, após normalização de acentos, capitalização e
   espaços;
3. e-mail + nome completo aproximado, usando distância de Levenshtein;
4. data de modificação mais recente como desempate.

O CNPJ não participa dessa escolha. Em outra responsabilidade do fluxo, ele
identifica a organização e alimenta as verificações de associação, vigência e
saldo. Essas verificações não devem ser confundidas com a identificação da
pessoa que será vinculada à participação.

## 2. Problema

A regra atual não representa explicitamente a sequência acordada para o
formulário: **CPF → e-mail + nome → e-mail**. A similaridade do nome influencia
o fallback por e-mail, embora essa etapa deva depender somente do endereço
eletrônico depois de esgotadas as regras anteriores.

O ajuste deve tornar a precedência explícita sem enfraquecer a proteção contra
o uso de um contato com CPF divergente e sem alterar as regras de associação.

## 3. Escopo aprovado

### 3.1 Precedência da identificação

Para visitantes que chegarem à resolução de contato no CRM:

1. **CPF:** uma correspondência exata tem prioridade sobre todas as demais.
2. **E-mail + nome:** sem correspondência de CPF, um contato com o mesmo
   e-mail e nome completo equivalente é selecionado.
3. **E-mail:** sem correspondência exata de nome, a escolha usa somente o
   e-mail. A distância de Levenshtein deixa de influenciar o resultado; havendo
   mais de um candidato elegível, mantém-se o desempate pela data de
   modificação mais recente.

As normalizações já existentes são preservadas: CPF comparado por dígitos,
e-mail sem distinção de capitalização e nome sem diferenças de acentos,
capitalização e espaços repetidos.

### 3.2 Proteções e comportamentos preservados

- Um e-mail não pode selecionar um contato com CPF cadastrado divergente do
  informado no formulário.
- A identificação da pessoa logada e a resolução local por CPF permanecem
  inalteradas.
- Se nenhuma regra encontrar um contato elegível, o fluxo atual de criação de
  contato permanece inalterado.
- O CNPJ continua fora da seleção do participante; associação, vigência,
  saldo, créditos, descontos e vínculo com a organização não mudam.

### 3.3 Fora de escopo

- Reordenar ou acrescentar campos no formulário.
- Criar uma etapa visual de confirmação dos dados.
- Alterar regras de associação, benefícios, pagamento ou criação de contas.
- Modificar o esquema de dados do CRM ou do WordPress.

## 4. Critérios de aceite

1. Quando houver candidato com o CPF informado, ele é escolhido mesmo que
   existam candidatos com o mesmo e-mail ou nome.
2. Sem CPF correspondente, e-mail + nome completo equivalente tem prioridade
   sobre o fallback somente por e-mail.
3. Sem correspondência exata de nome, nomes parecidos não alteram o resultado:
   o contato elegível com o mesmo e-mail e modificação mais recente é escolhido.
4. Um contato com CPF cadastrado divergente continua fora das alternativas por
   e-mail.
5. Sem candidato elegível, a resolução retorna vazio para que o fluxo atual de
   criação prossiga.
6. Não há alteração na identificação de pessoas logadas nem nas regras que usam
   CNPJ para associação, vigência e saldo.

## 5. Design técnico

Alteração concentrada em `resolve_registration_contact()`, no arquivo
`themes/hacklab-theme/library/events/crm.php`:

- preservar os ramos de CPF e de e-mail + nome exato;
- substituir a ordenação por distância de Levenshtein no fallback por e-mail
  pela ordenação decrescente de `modified_ts`;
- registrar o fallback como resolução por e-mail, sem distância de nome;
- manter `build_registration_contact_filters()` inalterada, conservando tanto a
  busca em lote quanto a proteção contra CPF divergente;
- manter inalterados o formulário, os dados enviados ao CRM e as verificações
  de associação.

Não é necessária decisão arquitetural permanente nem alteração de modelo de
dados.

## 6. Verificação prevista

- Teste local automatizado da função com coleções fictícias de contatos,
  cobrindo a precedência, normalização, desempate e ausência de candidatos.
- Execução do teste existente de participantes para detectar regressão no
  carregamento compartilhado do fluxo.
- Verificação de sintaxe PHP dos arquivos alterados.
- Atualização da referência `docs/fluxos-inscricao-eventos.md` após a
  implementação, para descrever o comportamento efetivamente entregue.

## 7. Resultado da implementação

A alteração foi concentrada em `resolve_registration_contact()`, com o novo
teste `dev-scripts/test-identificacao-contato-inscricao.php` e a atualização da
seção 2 de `docs/fluxos-inscricao-eventos.md`.

### 7.1 Veredito dos critérios de aceite

1. **Atendido — prioridade do CPF:** testado com CPF mascarado e somente com
   dígitos, concorrendo com e-mail + nome exato.
2. **Atendido — prioridade de e-mail + nome exato:** testado com diferenças de
   acentos, capitalização e espaços contra um candidato mais recente.
3. **Atendido — fallback somente por e-mail:** o candidato mais recente venceu
   um nome mais parecido; não há mais cálculo de Levenshtein.
4. **Atendido — proteção contra CPF divergente:** o filtro permaneceu
   inalterado e o teste confirmou o descarte no caminho por e-mail.
5. **Atendido — ausência de candidato elegível:** testada com coleção nula,
   coleção vazia e candidatos inelegíveis, sempre com retorno nulo.
6. **Atendido — demais fluxos preservados:** o diff não altera identificação de
   pessoas logadas, formulário, CNPJ, associação, vigência ou saldo.

### 7.2 Evidências executadas

- `php dev-scripts/test-identificacao-contato-inscricao.php`:
  **10 testes, 0 falhas**.
- `php plugins/EthosPaymentIntegrationPlugin/ethos-payment-integration/dev-scripts/test-participant-check.php`:
  **15 testes, 0 falhas**.
- `php -l themes/hacklab-theme/library/events/crm.php`: sem erros de sintaxe.
- `php -l dev-scripts/test-identificacao-contato-inscricao.php`: sem erros de
  sintaxe.
- `git diff --check`: sem erros.

### 7.3 Revisão final

- A referência de comportamento reflete a precedência implementada e a
  separação entre identificação da pessoa e verificação da organização.
- **Desvios:** nenhum desvio de escopo neste ciclo.
- **Decisões técnicas:** nenhuma decisão arquitetural criada ou substituída.
- **Retrospectiva:** separar explicitamente contato e organização evitou usar o
  CNPJ como seletor ambíguo de uma pessoa.
- A implementação foi transferida ao workspace principal sem commit e sem
  alterar os trabalhos preexistentes. A worktree temporária foi removida;
  `git worktree list` passou a listar somente o workspace principal.

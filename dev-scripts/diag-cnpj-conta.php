<?php
/**
 * Diagnóstico da resolução de conta por CNPJ (inscrição em eventos).
 *
 * Caso de origem: conta cadastrada direto no CRM com CNPJ só no campo
 * mascarado (fut_st_cnpj), fut_st_cnpjsemmascara nulo — o site não resolvia
 * a conta, criava um lead e a regra de duplicidade do CRM barrava a
 * inscrição ("Já existe uma conta com o mesmo CNPJ no Dynamics CRM").
 *
 * Uso (a partir da raiz do repo do site, script copiado ao container):
 *
 *   docker cp dev-scripts/diag-cnpj-conta.php ethos-site-wordpress-1:/tmp/
 *   docker compose exec -T -e MODE=check -e CNPJ=45880668000109 wordpress wp eval-file /tmp/diag-cnpj-conta.php --allow-root
 *   docker compose exec -T -e MODE=resync -e ACCOUNT_ID=<guid> wordpress wp eval-file /tmp/diag-cnpj-conta.php --allow-root
 *
 * Modos (env MODE):
 *   check   — (padrão, somente leitura) conta no CRM por fut_st_cnpjsemmascara
 *             × fut_st_cnpj mascarado; post organizacao no WP (metas cnpj,
 *             _ethos_crm_lead_id, _ethos_crm:fut_st_cnpj); resultado das
 *             funções get_registration_account_local / get_registration_account /
 *             get_registration_lead_local com o CNPJ mascarado do formulário.
 *   resync  — re-import forçado (force_update) da conta ACCOUNT_ID (ou da conta
 *             resolvida por CNPJ em modo check): regrava as metas do post com
 *             o fallback de CNPJ do importer. Gravações só no WP; o CRM não
 *             é tocado.
 *   inscricao — inscrição de teste deslogada num evento elegível (gratuito;
 *             ALLOW_PAID=1 aceita pago sem voucher), com o CNPJ mascarado do
 *             formulário, via create_registration(): verifica fut_lk_empresa
 *             da participante = conta e que nenhum lead foi criado. Contato e
 *             participante de teste são removidos do CRM ao final (sandbox).
 *
 * Env: CNPJ (digits ou mascarado; modos check/resync/inscricao), ACCOUNT_ID (resync), ALLOW_PAID (inscricao).
 *
 * Nota: `wp eval` inline com variáveis PHP quebra via `docker compose exec`
 * (o compose expande `$var`); por isso os modos são deste script.
 */

namespace hacklabr\Test;

use function \hacklabr\format_cnpj;

const MODE_CHECK = 'check';
const MODE_RESYNC = 'resync';
const MODE_INSCRICAO = 'inscricao';

function diag_log (string $line): void {
    if (class_exists('\WP_CLI')) {
        \WP_CLI::log($line);
        return;
    }
    echo $line, "\n";
}

function diag_unmask (string $cnpj): string {
    return preg_replace('/[^A-Za-z0-9]/', '', $cnpj);
}

function diag_cnpj_from_env (): string {
    $cnpj = diag_unmask((string) (getenv('CNPJ') ?: ''));

    if (14 !== strlen($cnpj)) {
        diag_log('CNPJ ausente ou inválido (informar 14 caracteres via env CNPJ).');
        exit(1);
    }

    return $cnpj;
}

function diag_find_accounts (string $field, string $value): array {
    $result = \hacklabr\get_crm_entities('account', [
        'cache' => false,
        'filters' => [ $field => $value ],
        'per_page' => 5,
    ]);

    $entities = ($result instanceof \AlexaCRM\Xrm\EntityCollection) ? $result->Entities : [];

    return array_map(function ($entity) {
        return [
            'accountid' => $entity->Id,
            'name' => $entity->Attributes['name'] ?? '',
            'fut_st_cnpj' => $entity->Attributes['fut_st_cnpj'] ?? null,
            'fut_st_cnpjsemmascara' => $entity->Attributes['fut_st_cnpjsemmascara'] ?? null,
            'originatingleadid' => $entity->Attributes['originatingleadid']->Id ?? null,
        ];
    }, $entities);
}

function diag_print_accounts (string $label, array $accounts): void {
    diag_log("");
    diag_log("== CRM accounts — {$label}: " . count($accounts) . " resultado(s)");

    foreach ($accounts as $account) {
        diag_log(sprintf(
            '   %s | %s | fut_st_cnpj=%s | fut_st_cnpjsemmascara=%s | originatingleadid=%s',
            $account['accountid'],
            $account['name'],
            var_export($account['fut_st_cnpj'], true),
            var_export($account['fut_st_cnpjsemmascara'], true),
            var_export($account['originatingleadid'], true),
        ));
    }
}

function diag_print_organization_posts (array $account_ids): array {
    $posts = get_posts([
        'post_type' => 'organizacao',
        'post_status' => ['publish', 'draft', 'private', 'trash', 'ethos_under_progress'],
        'numberposts' => -1,
        'meta_query' => [
            [ 'key' => '_ethos_crm_account_id', 'value' => $account_ids ],
        ],
    ]);

    diag_log("");
    diag_log('== WP organizacao por _ethos_crm_account_id: ' . count($posts) . ' post(s)');

    foreach ($posts as $post) {
        diag_log(sprintf(
            '   post %d | %s | status=%s | cnpj=%s | _ethos_crm_lead_id=%s | _ethos_from_crm=%s | _ethos_crm:fut_st_cnpj=%s',
            $post->ID,
            $post->post_title,
            $post->post_status,
            var_export((string) get_post_meta($post->ID, 'cnpj', true), true),
            var_export((string) get_post_meta($post->ID, '_ethos_crm_lead_id', true), true),
            var_export((string) get_post_meta($post->ID, '_ethos_from_crm', true), true),
            var_export((string) get_post_meta($post->ID, '_ethos_crm:fut_st_cnpj', true), true),
        ));
    }

    return $posts;
}

function diag_mode_check (): void {
    $cnpj_digits = diag_cnpj_from_env();
    $cnpj_masked = format_cnpj($cnpj_digits);

    diag_log("CNPJ: {$cnpj_masked} ({$cnpj_digits})");

    $by_unmasked = diag_find_accounts('fut_st_cnpjsemmascara', $cnpj_digits);
    diag_print_accounts('fut_st_cnpjsemmascara eq dígitos (query antiga do site)', $by_unmasked);

    $by_masked = diag_find_accounts('fut_st_cnpj', $cnpj_masked);
    diag_print_accounts('fut_st_cnpj eq mascarado (fallback novo)', $by_masked);

    $by_masked_digits = diag_find_accounts('fut_st_cnpj', $cnpj_digits);
    diag_print_accounts('fut_st_cnpj eq dígitos', $by_masked_digits);

    $account_ids = array_values(array_unique(array_column(array_merge($by_unmasked, $by_masked, $by_masked_digits), 'accountid')));
    diag_print_organization_posts($account_ids);

    diag_log('');
    diag_log('== Resolução (mesmas funções do fluxo de inscrição, CNPJ mascarado como no formulário)');
    diag_log('   get_registration_account_local: ' . var_export(\hacklabr\get_registration_account_local([ 'cnpj' => $cnpj_masked ]), true));
    diag_log('   get_registration_account:      ' . var_export(\hacklabr\get_registration_account([ 'cnpj' => $cnpj_masked ]), true));
    diag_log('   get_registration_lead_local:    ' . var_export(\hacklabr\get_registration_lead_local([ 'cnpj' => $cnpj_masked ]), true));

    if (!empty($account_ids)) {
        diag_log('');
        diag_log('Para re-importar com force_update: MODE=resync ACCOUNT_ID=' . $account_ids[0]);
    }
}

function diag_mode_resync (): void {
    $account_id = (string) (getenv('ACCOUNT_ID') ?: '');

    if ('' === $account_id) {
        $cnpj_digits = diag_cnpj_from_env();
        $accounts = array_merge(
            diag_find_accounts('fut_st_cnpjsemmascara', $cnpj_digits),
            diag_find_accounts('fut_st_cnpj', format_cnpj($cnpj_digits))
        );

        if (empty($accounts)) {
            diag_log('Nenhuma conta encontrada para re-importar.');
            exit(1);
        }

        $account_id = $accounts[0]['accountid'];
    }

    $entity = \hacklabr\get_crm_entity_by_id('account', $account_id, [ 'cache' => false, 'throw' => true ]);

    if (empty($entity)) {
        diag_log("Conta {$account_id} não encontrada no CRM.");
        exit(1);
    }

    diag_log("== Re-import forçado da conta {$account_id} (" . ($entity->Attributes['name'] ?? '') . ')');
    $post_id = \ethos\crm\import_account($entity, true);

    if (empty($post_id) || is_wp_error($post_id)) {
        diag_log('import_account não devolveu post (conta inativa?).');
        exit(1);
    }

    diag_log(sprintf(
        '   post %d | cnpj=%s | _ethos_crm_lead_id=%s',
        $post_id,
        var_export((string) get_post_meta($post_id, 'cnpj', true), true),
        var_export((string) get_post_meta($post_id, '_ethos_crm_lead_id', true), true),
    ));

    $cnpj_env = diag_unmask((string) (getenv('CNPJ') ?: ''));

    if (14 === strlen($cnpj_env)) {
        diag_log('== Resolução após o re-import (CNPJ mascarado como no formulário):');
        diag_log('   get_registration_account_local: ' . var_export(\hacklabr\get_registration_account_local([ 'cnpj' => format_cnpj($cnpj_env) ]), true));
    }
}

function diag_count_leads (string $cnpj_masked, string $cnpj_digits): int {
    $count = 0;

    foreach ([$cnpj_masked, $cnpj_digits] as $value) {
        $result = \hacklabr\get_crm_entities('lead', [
            'cache' => false,
            'filters' => [ 'fut_st_cnpj' => $value ],
            'per_page' => 10,
        ]);

        if ($result instanceof \AlexaCRM\Xrm\EntityCollection) {
            $count += count($result->Entities);
        }
    }

    return $count;
}

/**
 * Evento não-legado, aberto ao público e com projeto existente no CRM
 * (fut_lk_projeto na criação da participante). Mesmos critérios do
 * nm_evento_gratuito() de test-cenario-novo-modelo.php; com ALLOW_PAID=1
 * aceita também evento pago sem voucher (a participante nasce "Sem status",
 * aguardando checkout — mesma resolução de conta).
 */
function diag_evento_elegivel (bool $allow_paid): ?\WP_Post {
    $client = \hacklabr\get_client_on_dynamics();

    if (false === $client) {
        return null;
    }

    $events = get_posts([
        'post_type' => 'tribe_events',
        'post_status' => 'publish',
        'meta_key' => 'entity_fut_projeto',
        'posts_per_page' => 60,
    ]);

    foreach ($events as $event) {
        if (\hacklabr\is_legacy_event($event->ID) || \hacklabr\is_associates_event($event->ID)) {
            continue;
        }

        if (!$allow_paid && \hacklabr\is_paid_event($event->ID)) {
            continue; // só gratuitos
        }

        $guid = (string) get_post_meta($event->ID, 'entity_fut_projeto', true);

        if ('' === $guid) {
            continue;
        }

        try {
            $client->getClient()->executeWebRequest('fut_projetos(' . $guid . ')?$select=fut_projetoid');
            return $event;
        } catch (\Throwable $e) {
            continue;
        }
    }

    return null;
}

/**
 * Inscrição de teste, deslogada, com o CNPJ mascarado do formulário, no
 * mesmo create_registration() do site. Verifica que a participante nasce
 * vinculada à conta (fut_lk_empresa) e que nenhum lead é criado. Contato e
 * participante de teste são removidos do CRM ao final (sandbox).
 */
function diag_mode_inscricao (): void {
    $cnpj_digits = diag_cnpj_from_env();
    $cnpj_masked = format_cnpj($cnpj_digits);

    $accounts = array_merge(
        diag_find_accounts('fut_st_cnpjsemmascara', $cnpj_digits),
        diag_find_accounts('fut_st_cnpj', $cnpj_masked)
    );

    if (empty($accounts)) {
        diag_log('Nenhuma conta no CRM para o CNPJ informado — o teste pressupõe conta existente.');
        exit(1);
    }

    $account = $accounts[0];
    $event = diag_evento_elegivel('1' === (string) getenv('ALLOW_PAID'));

    if (empty($event)) {
        diag_log('Nenhum evento elegível no WP local (futuro, não-legado, aberto ao público, projeto existente no CRM). Para aceitar evento pago sem voucher: ALLOW_PAID=1.');
        exit(1);
    }

    diag_log("Conta: {$account['name']} ({$account['accountid']})");
    diag_log("Evento: #{$event->ID} {$event->post_title} (projeto " . get_post_meta($event->ID, 'entity_fut_projeto', true) . ')');

    $leads_before = diag_count_leads($cnpj_masked, $cnpj_digits);

    $tag = substr(wp_generate_password(10, false, false), 0, 8);
    $params = [
        'nome_completo' => "Diag CNPJ {$tag}",
        'cpf' => '5' . str_pad((string) wp_rand(0, 999999999), 9, '0', STR_PAD_LEFT),
        'email' => "diag-cnpj-{$tag}@example.com",
        'cnpj' => $cnpj_masked,
        'nome_fantasia' => $account['name'],
        'cargo' => 'Teste',
        'telefone' => '11999999999',
        'estudante' => 'no',
    ];

    $result = \hacklabr\create_registration($event->ID, $params);

    diag_log('');
    diag_log('== create_registration');
    diag_log('   status=' . ($result['status'] ?? '?') . ' | form=' . ($result['form'] ?? '?') . ' | message=' . ($result['message'] ?? ''));
    diag_log('   participant=' . var_export($result['entity_id'] ?? null, true) . ' | contact=' . var_export($result['contact_id'] ?? null, true));

    if ('success' !== ($result['status'] ?? '') || empty($result['entity_id'])) {
        diag_log('Inscrição falhou — verificar ethos_crm:log (mensagem técnica não vai para o retorno).');
        exit(1);
    }

    try {
        // Na leitura pelo toolkit o lookup vem como EntityReference em
        // fut_lk_empresa (o nome _fut_lk_empresa_value é só do OData plano).
        $participant = \hacklabr\get_crm_entity_by_id('fut_participante', (string) $result['entity_id'], [
            'select' => ['fut_lk_empresa', 'fut_lk_empresa_associada', 'fut_txt_nro_inscricao', 'fut_set_statusoperacao'],
            'cache' => false,
            'throw' => true,
        ]);

        $empresa_ref = $participant->Attributes['fut_lk_empresa'] ?? null;
        $empresa = is_object($empresa_ref) ? (string) ($empresa_ref->Id ?? '') : (string) $empresa_ref;
        $empresa_associada = $participant->Attributes['fut_lk_empresa_associada'] ?? null;
        $associada = is_object($empresa_associada) ? (string) ($empresa_associada->Id ?? '') : (string) $empresa_associada;

        diag_log('   fut_lk_empresa=' . ($empresa ?: '(vazio)') . ' | fut_lk_empresa_associada=' . ($associada ?: '(vazio)'));
        diag_log('   nro_inscricao=' . trim((string) ($participant->Attributes['fut_txt_nro_inscricao'] ?? '')) . ' | status=' . ($participant->Attributes['fut_set_statusoperacao'] ?? ''));
        diag_log('   ' . (0 === strcasecmp($empresa, $account['accountid']) ? 'OK: participante vinculada à conta' : 'FALHA: participante SEM vínculo com a conta'));
    } catch (\Throwable $e) {
        diag_log('   não foi possível ler a participante: ' . $e->getMessage());
    }

    $leads_after = diag_count_leads($cnpj_masked, $cnpj_digits);
    diag_log('   leads com o CNPJ antes=' . $leads_before . ' depois=' . $leads_after . ' — ' . ($leads_before === $leads_after ? 'OK: nenhum lead criado' : 'FALHA: lead criado'));

    // OData Client usa o nome do entity set (plural), não o lógico.
    $client = \hacklabr\get_client_on_dynamics()->getClient();

    diag_log('');
    diag_log('== Cleanup (sandbox)');
    $client->delete('fut_participantes', (string) $result['entity_id']);
    diag_log('   participante removida');

    if (is_string($result['contact_id'] ?? null) && '' !== $result['contact_id']) {
        $client->delete('contacts', $result['contact_id']);
        diag_log('   contato de teste removido');
    }
}

$mode = (string) (getenv('MODE') ?: MODE_CHECK);

switch ($mode) {
    case MODE_CHECK:
        diag_mode_check();
        break;
    case MODE_RESYNC:
        diag_mode_resync();
        break;
    case MODE_INSCRICAO:
        diag_mode_inscricao();
        break;
    default:
        diag_log("Modo desconhecido: {$mode} (usar check ou resync).");
        exit(1);
}

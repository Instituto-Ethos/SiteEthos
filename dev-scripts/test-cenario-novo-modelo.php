<?php
/**
 * Cenário de teste do novo modelo de associação (issue #326, Fase 1).
 *
 * Uso (a partir da raiz do repo do site, script copiado ao container):
 *
 *   docker cp dev-scripts/test-cenario-novo-modelo.php ethos-site-wordpress-1:/tmp/
 *   docker compose exec -T -e MODE=setup   wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
 *   docker compose exec -T -e MODE=status  wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
 *   docker compose exec -T -e MODE=cleanup wordpress wp eval-file /tmp/test-cenario-novo-modelo.php --allow-root
 *
 * Modos (env MODE):
 *   setup           — cria org + gestor + colaborador apontando para a conta
 *                     de teste do sandbox ("Hacklab v2") e imprime URLs e
 *                     credenciais (idempotente)
 *   status          — estado do cenário + saldo real do CRM + eventos elegíveis
 *   wizard-check    — verificação pós-submit do wizard (meta de interesse,
 *                     grupo, nível neutro, plano correspondente)
 *   inscricao-check — participante do gestor no evento elegível; DELETE=1
 *                     remove do sandbox (cleanup)
 *   gratuita-check  — participante do gestor no evento gratuito de teste +
 *                     transação "Atividade Gratuita" (coef 0) no CRM;
 *                     DELETE=1 remove a participante (cleanup)
 *   incident-check  — solicitações recentes do CRM; INCIDENT_ID=<guid>
 *                     deleta a de teste
 *   regras          — funções puras de bloqueio (vigência/saldo)
 *   dual-read       — Entity sintética: conta do novo modelo × legada
 *   caches-limpar   — transientes do novo modelo (planos, faixas, saldos)
 *   cleanup         — remove org e usuários do cenário (não toca no CRM)
 *
 * Nota: `wp eval` inline com variáveis PHP quebra via `docker compose exec`
 * (o compose expande `$var`); por isso as verificações são modos deste
 * script, não one-liners.
 *
 * Sem segredos: usa apenas o CNPJ de teste já documentado publicamente em
 * docs/api-plano-associacao.md do plugin. Os GUIDs (conta/contato) são
 * resolvidos dinamicamente no sandbox a cada setup.
 */

namespace hacklabr\Test;

define( 'NM_CNPJ', '81312005000151' ); // conta "Hacklab v2" do sandbox
define( 'NM_ORG_SLUG', 'teste-novo-modelo' );
define( 'NM_ORG_TITLE', 'Teste Novo Modelo' );
define( 'NM_GROUP', 987700 );
define( 'NM_GESTOR_LOGIN', 'e2e.nm.gestor' );
define( 'NM_GESTOR_EMAIL', 'e2e-nm-gestor@teste.local' );
define( 'NM_GESTOR_SENHA', 'testes-novo-modelo' );
define( 'NM_COLAB_LOGIN', 'e2e.nm.colab' );

$mode = strtoupper( getenv( 'MODE' ) ?: 'setup' );

/**
 * Evento elegível (pago, com faixa no CRM) — o primeiro do dump.
 */
function nm_evento_elegivel (): ?\WP_Post {
    $events = get_posts( [
        'post_type' => 'tribe_events',
        'post_status' => 'publish',
        'meta_key' => 'entity_fut_projeto',
        'posts_per_page' => 30,
    ] );
    foreach ( $events as $ev ) {
        if ( ! empty( get_post_meta( $ev->ID, '_ethos_crm:fut_pago', true ) ) ) {
            $faixa = \hacklabr\obter_faixa_do_projeto( get_post_meta( $ev->ID, 'entity_fut_projeto', true ) );
            if ( ! empty( $faixa ) ) {
                return $ev;
            }
        }
    }
    return null;
}

/**
 * Evento gratuito elegível: não-legado, com projeto EXISTENTE no sandbox
 * (para a criação da participante não falhar). O TEC filtra queries de
 * tribe_events por end_date >= hoje — só eventos futuros aparecem.
 */
function nm_evento_gratuito (): ?\WP_Post {
    static $cache = null;
    if ( null !== $cache ) {
        return $cache;
    }

    $client = \hacklabr\get_client_on_dynamics();
    if ( false === $client ) {
        return $cache = null;
    }

    $events = get_posts( [
        'post_type' => 'tribe_events',
        'post_status' => 'publish',
        'meta_key' => 'entity_fut_projeto',
        'posts_per_page' => 60,
    ] );

    foreach ( $events as $ev ) {
        if ( ! empty( get_post_meta( $ev->ID, '_ethos_crm:fut_pago', true ) ) ) {
            continue; // só gratuitos
        }
        if ( \hacklabr\is_legacy_event( $ev->ID ) ) {
            continue; // formulário novo não abre para legados
        }

        $guid = (string) get_post_meta( $ev->ID, 'entity_fut_projeto', true );
        if ( '' === $guid ) {
            continue;
        }

        try {
            // Projeto precisa existir no sandbox (fut_lk_projeto na criação).
            $client->getClient()->executeWebRequest( 'fut_projetos(' . $guid . ')?$select=fut_projetoid' );
            return $cache = $ev;
        } catch ( \Throwable $e ) {
            continue; // projeto inexistente no sandbox
        }
    }

    return $cache = null;
}

/**
 * Resolve a conta e um contato sem inscrição no projeto do evento de teste.
 */
function nm_resolve_crm (): ?array {
    $client = \hacklabr\get_client_on_dynamics();

    if ( false === $client ) {
        return null;
    }

    $api = $client->getClient();

    $r_acc = $api->executeWebRequest(
        "accounts?\$filter=fut_st_cnpjsemmascara%20eq%20%27" . NM_CNPJ . "%27&\$select=name&\$top=1"
    );
    $account = $r_acc->value[0] ?? null;

    if ( empty( $account ) ) {
        return null;
    }

    $contact = null;
    $r_ct = $api->executeWebRequest(
        "contacts?\$filter=_parentcustomerid_value%20eq%20{$account->accountid}&\$select=fullname,emailaddress1&\$top=10"
    );

    // Projeto de teste: um evento pago local com faixa (o primeiro elegível).
    $project = null;
    $events = get_posts( [
        'post_type' => 'tribe_events',
        'post_status' => 'publish',
        'meta_key' => 'entity_fut_projeto',
        'posts_per_page' => 30,
    ] );
    foreach ( $events as $ev ) {
        if ( ! empty( get_post_meta( $ev->ID, '_ethos_crm:fut_pago', true ) ) ) {
            $project = get_post_meta( $ev->ID, 'entity_fut_projeto', true );
            break;
        }
    }

    foreach ( ( $r_ct->value ?? [] ) as $candidate ) {
        if ( empty( $project ) ) {
            $contact = $candidate;
            break;
        }
        $r_insc = $api->executeWebRequest(
            "fut_participantes?\$filter=_fut_lk_projeto_value%20eq%20{$project}%20and%20_fut_lk_contato_value%20eq%20{$candidate->contactid}&\$select=fut_participanteid&\$top=1"
        );
        if ( 0 === count( $r_insc->value ?? [] ) ) {
            $contact = $candidate;
            break;
        }
    }

    return [
        'account_id' => $account->accountid,
        'account_name' => $account->name,
        'contact_id' => $contact->contactid ?? null,
        'contact_name' => $contact->fullname ?? '(sem contato livre)',
    ];
}

function nm_print_header ( string $title ): void {
    echo PHP_EOL . "=== {$title} ===" . PHP_EOL;
}

$org = get_page_by_path( NM_ORG_SLUG, OBJECT, 'organizacao' );
$gestor = get_user_by( 'login', NM_GESTOR_LOGIN );

switch ( $mode ) {
    case 'CLEANUP':
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ( [ NM_GESTOR_LOGIN, NM_COLAB_LOGIN ] as $login ) {
            $user = get_user_by( 'login', $login );
            if ( $user ) {
                wp_delete_user( $user->ID );
                echo "removido: {$login}" . PHP_EOL;
            }
        }
        if ( $org ) {
            wp_delete_post( $org->ID, true );
            echo 'removida: org ' . NM_ORG_TITLE . PHP_EOL;
        }
        echo 'cleanup ok (CRM intacto)' . PHP_EOL;
        break;

    case 'STATUS':
        nm_print_header( 'CENARIO' );
        echo 'org: ' . ( $org ? $org->ID . ' (' . NM_ORG_TITLE . ')' : 'INEXISTENTE (rodar MODE=setup)' ) . PHP_EOL;
        echo 'gestor: ' . ( $gestor ? $gestor->ID . ' (' . NM_GESTOR_LOGIN . ')' : 'INEXISTENTE' ) . PHP_EOL;
        if ( $gestor && $org ) {
            nm_print_header( 'PLANO REGRAS (get_pmpro_plan)' );
            wp_set_current_user( $gestor->ID );
            echo 'get_pmpro_plan: ' . var_export( \hacklabr\get_pmpro_plan( $gestor->ID ), true ) . PHP_EOL;
            $plan = \hacklabr\get_my_plan_data();
            echo 'my-plan label: ' . ( $plan->label ?? '-' ) . PHP_EOL;
        }
        nm_print_header( 'SALDO REAL DO CRM (conta de teste)' );
        $saldo = \hacklabr\consultar_saldo( NM_CNPJ, true );
        if ( is_wp_error( $saldo ) ) {
            echo 'ERRO: ' . $saldo->get_error_message() . PHP_EOL;
        } else {
            echo 'parceria: ' . ( $saldo->parceria->id ?? '-' ) . ' | status: ' . ( $saldo->parceria->status ?? '-' ) . ' | dataFim: ' . ( $saldo->parceria->dataFim ?? '-' ) . PHP_EOL;
            foreach ( ( $saldo->saldos ?? [] ) as $s ) {
                echo "  faixa {$s->faixaNome}: {$s->quantidadeCreditos}" . PHP_EOL;
            }
        }
        nm_print_header( 'PLANOS DO CRM (cache 12h)' );
        $planos = \hacklabr\obter_planos_disponiveis();
        foreach ( ( $planos ?? [] ) as $p ) {
            echo '  ' . $p->nome . ' | desconto ' . $p->desconto . '% | faixas ' . json_encode( $p->faixas ) . PHP_EOL;
        }
        nm_print_header( 'EVENTOS ELEGIVEIS (pagos, com faixa no CRM)' );
        $events = get_posts( [
            'post_type' => 'tribe_events',
            'post_status' => 'publish',
            'meta_key' => 'entity_fut_projeto',
            'posts_per_page' => 30,
        ] );
        $achou = false;
        foreach ( $events as $ev ) {
            if ( empty( get_post_meta( $ev->ID, '_ethos_crm:fut_pago', true ) ) ) {
                continue;
            }
            $faixa = \hacklabr\obter_faixa_do_projeto( get_post_meta( $ev->ID, 'entity_fut_projeto', true ) );
            if ( ! empty( $faixa ) ) {
                $achou = true;
                echo '  /' . $ev->post_name . '/ | faixa ' . $faixa . ' | ' . get_permalink( $ev->ID ) . PHP_EOL;
            }
        }
        if ( ! $achou ) {
            echo '  (nenhum — dump sem evento pago com faixa)' . PHP_EOL;
        }
        break;

    case 'WIZARD-CHECK':
        // Verificação pós-submit do wizard: org mais recente que NÃO seja a
        // do cenário (o wizard cria a própria, under_progress/publish).
        $posts = get_posts( [
            'post_type' => 'organizacao',
            'post_status' => [ 'ethos_under_progress', 'publish' ],
            'posts_per_page' => 5,
            'orderby' => 'ID',
            'order' => 'DESC',
            'post__not_in' => [ $org ? $org->ID : 0 ],
        ] );
        $p = $posts[0] ?? null;
        if ( ! $p ) {
            echo 'nenhuma organizacao encontrada' . PHP_EOL;
            break;
        }
        echo "org {$p->ID} ({$p->post_title})" . PHP_EOL;
        echo 'interesse: ' . ( get_post_meta( $p->ID, '_ethos_plano_interesse', true ) ?: '(vazio — rode o wizard do C1; a org acima é apenas a mais recente fora do cenário)' ) . PHP_EOL;
        $group_id = (int) get_post_meta( $p->ID, '_pmpro_group', true );
        echo 'grupo: ' . ( $group_id ?: '(sem grupo — rodar o step 3 do wizard)' ) . PHP_EOL;
        if ( $group_id ) {
            $g = \hacklabr\get_pmpro_group( $group_id );
            echo 'nivel do grupo: ' . $g->group_parent_level_id . ' (esperado 11 = neutro)' . PHP_EOL;
            $planos = \hacklabr\obter_planos_disponiveis() ?? [];
            foreach ( $planos as $plano ) {
                if ( \hacklabr\normalizar_guid( $plano->id ) === \hacklabr\normalizar_guid( get_post_meta( $p->ID, '_ethos_plano_interesse', true ) ) ) {
                    echo 'plano correspondente: ' . $plano->nome . PHP_EOL;
                }
            }
        }
        break;

    case 'INSCRICAO-CHECK':
        // Participante do gestor no evento elegível (DELETE=1 remove do CRM).
        $client = \hacklabr\get_client_on_dynamics();
        if ( false === $client ) {
            echo 'sem cliente CRM' . PHP_EOL;
            break;
        }
        $ev = nm_evento_elegivel();
        if ( ! $ev ) {
            echo 'nenhum evento elegivel (ver MODE=status)' . PHP_EOL;
            break;
        }
        $contact = get_user_meta( $gestor->ID, '_ethos_crm_contact_id', true );
        $project = get_post_meta( $ev->ID, 'entity_fut_projeto', true );
        $r = $client->getClient()->executeWebRequest(
            "fut_participantes?\$filter=_fut_lk_projeto_value%20eq%20{$project}%20and%20_fut_lk_contato_value%20eq%20{$contact}&\$select=fut_participanteid,fut_set_statusoperacao,fut_txt_tipodedesconto,_fut_parceria_participante_id_value&\$top=5"
        );
        echo 'evento: /' . $ev->post_name . '/ | contato do gestor: ' . $contact . PHP_EOL;
        if ( empty( $r->value ?? [] ) ) {
            echo 'nenhuma participante (submeta o formulario de inscricao no browser)' . PHP_EOL;
            break;
        }
        foreach ( $r->value as $p ) {
            echo "  {$p->fut_participanteid} | status={$p->fut_set_statusoperacao} (3=Pago) | tipo={$p->fut_txt_tipodedesconto} (CREDITO) | parceria={$p->_fut_parceria_participante_id_value}" . PHP_EOL;
            if ( getenv( 'DELETE' ) === '1' ) {
                $client->Delete( 'fut_participante', $p->fut_participanteid );
                echo '  -> deletada do sandbox' . PHP_EOL;
            }
        }
        break;

    case 'GRATUITA-CHECK':
        // Participante do gestor no evento gratuito — a quantidade 1
        // dispara a "Atividade Gratuita" (coef 0, sem consumo) no CRM
        // (~20s, plugin assíncrono; DELETE=1 remove a participante).
        $client = \hacklabr\get_client_on_dynamics();
        if ( false === $client ) {
            echo 'sem cliente CRM' . PHP_EOL;
            break;
        }
        $ev = nm_evento_gratuito();
        if ( ! $ev ) {
            echo 'nenhum evento gratuito elegivel (ver MODE=status)' . PHP_EOL;
            break;
        }
        $contact = get_user_meta( $gestor->ID, '_ethos_crm_contact_id', true );
        $project = get_post_meta( $ev->ID, 'entity_fut_projeto', true );
        $r = $client->getClient()->executeWebRequest(
            "fut_participantes?\$filter=_fut_lk_projeto_value%20eq%20{$project}%20and%20_fut_lk_contato_value%20eq%20{$contact}&\$select=fut_participanteid,fut_txt_nro_inscricao,fut_int_quantidade_adquirida&\$top=5"
        );
        echo 'evento: /' . $ev->post_name . '/ | contato do gestor: ' . $contact . PHP_EOL;
        if ( empty( $r->value ?? [] ) ) {
            echo 'nenhuma participante (submeta o formulario de inscricao no browser)' . PHP_EOL;
            break;
        }
        foreach ( $r->value as $p ) {
            $qtd = var_export( $p->fut_int_quantidade_adquirida ?? null, true );
            echo "  {$p->fut_participanteid} | nro={$p->fut_txt_nro_inscricao} | qtd_adquirida={$qtd} (esperado 1)" . PHP_EOL;

            // Transação vinculada à inscrição (nasce ~20s depois da criação).
            $t = $client->getClient()->executeWebRequest(
                "i4d_transacaos?\$filter=_i4d_inscricao_value%20eq%20{$p->fut_participanteid}&\$select=i4d_idethos,i4d_quantidade,i4d_quantidade_convertida&\$top=3"
            );
            foreach ( ( $t->value ?? [] ) as $tr ) {
                $tipo = $tr->{'_i4d_tipo_transacao_value@OData.Community.Display.V1.FormattedValue'} ?? '?';
                echo "  transacao: {$tipo} | id={$tr->i4d_idethos} | qtd={$tr->i4d_quantidade} | coef={$tr->i4d_quantidade_convertida} (esperado: Atividade Gratuita, coef 0)" . PHP_EOL;
            }
            if ( empty( $t->value ?? [] ) ) {
                echo "  transacao: (nenhuma ainda — plugin assincrono, aguardar ~30s e repetir)" . PHP_EOL;
            }

            if ( getenv( 'DELETE' ) === '1' ) {
                $client->getClient()->delete( 'fut_participantes', $p->fut_participanteid );
                echo '  -> deletada do sandbox (transacao gratuita permanece no ledger, sem impacto)' . PHP_EOL;
            }
        }
        break;

    case 'INCIDENT-CHECK':
        // Solicitações recentes (a de teste sai com area 969830005/tipo
        // 969830000 e descrição "Plano desejado: ..."). DELETE com
        // INCIDENT_ID=<guid> para limpar.
        $client = \hacklabr\get_client_on_dynamics();
        $incident_id = getenv( 'INCIDENT_ID' );
        if ( ! empty( $incident_id ) ) {
            $client->Delete( 'incident', $incident_id );
            echo "incident {$incident_id} deletado" . PHP_EOL;
            break;
        }
        $r = $client->getClient()->executeWebRequest(
            "incidents?\$orderby=createdon%20desc&\$select=incidentid,title,fut_pl_area,fut_pl_tipo_de_atendimento&\$top=3"
        );
        foreach ( ( $r->value ?? [] ) as $i ) {
            echo "  {$i->incidentid} | {$i->title} | area={$i->fut_pl_area} (969830005) | tipo={$i->fut_pl_tipo_de_atendimento} (969830000)" . PHP_EOL;
        }
        echo '(cleanup: MODE=incident-check INCIDENT_ID=<guid>)' . PHP_EOL;
        break;

    case 'REGRAS':
        // Funções puras de bloqueio (C5) — sem depender de dado vencido.
        $viva = (object) [ 'parceria' => (object) [ 'dataFim' => '2027-12-31T23:30:00Z' ] ];
        $vencida = (object) [ 'parceria' => (object) [ 'dataFim' => '2026-01-01T00:00:00Z' ] ];
        echo 'parceria_esta_vigente: viva=' . var_export( \hacklabr\parceria_esta_vigente( $viva ), true )
            . ' | vencida=' . var_export( \hacklabr\parceria_esta_vigente( $vencida ), true ) . PHP_EOL;
        $sem_saldo = (object) [ 'saldos' => [ [ 'faixaNome' => 'C', 'quantidadeCreditos' => 0 ] ] ];
        echo 'tem_saldo_na_faixa(C, saldo 0): ' . var_export( \hacklabr\tem_saldo_na_faixa( $sem_saldo, 'C' ), true ) . PHP_EOL;
        echo 'nivel neutro: ' . \hacklabr\ETHOS_NEUTRAL_PMPRO_LEVEL . ' (11)' . PHP_EOL;
        break;

    case 'DUAL-READ':
        // Entity sintética (C6): conta nova × legada (GUIDs fictícios — só
        // o parse do lookup importa, sem referenciar registros do CRM).
        $nova = new \AlexaCRM\Xrm\Entity( 'account' );
        $nova->Attributes['i4d_plano_associacao'] = new \AlexaCRM\Xrm\EntityReference( 'i4d_planoses', '00000000-0000-0000-0000-000000000001' );
        $legacy = new \AlexaCRM\Xrm\Entity( 'account' );
        $legacy->Attributes['fut_pl_tipo_associacao'] = 969830001;
        echo 'conta NOVA: guid=' . \ethos\crm\get_plano_associacao_guid( $nova ) . ' -> nivel neutro (' . \hacklabr\ETHOS_NEUTRAL_PMPRO_LEVEL . ')' . PHP_EOL;
        echo 'conta LEGADA: guid=' . var_export( \ethos\crm\get_plano_associacao_guid( $legacy ), true ) . ' (vazio = fluxo legado por tipo+porte)' . PHP_EOL;
        break;

    case 'CACHES-LIMPAR':
        foreach ( [ 'assoc_planos_disponiveis', 'assoc_faixas' ] as $key ) {
            delete_transient( $key );
            echo "removido: {$key}" . PHP_EOL;
        }
        global $wpdb;
        $n = $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_assoc_composicao%' OR option_name LIKE '_transient_assoc_faixa_projeto%' OR option_name LIKE '_transient_saldo_associacao%'" );
        echo "removidos via SQL: {$n} (composicoes, faixas de projeto, saldos)" . PHP_EOL;
        break;

    case 'SETUP':
    default:
        if ( $org && $gestor ) {
            echo 'cenario ja existe — use MODE=status / MODE=cleanup' . PHP_EOL;
            break;
        }

        $crm = nm_resolve_crm();

        if ( empty( $crm['account_id'] ) ) {
            echo 'ERRO: conta de teste nao encontrada no sandbox (CNPJ ' . NM_CNPJ . ') — verificar credenciais do painel' . PHP_EOL;
            break;
        }

        $meta_input = [
            '_pmpro_group' => NM_GROUP,
            'cnpj' => NM_CNPJ,
            '_ethos_crm_account_id' => $crm['account_id'],
        ];

        if ( ! $org ) {
            $org_id = wp_insert_post( [
                'post_type' => 'organizacao',
                'post_title' => NM_ORG_TITLE,
                'post_name' => NM_ORG_SLUG,
                'post_status' => 'publish',
                'meta_input' => $meta_input,
            ] );
        } else {
            $org_id = $org->ID;
        }

        if ( ! $gestor ) {
            $gestor_id = wp_insert_user( [
                'display_name' => 'Gestor Teste Novo Modelo',
                'user_email' => NM_GESTOR_EMAIL,
                'user_login' => NM_GESTOR_LOGIN,
                'user_pass' => NM_GESTOR_SENHA,
                'role' => 'subscriber',
                'meta_input' => [
                    '_pmpro_group' => NM_GROUP,
                    '_ethos_admin' => '1',
                    '_ethos_crm_account_id' => $crm['account_id'],
                    '_ethos_crm_contact_id' => $crm['contact_id'] ?? '',
                ],
            ] );
        } else {
            $gestor_id = $gestor->ID;
        }

        $colab = get_user_by( 'login', NM_COLAB_LOGIN );
        $colab_id = $colab ? $colab->ID : wp_insert_user( [
            'display_name' => 'Colaborador Teste Novo Modelo',
            'user_email' => 'e2e-nm-colab@teste.local',
            'user_login' => NM_COLAB_LOGIN,
            'user_pass' => NM_GESTOR_SENHA,
            'role' => 'subscriber',
            'meta_input' => [ '_pmpro_group' => NM_GROUP ],
        ] );

        nm_print_header( 'CENARIO CRIADO' );
        echo 'org: ' . $org_id . ' | gestor: ' . $gestor_id . ' (' . NM_GESTOR_LOGIN . ') | colab: ' . $colab_id . PHP_EOL;
        echo 'conta CRM: ' . $crm['account_id'] . ' (' . $crm['account_name'] . ') | contato: ' . ( $crm['contact_id'] ?? '-' ) . ' (' . $crm['contact_name'] . ')' . PHP_EOL;
        nm_print_header( 'ACESSO' );
        echo 'login gestor: ' . NM_GESTOR_LOGIN . ' | senha: ' . NM_GESTOR_SENHA . PHP_EOL;
        echo 'login colab:  ' . NM_COLAB_LOGIN . ' | senha: ' . NM_GESTOR_SENHA . PHP_EOL;
        nm_print_header( 'URLS' );
        foreach ( [
            'dados-da-empresa' => 'wizard step 1 (empresa)',
            'dados-da-pessoa-responsavel-pela-empresa' => 'wizard step 2 (gestor)',
            'confirme-o-plano-selecionado' => 'wizard step 3 (planos)',
            'contribuicao-associativa' => 'wizard step 4 (contribuicao)',
            'informacoes-adicionais' => 'wizard step 5 (contatos)',
        ] as $slug => $label ) {
            $page = get_page_by_path( $slug );
            echo '  ' . $label . ': ' . ( $page ? get_permalink( $page->ID ) : "(/{$slug}/ inexistente)" ) . PHP_EOL;
        }
        foreach ( [ 'minhas-solicitacoes' => 'solicitacoes (mudanca de plano: ?assunto=alteracao-plano)' ] as $slug => $label ) {
            $page = get_page_by_path( $slug );
            echo '  ' . $label . ': ' . ( $page ? get_permalink( $page->ID ) : "(/{$slug}/ inexistente)" ) . PHP_EOL;
        }
        echo '  area da associada: http://localhost:8090/associados/' . PHP_EOL;
        echo '  wizard step 3 com pre-selecao: http://localhost:8090/confirme-o-plano-selecionado/?kit=ethos-transformar' . PHP_EOL;
        echo '  NOTA: /associar-se/ e o fluxo LEGADO do plugin ethos-associados (SOAP, planos antigos hardcoded) — nao e o wizard' . PHP_EOL;
        break;
}

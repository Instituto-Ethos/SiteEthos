<?php

namespace ethos\crm;

use \AlexaCRM\Xrm\Entity;

function is_post_synced( \WP_Post $post, Entity $entity ): bool {
    if ( 'publish' !== $post->post_status ) {
        return false;
    }

    $stored_modifiedon = get_post_meta( $post->ID, '_ethos_crm:modifiedon', true );
    $received_modifiedon = $entity->Attributes['modifiedon'] ?? '';

    return ! empty( $stored_modifiedon ) && $stored_modifiedon === (string) $received_modifiedon;
}

function is_user_synced( \WP_User $user, Entity $entity ): bool {
    $stored_modifiedon = get_user_meta( $user->ID, '_ethos_crm:modifiedon', true );
    $received_modifiedon = $entity->Attributes['modifiedon'] ?? '';

    return ! empty( $stored_modifiedon ) && $stored_modifiedon === (string) $received_modifiedon;
}

/**
 * Better than calling `array_filter` than `array_unique` because the latter
 * preserve keys
 */
function array_unique_values( array $array ) {
    $return = [];

    foreach ( $array as $el ) {
        if ( ! empty( $el ) && ! in_array( $el, $return ) ) {
            $return[] = $el;
        }
    }

    return $return;
}

function sanitize_number( string $string ) {
    if ( empty( $string ) ) {
        return '';
    }
    return str_replace( [ '+', '-' ], '', filter_var( $string, FILTER_SANITIZE_NUMBER_INT ) );
}

function generate_unique_email( string $email, Entity $account ) {
    $email_parts = explode( '@', $email );
    $folder = sanitize_title( $account->Attributes['name'] );

    if ( empty( $email_parts[0] ) || empty( $folder ) || empty( $email_parts[1] ) ) {
        return null;
    }

    return $email_parts[0] . '+' . $folder . '@' . $email_parts[1];
}

function is_parent_company( Entity $account ) {
    return strlen( $account->Attributes['fut_txt_childnode'] ?? '' ) > 169;
}

function is_subsidiary_company( Entity $account ) {
    return $account->Attributes['fut_bt_pertencegrupo'] ?? false;
}

function compute_contact_role( Entity $contact ) {
    $attributes = $contact->Attributes;

    if ( $attributes['fut_bt_principal'] ?? false ) {
        return 'primary';
    } elseif ( $attributes['fut_bt_financeiro'] ?? false ) {
        return 'financial';
    } else {
        return 'secondary';
    }
}

function get_account_by_contact( Entity $contact ) {
    $account_id = $contact->Attributes['parentcustomerid']?->Id ?? null;
    if ( empty( $account_id ) ) {
        return null;
    }
    return \hacklabr\get_crm_entity_by_id( 'account', $account_id ) ?? null;
}

function is_active_account( Entity $account ) {
    if ( ! AccountStatus::isActive( $account->Attributes['statecode'] ) ) {
        return false;
    }

    $account_status = $account->FormattedValues['fut_pl_associacao'] ?? '';
    return in_array( $account_status, ['Associado', 'Grupo Econômico'] );
}

/**
 * Dual-read do novo modelo: GUID do plano de associação da conta
 * (i4d_plano_associacao, lookup opcional para i4d_planoses).
 *
 * Contas do novo modelo preenchem o campo; contas legadas não — o importer
 * decide o fluxo por ele. Valor normalizado (case/chaves) para bater com o
 * wizard e com a meta _ethos_plano_interesse.
 */
function get_plano_associacao_guid( Entity $account ): string {
    $plano = $account->Attributes['i4d_plano_associacao'] ?? null;

    $guid = '';

    if ( is_object( $plano ) && isset( $plano->Id ) ) {
        $guid = (string) $plano->Id;
    } elseif ( is_string( $plano ) && ! empty( $plano ) ) {
        $guid = $plano;
    }

    return \hacklabr\normalizar_guid( $guid );
}

function is_active_contact( Entity $contact, Entity|null $account = null ) {
    if ( ! ContactStatus::isActive( $contact->Attributes['statecode'] ) ) {
        return false;
    }

    if ( empty( $account ) ) {
        $account = get_account_by_contact( $contact );

        if ( empty( $account ) ) {
            return false;
        }
    }
    return is_active_account( $account );
}

/**
 * CNPJ sem formatação - dígitos e letras (o formato alfanumérico novo tem
 * letras A-Z nas posições iniciais). Remove apenas máscara e espaços.
 */
function unmask_cnpj ( string $cnpj ): string {
    return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $cnpj ) );
}

/**
 * CNPJ sem máscara da conta para a meta `cnpj` do post.
 *
 * O campo canônico é fut_st_cnpjsemmascara, mas contas cadastradas direto
 * no CRM (sem qualificação de lead) podem ter só o fut_st_cnpj mascarado -
 * sem o fallback a meta nasce vazia e a resolução de conta/lead por CNPJ no
 * WP nunca encontra a organização. O CLI `ethos-crm repair-cnpj` aplica o
 * mesmo cálculo às organizações já importadas.
 */
function get_account_cnpj ( array $attributes ): string {
    $cnpj = unmask_cnpj( (string) ( $attributes['fut_st_cnpjsemmascara'] ?? '' ) );

    if ( '' !== $cnpj ) {
        return $cnpj;
    }

    return unmask_cnpj( (string) ( $attributes['fut_st_cnpj'] ?? '' ) );
}

function parse_account_into_post_meta( Entity $account ) {
    $account_id = $account->Id;
    $attributes = $account->Attributes;
    $formatted = $account->FormattedValues;

    $revenue_base = $attributes['revenue_base'] ?? 0;
    if ( $revenue_base < 10_000_000 ) {
        $revenue = 'small';
    } elseif ( $revenue_base < 300_000_000 ) {
        $revenue = 'medium';
    } else {
        $revenue = 'large';
    }

    $size = CompanySize::toSlug( $attributes['fut_pl_porte'] ?? null );

    if ( ! empty( $attributes['entityimage_url'] ) ) {
        $logo = \hacklabr\get_crm_server_url() . $attributes['entityimage_url'];
    } else {
        $logo = '';
    }

    $logradouro = trim( $attributes['fut_address1_logradouro'] ?? '' );
    if ( ! empty( $attributes['fut_lk_tipologradouro']?->Name ) ) {
        $logradouro_prefix = trim( $attributes['fut_lk_tipologradouro']->Name );

        if ( ! str_starts_with( strtolower( $logradouro ), strtolower( $logradouro_prefix ) ) ) {
            $logradouro = $logradouro_prefix . ' ' . $logradouro;
        }
    }

    if ( ! empty( $attributes['originatingleadid'] ) ) {
        $lead_id = $attributes['originatingleadid']->Id;
    } else {
        $lead_id = null;
    }

    $post_meta = [
        '_ethos_crm_account_id' => $account_id,
        '_ethos_crm_lead_id' => $lead_id,

        'cnpj' => get_account_cnpj( $attributes ),
        'razao_social' => trim( $attributes['fut_st_razaosocial'] ?? '' ),
        'nome_fantasia' => trim( $attributes['name'] ?? '' ),
        'segmento' => trim( $attributes['fut_lk_setor']?->Name ?? '' ),
        'cnae' => sanitize_number( $formatted['fut_lk_cnae'] ?? '' ),
        'faturamento_anual' => $revenue,
        'inscricao_estadual' => trim( $attributes['fut_st_inscricaoestadual'] ?? '' ),
        'inscricao_municipal' => trim( $attributes['fut_st_inscricaomunicipal'] ?? '' ),
        'logomarca' => $logo,
        'website' => trim( $attributes['websiteurl'] ?? '' ),
        'num_funcionarios' => $attributes['numberofemployees'] ?? 0,
        'porte' => $size,
        'end_logradouro' => $logradouro,
        'end_numero' => trim( $attributes['fut_address1_nro'] ?? '' ),
        'end_complemento' => trim( $attributes['address1_line2'] ?? '' ),
        'end_bairro' => trim( $attributes['address1_line3'] ?? '' ),
        'end_cidade' => trim( $attributes['address1_city'] ?? '' ),
        'end_estado' => $formatted['fut_pl_estado'] ?? '',
        'end_cep' => sanitize_number( $attributes['address1_postalcode'] ?? '' ),
    ];

    /*
     * Novo modelo (dual-read): plano de associação da conta → meta canônica
     * de interesse, mesma peça do wizard. Renovação muda o plano na conta →
     * sync regrava a meta (a parceria via API de saldo prevalece nas regras).
     */
    $plano_associacao_guid = get_plano_associacao_guid( $account );

    if ( ! empty( $plano_associacao_guid ) ) {
        $post_meta['_ethos_plano_interesse'] = $plano_associacao_guid;
    }

    foreach ( $attributes as $key => $value ) {
        $meta_key = '_ethos_crm:' . $key;
        $meta_value = \hacklabr\format_meta_value( $value );
        if ( $meta_value !== null ) {
            $post_meta[ $meta_key ] = $meta_value;
        }
    }

    return $post_meta;
}

function parse_contact_into_user_meta( Entity $contact, Entity|null $account ) {
    $contact_id = $contact->Id;
    $attributes = $contact->Attributes;
    $formatted = $contact->FormattedValues;

    $phones = [
        sanitize_number( $attributes['mobilephone'] ?? '' ),
        sanitize_number( $attributes['telephone1'] ?? '' ),
        sanitize_number( $attributes['telephone2'] ?? '' ),
    ];
    $phones = array_unique_values( $phones );

    $email = trim( $attributes['emailaddress1'] ?? '@' );
    if ( ! empty( $account ) && is_subsidiary_company( $account ) ) {
        $email = generate_unique_email( $email, $account );
    }
    $email = apply_filters( 'pre_user_email', $email );

    if ( empty( $email ) ) {
        return null;
    }

    $user_meta = [
        '_ethos_crm_account_id' => $attributes['parentcustomerid']?->Id ?? '',
        '_ethos_crm_contact_id' => $contact_id,
        '_pmpro_role' => compute_contact_role( $contact ),

        'nome_completo' => trim( $attributes['fullname'] ?? '' ),
        'cpf' => sanitize_number( $attributes['fut_st_cpf'] ?? '' ),
        'cargo' => trim( $attributes['jobtitle'] ?? '' ),
        'area' => trim( $formatted['fut_pl_area'] ?? '' ),
        'email' => $email,
        'celular' => $phones[ 0 ] ?? '',
        'celular_is_whatsapp' => '',
        'telefone' => $phones[ 1 ] ?? '',
    ];

    foreach ( $attributes as $key => $value ) {
        $meta_key = '_ethos_crm:' . $key;
        $meta_value = \hacklabr\format_meta_value( $value );
        if ( $meta_value !== null ) {
            $user_meta[ $meta_key ] = $meta_value;
        }
    }

    return $user_meta;
}

function delete_from_account( \WP_Post $post ) {
    // Required for using `wp_delete_user` function
    require_once( ABSPATH . 'wp-admin/includes/user.php' );

    global $wpdb;

    $account_id = (string) get_post_meta( $post->ID, '_ethos_crm_account_id', true );
    $group_id   = (int) get_post_meta( $post->ID, '_pmpro_group', true );

    if ( ! empty( $group_id ) ) {
        // PMPro groups can be shared between organizations (e.g. when two CRM
        // accounts resolve to the same primary contact). Only wipe the group
        // records when no other organization references the group, and never
        // delete users from another CRM account.
        $shared_with = get_posts( [
            'fields'       => 'ids',
            'meta_query'   => [
                [ 'key' => '_pmpro_group', 'value' => $group_id ],
            ],
            'post__not_in' => [ $post->ID ],
            'post_status'  => [ 'publish', 'draft', 'private', 'trash', 'ethos_under_progress' ],
            'post_type'    => 'organizacao',
        ] );

        if ( empty( $shared_with ) ) {
            $wpdb->delete( $wpdb->prefix . 'pmprogroupacct_group_members', [
                'group_id' => $group_id,
            ], [ '%d' ] );

            $wpdb->delete( $wpdb->prefix . 'pmprogroupacct_groups', [
                'id' => $group_id,
            ], [ '%d' ] );

            $users = get_users( [
                'meta_query' => [
                    [ 'key' => '_pmpro_group', 'value' => $group_id ],
                ],
            ] );

            foreach ( $users as $user ) {
                wp_delete_user( $user->ID, null );
            }
        } else {
            do_action( 'ethos_crm:log', "PMPro group $group_id is shared with other organizations, deleting only the users of account " . ( $account_id ?: '(none)' ), 'warning' );

            if ( ! empty( $account_id ) ) {
                $users = get_users( [
                    'meta_query' => [
                        [ 'key' => '_ethos_crm_account_id', 'value' => $account_id ],
                    ],
                ] );

                foreach ( $users as $user ) {
                    wp_delete_user( $user->ID, null );
                }
            }
        }
    }

    wp_delete_post( $post->ID, true );
}

function create_from_account( Entity $account ) {
    $attributes = $account->Attributes;

    $post_meta = parse_account_into_post_meta( $account );
    $post_meta['_ethos_from_crm'] = 1;

    $post_parent = 0;
    if ( is_subsidiary_company( $account ) ) {
        $post_parent = get_post_id_by_account( $attributes['parentaccountid']->Id, true ) ?? 0;
    }

    $post_id = wp_insert_post( [
        'post_type' => 'organizacao',
        'post_title' => $post_meta['nome_fantasia'],
        'post_content' => '',
        'post_status' => 'publish',
        'post_parent' => $post_parent,
        'meta_input' => $post_meta,
    ] );

    // @TODO Set featured image

    /*
     * Dual-read: grupo criado com tipo legado OU plano do novo modelo —
     * contas novas do novo modelo podem vir sem fut_pl_tipo_associacao.
     */
    if ( ! empty( $attributes['primarycontactid'] ) && ( ! empty( $attributes['fut_pl_tipo_associacao'] ) || ! empty( $attributes['i4d_plano_associacao'] ) ) ) {
        $group_id = create_primary_contact( $post_id, $account );

        if ( ! empty( $group_id ) ) {
            if ( ! empty( $attributes['fut_lk_contato_alternativo'] ) || ! empty( $attributes['fut_lk_contato_alternativo2'] ) ) {
                create_secondary_contacts( $account, $group_id );
            }

            if ( ! empty( $attributes['i4d_aprovador_cortesia'] ) ) {
                create_approver( $account, $group_id );
            }
        }
    }

    do_action( 'ethos_crm:log', "Created post with ID = $post_id", 'debug' );

    return $post_id;
}

function add_user_to_group( int $user_id, int $group_id ) {
    try {
        $membership = \hacklabr\add_user_to_pmpro_group( $user_id, $group_id );

        if ( empty( $membership ) || ! ( $membership instanceof \PMProGroupAcct_Group_Member ) ) {
            do_action( 'ethos_crm:log', "Failed to add user $user_id to PMPro group $group_id", 'error' );

            return $group_id;
        }

        \hacklabr\approve_user( $user_id, $membership->group_child_level_id );

        // Stamp the group meta only after the membership exists, so a failed
        // membership does not link the user to a group (and organization)
        // it does not belong to.
        update_user_meta( $user_id, '_pmpro_group', $group_id );
    } catch ( \Throwable $err ) {
        do_action( 'ethos_crm:log', "Error adding user $user_id to PMPro group $group_id: " . $err->getMessage(), 'error' );
    }

    return $group_id;
}

function add_all_users_to_group( Entity $account, int $group_id ) {
    $company_users = get_users( [
        'meta_query' => [
            [ 'key' => '_ethos_crm_account_id', 'value' => $account->Id ],
        ],
    ]);

    foreach ( $company_users as $user ) {
        add_user_to_group( $user->ID, $group_id );
    }

    return $group_id;
}

function create_primary_contact( int $post_id, Entity $account ): int | null {
    $account_id = $account->Id;
    $attributes = $account->Attributes;

    $user_id = get_contact( $attributes['primarycontactid']->Id, $account_id );
    if ( empty( $user_id ) ) {
        return null;
    }

    $plano_associacao_guid = get_plano_associacao_guid( $account );

    if ( ! empty( $plano_associacao_guid ) ) {
        /*
         * Novo modelo: plano vem da conta (i4d_plano_associacao) — grupo com
         * nível neutro, sem derivação por tipo de associação/porte. A meta
         * do plano já foi gravada pelo parse_account_into_post_meta().
         */
        $level_id = \hacklabr\ETHOS_NEUTRAL_PMPRO_LEVEL;
    } else {
        $revenue = get_post_meta( $post_id, 'faturamento_anual', true ) ?: 'small';
        $level_id = Plan::from( $attributes['fut_pl_tipo_associacao'] )->toLevel( $revenue, true );
    }

    $group = \hacklabr\create_pmpro_group( $user_id, $level_id );

    wp_update_user([
        'ID' => $user_id,
        'meta_input' => [
            '_ethos_admin' => '1',
            '_pmpro_group' => $group->id,
            '_pmpro_role' => 'primary',
        ],
    ]);

    wp_update_post([
        'ID' => $post_id,
        'post_author' => $user_id,
        'meta_input' => [
            '_pmpro_group' => $group->id,
        ],
    ]);

    \hacklabr\approve_user( $user_id, $level_id );

    return (int) $group->id;
}

function create_secondary_contacts( Entity $account, int $group_id ) {
    $account_id = $account->Id;
    $attributes = $account->Attributes;

    if ( ! empty( $attributes['fut_lk_contato_alternativo'] ) ) {
        $user_id = get_contact( $attributes['fut_lk_contato_alternativo']->Id, $account_id );

        if ( $user_id && ! is_wp_error( $user_id ) ) {
            add_user_to_group( $user_id, $group_id );
            update_user_meta( $user_id, '_ethos_admin', 1 );
        }
    }

    if ( ! empty( $attributes['fut_lk_contato_alternativo2'] ) ) {
        $user_id = get_contact( $attributes['fut_lk_contato_alternativo2']->Id, $account_id );

        if ( $user_id && ! is_wp_error( $user_id ) ) {
            add_user_to_group( $user_id, $group_id );
            update_user_meta( $user_id, '_ethos_admin', 1 );
        }
    }
}

function create_approver( Entity $account, int $group_id ) {
    $account_id = $account->Id;
    $attributes = $account->Attributes;

    $user_id = get_contact( $attributes['i4d_aprovador_cortesia']->Id, $account_id );

    if ( $user_id && ! is_wp_error( $user_id ) ) {
        add_user_to_group( $user_id, $group_id );
        update_user_meta( $user_id, '_ethos_approver', 1 );
    }
}

function update_from_account( Entity $account, \WP_Post $post ) {
    $attributes = $account->Attributes;

    $post_meta = parse_account_into_post_meta( $account );

    $post_id = wp_update_post( [
        'ID' => $post->ID,
        'post_title' => $post_meta['nome_fantasia'],
        'post_status' => 'publish',
        'meta_input' => $post_meta,
    ] );

    delete_post_meta( $post->ID, '_ethos:manager_data' );

    $group_id = (int) get_post_meta( $post_id, '_pmpro_group', true );

    /*
     * Dual-read: cria o grupo com tipo legado OU plano do novo modelo —
     * contas novas do novo modelo podem vir sem fut_pl_tipo_associacao.
     */
    if ( empty( $group_id ) && ! empty( $attributes['primarycontactid'] ) && ( ! empty( $attributes['fut_pl_tipo_associacao'] ) || ! empty( $attributes['i4d_plano_associacao'] ) ) ) {
        //`Create group, if it does not exist
        $group_id = create_primary_contact( $post_id, $account );
    }

    if ( ! empty( $group_id ) ) {
        $group = \hacklabr\get_pmpro_group( $group_id );
    } else {
        $group = null;
    }

    if ( ! empty( $group ) ) {
        if ( ! empty( $attributes['primarycontactid'] ) ) {
            replace_primary_contact( $account, $group );
        }

        if ( ! empty( $attributes['fut_lk_contato_alternativo'] ) || ! empty( $attributes['fut_lk_contato_alternativo2'] ) ) {
            replace_secondary_contacts( $account, $group );
        }

        if ( ! empty( $attributes['i4d_aprovador_cortesia'] ) ) {
            replace_approver( $account, $group );
        }

        add_all_users_to_group( $account, $group_id );
    }

    return $post_id;
}

function replace_primary_contact( Entity $account, \PMProGroupAcct_Group $group ) {
    $account_id = $account->Id;
    $attributes = $account->Attributes;

    $current_parent = $group->group_parent_user_id;

    $user_id = get_contact( $attributes['primarycontactid']->Id, $account_id );

    if ( $user_id && ! is_wp_error( $user_id ) ) {
        update_user_meta( $user_id, '_ethos_admin', 1 );

        if ( $current_parent !== $user_id ) {
            \hacklabr\update_group_parent( $group->id, $user_id );
        }
    }
}

function replace_secondary_contacts( Entity $account, \PMProGroupAcct_Group $group ) {
    $account_id = $account->Id;
    $attributes = $account->Attributes;

    $group_id = $group->id;
    $current_parent = $group->group_parent_user_id;
    $current_parent_contact = get_user_meta( $current_parent, '_ethos_crm_contact_id', true );

    $new_contacts = [
        $attributes['fut_lk_contato_alternativo']?->Id ?? null,
        $attributes['fut_lk_contato_alternativo2']?->Id ?? null,
    ];
    $new_contacts = array_unique_values( $new_contacts );

    foreach ( $new_contacts as $new_contact ) {
        $user_id = get_contact( $new_contact, $account_id );

        if ( $user_id && ! is_wp_error( $user_id ) ) {
            add_user_to_group( $user_id, $group_id );
            update_user_meta( $user_id, '_ethos_admin', 1 );
        }
    }

    $new_contacts[] = $current_parent_contact;

    $old_users = get_users([
        'meta_query' => [
            [ 'key' => '_pmpro_group', 'value' => $group_id ],
            [ 'key' => '_ethos_admin', 'value' => 1 ],
            [ 'key' => '_ethos_crm_contact_id', 'compare' => 'NOT IN', 'value' => $new_contacts ],
        ],
    ]);

    foreach ( $old_users as $old_user ) {
        delete_user_meta( $old_user->ID, '_ethos_admin' );
    }
}

function replace_approver( Entity $account, \PMProGroupAcct_Group $group ) {
    $account_id = $account->Id;
    $attributes = $account->Attributes;

    $group_id = $group->id;

    $old_approver = get_single_user([
        'meta_query' => [
            [ 'key' => '_pmpro_group', 'value' => $group_id ],
            [ 'key' => '_ethos_approver', 'value' => 1 ],
        ],
    ]);

    $new_approver = get_contact( $attributes['i4d_aprovador_cortesia']->Id, $account_id );

    if ( $old_approver?->ID != $new_approver ) {
        if ( ! empty( $old_approver ) ) {
            delete_user_meta( $old_approver->ID, '_ethos_approver' );
        }

        if ( ! empty( $new_approver ) ) {
            update_user_meta( $new_approver, '_ethos_approver', 1 );
        }
    }
}

function import_account( Entity $account, bool $force_update = false ): int | null {
    $account_id = $account->Id;

    $account_name = $account->Attributes['name'] ?? '';

    $existing_post = get_single_post( [
        'post_type' => 'organizacao',
        'post_status' => ['publish', 'draft', 'private', 'trash', 'ethos_under_progress'],
        'meta_query' => [
            [ 'key' => '_ethos_crm_account_id', 'value' => $account_id ],
        ],
    ] );

    $post_id = null;

    if ( empty( $existing_post ) ) {
        if ( is_active_account( $account ) ) {
            do_action( 'ethos_crm:log', "Creating account $account_name - $account_id", 'debug' );
            $post_id = create_from_account( $account );
        }
    } else {
        if ( is_active_account( $account ) ) {
            $post_id = $existing_post->ID;

            if ( $force_update || ! is_post_synced( $existing_post, $account ) ) {
                do_action( 'ethos_crm:log', "Updating account $account_name - $account_id", 'debug' );
                update_from_account( $account, $existing_post );
            }
        } else {
            do_action( 'ethos_crm:log', "Deleting account $account_name - $account_id", 'debug' );
            delete_from_account( $existing_post );
        }
    }

    if ( empty( $post_id ) || is_wp_error( $post_id ) ) {
        return null;
    }

    return $post_id;
}

function delete_from_contact( \WP_User $user ) {
    // Required for using `wp_delete_user` function
    require_once( ABSPATH . 'wp-admin/includes/user.php' );

    global $wpdb;

    $wpdb->delete( $wpdb->prefix . 'pmprogroupacct_group_members', [
        'group_child_user_id' => $user->ID,
    ], ['%d'] );

    wp_delete_user( $user->ID, null );
}

function create_from_contact( Entity $contact, Entity $account ) {
    $user_meta = parse_contact_into_user_meta( $contact, $account );
    $user_meta['_ethos_from_crm'] = 1;

    if ( empty( $user_meta['email'] ) ) {
        return null;
    }

    $existing_user_by_email = get_user_by( 'email', $user_meta['email'] );

    if ( empty( $existing_user_by_email ) ) {
        $password = wp_generate_password( 16 );

        $user_id = wp_insert_user( [
            'display_name' => $user_meta['nome_completo'],
            'user_email' => $user_meta['email'],
            'user_login' => generate_unique_user_login( $user_meta['nome_completo'] ),
            'user_pass' => $password,
            'role' => 'subscriber',
            'meta_input' => $user_meta,
        ] );

        if ( ! is_wp_error( $user_id ) ) {
            do_action( 'ethos_crm:create_user', $user_id, $account );
        }
    } else {
        $user_id = wp_update_user( [
            'ID' => $existing_user_by_email->ID,
            'meta_input' => $user_meta,
        ] );
    }

    if ( is_wp_error( $user_id ) ) {
        do_action( 'ethos_crm:log', $user_id->get_error_message(), 'error' );
        return null;
    }

    $post_id = get_post_id_by_account( $account->Id, true );
    $group_id = (int) get_post_meta( $post_id, '_pmpro_group', true );

    if ( ! empty( $group_id ) ) {
        add_user_to_group( $user_id, $group_id );
    }

    if ( empty( $existing_user_by_email ) ) {
        do_action( 'ethos_crm:log', "Created user with ID = $user_id", 'debug' );
    } else {
        do_action( 'ethos_crm:log', "Upgraded user with ID = $user_id", 'debug' );
    }

    return $user_id;
}

function update_from_contact( Entity $contact, Entity $account, \WP_User $user ) {
    $user_meta = parse_contact_into_user_meta( $contact, $account );

    if ( empty( $user_meta['email'] ) ) {
        return null;
    }

    $user_id = wp_update_user( [
        'ID' => $user->ID,
        'display_name' => $user_meta['nome_completo'],
        'user_email' => $user_meta['email'],
        'meta_input' => $user_meta,
    ] );

    return $user_id;
}

function import_contact( Entity $contact, Entity|null $account = null, bool $force_update = false ): int | null {
    $contact_id = $contact->Id;
    $attributes = $contact->Attributes;

    $contact_name = $attributes['fullname'] ?? '';

    if ( empty( $account ) ) {
        $account = get_account_by_contact( $contact );

        if ( empty( $account ) ) {
            return null;
        }
    }

    $existing_user = get_single_user( [
        'meta_query' => [
            [ 'key' => '_ethos_crm_account_id', 'value' => $account->Id ],
            [ 'key' => '_ethos_crm_contact_id', 'value' => $contact_id ],
        ],
    ] );

    $user_id = null;

    if ( empty( $existing_user ) ) {
        if ( is_active_contact( $contact, $account ) ) {
            do_action( 'ethos_crm:log', "Creating contact $contact_name - $contact_id", 'debug' );
            $user_id = create_from_contact( $contact, $account );
        } else {
            do_action( 'ethos_crm:log', "Skipping contact $contact_name - $contact_id", 'debug' );
        }
    } else {
        if ( is_active_contact( $contact, $account ) ) {
            $user_id = $existing_user->ID;

            if ( $force_update || ! is_user_synced( $existing_user, $contact ) ) {
                do_action( 'ethos_crm:log', "Updating contact $contact_name - $contact_id", 'debug' );
                update_from_contact( $contact, $account, $existing_user );
            }
        } else {
            do_action( 'ethos_crm:log', "Deleting contact $contact_name - $contact_id", 'debug' );
            delete_from_contact( $existing_user );
        }
    }

    if ( empty( $user_id ) || is_wp_error( $user_id ) ) {
        return null;
    } else {
        return $user_id;
    }
}

/**
 * Imports (or updates) one CRM event (fut_projeto) into WordPress.
 *
 * Return semantics: the post ID when the event was created or actually
 * updated; null when it was skipped (unchanged since the last sync),
 * deleted (inactive in the CRM) or refused by the importer (e.g. missing
 * dates). Callers that only care about side effects may ignore it.
 *
 * @param bool $force_update Re-syncs the event even when the CRM modifiedon
 *                           did not advance (used by `wp incremental-migration
 *                           --force`). Manually edited titles/content stay
 *                           protected either way.
 */
function import_fut_projeto (Entity $entity, bool $force_update = false): int | null {
    $post_id = \hacklabr\event_exists_on_wp( $entity->Id );

    if ( empty( $post_id ) ) {
        $post_id = \hacklabr\create_event_on_wp( $entity );
    } else {
        $post_id = \hacklabr\update_event_on_wp( $post_id, $entity, $force_update );
    }

    if ( empty( $post_id ) || is_wp_error( $post_id ) ) {
        return null;
    } else {
        return $post_id;
    }
}

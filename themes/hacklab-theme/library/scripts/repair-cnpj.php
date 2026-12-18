<?php

namespace hacklabr;

/**
 * Repara a meta `cnpj` de organizações importadas do CRM que nasceram vazias.
 *
 * Causa: o importer lia apenas fut_st_cnpjsemmascara; contas cadastradas
 * direto no CRM (sem qualificação de lead) podem ter só o fut_st_cnpj
 * mascarado - a meta ficava vazia e a resolução de conta/lead por CNPJ no WP
 * nunca encontrava a organização. O importer já cai para o campo mascarado;
 * este comando aplica o mesmo cálculo aos posts já importados, sem
 * roundtrip ao CRM: usa o espelho `_ethos_crm:fut_st_cnpj` que o próprio
 * importer grava para cada atributo da conta.
 *
 * Uso:
 *   wp ethos-crm repair-cnpj --dry-run
 *   wp ethos-crm repair-cnpj
 */
function cli_repair_organization_cnpj ( array $args, array $assoc_args ) {
    $dry_run = \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

    $posts = get_posts( [
        'post_type'   => 'organizacao',
        'post_status' => ['publish', 'draft', 'private', 'trash', 'ethos_under_progress'],
        'numberposts' => -1,
        'meta_query'  => [
            [ 'key' => '_ethos_from_crm', 'value' => '1' ]
        ]
    ] );

    $empty = 0;
    $repairable = 0;
    $repaired = 0;

    foreach ( $posts as $post ) {
        $current = (string) get_post_meta( $post->ID, 'cnpj', true );
        if ( '' !== $current ) {
            continue;
        }

        $empty++;

        $masked = (string) get_post_meta( $post->ID, '_ethos_crm:fut_st_cnpj', true );
        $cnpj = \ethos\crm\unmask_cnpj( $masked );

        if ( '' === $cnpj ) {
            \WP_CLI::log( "Post {$post->ID} \"{$post->post_title}\": cnpj vazio e sem _ethos_crm:fut_st_cnpj — preencher o CNPJ no CRM" );
            continue;
        }

        if ( $dry_run ) {
            $repairable++;
            \WP_CLI::log( "Post {$post->ID} \"{$post->post_title}\": would set cnpj = {$cnpj}" );
            continue;
        }

        update_post_meta( $post->ID, 'cnpj', $cnpj );
        $repaired++;
        \WP_CLI::log( "Post {$post->ID} \"{$post->post_title}\": cnpj = {$cnpj}" );
    }

    if ( $dry_run ) {
        \WP_CLI::success( "{$empty} organização(ões) importada(s) com cnpj vazio; {$repairable} reparável(is) (dry-run, nada foi gravado)." );
    } else {
        \WP_CLI::success( "{$empty} organização(ões) importada(s) com cnpj vazio; {$repaired} reparada(s)." );
    }
}

add_action( 'init', function () {
    if ( class_exists( '\WP_CLI' ) ) {
        \WP_CLI::add_command( 'ethos-crm repair-cnpj', 'hacklabr\cli_repair_organization_cnpj' );
    }
});

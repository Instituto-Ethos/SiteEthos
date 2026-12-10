<?php

namespace hacklabr;

function get_my_balance_data () {
    /*
     * Depende da camada de acesso às Custom APIs do plano de associação
     * (plugin Ethos Dynamics 365 Integration, includes/association-api.php).
     */
    if ( ! function_exists( 'hacklabr\consultar_saldo' ) ) {
        return null;
    }

    $organization = get_organization_by_user();

    if ( empty( $organization ) ) {
        return null;
    }

    $cnpj = get_post_meta( $organization->ID, 'cnpj', true );

    if ( empty( $cnpj ) ) {
        return null;
    }

    // Detalhado (composição + utilizados) quando disponível; saldo simples caso contrário.
    $balance = function_exists( 'hacklabr\consultar_saldo_detalhado' )
        ? consultar_saldo_detalhado( $cnpj )
        : consultar_saldo( $cnpj );

    if ( is_wp_error( $balance ) ) {
        return null;
    }

    /*
     * Sem saldos E sem parceria → nada a mostrar (conta sem associação
     * no novo modelo). Com parceria o bloco permanece mesmo sem saldos:
     * o saldo zera ao fim da vigência e é aqui que a associada vê o
     * aviso de encerramento.
     */
    $parceria = $balance->parceria ?? null;
    $tem_parceria = ! empty( $parceria )
        && ( ! empty( $parceria->id ) || ! empty( $parceria->dataFim ) || ! empty( $parceria->dataInicio ) );

    if ( empty( $balance->saldos ) && ! $tem_parceria ) {
        return null;
    }

    return $balance;
}

function render_my_balance_callback ( $attributes ) {
    $balance = get_my_balance_data();

    if ( empty( $balance ) ) {
        return '';
    }

    $plano = trim( $balance->plano->nome ?? '' );
    $total = (int) ( $balance->resumo->quantidadeTotalCreditos ?? 0 );
    $utilizados = $balance->utilizados ?? null;
    $total_utilizados = ( ! empty( $utilizados['disponivel'] ) ) ? (int) $utilizados['total'] : null;

    $vigencia = '';
    $vigencia_encerrada = false;

    if ( ! empty( $balance->parceria->dataFim ) ) {
        $fim = \DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i:s\Z', $balance->parceria->dataFim );

        if ( $fim ) {
            $vigencia = $fim->format( 'd/m/Y' );
            $vigencia_encerrada = time() >= $fim->getTimestamp();
        }
    }

    ob_start();
?>
    <div class="my-balance">
        <div class="my-balance__summary">
            <?php if ( '' !== $vigencia && $vigencia_encerrada ) : ?>
                <?php if ( '' !== $plano ) : ?>
                    <p class="my-balance__vigencia my-balance__vigencia--expired"><?php printf( esc_html__( 'Sua associação no plano %1$s está encerrada desde %2$s. Entre em contato para renovar.', 'hacklabr' ), '<strong>' . esc_html( $plano ) . '</strong>', '<strong>' . esc_html( $vigencia ) . '</strong>' ); ?></p>
                <?php else : ?>
                    <p class="my-balance__vigencia my-balance__vigencia--expired"><?php printf( esc_html__( 'Sua associação está encerrada desde %s. Entre em contato para renovar.', 'hacklabr' ), '<strong>' . esc_html( $vigencia ) . '</strong>' ); ?></p>
                <?php endif; ?>
            <?php else : ?>
                <?php if ( '' !== $plano ) : ?>
                    <p><?php esc_html_e( 'Seus créditos disponíveis no plano', 'hacklabr' ); ?> <strong><?= esc_html( $plano ) ?></strong>.</p>
                <?php else : ?>
                    <p><?php esc_html_e( 'Seus créditos disponíveis', 'hacklabr' ); ?>.</p>
                <?php endif; ?>
                <?php if ( '' !== $vigencia ) : ?>
                    <p class="my-balance__vigencia"><?php printf( esc_html__( 'Vigência da associação até %s', 'hacklabr' ), '<strong>' . esc_html( $vigencia ) . '</strong>' ); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <ul class="my-balance__faixas">
            <?php foreach ( $balance->saldos as $saldo ) :
                $faixa = $saldo->faixaNome ?? '';
                $creditos = (int) ( $saldo->quantidadeCreditos ?? 0 );
            ?>
                <li class="my-balance__faixa my-balance__faixa--<?= esc_attr( strtolower( $faixa ) ) ?>">
                    <span class="my-balance__faixa-label"><?php printf( esc_html__( 'Faixa %s', 'hacklabr' ), esc_html( $faixa ) ); ?></span>
                    <strong class="my-balance__faixa-value"><?= esc_html( $creditos ) ?></strong>
                </li>
            <?php endforeach; ?>
        </ul>

        <p class="my-balance__total">
            <?php
            if ( null !== $total_utilizados ) {
                printf( esc_html__( 'Total: %1$d participações disponíveis · %2$d utilizadas', 'hacklabr' ), $total, $total_utilizados );
            } else {
                printf( esc_html__( 'Total de participações disponíveis: %d', 'hacklabr' ), $total );
            }
            ?>
        </p>
    </div>
<?php
    $output = ob_get_clean();

    return $output;
}

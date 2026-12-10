<?php

namespace hacklabr;

function get_address_fields (): array {
    $states_options = [
		'AC' => 'Acre',
		'AL' => 'Alagoas',
		'AP' => 'Amapá',
		'AM' => 'Amazonas',
		'BA' => 'Bahia',
		'CE' => 'Ceará',
		'DF' => 'Distrito Federal',
		'ES' => 'Espírito Santo',
		'GO' => 'Goiás',
		'MA' => 'Maranhão',
		'MT' => 'Mato Grosso',
		'MS' => 'Mato Grosso do Sul',
		'MG' => 'Minas Gerais',
		'PA' => 'Pará',
		'PB' => 'Paraíba',
		'PR' => 'Paraná',
		'PE' => 'Pernambuco',
		'PI' => 'Piauí',
		'RJ' => 'Rio de Janeiro',
		'RN' => 'Rio Grande do Norte',
		'RS' => 'Rio Grande do Sul',
		'RO' => 'Rondônia',
		'RR' => 'Roraima',
		'SC' => 'Santa Catarina',
		'SP' => 'São Paulo',
		'SE' => 'Sergipe',
		'TO' => 'Tocantins',
	];

    $fields = [
        'end_cep' => [
            'type' => 'masked',
            'class' => '-colspan-12',
            'label' => __('CEP code', 'hacklabr'),
            'mask' => '00000-000',
            'placeholder' => __('Enter the CEP code', 'hacklabr'),
            'hint' => __('Fill in the ZIP code to search the address automatically', 'hacklabr'),
            'required' => true,
            'validate' => function ($value, $context) {
                if (!is_numeric($value) || strlen($value) !== 8) {
                    return __('Invalid CEP code', 'hacklabr');
                }
                return true;
            },
        ],
        'end_logradouro' => [
            'type' => 'text',
            'class' => '-colspan-9',
            'label' => __('Address (street)', 'hacklabr'),
            'placeholder' => __('Enter the address street', 'hacklabr'),
            'required' => true,
        ],
        'end_numero' => [
            'type' => 'text',
            'class' => '-colspan-3',
            'label' => _x('Number', 'address', 'hacklabr'),
            'required' => true,
        ],
        'end_complemento' => [
            'type' => 'text',
            'class' => '-colspan-6',
            'label' => _x('Complement', 'address', 'hacklabr'),
            'placeholder' => __('Enter the address complement', 'hacklabr'),
            'required' => false,
        ],
        'end_bairro' => [
            'type' => 'text',
            'class' => '-colspan-6',
            'label' => __('Neighborhood', 'hacklabr'),
            'placeholder' => __('Enter the neighborhood', 'hacklabr'),
            'required' => true,
        ],
        /*
         * Estado antes da cidade: o estado define o vocabulário do campo seguinte - bindCityAutocomplete() sugere os municípios da UF
         * selecionada (API pública do IBGE) enquanto a cidade é digitada.
         */
        'end_estado' => [
            'type' => 'select',
            'class' => '-colspan-6',
            'label' => _x('State', 'address', 'hacklabr'),
            'options' => $states_options,
            'required' => true,
            'validate' => function ($value, $context) use ($states_options) {
                if (!array_key_exists($value, $states_options)) {
                    return _x('Invalid state', 'address', 'hacklabr');
                }
                return true;
            },
        ],
        'end_cidade' => [
            'type'        => 'text',
            'class'       => '-colspan-6',
            'label'       => __( 'City', 'hacklabr' ),
            'placeholder' => __( 'Enter the city', 'hacklabr' ),
            'required'    => true
        ],
    ];

    return $fields;
}

/**
 * Prefill de endereço (campos de get_address_fields()) a partir das metas do usuário: metas planas end_* (gravadas pelo perfil "Meus dados") com
 * prioridade, e o espelho do contato no CRM (_ethos_crm:address1_* e _ethos_crm:fut_address1_*) como fallback - inclusive o estado
 * (_ethos_crm:fut_pl_estado), espelhado como JSON (ex.: {"Value":21}).
 *
 * O endereço da organização NÃO é usado: o endereço de cobrança exigido pela Getnet em eventos pagos é o do contato.
 */
function get_user_address_params ( int $user_id ): array {
    if ( empty( $user_id ) ) {
        return [];
    }

    $user_meta = get_user_meta( $user_id );

    $crm_address_map = [
        'end_logradouro'  => '_ethos_crm:fut_address1_logradouro',
        'end_numero'      => '_ethos_crm:fut_address1_nro',
        'end_complemento' => '_ethos_crm:address1_line2',
        'end_bairro'      => '_ethos_crm:address1_line3',
        'end_cidade'      => '_ethos_crm:address1_city',
        'end_cep'         => '_ethos_crm:address1_postalcode'
    ];

    $params = [];

    foreach ( $crm_address_map as $param_key => $meta_key ) {
        if ( ! empty( $user_meta[$param_key][0] ) ) {
            $value = $user_meta[$param_key][0];
        } elseif ( '' !== trim( (string) ( $user_meta[$meta_key][0] ?? '' ) ) ) {
            $value = $user_meta[$meta_key][0];
        } else {
            continue;
        }

        if ( 'end_cep' === $param_key ) {
            $value = preg_replace( '/\D/', '', (string) $value );
        }

        if ( '' !== trim( (string) $value ) ) {
            $params[$param_key] = (string) $value;
        }
    }

    $estado = '';

    if ( ! empty( $user_meta['end_estado'][0] ) ) {
        $estado = (string) $user_meta['end_estado'][0];
    } else {
        $raw_estado = trim( (string) ( $user_meta['_ethos_crm:fut_pl_estado'][0] ?? '' ) );

        if ( '' !== $raw_estado ) {
            $decoded = json_decode( $raw_estado, true );
            $option_value = null;

            if ( is_array( $decoded ) && isset( $decoded['Value'] ) && is_numeric( $decoded['Value'] ) ) {
                $option_value = (int) $decoded['Value'];
            } elseif ( is_numeric( $raw_estado ) ) {
                $option_value = (int) $raw_estado;
            }

            if ( null !== $option_value ) {
                $estado = (string) ( \ethos\crm\BrazilianUF::toCode($option_value ) ?? '' );
            }
        }
    }

    if ( '' !== $estado ) {
        $params['end_estado'] = $estado;
    }

    return $params;
}

/**
 * Validate a CNPJ number.
 *
 * @param string $cnpj The CNPJ number to validate.
 * @return bool True if the CNPJ number is valid, false otherwise.
 */
function validate_cnpj($cnpj) {
    $cnpj = preg_replace('/[^0-9]/', '', $cnpj);

    if (strlen($cnpj) != 14) {
        return false;
    }

    if (preg_match('/^(\d)\1{13}$/', $cnpj)) {
        return false;
    }

    $calculate_dv = function($cnpj, $digits) {
        $sum = 0;
        $weight = $digits;
        for ($i = 0; $i < strlen($cnpj); $i++) {
            $sum += $cnpj[$i] * $weight--;
            if ($weight < 2) {
                $weight = 9;
            }
        }
        $remainder = $sum % 11;
        return $remainder < 2 ? 0 : 11 - $remainder;
    };

    $dv1 = $calculate_dv(substr($cnpj, 0, 12), 5);
    $dv2 = $calculate_dv(substr($cnpj, 0, 13), 6);

    return $dv1 == $cnpj[12] && $dv2 == $cnpj[13];
}

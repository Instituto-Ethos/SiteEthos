<?php

namespace hacklabr;

function is_associates_event (int $post_id) {
    $is_associates = !empty(get_post_meta($post_id, '_ethos_crm:i4d_apenas_para_associados', true));
    return $is_associates;
}

function is_paid_event (int $post_id) {
    $is_paid = !empty(get_post_meta($post_id, '_ethos_crm:fut_pago', true));
    return $is_paid;
}

/**
 * Don't show the new form for older events
 */
function is_legacy_event (int $post_id) {
    $post = get_post($post_id);
    $post_creation = $post->post_date_gmt;

    $threshold = '2026-06-02 00:00:00';

    return strcmp($post_creation, $threshold) < 0;
}

function get_event_registration_fields () {
    $post_id = get_the_ID();
    $paid_event = is_paid_event($post_id);

    $area_options = [
        '969830000' => _x('Administration', 'area', 'hacklabr'),
		'969830001' => _x('Commercial', 'area', 'hacklabr'),
		'969830002' => _x('Communication', 'area', 'hacklabr'),
		'969830003' => _x('Financial', 'area', 'hacklabr'),
		'969830014' => _x('Juridical', 'area', 'hacklabr'),
		'969830004' => _x('Marketing', 'area', 'hacklabr'),
		'969830005' => _x('Environment', 'area', 'hacklabr'),
		'969830010' => _x('Production', 'area', 'hacklabr'),
		'969830011' => _x('Human Resources', 'area', 'hacklabr'),
		'969830007' => _x('Institutional Relations', 'area', 'hacklabr'),
		'969830008' => _x('Social Responsibility', 'area', 'hacklabr'),
		'969830009' => _x('Sustainability', 'area', 'hacklabr'),
		'969830012' => _x('Supply', 'area', 'hacklabr'),
		'969830013' => _x('IT', 'area', 'hacklabr'),
		'969830006' => _x('Other', 'area', 'hacklabr'),
    ];

    $hierarchy_options = [
        '969830000' => _x('Analyst', 'hierarchical level', 'hacklabr'),
        '969830001' => _x('Advisor', 'hierarchical level', 'hacklabr'),
        '969830002' => _x('Coordinator', 'hierarchical level', 'hacklabr'),
        '969830003' => _x('Director', 'hierarchical level', 'hacklabr'),
        '969830004' => _x('Manager', 'hierarchical level', 'hacklabr'),
        '969830005' => _x('Supervisor', 'hierarchical level', 'hacklabr'),
        '969830006' => _x('Other', 'hierarchical level', 'hacklabr'),
    ];

    $source_options = [
        '0' => __('Advertisement', 'hacklabr'),
		'1' => __('Marketing email', 'hacklabr'),
		'2' => __('Referral', 'hacklabr'),
		'3' => __('Conference', 'hacklabr'),
		'4' => __('Events', 'hacklabr'),
		'5' => __('Web search', 'hacklabr'),
		'6' => _x('Other', 'lead source', 'hacklabr'),
    ];

    $fields = [
        'nome_completo' => [
            'type' => 'text',
            'class' => '-colspan-12',
            'label' => __('Full name', 'hacklabr'),
            'placeholder' => __('Enter the full name', 'hacklabr'),
            'required' => true,
        ],
        'cpf' => [
            'type' => 'masked',
            'class' => '-colspan-6',
            'label' => __('CPF number', 'hacklabr'),
            'mask' => '000.000.000-00',
            'placeholder' => __('Enter the CPF number', 'hacklabr'),
            'required' => true,
            'validate' => function ($value) {
                if (!is_numeric($value) || strlen($value) !== 11) {
                    return __('Invalid CPF number', 'hacklabr');
                }
                return true;
            },
        ],
        'telefone' => [
            'type' => 'masked',
            'class' => '-colspan-6',
            'label' => __('Phone number', 'hacklabr'),
            'mask' => '(00) 0000-0000|(00) 00000-0000',
            'placeholder' => __('Enter the phone number', 'hacklabr'),
            'required' => false,
            'validate' => function ($value) {
                if (!is_numeric($value) || strlen($value) < 10 || strlen($value) > 11) {
                    return __('Invalid phone number', 'hacklabr');
                }
                return true;
            },
        ],

        ...($paid_event ? get_address_fields() : []),

        'email' => [
            'type' => 'email',
            'class' => '-colspan-12',
            'label' => __('Email', 'hacklabr'),
            'placeholder' => __('Enter the email', 'hacklabr'),
            'required' => true,
            'validate' => function ($value) {
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return __('Invalid email', 'hacklabr');
                }
                return true;
            },
        ],
        'confirma_email' => [
            'type' => 'email',
            'class' => '-colspan-12',
            'label' => __('Confirm email', 'hacklabr'),
            'placeholder' => __('Enter the email', 'hacklabr'),
            'required' => true,
            'validate' => function ($value, $context) {
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    return __('Invalid email', 'hacklabr');
                } elseif ($value !== $context['email']) {
                    return __('Emails do not match', 'hacklabr');
                }
                return true;
            },
        ],
        'cnpj' => [
            'type' => 'masked',
            'class' => '-colspan-12',
            'label' => __('CNPJ number', 'hacklabr'),
            'mask' => '00.000.000/0000-00',
            'placeholder' => __("Enter the company' CNPJ number", 'hacklabr'),
            'required' => false,
            'validate' => function ($value) {
                $cnpj = preg_replace('/\D/', '', $value);
                if ($cnpj === '') {
                    return true;
                }

                if (strlen($cnpj) !== 14) {
                    return __('Invalid CNPJ number', 'hacklabr');
                }
                return true;
            },
        ],
        'nome_fantasia' => [
            'type' => 'text',
            'class' => '-colspan-12',
            'label' => __('Business name', 'hacklabr'),
            'placeholder' => __('Enter the business name', 'hacklabr'),
            'required' => false,
            'validate' => function ($value, $context) {
                if (empty($value) && !empty($context['cnpj'])) {
                    return __('Business name is required if CNPJ is provided', 'hacklabr');
                }
                return true;
            },
        ],
        'cargo' => [
            'type' => 'text',
            'class' => '-colspan-12',
            'label' => __('Role', 'hacklabr'),
            'placeholder' => __('Enter the role in company', 'hacklabr'),
            'required' => false,
        ],
        'nivel_hierarquico' => [
            'type' => 'select',
            'class' => '-colspan-12',
            'label' =>__('Hierarchical level', 'hacklabr'),
            'options' => $hierarchy_options,
            'required' => false,
            'validate' => function ($value) use ($hierarchy_options) {
                if (!array_key_exists($value, $hierarchy_options)) {
                    return __('Invalid hierarchical level', 'hacklabr');
                }
                return true;
            },
        ],
        'area' => [
            'type' => 'select',
            'class' => '-colspan-12',
            'label' => _x('Area', 'company', 'hacklabr'),
            'options' => $area_options,
            'required' => false,
            'validate' => function ($value) use ($area_options) {
                if (!array_key_exists($value, $area_options)) {
                    return __('Invalid area', 'hacklabr');
                }
                return true;
            },
        ],
        'acessibilidade' => [
            'type' => 'text',
            'class' => '-colspan-12',
            'label' =>__('Accessibility', 'hacklabr'),
            'placeholder' => __('Describe your special needs', 'hacklabr'),
            'required' => false,
        ],
    ];

    if ($paid_event) {
        $fields['origem_lead'] = [
            'type' => 'select',
            'class' => '-colspan-12',
            'label' =>__('How did you know about Ethos?', 'hacklabr'),
            'options' => $source_options,
            'required' => false,
            'validate' => function ($value) use ($source_options) {
                if (!array_key_exists($value, $source_options)) {
                    return __('Invalid option', 'hacklabr');
                }
                return true;
            },
        ];

        $fields['estudante'] = [
            'type' => 'checkbox',
            'class' => '-colspan-12',
            'label' => __('I am a student or a teacher', 'hacklabr'),
            'required' => false,
        ];

        // $fields['voucher'] = [
        //     'type' => 'text',
        //     'class' => '-colspan-12',
        //     'label' => __('Voucher', 'hacklabr'),
        //     'placeholder' => __('Enter the voucher code, if you have any', 'hacklabr'),
        //     'required' => false,
        // ];
    }

    if (class_exists('WPCaptcha_Functions')) {
        $fields['g-recaptcha-response'] = [
            'type' => 'recaptcha',
            'class' => '-colspan-12',
            'required' => true,
            'required_text' => __('Prove you are not a robot', 'hacklabr'),
            'validate' => function ($value) {
                return validate_recaptcha_field();
            },
        ];
    }

    return $fields;
}

function get_event_registration_params () {
    global $hl_event_registration;
    if (empty($hl_event_registration) || $hl_event_registration['form'] !== 'preserve') {
        $params = sanitize_form_params();
    } else {
        $params = [];
    }

    $user_id = get_current_user_id();

    if (!empty($user_id)) {
        $fields = get_event_registration_fields();
        $user_meta = get_user_meta($user_id);

        foreach ($fields as $key => $field) {
            if (empty($params[$key]) && !empty($user_meta[$key])) {
                $params[$key] = $user_meta[$key][0];
            }
        }

        if ($organization = get_organization_by_user($user_id)) {
            $post_meta = get_post_meta($organization->ID);

            foreach ($fields as $key => $field) {
                if (empty($params[$key]) && !empty($post_meta[$key])) {
                    $params[$key] = $post_meta[$key][0];
                }
            }
        }

        if ((empty($params['area']) || !is_numeric($params['area'])) && !empty($user_meta['_ethos_crm:fut_pl_area'])) {
            $params['area'] = $user_meta['_ethos_crm:fut_pl_area'][0];
        }

        if (empty($params['confirma_email']) && !empty($user_meta['email'])) {
            $params['confirma_email'] = $user_meta['email'][0];
        }

        if (empty($params['nivel_hierarquico']) && !empty($user_meta['_ethos_crm:fut_pl_nivelhierarquico'])) {
            $params['nivel_hierarquico'] = $user_meta['_ethos_crm:fut_pl_nivelhierarquico'][0];
        }
    }

    return $params;
}

function register_event_registration_form () {
    if (is_singular('tribe_events')) {
        $fields = get_event_registration_fields();

        register_form('event-registration', __('Event registration', 'hacklabr'), [
            'fields' => $fields,
            'get_params' => 'hacklabr\\get_event_registration_params',
            'submit_label' => _x('Register', 'event', 'hacklabr'),
        ]);
    }
}
add_action('wp', 'hacklabr\\register_event_registration_form');

function render_event_registration_form (array $attrs) {
    return render_form_callback([ 'formId' => 'event-registration' ]);
}

function validate_event_registration_form (string $form_id, array $form, array $params) {
    if ($form_id === 'event-registration') {
        $validation = validate_form($form['fields'], $params);

        if ($validation !== true) {
            return;
        }

        $post_id = get_the_ID();

        if (is_paid_event($post_id) && !empty($params['voucher'])) {
            if (!function_exists('\ethos\payments\validate_event_voucher')) {
                global $hl_event_registration;
                $hl_event_registration = [
                    'status'  => 'error',
                    'form'    => 'preserve',
                    'message' => __('Online payment features are temporarily unavailable. Please contact us.', 'hacklabr'),
                ];
                return;
            }

            $voucher = \ethos\payments\validate_event_voucher($params['voucher']);

            if (is_wp_error($voucher)) {
                global $hl_event_registration;
                $hl_event_registration = [
                    'status'  => 'error',
                    'form'    => 'preserve',
                    'message' => $voucher->get_error_message(),
                ];
                return;
            }
        }

        /*
         * Novo modelo de créditos (RQ-0004): gate prévio para associadas
         * com parceria no CRM. Fase 2: só bloqueia vigência encerrada —
         * sem saldo na faixa a inscrição segue para o checkout (com
         * desconto do plano quando houver); com saldo, nasce coberta por
         * crédito (Pago/CREDITO, sem checkout). Sem dados do novo modelo
         * (visitante, membro legado, evento sem faixa) → segue o fluxo
         * atual.
         */
        $saldo_mensagem = check_event_balance_availability( $post_id );

        if ( null !== $saldo_mensagem ) {
            global $hl_event_registration;
            $hl_event_registration = [
                'status'  => 'error',
                'form'    => 'preserve',
                'message' => $saldo_mensagem,
            ];
            return;
        }

        register_for_event($post_id, $params);
    }
}
add_action('hacklabr\\form_action', 'hacklabr\\validate_event_registration_form', 10, 3);

/**
 * Contexto do novo modelo de créditos para a inscrição em evento pago
 * (mesma resolução do gate RQ-0004, reutilizada pela criação da
 * participante em events/crm.php).
 *
 * Retorna não-null quando o novo modelo se aplica: evento pago + usuário
 * logado com organização/CNPJ + saldo do CRM com saldos por faixa + evento
 * classificado por faixa. Casos sem dados do novo modelo (visitante,
 * membro legado, evento sem faixa, API fora do ar) → null → fluxo atual.
 *
 * O boolean saldo_na_faixa separa "contexto existe" de "há crédito na
 * faixa": desde a Fase 2 (desconto da associação em eventos pagos) a falta
 * de saldo NÃO bloqueia — a inscrição segue para o checkout, com desconto
 * do plano quando houver; com saldo, a inscrição nasce coberta por
 * crédito (Pago/CREDITO) e sem checkout.
 *
 * Resolve UMA vez por request (cache estático): o gate valida na entrada
 * do formulário e a criação da participante reusa o mesmo saldo/parceria.
 */
function get_event_balance_context ( int $post_id ): ?array {
    static $resolved = [];

    if ( isset( $resolved[ $post_id ] ) ) {
        return $resolved[ $post_id ];
    }

    $context = null;

    if ( is_paid_event( $post_id )
        && function_exists( 'hacklabr\consultar_saldo' )
        && function_exists( 'hacklabr\obter_faixa_do_projeto' ) ) {

        $user_id = get_current_user_id();

        if ( ! empty( $user_id ) ) {
            $organization = get_organization_by_user( $user_id );

            if ( ! empty( $organization ) ) {
                $cnpj = get_post_meta( $organization->ID, 'cnpj', true );

                if ( ! empty( $cnpj ) ) {
                    $saldo = \hacklabr\consultar_saldo( $cnpj, true );

                    if ( ! is_wp_error( $saldo ) && ! empty( $saldo->saldos ) ) {
                        $projeto_guid = get_post_meta( $post_id, 'entity_fut_projeto', true );
                        $faixa = $projeto_guid ? \hacklabr\obter_faixa_do_projeto( $projeto_guid ) : null;

                        if ( ! empty( $faixa ) ) {
                            $context = [
                                'user_id'         => (int) $user_id,
                                'organization_id' => (int) $organization->ID,
                                'saldo'           => $saldo,
                                'faixa'           => $faixa,
                                'saldo_na_faixa'  => \hacklabr\tem_saldo_na_faixa( $saldo, $faixa ),
                                'parceria_id'     => \hacklabr\normalizar_guid( $saldo->parceria->id ?? '' ),
                            ];
                        }
                    }
                }
            }
        }
    }

    $resolved[ $post_id ] = $context;

    return $context;
}

/**
 * Contexto do novo modelo para eventos gratuitos: associada com parceria
 * vigente (sem exigência de faixa/saldo — atividade gratuita não consome).
 *
 * Usado pela criação da participante em events/crm.php para decidir o envio
 * da quantidade adquirida: é ela que dispara o registro da "Atividade
 * Gratuita" (coeficiente 0, sem débito) pelo plugin de contabilização do
 * CRM (DEV-0007) — validado no sandbox (30/11: sem a quantidade o plugin
 * ignora a inscrição; com ela, nasce a transação vinculada). A parceria é
 * resolvida pelo plugin pela empresa (fut_lk_empresa) da participante, no
 * CRM — o site não precisa vinculá-la aqui. Sem parceria vigente o campo
 * não é enviado: o disparo sem parceria cairia no erro E2 do CRM como job
 * assíncrono falho (sem bloqueio) — ruído desnecessário.
 *
 * Retorna não-null quando o usuário logado pertence a uma organização com
 * CNPJ e parceria vigente no CRM; null nos demais casos (visitante, membro
 * legado, API fora do ar, parceria vencida). Resolve UMA vez por request
 * (cache estático), como o contexto do evento pago.
 */
function get_event_gratuita_context ( int $post_id ): ?array {
    static $resolved = [];

    if ( isset( $resolved[ $post_id ] ) ) {
        return $resolved[ $post_id ];
    }

    $context = null;

    if ( function_exists( 'hacklabr\consultar_saldo' )
        && function_exists( 'hacklabr\parceria_esta_vigente' ) ) {

        $user_id = get_current_user_id();

        if ( ! empty( $user_id ) ) {
            $organization = get_organization_by_user( $user_id );

            if ( ! empty( $organization ) ) {
                $cnpj = get_post_meta( $organization->ID, 'cnpj', true );

                if ( ! empty( $cnpj ) ) {
                    $saldo = \hacklabr\consultar_saldo( $cnpj, true );

                    if ( ! is_wp_error( $saldo )
                        && ! empty( $saldo->saldos )
                        && \hacklabr\parceria_esta_vigente( $saldo ) ) {

                        $context = [
                            'user_id'         => (int) $user_id,
                            'organization_id' => (int) $organization->ID,
                            'saldo'           => $saldo,
                            'parceria_id'     => \hacklabr\normalizar_guid( $saldo->parceria->id ?? '' ),
                        ];
                    }
                }
            }
        }
    }

    $resolved[ $post_id ] = $context;

    return $context;
}

/**
 * Checa vigência para inscrição em evento pago (novo modelo).
 *
 * Fase 2 (desconto da associação em eventos pagos): o único bloqueio do
 * novo modelo é a vigência encerrada da parceria. Sem saldo na faixa a
 * inscrição NÃO é mais bloqueada — segue para o fluxo de pagamento, com
 * desconto do plano quando houver (calculate_event_price) ou preço cheio.
 * Associadas COM saldo na faixa continuam cobertas por crédito (Pago/
 * CREDITO, sem checkout — events/crm.php).
 *
 * Retorna a mensagem de bloqueio ou null quando a inscrição deve seguir o
 * fluxo. Só opina com dados do novo modelo: parceria no CRM (via saldo da
 * organização do usuário) e evento classificado por faixa. As demais
 * regras de inscrição (vagas, datas, exclusividade para associados) seguem
 * valendo pelo fluxo normal.
 */
function check_event_balance_availability (int $post_id): ?string {
    $context = get_event_balance_context( $post_id );

    if ( null === $context ) {
        return null;
    }

    $saldo = $context['saldo'];

    if ( ! \hacklabr\parceria_esta_vigente( $saldo ) ) {
        return __( 'A vigência da sua associação está encerrada. Entre em contato com o Ethos para renovar antes de se inscrever.', 'hacklabr' );
    }

    return null;
}

function form_spinner() {
    ob_start();
?>
    <div class="form__loading -colspan-12" x-show="formLoading">
        <img src="<?= get_stylesheet_directory_uri() ?>/assets/images/spinner.svg" alt="">
        <p>
            <strong><?= _e('Await', 'hacklabr') ?></strong>
            <span><?php _e('It may take some minutes.', 'hacklabr') ?></span>
        </p>
    </div>
<?php
    return ob_get_clean();
}

/**
 * Resumo da inscrição existente exibido no lugar do formulário (estado 'registered') e acima do botão de pagamento (estado 'checkout'): número
 * da inscrição, data e status + atalho para a área do associado (apenas para usuário logado - a área redireciona visitantes para o login).
 */
function render_event_registration_summary (array $details): string {
    $items = [];

    if (!empty($details['registration_number'])) {
        $items[] = [
            'label' => __('Registration number', 'hacklabr'),
            'value' => $details['registration_number'],
        ];
    }

    if (!empty($details['created_ts'])) {
        $items[] = [
            'label' => __('Registration date', 'hacklabr'),
            'value' => wp_date(get_option('date_format'), (int) $details['created_ts']),
        ];
    }

    $status_label = get_event_registration_status_label((int) ($details['status'] ?? -1));

    if ('' !== $status_label) {
        $items[] = [
            'label' => __('Status', 'hacklabr'),
            'value' => $status_label,
        ];
    }

    $account_url = is_user_logged_in() ? get_associates_area_url() : '';

    if (empty($items) && '' === $account_url) {
        return '';
    }

    ob_start();
?>
    <div class="form__registration-summary">
        <?php if (!empty($items)): ?>
            <dl class="form__registration-summary-list">
                <?php foreach ($items as $item): ?>
                    <div class="form__registration-summary-item">
                        <dt><?= esc_html($item['label']) ?></dt>
                        <dd><?= esc_html($item['value']) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
        <?php if ('' !== $account_url): ?>
            <p class="form__registration-summary-actions">
                <a class="button button--outline" href="<?= esc_url($account_url) ?>"><?= esc_html__('My account', 'hacklabr') ?></a>
            </p>
        <?php endif; ?>
    </div>
<?php
    return ob_get_clean();
}

function wrap_event_registration_form (string $form_html, array $form) {
    global $hl_event_registration;

    if ($form['id'] !== 'event-registration') {
        return $form_html;
    }

    $post_id = get_the_ID();

    $heading = "<h3>" . __('Event registration', 'hacklabr') . "</h3>\n";

    $message_template = "<div class='form__message form__message--%s'>%s</div>\n";
    $message = '';
    $awaiting_payment = false;

    if (!empty($hl_event_registration)) {
        $message = sprintf($message_template, $hl_event_registration['status'], $hl_event_registration['message']);
        $awaiting_payment = $hl_event_registration['form'] === 'checkout';

        if ($hl_event_registration['form'] === 'registered') {
            // Inscrição confirmada: resumo no lugar do formulário.
            return $heading . $message . render_event_registration_summary($hl_event_registration['details'] ?? []);
        }

        if ($hl_event_registration['form'] === 'hide') {
            if ($hl_event_registration['status'] === 'success') {
                $reload_link = sprintf('<p><button type="button" class="button button--solid" onclick="location.replace(location.href)">%s</button></p>', __('New registration', 'hacklabr'));
                return $heading . $message . $reload_link;
            } else {
                return $heading . $message;
            }
        }
    } else {
        $project_id = get_post_meta($post_id, 'entity_fut_projeto', true);

        /*
         * Detecção proativa: usuário logado com inscrição confirmada vê o resumo no lugar do formulário já no carregamento da página -
         * antes da verificação de disponibilidade, pois para quem já está inscrito "inscrições encerradas" seria uma mensagem enganosa.
         * Sem custo de CRM para visitante anônimo (cache por transient).
         */
        $confirmed_registration = get_logged_user_confirmed_registration($project_id);

        if (null !== $confirmed_registration) {
            $message = sprintf($message_template, 'success', __('You are already registered in this event.', 'hacklabr'));

            return $heading . $message . render_event_registration_summary($confirmed_registration);
        }

        $availability = check_event_availability($post_id, $project_id);

        if (!empty($availability['status'])) {
            $message = sprintf($message_template, 'error', $availability['message']);

            if ($availability['form'] === 'hide') {
                return $heading . $message;
            }
        }
    }

    if ($awaiting_payment) {
        if (function_exists('\ethos\payments\render_event_checkout')) {
            $params = get_event_registration_params();
            $summary = render_event_registration_summary($hl_event_registration['details'] ?? []);
            $checkout = \ethos\payments\render_event_checkout(
                $post_id,
                $params,
                __('Pay', 'hacklabr'),
                'getnet-payment-button'
            );
            return $heading . $message . $summary . $checkout;
        }

        $message = sprintf($message_template, 'error', __('Online payment is temporarily unavailable. Please contact us.', 'hacklabr'));
        return $heading . $message;
    }

    /*
     * Fase 2 (desconto da associação em eventos pagos): aviso ao usuário
     * do novo modelo com parceria vigente SEM saldo na faixa — a inscrição
     * segue para o checkout com o desconto do plano aplicado no preço.
     * Apenas no caminho do formulário normal: os estados 'hide' e
     * 'checkout' retornam antes deste ponto. Fail-silent: qualquer dado
     * faltando → sem aviso.
     */
    $notice = '';

    if (is_paid_event($post_id) && function_exists('hacklabr\get_association_discount_rate')) {
        $user_id = get_current_user_id();

        if (!empty($user_id)) {
            $balance_context = get_event_balance_context($post_id);

            if (null !== $balance_context
                && empty($balance_context['saldo_na_faixa'])
                && !empty($balance_context['saldo']->plano->nome)) {

                $discount_rate = \hacklabr\get_association_discount_rate($user_id);

                if ($discount_rate > 0.0) {
                    $notice = sprintf($message_template, 'notice', sprintf(
                        __(
                            'Sua associação (plano %s) tem %s%% de desconto nesta inscrição.',
                            'hacklabr'
                        ),
                        esc_html($balance_context['saldo']->plano->nome),
                        esc_html(number_format_i18n($discount_rate * 100))
                    ));
                }
            }
        }
    }

    $form_html = $heading . $message . $notice . $form_html;

    $search = 'enctype="multipart/form-data"';
    $form_html = str_replace($search, $search . ' x-data="{ formLoading: false }" @submit="formLoading = true"', $form_html);

    $search = '<div class="form__buttons">';
    $form_html = str_replace($search, form_spinner() . "\n" . $search, $form_html);

    $search = 'type="submit"';
    $form_html = str_replace($search, $search . ' x-show="!formLoading"', $form_html);

    return $form_html;
}
add_action('hacklabr\\form_output', 'hacklabr\\wrap_event_registration_form', 10, 2);

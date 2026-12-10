<?php

namespace hacklabr;

function get_edit_contact_fields() {
    $fields = get_registration_step5_fields();

    $fields['email']['validate'] = function ($value, $context) {
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return __('Invalid email', 'hacklabr');
        } else {
            $maybe_user = get_user_by('email', $value);
            if (!empty($maybe_user)) {
                $user_id = $context['_user_id'];
                if (empty($user_id) || $maybe_user->ID != $user_id) {
                    return __('Email is already in use', 'hacklabr');
                }
            }
        }
        return true;
    };

    /*
     * Endereço do contato (pessoa): ponto de coleta no perfil ("Meus dados") - garante ao checkout dos eventos pagos o endereço de cobrança.
     * Mesmo conjunto do formulário de inscrição em evento pago e do wizard de associação (empresa), com CEP autocomplete.
     */
    $fields = array_merge( $fields, get_address_fields() );

    return $fields;
}

function get_edit_organization_fields() {
    $fields = get_registration_step1_fields();

    unset($fields['termos_de_uso']);
    unset($fields['codigo_de_conduta']);
    unset($fields['logomarca']);

    $editable_fields = [
        'nome_fantasia', 'segmento', 'website', 'end_logradouro',
        'end_numero', 'end_complemento', 'end_bairro', 'end_cidade',
        'end_estado', 'end_cep'
    ];

    $non_editable_fields = [
        'cnpj', 'razao_social', 'cnae', 'faturamento_anual',
        'inscricao_municipal', 'inscricao_estadual', 'porte', 'num_funcionarios'
    ];

    foreach ($fields as $key => $field) {
        if (in_array($key, $non_editable_fields)) {
            $fields[$key]['disabled'] = true;
            $fields[$key]['required'] = false;
        } elseif (in_array($key, $editable_fields)) {
            $fields[$key]['disabled'] = false;
        }
    }

    return $fields;
}

function get_organization_params($form_id, $fields) {
    return function () use ($form_id, $fields) {
        $user_id = get_associated_user_id();

        $organization = get_organization_by_user($user_id);

        if (!empty($organization)) {
            add_action('hacklabr\\form_output', function ($form_html, $form) use ($form_id, $organization) {
                if ($form['id'] !== $form_id) {
                    return $form_html;
                }

                $form_lines = explode("\n", $form_html);
                array_splice($form_lines, 1, 0, [
                    '<input type="hidden" name="__organization_id" value="' . $organization->ID . '">',
                ]);
                return implode("\n", $form_lines);
            }, 10, 2);

            $meta = get_post_meta($organization->ID);
            $params = sanitize_form_params();

            foreach ($fields as $key => $field) {
                if (empty($params[$key]) && !empty($meta[$key])) {
                    $params[$key] = $meta[$key][0];
                }
            }

            return $params;
        }

        return [];
    };
}

function register_edit_organization_form() {
    $fields_contacts = get_edit_contact_fields();
    $fields_organization = get_edit_organization_fields();

    register_form('edit-organization', __('Edit organization', 'hacklabr'), [
        'fields' => $fields_organization,
        'get_params' => get_organization_params('edit-organization', $fields_organization),
    ]);

    register_form('edit-organization-contacts', __('Edit contacts', 'hacklabr'), [
        'disabled' => true,
        'fields' => $fields_contacts,
        'submit_label' => __('Save', 'hacklabr'),
    ]);

    register_form('edit-organization-contacts__hidden', __('Edit contacts', 'hacklabr') . ' ' . __('(hidden)', 'hacklabr'), [
        'fields' => [],
        'hidden' => true,
    ]);
}
add_action('init', 'hacklabr\\register_edit_organization_form');

function get_account_admin_contacts($account_id) {
    $account = get_crm_entity_by_id('account', $account_id);

    $attributes = $account->Attributes;

    $contact_ids = [
        $attributes['primarycontactid']?->Id ?? null,
        $attributes['fut_lk_contato_alternativo']?->Id ?? null,
        $attributes['fut_lk_contato_alternativo2']?->Id ?? null,
    ];

    return array_filter($contact_ids);
}

/**
 * Checks whether a user belongs to the organization being managed, so contact
 * actions are never applied to users of another organization (PMPro groups
 * can be shared between organizations).
 * @param int $user_id Target user.
 * @return bool
 */
function contacts_user_belongs_to_organization(int $user_id): bool {
    $organization = get_associated_organization();

    if (empty($organization)) {
        return false;
    }

    if (empty(get_userdata($user_id))) {
        return false;
    }

    $account_id = (string) get_post_meta($organization->ID, '_ethos_crm_account_id', true);

    if (!empty($account_id)) {
        return (string) get_user_meta($user_id, '_ethos_crm_account_id', true) === $account_id;
    }

    // Legacy fallback: same PMPro group as the associated user
    $group_id = (int) get_user_meta(get_associated_user_id(), '_pmpro_group', true);

    return !empty($group_id) && (int) get_user_meta($user_id, '_pmpro_group', true) === $group_id;
}

function contacts_add_admin($user_id) {
    $contacts_query = get_organization_contacts_meta_query();

    if (empty($contacts_query)) {
        return;
    }

    $ethos_admins = get_users([
        'meta_query' => array_merge($contacts_query, [
            [ 'key' => '_ethos_admin', 'value' => '1' ],
        ]),
    ]);

    if (count($ethos_admins) < 3) {
        update_user_meta($user_id, '_ethos_admin', '1');

        notify_admin_addition($user_id);
        send_user_role_email($user_id, __('Main contact added', 'hacklabr'));
    }
}

function contacts_add_approver($user_id) {
    $contacts_query = get_organization_contacts_meta_query();

    if (empty($contacts_query)) {
        return;
    }

    $current_approvers = get_users([
        'meta_query' => array_merge($contacts_query, [
            [ 'key' => '_ethos_approver', 'value' => 1 ],
        ]),
    ]);
    foreach ($current_approvers as $approver) {
        delete_user_meta($approver->ID, '_ethos_approver');
    }

    update_user_meta($user_id, '_ethos_approver', '1');

    notify_approver_change($user_id);
    send_user_role_email($user_id, __('Approver changed', 'hacklabr'));
}

function contacts_delete_user($user_id) {
    // Required for using `wp_delete_user` function
    require_once(ABSPATH . 'wp-admin/includes/user.php');

    $is_ethos_admin = !empty(get_user_meta($user_id, '_ethos_admin', true));
    $is_ethos_approver = !empty(get_user_meta($user_id, '_ethos_approver', true));
    $is_current_user = get_associated_user_id() == $user_id;
    if ($is_ethos_admin || $is_ethos_approver || $is_current_user) {
        return;
    }

    $user = get_user( $user_id );

    if ( empty( $user ) ) {
        return;
    }

    $contact_id = get_user_meta( $user_id, '_ethos_crm_contact_id', true );

    // Deactivate the CRM contact first so the incremental sync does not
    // re-create the user. Users that never reached the CRM are deleted locally.
    if (!empty($contact_id)) {
        try {
            notify_user_deactivation($user_id);
        } catch (\Throwable $err) {
            do_action('ethos_crm:log', "Failed to deactivate CRM contact {$contact_id} before deleting user {$user_id}: " . $err->getMessage(), 'error');
            // Abort: deleting now would leave an active CRM contact that the
            // sync would use to re-create this user.
            return;
        }
    }

    send_user_deactivation_email($user_id);

    // Mirror the CRM importer cleanup: remove PMPro group membership rows
    // before deleting the user.
    \ethos\crm\delete_from_contact($user);
}

function contacts_remove_admin($user_id) {
    $contacts_query = get_organization_contacts_meta_query();

    if (empty($contacts_query)) {
        return;
    }

    $ethos_admins = get_users([
        'meta_query' => array_merge($contacts_query, [
            [ 'key' => '_ethos_admin', 'value' => '1' ],
        ]),
    ]);

    if (count($ethos_admins) > 1) {
        delete_user_meta($user_id, '_ethos_admin', '1');

        notify_admin_removal($user_id);
        send_user_role_email($user_id, __('Main contact downgraded', 'hacklabr'));
    }
}

function contacts_remove_approver($user_id) {
    delete_user_meta($user_id, '_ethos_approver', '1');
}

function notify_admin_addition($user_id) {
    $account_id = get_user_meta($user_id, '_ethos_crm_account_id', true);
    $contact_id = get_user_meta($user_id, '_ethos_crm_contact_id', true);

    $contact_ids = get_account_admin_contacts($account_id);

    $contact_ids[] = $contact_id;
    $contact_ids = array_unique($contact_ids);

    notify_admins_change($account_id, $contact_ids);
}

function notify_admin_removal($user_id) {
    $account_id = get_user_meta($user_id, '_ethos_crm_account_id', true);
    $contact_id = get_user_meta($user_id, '_ethos_crm_contact_id', true);

    $contact_ids = get_account_admin_contacts($account_id);

    if ($contact_ids[0] == $contact_id) {
        $group_id = (int) get_user_meta($user_id, '_pmpro_group', true);

        $next_group_parent = get_single_user([
            'meta_query' => [
                [ 'key' => '_ethos_crm_contact_id', 'value' => $contact_ids[1] ],
            ]
        ]);

        if (!empty($next_group_parent)) {
            update_group_parent($group_id, $next_group_parent->ID);
        }
    }

    $contact_ids = array_filter($contact_ids, fn($id) => $id != $contact_id);

    notify_admins_change($account_id, $contact_ids);
}

function notify_admins_change($account_id, $contact_ids) {
    $primary_contact = $contact_ids[0];
    $secondary_contact_1 = $contact_ids[1] ?? null;
    $secondary_contact_2 = $contact_ids[2] ?? null;

    update_crm_entity('account', $account_id, [
        'primarycontactid' => create_crm_reference('contact', $primary_contact),
        'fut_lk_contato_alternativo' => $secondary_contact_1 ? create_crm_reference('contact', $secondary_contact_1) : null,
        'fut_lk_contato_alternativo2' => $secondary_contact_2 ? create_crm_reference('contact', $secondary_contact_2) : null,
    ]);
}

function notify_approver_change($user_id) {
    $account_id = get_user_meta($user_id, '_ethos_crm_account_id', true);
    $contact_id = get_user_meta($user_id, '_ethos_crm_contact_id', true);

    update_crm_entity('account', $account_id, [
        'i4d_aprovador_cortesia' => create_crm_reference('contact', $contact_id),
    ]);
}

function notify_user_deactivation($user_id) {
    $contact_id = get_user_meta($user_id, '_ethos_crm_contact_id', true);

    update_crm_entity('contact', $contact_id, [
        'statecode' => \ethos\crm\ContactStatus::Inactive->value,
    ]);
}

function send_user_creation_email($user_id, $params) {
    $user = get_user($user_id);
    $company =  get_organization_by_user($user_id);

    $email_subject = __('User creation', 'hacklabr');

    $email_data = [
        __('Organization', 'hacklabr') => $company->post_title,
        __('Name', 'hacklabr') => $user->display_name,
        __('Email', 'hacklabr') => $user->user_email,
    ];

    $email_message = '';
    foreach ($email_data as $key => $value) {
        $email_message .= "<p><b>{$key}:</b> {$value}</p>";
    }

    $email_message .= '<hr><p>' . __('User fields:', 'hacklabr') . '</p>';

    $fields = get_registration_step5_fields();
    foreach ($fields as $key => $field) {
        if ($field['label'] && ($params[$key] ?? '')) {
            $email_message .= "<p><b>{$field['label']}:</b> {$params[$key]}</p>";
        }
    }

    return send_user_management_email($user_id, $email_subject, $email_message);
}

function send_user_deactivation_email($user_id) {
    $user = get_user($user_id);
    $company =  get_organization_by_user($user_id);

    $email_subject = __('User deactivation', 'hacklabr');

    $email_data = [
        __('Organization', 'hacklabr') => $company->post_title,
        __('Name', 'hacklabr') => $user->display_name,
        __('Email', 'hacklabr') => $user->user_email,
    ];

    $email_message = '';
    foreach ($email_data as $key => $value) {
        $email_message .= "<p><b>{$key}:</b> {$value}</p>";
    }

    return send_user_management_email($user_id, $email_subject, $email_message);
}

function send_user_edition_email($user_id, $params, $previous_meta) {
    $user = get_user($user_id);
    $company =  get_organization_by_user($user_id);

    $email_subject = __('User edition', 'hacklabr');

    $email_data = [
        __('Organization', 'hacklabr') => $company->post_title,
        __('Name', 'hacklabr') => $user->display_name,
        __('Email', 'hacklabr') => $user->user_email,
    ];

    $email_message = '';
    foreach ($email_data as $key => $value) {
        $email_message .= "<p><b>{$key}:</b> {$value}</p>";
    }

    $email_message .= '<hr><p>' . __('Modified fields:', 'hacklabr') . '</p>';

    $fields = get_registration_step5_fields();
    foreach ($fields as $key => $field) {
        if ($field['label'] && ($params[$key] ?? '') != ($previous_meta[$key][0] ?? '')) {
            $email_message .= "<p><b>{$field['label']}:</b> {$params[$key]}</p>";
        }
    }

    return send_user_management_email($user_id, $email_subject, $email_message);
}

function send_user_management_email($user_id, $subject, $message) {
    $company =  get_organization_by_user($user_id);
    $manager = get_manager_data($company->ID);

    $to = $manager->email ?? '';

    $headers = [
        'Content-Type: text/html; charset=UTF-8',
    ];

    return wp_mail($to, $subject, $message, $headers);
}

function send_user_role_email($user_id, $email_subject) {
    $user = get_user($user_id);
    $company = get_organization_by_user($user_id);

    $email_data = [
        __('Organization', 'hacklabr') => $company->post_title,
        __('Name', 'hacklabr') => $user->display_name,
        __('Email', 'hacklabr') => $user->user_email,
    ];

    $email_message = '';
    foreach ($email_data as $key => $value) {
        $email_message .= "<p><b>{$key}:</b> {$value}</p>";
    }

    return send_user_management_email($user_id, $email_subject, $email_message);
}

function validate_edit_organization_form($form_id, $form, $params) {
    $current_user = get_associated_user_id();

    $is_ethos_admin = get_user_meta( $current_user, '_ethos_admin', true );

    if (empty($is_ethos_admin)) {
        return;
    }

    if ($form_id === 'edit-organization') {
        $validation = validate_form($form['fields'], $params);

        if ($validation !== true) {
            return;
        }

        $post_id = $params['_organization_id'];
        $post_meta = $params;

        unset($post_meta['_hacklabr_form']);
        unset($post_meta['_organization_id']);

        wp_update_post([
            'ID' => $post_id,
            'post_title' => $post_meta['nome_fantasia'],
            'meta_input' => $post_meta,
        ]);

        \ethos\crm\update_organization((int) $post_id);
    }

    if ($form_id === 'edit-organization-contacts') {
        $validation = validate_form($form['fields'], $params);

        if ($validation !== true) {
            return;
        }

        $user_id = (int) $params['_user_id'];
        $user_meta = $params;

        unset($user_meta['_action']);
        unset($user_meta['_hacklabr_form']);
        unset($user_meta['_user_id']);

        if (empty($user_id)) {
            $group_id = (int) get_user_meta($current_user, '_pmpro_group', true);
            $organization = get_associated_organization();

            $user_meta = array_merge($user_meta, [
                '_pmpro_group' => $group_id,
                '_pmpro_role' => 'secondary',
            ]);

            $password = wp_generate_password(16);

            $user_id = wp_insert_user([
                'display_name' => $user_meta['nome_completo'],
                'user_email' => $user_meta['email'],
                // Login derivado do nome colide com nomes repetidos — o
                // gerador único (mesmo do importer) sufixa e elimina a
                // classe de erro; o acesso segue por e-mail/senha.
                'user_login' => \ethos\crm\generate_unique_user_login($user_meta['nome_completo']),
                'user_pass' => $password,
                'role' => 'subscriber',
                'meta_input' => $user_meta,
            ]);

            /*
             * Falha rara de criação (race de e-mail etc.): sem fatal —
             * registra no logger e re-renderiza o formulário, mesmo
             * padrão do wizard (member-registration-2).
             */
            if (is_wp_error($user_id)) {
                do_action('logger', 'edit-organization-contacts: user creation failed — ' . $user_id->get_error_message());
                return;
            }

            if ( ! empty( $group_id ) ) {
                $membership = add_user_to_pmpro_group( $user_id, $group_id );

                // Manager-created contacts join an already approved organization:
                // approve them at the group child level so they can log in (mirrors the CRM importer flow).
                \hacklabr\approve_user( $user_id, $membership->group_child_level_id );
            }

            if ( ! empty( $organization ) ) {
                \ethos\crm\create_contact($user_id, $organization->ID);
            }
            send_user_creation_email($user_id, $user_meta);
        } else {
            // Never update a user from another organization (PMPro groups can
            // be shared between organizations).
            if (!contacts_user_belongs_to_organization($user_id)) {
                return;
            }

            $previous_meta = get_user_meta($user_id);

            wp_update_user([
                'ID' => $user_id,
                'display_name' => $user_meta['nome_completo'],
                'user_email' => $user_meta['email'],
                'meta_input' => $user_meta,
            ]);

            \ethos\crm\update_contact($user_id);
            send_user_edition_email($user_id, $user_meta, $previous_meta);
        }

        $current_url = untrailingslashit($_SERVER['REQUEST_URI']);
        wp_safe_redirect(add_query_arg(['tab' => 2], $current_url));
        exit;
    }

    if ($form_id === 'edit-organization-contacts__hidden') {
        $action = $params['_action'];
        $user_id = (int) $params['_user_id'];

        if (empty($action) || empty($user_id)) {
            return;
        }

        // Never act on users from another organization (PMPro groups can be
        // shared between organizations).
        if (!contacts_user_belongs_to_organization($user_id)) {
            return;
        }

        if ($action === 'addAdmin') {
            contacts_add_admin($user_id);
        } elseif ($action === 'addApprover') {
            contacts_add_approver($user_id);
        } elseif ($action === 'deleteUser') {
            contacts_delete_user($user_id);
        } elseif ($action === 'removeAdmin') {
            contacts_remove_admin($user_id);
        } elseif ($action === 'removeApprover') {
            contacts_remove_approver($user_id);
        }

        $current_url = untrailingslashit($_SERVER['REQUEST_URI']);
        wp_safe_redirect(add_query_arg(['tab' => 2], $current_url));
        exit;
    }
}
add_action('hacklabr\\form_action', 'hacklabr\\validate_edit_organization_form', 10, 3);

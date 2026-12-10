<?php

namespace hacklabr;

use WP_Query;


/**
 * Registers a custom role 'manager_associates' with specific capabilities.
 *
 * This function adds a new user role called 'Manager associates' with the following capabilities:
 * - 'read': Allows reading posts.
 * - 'edit_others_posts': Disallowed, cannot edit others' posts.
 * - 'edit_others_associates': Allowed, can edit others' associates (custom capability).
 *
 * Uses the WordPress native function {@see add_role()}.
 * @link https://developer.wordpress.org/reference/functions/add_role/
 *
 * Hooked to the 'after_switch_theme' action to ensure the role is added when the theme is activated.
 *
 * @since 1.0.0
 *
 * @return void
 */
function add_associates_manager_role() {
    add_role(
        'manager_associates',
        __( 'Admin-Relationship', 'hacklabr' ),
        [
            'read' => true,
            'edit_others_posts' => false,
            'edit_others_associates' => true,
        ]
    );
}
add_action( 'after_switch_theme', __NAMESPACE__ . '\\add_associates_manager_role' );

function add_associates_rewrite_rule() {
    add_rewrite_rule(
        '^associados/([^/]*)/?',
        'index.php?pagename=$matches[1]',
        'top'
    );
}
add_action( 'init', 'hacklabr\\add_associates_rewrite_rule' );

function persist_managed_organization(): void {
    if ( current_user_can( 'edit_others_associates' ) ) {
        $organization_id = isset( $_GET['organization'] ) ? intval( $_GET['organization'] ) : 0;

        $current_cookie = isset( $_COOKIE['organization_id'] ) ? intval( $_COOKIE['organization_id'] ) : 0;

        if ( $organization_id && ( $organization_id !== $current_cookie ) && get_post_type( $organization_id ) === 'organizacao' ) {
            setcookie( 'organization_id', (string) $organization_id, strtotime( '+8 hours' ), '/' );
        }
    }
}
add_action( 'init', 'hacklabr\\persist_managed_organization', 10 );

function clean_managed_organization_on_logout(): void {
    if ( isset( $_COOKIE['organization_id'] ) ) {
        setcookie( 'organization_id', $_COOKIE['organization_id'], 1, '/' );
    }
}
add_action( 'wp_logout', 'hacklabr\\clean_managed_organization_on_logout' );

function get_managed_organization_id(): int|null {
    if ( current_user_can( 'edit_others_associates' ) ) {
        $organization_id = isset( $_GET['organization'] ) ? intval( $_GET['organization'] ) : 0;

        if ( $organization_id && get_post_type( $organization_id ) === 'organizacao' ) {
            return $organization_id;
        }

        $organization_id = isset( $_COOKIE['organization_id'] ) ? intval( $_COOKIE['organization_id'] ) : 0;

        if ( $organization_id && get_post_type( $organization_id ) === 'organizacao' ) {
            return $organization_id;
        }
    }

    return null;
}

/**
 * For admin-relationship users, return the ID of primary contact's associated user.
 * Otherwise, return the current user ID.
 * @return int The user ID.
 */
function get_associated_user_id(): int {
    $user_id = get_current_user_id();

    if ( current_user_can( 'edit_others_associates' ) ) {
        $organization_id = get_managed_organization_id();

        if ( $organization_id ) {
            $user_id = get_post_field( 'post_author', $organization_id );
        }
    }

    return $user_id;
}

/**
 * Returns the organization associated with the current context: the managed
 * organization for admin-relationship users, otherwise the latest
 * organization authored by the associated user.
 * Unlike `get_organization_by_user()`, it does not resolve the organization
 * through the PMPro group, which can be shared between organizations.
 * @return \WP_Post|null
 */
function get_associated_organization(): ?\WP_Post {
    $organization_id = get_managed_organization_id();

    if ( empty( $organization_id ) ) {
        $organizations = get_posts( [
            'author'         => get_associated_user_id(),
            'orderby'        => 'date',
            'order'          => 'DESC',
            'post_status'    => [ 'publish', 'draft', 'private', 'ethos_under_progress' ],
            'post_type'      => 'organizacao',
            'posts_per_page' => 1,
        ] );

        $organization_id = $organizations[0]->ID ?? 0;
    }

    if ( empty( $organization_id ) ) {
        return null;
    }

    $post = get_post( $organization_id );

    return ( $post instanceof \WP_Post ) ? $post : null;
}

/**
 * Builds the usermeta clauses that scope contacts to the organization's CRM
 * account. Contacts are listed by the CRM account instead of the PMPro group
 * because groups can be shared between organizations. Falls back to the PMPro
 * group for legacy organizations without a CRM account id.
 * @param \WP_Post|int|null $organization Organization post (defaults to the associated one).
 * @return array[] Clauses for get_users() meta_query. Empty when neither the
 *                 organization account nor the PMPro group can be resolved.
 */
function get_organization_contacts_meta_query( $organization = null ): array {
    if ( empty( $organization ) ) {
        $organization = get_associated_organization();
    }

    $organization_id = ( $organization instanceof \WP_Post ) ? $organization->ID : (int) $organization;

    if ( ! empty( $organization_id ) ) {
        $account_id = (string) get_post_meta( $organization_id, '_ethos_crm_account_id', true );

        if ( ! empty( $account_id ) ) {
            return [
                [ 'key' => '_ethos_crm_account_id', 'value' => $account_id ],
            ];
        }
    }

    $group_id = (int) get_user_meta( get_associated_user_id(), '_pmpro_group', true );

    if ( ! empty( $group_id ) ) {
        return [
            [ 'key' => '_pmpro_group', 'value' => $group_id ],
        ];
    }

    return [];
}

function is_associates_area_page( \WP_Post|int|null $post = null ): bool {
    return get_page_template_slug( $post ) == 'template-associates-area.php';
}

function modify_associates_permalink( $url, $post_id ) {
    if ( is_page() && is_associates_area_page( $post_id ) ) {
        $post_name = get_post_field( 'post_name', $post_id );

        if ( $post_name && strpos( $url, '/associados/' . $post_name ) === false ) {
            $url = home_url( '/associados/' . $post_name );
        }
    }

    return $url;
}
add_filter( 'page_link', 'hacklabr\\modify_associates_permalink', 10, 2 );

function redirect_associates_template() {
    if ( is_page() && is_associates_area_page() ) {
        global $post;

        /**
         * Redirects non-logged-in users to the login page
         */
        if ( ! is_user_logged_in() ) {
            wp_safe_redirect( get_login_page_url() );
            exit;
        }

        if ( ! show_associated_page( $post ) ) {
            wp_redirect( home_url('/associados/boas-vindas'));
            exit;
        }

        $current_url = untrailingslashit( $_SERVER['REQUEST_URI'] );
        $new_url = home_url( '/associados/' . get_post_field( 'post_name', get_queried_object_id() ) );

        if ( strpos( $current_url, '/associados/' ) === false ) {
            wp_safe_redirect( $new_url );
            exit;
        }
    }
}
add_action( 'template_redirect', 'hacklabr\\redirect_associates_template' );

function redirect_manager_associates_on_login( $user_login, $user ) {
    if ( in_array( 'manager_associates', (array) $user->roles, true ) ) {
        wp_safe_redirect( home_url( '/selecionar-organizacao/' ) );
        exit;
    }
}

add_action( 'wp_login', 'hacklabr\\redirect_manager_associates_on_login', 10, 2 );

function show_associated_page($page) {
    $admin_pages = [
        'meu-plano',
        'minhas-solicitacoes',
        'pagamentos',
        'perfil-da-empresa',
    ];

    if(in_array($page->post_name, $admin_pages)){
        $user_id = get_current_user_id();

        /**
         * Checks if the current user has the capability to edit other associates.
         *
         * @return bool True if the user can edit other associates, false otherwise.
         */
        if ( current_user_can( 'edit_others_associates' ) ) {
            return true;
        }

        return (bool) get_user_meta($user_id, '_ethos_admin', true);
    }
    return true;
}

function pmpro_login_redirect_url( $redirect_to, $request, $user ) {
    if ( ! \function_exists( 'pmpro_url' ) || empty( $user->ID ) ) {
        return $redirect_to;
    }

    /*
     * Destino explícito preservado - mesma política do login_redirect (redirects.php):
     * o redirect_to pedido e interno vence as regras por perfil abaixo.
     */
    if ( ! empty( $request ) ) {
        $requested = wp_validate_redirect( (string) $request, '' );

        if ( ! empty( $requested ) ) {
            return $requested;
        }
    }

    global $wpdb;

    $is_member = $wpdb->get_var( "SELECT membership_id FROM $wpdb->pmpro_memberships_users WHERE status = 'active' AND user_id = '" . esc_sql( $user->ID ) . "' LIMIT 1" );
    if ( $is_member ) {

        $welcome_page = get_page_by_path( 'boas-vindas' );

        if ( $welcome_page && is_associates_area_page( $welcome_page ) ) {
            $redirect_to = get_permalink( $welcome_page->ID );
        }

    }

    return $redirect_to;
}
add_filter( 'pmpro_login_redirect_url', 'hacklabr\\pmpro_login_redirect_url', 20, 3 );

function add_recaptcha_to_password_recovery(){
    pmpro_init_recaptcha();
    pmpro_recaptcha_get_html();
}
add_action( 'pmpro_lost_password_before_submit_button', 'hacklabr\\add_recaptcha_to_password_recovery' );

/**
 * Filters the main query on the 'curadoria' category archive page to only include posts of type 'publicacao'.
 *
 * @param WP_Query $query The WP_Query instance.
 */
function filter_curadoria_category_archive_query( WP_Query $query ) {
    if ( is_admin() || ! $query->is_main_query() ) {
        return;
    }

    if ( $query->is_category( 'curadoria' ) ) {
        $query->set( 'post_type', ['publicacao'] );
        $query->set( 'ignore_sticky_posts', true );
    }
}

add_action( 'pre_get_posts', __NAMESPACE__ . '\\filter_curadoria_category_archive_query' );

function add_link_select_organization( $associates_areas, $get_params ) {
    if ( current_user_can( 'edit_others_associates' ) ) {
        echo '<li class="content-sidebar__list-item"><a href="/selecionar-organizacao">Selecionar organização</a></li>';
    }
}

add_action( 'hacklabr\\before_associates_area_list_items', __NAMESPACE__ . '\\add_link_select_organization', 10, 2 );

/**
 * Filters the display of the WordPress admin bar based on user capability.
 *
 * If the current user has the 'edit_others_associates' capability, the admin bar will be hidden.
 * Otherwise, the default behavior for displaying the admin bar is preserved.
 *
 * @since 1.0.0
 *
 * @param bool $show_admin_bar Whether the admin bar should be shown for the current user.
 * @return bool Modified value indicating whether the admin bar should be shown.
 *
 * @see https://developer.wordpress.org/reference/functions/current_user_can/
 * @see https://developer.wordpress.org/reference/hooks/show_admin_bar/
 */
function remove_admin_bar_to_edit_others_associates( $show_admin_bar ) {
    return ( current_user_can( 'edit_others_associates' ) ) ? false : $show_admin_bar;
}

add_filter( 'show_admin_bar' , __NAMESPACE__ . '\\remove_admin_bar_to_edit_others_associates' );

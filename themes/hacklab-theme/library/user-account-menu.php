<?php

namespace hacklabr;

/**
 * Returns the URL of the associates area welcome page ('boas-vindas'),
 * falling back to the rewritten associates area URL when the page does not exist.
 *
 * @return string The associates area URL.
 */
function get_associates_area_url(): string {
    $welcome_page = \get_page_by_path( 'boas-vindas' );

    if ( $welcome_page instanceof \WP_Post && is_associates_area_page( $welcome_page ) ) {
        return \home_url( '/associados/' . $welcome_page->post_name );
    }

    return \home_url( '/associados/boas-vindas' );
}

/**
 * Returns the items of the user account menu displayed in the header.
 *
 * Each item is an associative array with 'label', 'url' and optional 'icon' keys.
 *
 * @return array[] The menu items.
 */
function get_user_account_menu_items(): array {
    $items = [
        [
            'label' => __( 'My account', 'hacklabr' ),
            'icon'  => 'fa6-solid:user',
            'url'   => get_associates_area_url(),
        ],
        [
            'label' => __( 'Logout', 'hacklabr' ),
            'icon'  => 'fa6-solid:arrow-right-from-bracket',
            'url'   => \wp_logout_url( get_login_page_url() ),
        ],
    ];

    /**
     * Filters the items of the user account menu in the header.
     *
     * @param array[] $items The menu items.
     */
    return \apply_filters( 'hacklabr\\user_account_menu_items', $items );
}

/**
 * Renders the user account menu in the header for logged-in users.
 *
 * Hooked to the 'hacklabr/header/menus' action.
 */
function render_user_account_menu(): void {
    if ( ! \is_user_logged_in() ) {
        return;
    }

    $current_user = \wp_get_current_user();
    $items        = get_user_account_menu_items();
    ?>
    <div class="user-account" x-data="{ open: false }" :class="{ 'user-account--open': open }" @click.outside="open = false">
        <button type="button" class="user-account__toggle" aria-haspopup="true" :aria-expanded="open" @click="open = !open">
            <iconify-icon icon="fa6-solid:user" aria-hidden="true"></iconify-icon>
            <span class="user-account__name"><?= esc_html( $current_user->display_name ); ?></span>
            <iconify-icon icon="fa6-solid:angle-down" aria-hidden="true"></iconify-icon>
        </button>

        <ul class="user-account__menu" :class="{ 'user-account__menu--open': open }">
            <?php foreach ( $items as $item ) : ?>
                <?php if ( empty( $item['label'] ) || empty( $item['url'] ) ) { continue; } ?>
                <li class="user-account__menu-item">
                    <a href="<?= esc_url( $item['url'] ); ?>">
                        <?php if ( ! empty( $item['icon'] ) ) : ?>
                            <iconify-icon icon="<?= esc_attr( $item['icon'] ); ?>" aria-hidden="true"></iconify-icon>
                        <?php endif; ?>
                        <span><?= esc_html( $item['label'] ); ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
}
add_action( 'hacklabr/header/menus', 'hacklabr\\render_user_account_menu' );

<!DOCTYPE html>
<html <?php language_attributes();?>>
<head>
    <script>
        (function(d){
        var s = d.createElement("script");
        s.setAttribute("data-account", "BSnmevgzYX");
        s.setAttribute("src", "https://cdn.userway.org/widget.js");
        (d.body || d.head).appendChild(s);
        })(document)
    </script>
	<meta charset="<?php bloginfo('charset');?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head()?>
	<title><?= is_front_page() ? get_bloginfo('name') : wp_title()?></title>
	<link rel="icon" href="<?= get_site_icon_url() ?>" />
</head>
<body <?php body_class(); ?>>
    <?php wp_body_open(); ?>

    <header x-data="{ menuOpen: false, searchOpen: false }" class="main-header main-header-lateral" :class="{ 'main-header-lateral--menu-open': menuOpen, 'main-header-lateral--search-open': searchOpen }">
        <div class="pre-header">
            <div class="container container--wide">
                <div class="pre-header__content">
                    <div class="main-header__social-content">
                        <?= the_social_networks_menu( false ); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="container container--wide">
			<div class="main-header-lateral__content">
                <button type="button" class="main-header__toggle-menu main-header-lateral__toggle-menu" aria-label="<?= __('Toggle menu visibility', 'hacklabr') ?>" @click="menuOpen = !menuOpen">
                    <svg class="hamburger" :class="{ 'hamburger--open': menuOpen }" role="img" viewBox="0 0 16 16" version="1.1" xmlns="http://www.w3.org/2000/svg">
                        <title>Exibir menu</title>
                        <rect width="16" height="2" x="0" y="2"/>
                        <rect width="16" height="2" x="0" y="7"/>
                        <rect width="16" height="2" x="0" y="12"/>
                    </svg>
                </button>

				<div class="main-header-lateral__logo">
                    <?php if ( has_custom_logo() ): ?>
                        <?php the_custom_logo(); ?>
                    <?php else: ?>
                        <a href="<?= home_url() ?>">
                            <img src="<?= get_template_directory_uri() ?>/assets/images/logo.png" width="200" alt="<?= get_bloginfo( 'name' ) ?>">
                        </a>
                    <?php endif; ?>
				</div>

                <?php do_action( 'hacklabr/header/menus' ); ?>

                <div class="main-header-lateral__search" x-init="$watch('searchOpen', (isOpen) => isOpen && document.querySelector('#search').focus())">
                    <?php get_search_form(); ?>
                    <button type="button" class="main-header__toggle-search main-header-lateral__toggle-search" aria-label="<?= __( 'Toggle search form visibility', 'hacklabr' ) ?>" @click="searchOpen = !searchOpen">
                        <iconify-icon icon="fa-solid:search"></iconify-icon>
                    </button>
                </div>
            </div>

            <div class="main-header-lateral__mobile-content">
                <div class="main-header-lateral__social-content">
                    <?= the_social_networks_menu( false ); ?>
                </div>

                <?= wp_nav_menu( ['theme_location' => 'main-menu', 'container' => 'nav', 'menu_class' => 'menu', 'container_class' => 'main-header-lateral__menu-mobile'] ); ?>

                <div class="main-header-lateral__acessibilidade">
                    <a href="#"><iconify-icon icon="material-symbols-light:contrast"></iconify-icon></a>
                    <a href="#"><iconify-icon icon="ic:round-text-increase"></iconify-icon></a>
                    <a href="#"><iconify-icon icon="ic:round-text-decrease"></iconify-icon></a>
                    <a href="#"><iconify-icon icon="bi:volume-down-fill"></iconify-icon></a>
                    <a href="#"><iconify-icon icon="fa:print"></iconify-icon></a>
                </div>
            </div>
        </div>
	</header>

	<div id="app">

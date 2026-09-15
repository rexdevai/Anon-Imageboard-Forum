<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', 'aif_register_post_types' );
function aif_register_post_types() {

    // ---- Categorías: show_ui=true para admin, public=false evita que WP intercepte URLs ----
    register_taxonomy( 'aif_category', 'aif_thread', [
        'labels' => [
            'name'          => 'Categorías del Foro',
            'singular_name' => 'Categoría',
            'menu_name'     => 'Categorías',
            'all_items'     => 'Todas las categorías',
            'edit_item'     => 'Editar categoría',
            'add_new_item'  => 'Nueva categoría',
        ],
        'hierarchical'      => true,
        'public'            => false,   // ← NO rutas públicas propias
        'publicly_queryable'=> false,   // ← WP no intercepta ?aif_category=x
        'show_ui'           => true,
        'show_in_nav_menus' => false,
        'show_admin_column' => true,
        'show_in_rest'      => false,
        'rewrite'           => false,   // ← sin URLs propias
        'query_var'         => false,   // ← clave: WP no lo captura como query var
    ]);

    // ---- Etiquetas: igual que categorías ----
    register_taxonomy( 'aif_tag', 'aif_thread', [
        'labels' => [
            'name'          => 'Etiquetas del Foro',
            'singular_name' => 'Etiqueta',
            'menu_name'     => 'Etiquetas',
            'all_items'     => 'Todas las etiquetas',
            'edit_item'     => 'Editar etiqueta',
            'add_new_item'  => 'Nueva etiqueta',
        ],
        'hierarchical'      => false,
        'public'            => false,   // ← NO rutas públicas propias
        'publicly_queryable'=> false,   // ← WP no intercepta ?aif_tag=x
        'show_ui'           => true,
        'show_in_nav_menus' => false,
        'show_admin_column' => true,
        'show_in_rest'      => false,
        'rewrite'           => false,   // ← sin URLs propias
        'query_var'         => false,   // ← clave: WP no lo captura como query var
    ]);

    // ---- Slug del foro ----
    $forum_page_id = get_option('aif_forum_page_id', 0);
    $forum_slug    = 'forum';
    if ($forum_page_id) {
        $page = get_post($forum_page_id);
        if ($page && in_array($page->post_status, ['publish','private'])) {
            $forum_slug = $page->post_name;
        }
    }
    // Si la página del foro es la homepage, usar slug genérico para los hilos
    if (get_option('page_on_front') == $forum_page_id && $forum_page_id) {
        $forum_slug = 'hilo'; // hilos en /hilo/nombre-del-hilo/
    }

    register_post_type( 'aif_thread', [
        'labels' => [
            'name'          => 'Hilos',
            'singular_name' => 'Hilo',
            'menu_name'     => 'Foro Anon',
            'add_new_item'  => 'Nuevo Hilo',
            'edit_item'     => 'Editar Hilo',
            'all_items'     => 'Todos los Hilos',
        ],
        'public'          => true,
        'has_archive'     => false,
        'rewrite'         => [ 'slug' => $forum_slug, 'with_front' => false ],
        'supports'        => [ 'title', 'editor', 'thumbnail', 'custom-fields' ],
        'show_in_rest'    => false,
        'menu_icon'       => 'dashicons-format-chat',
        'capability_type' => 'post',
        'map_meta_cap'    => true,
        'taxonomies'      => [ 'aif_category', 'aif_tag' ],
    ]);

    register_post_type( 'aif_reply', [
        'labels' => [
            'name'          => 'Respuestas',
            'singular_name' => 'Respuesta',
            'all_items'     => 'Todas las Respuestas',
        ],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => 'edit.php?post_type=aif_thread',
        'supports'        => [ 'editor', 'custom-fields' ],
        'show_in_rest'    => false,
        'capability_type' => 'post',
        'map_meta_cap'    => true,
    ]);
}

add_action('update_option_aif_forum_page_id', function() {
    aif_register_post_types();
    flush_rewrite_rules();
});

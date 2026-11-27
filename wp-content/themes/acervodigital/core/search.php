<?php

/**
 * Return distinct facet values without loading matching posts or their metadata.
 * WP_Query still builds the matching SQL, including WordPress permission filters.
 * Results are shared by desktop/mobile controls for this request only.
 */
function acervo_search_facet_values(array $args, $taxonomy = null) {
    global $wpdb;
    static $requests = array();
    static $values = array();

    $args['fields'] = 'ids';
    $args['posts_per_page'] = -1;
    $args['nopaging'] = true;
    $args['no_found_rows'] = true;
    $args['cache_results'] = false;
    $args['update_post_meta_cache'] = false;
    $args['update_post_term_cache'] = false;
    $args['orderby'] = 'none';
    unset($args['paged'], $args['offset']);
    $key = md5(wp_json_encode($args));

    if (!isset($requests[$key])) {
        $query = new WP_Query();
        $skip_posts = static function ($posts, $current_query) use ($query) {
            return $current_query === $query ? array() : $posts;
        };
        add_filter('posts_pre_query', $skip_posts, PHP_INT_MAX, 2);
        try {
            $query->query($args);
            $requests[$key] = $query->request;
        } finally {
            remove_filter('posts_pre_query', $skip_posts, PHP_INT_MAX);
        }
    }

    $value_key = $key . ':' . (string) $taxonomy;
    if (!isset($values[$value_key])) {
        $matching_posts = $requests[$key];
        if (!$matching_posts) {
            return array();
        }
        if ($taxonomy !== null) {
            $sql = $wpdb->prepare(
                "SELECT DISTINCT t.slug
                 FROM ({$matching_posts}) AS matching_posts
                 INNER JOIN {$wpdb->term_relationships} AS tr ON tr.object_id = matching_posts.ID
                 INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
                 INNER JOIN {$wpdb->terms} AS t ON t.term_id = tt.term_id
                 WHERE tt.taxonomy = %s
                 ORDER BY t.slug ASC",
                $taxonomy
            );
        } else {
            $sql = $wpdb->prepare(
                "SELECT DISTINCT pm.meta_value
                 FROM ({$matching_posts}) AS matching_posts
                 INNER JOIN {$wpdb->postmeta} AS pm ON pm.post_id = matching_posts.ID
                 WHERE pm.meta_key = %s AND pm.meta_value <> ''
                 ORDER BY pm.meta_value DESC",
                'ano_da_publicacao_acervo_digital'
            );
        }
        $values[$value_key] = $wpdb->get_col($sql);
    }

    return $values[$value_key];
}

/** Published years for the advanced search form, shared by both layouts. */
function acervo_search_years() {
    return acervo_search_facet_values(array(
        'post_type' => 'acervo',
        'post_status' => 'publish',
    ));
}

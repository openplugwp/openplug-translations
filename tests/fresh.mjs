// The demo may already have languages of its own: takes away everything of ours, so a test begins like a new site.
const { php, wp } = await import(process.env.LIB ?? './lib.mjs');
export function fresh() {
  wp('plugin', 'deactivate', 'openplug-translations');
  php(`global $wpdb;
    $ids=$wpdb->get_col("SELECT r.object_id FROM $wpdb->term_relationships r JOIN $wpdb->term_taxonomy t USING(term_taxonomy_id) WHERE t.taxonomy='openplug_language'");foreach($ids as $i)wp_delete_post($i,true);
    $wpdb->query("DELETE r FROM $wpdb->term_relationships r JOIN $wpdb->term_taxonomy t USING(term_taxonomy_id) WHERE t.taxonomy LIKE 'openplug%'");
    $wpdb->query("DELETE FROM $wpdb->term_taxonomy WHERE taxonomy LIKE 'openplug%'");
    foreach($wpdb->get_col("SHOW TABLES LIKE '%openplug\\\\_translations\\\\_%'") as $t)$wpdb->query("DROP TABLE $t");
    $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '%openplug\\\\_translations%'");
    wp_cache_flush();return 1;`);
  wp('plugin', 'activate', 'openplug-translations');
}

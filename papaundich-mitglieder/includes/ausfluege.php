<?php
/**
 * Ausflüge: eigener Kalender mit Anmeldung
 */

if (!defined('ABSPATH')) {
    exit;
}

/* =========================================================
 * Teil 1: Inhaltstyp "Ausflug" mit Datum, Uhrzeit, Treffpunkt
 * ========================================================= */

add_action('init', function () {
    register_post_type('ausflug', [
        'labels' => [
            'name'          => 'Ausflüge',
            'singular_name' => 'Ausflug',
            'add_new'       => 'Neuer Ausflug',
            'add_new_item'  => 'Neuen Ausflug anlegen',
            'edit_item'     => 'Ausflug bearbeiten',
            'all_items'     => 'Alle Ausflüge',
        ],
        'public'       => false,   // keine eigene öffentliche Seite, nur im Mitgliederbereich sichtbar
        'show_ui'      => true,    // im Backend verwaltbar
        'show_in_menu' => true,
        'menu_icon'    => 'dashicons-location-alt',
        'supports'     => ['title', 'editor', 'thumbnail'],
        'show_in_rest' => false,   // einfacher Editor mit eigenen Feldern
    ]);
});

// Eingabefelder im Backend
add_action('add_meta_boxes', function () {
    add_meta_box('pui_ausflug_details', 'Details zum Ausflug', 'pui_ausflug_felder', 'ausflug', 'normal', 'high');
});

function pui_ausflug_felder($post) {
    wp_nonce_field('pui_ausflug_speichern', 'pui_ausflug_nonce');
    $datum      = get_post_meta($post->ID, 'pui_datum', true);
    $uhrzeit    = get_post_meta($post->ID, 'pui_uhrzeit', true);
    $treffpunkt = get_post_meta($post->ID, 'pui_treffpunkt', true);
    ?>
    <p>
        <label for="pui_datum"><strong>Datum</strong></label><br>
        <input type="date" id="pui_datum" name="pui_datum" value="<?php echo esc_attr($datum); ?>" required>
    </p>
    <p>
        <label for="pui_uhrzeit"><strong>Uhrzeit</strong></label><br>
        <input type="time" id="pui_uhrzeit" name="pui_uhrzeit" value="<?php echo esc_attr($uhrzeit); ?>">
    </p>
    <p>
        <label for="pui_treffpunkt"><strong>Treffpunkt</strong></label><br>
        <input type="text" id="pui_treffpunkt" name="pui_treffpunkt" value="<?php echo esc_attr($treffpunkt); ?>" style="width:100%;max-width:480px">
    </p>
    <?php
}

// Felder speichern
add_action('save_post_ausflug', function ($post_id) {
    if (!isset($_POST['pui_ausflug_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['pui_ausflug_nonce'])), 'pui_ausflug_speichern')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    foreach (['pui_datum', 'pui_uhrzeit', 'pui_treffpunkt'] as $feld) {
        if (isset($_POST[$feld])) {
            update_post_meta($post_id, $feld, sanitize_text_field(wp_unslash($_POST[$feld])));
        }
    }
});

// Spalten "Datum" und "Anmeldungen" in der Ausflug-Liste im Backend
add_filter('manage_ausflug_posts_columns', function ($spalten) {
    $spalten['pui_datum']       = 'Datum';
    $spalten['pui_anmeldungen'] = 'Anmeldungen';
    return $spalten;
});
add_action('manage_ausflug_posts_custom_column', function ($spalte, $post_id) {
    if ($spalte === 'pui_datum') {
        echo esc_html(pui_datum_lesbar(get_post_meta($post_id, 'pui_datum', true)));
    }
    if ($spalte === 'pui_anmeldungen') {
        echo (int) count(pui_teilnehmer($post_id));
    }
}, 10, 2);

/* =========================================================
 * Hilfsfunktionen
 * ========================================================= */

// Liste der angemeldeten Benutzer-IDs eines Ausflugs
function pui_teilnehmer($post_id) {
    $ids = get_post_meta($post_id, 'pui_teilnehmer', true);
    return is_array($ids) ? array_map('intval', $ids) : [];
}

// Datum lesbar auf Deutsch, z. B. "Sa, 13.12.2026"
function pui_datum_lesbar($datum) {
    if (!$datum) {
        return '';
    }
    $zeitpunkt = strtotime($datum);
    $tage = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    return $tage[(int) date('w', $zeitpunkt)] . ', ' . date('d.m.Y', $zeitpunkt);
}

/* =========================================================
 * Teil 2: Liste der kommenden Ausflüge – Shortcode [pui_ausfluege]
 * ========================================================= */

add_shortcode('pui_ausfluege', function () {
    if (!is_user_logged_in()) {
        return '<p>Bitte melde dich an, um die Ausflüge zu sehen.</p>';
    }

    $ausfluege = get_posts([
        'post_type'      => 'ausflug',
        'post_status'    => 'publish',
        'posts_per_page' => 20,
        'meta_key'       => 'pui_datum',
        'orderby'        => 'meta_value',
        'order'          => 'ASC',
        'meta_query'     => [[
            'key'     => 'pui_datum',
            'value'   => current_time('Y-m-d'),
            'compare' => '>=',
            'type'    => 'DATE',
        ]],
    ]);

    if (!$ausfluege) {
        return '<p class="pui-leer">Zurzeit sind keine Ausflüge geplant.</p>';
    }

    $user_id = get_current_user_id();
    ob_start();
    echo '<div class="pui-ausfluege">';

    foreach ($ausfluege as $nr => $ausflug) {
        $teilnehmer = pui_teilnehmer($ausflug->ID);
        $angemeldet = in_array($user_id, $teilnehmer, true);
        $uhrzeit    = get_post_meta($ausflug->ID, 'pui_uhrzeit', true);
        $treffpunkt = get_post_meta($ausflug->ID, 'pui_treffpunkt', true);
        $klasse     = $nr === 0 ? 'pui-ausflug pui-ausflug--naechster' : 'pui-ausflug';
        ?>
        <article class="<?php echo esc_attr($klasse); ?>" id="ausflug-<?php echo (int) $ausflug->ID; ?>">
            <?php if ($nr === 0) : ?>
                <p class="pui-label">Nächster Ausflug</p>
            <?php endif; ?>

            <p class="pui-datum">
                <?php echo esc_html(pui_datum_lesbar(get_post_meta($ausflug->ID, 'pui_datum', true))); ?>
                <?php if ($uhrzeit) { echo ' · ' . esc_html($uhrzeit) . ' Uhr'; } ?>
            </p>

            <h3 class="pui-titel"><?php echo esc_html(get_the_title($ausflug)); ?></h3>

            <?php if ($treffpunkt) : ?>
                <p class="pui-treffpunkt"><strong>Treffpunkt:</strong> <?php echo esc_html($treffpunkt); ?></p>
            <?php endif; ?>

            <div class="pui-beschreibung"><?php echo wp_kses_post(wpautop($ausflug->post_content)); ?></div>

            <p class="pui-anzahl"><?php echo (int) count($teilnehmer); ?> angemeldet</p>

            <?php /* Teil 3: Anmelde-Button */ ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="pui_anmeldung">
                <input type="hidden" name="ausflug_id" value="<?php echo (int) $ausflug->ID; ?>">
                <?php wp_nonce_field('pui_anmeldung_' . $ausflug->ID); ?>

                <?php if ($angemeldet) : ?>
                    <p class="pui-status">✓ Du bist angemeldet</p>
                    <button type="submit" name="pui_aktion" value="ab" class="pui-button pui-button--zweit">Doch nicht dabei</button>
                <?php else : ?>
                    <button type="submit" name="pui_aktion" value="an" class="pui-button">Ich komme mit</button>
                <?php endif; ?>
            </form>

            <?php if (current_user_can('edit_posts') && $teilnehmer) : ?>
                <details class="pui-teilnehmerliste">
                    <summary>Teilnehmerliste</summary>
                    <ul>
                        <?php foreach ($teilnehmer as $tid) {
                            $benutzer = get_userdata($tid);
                            if ($benutzer) {
                                echo '<li>' . esc_html($benutzer->display_name) . '</li>';
                            }
                        } ?>
                    </ul>
                </details>
            <?php endif; ?>
        </article>
        <?php
    }

    echo '</div>';
    return ob_get_clean();
});

/* =========================================================
 * Teil 3: An- und Abmelden verarbeiten
 * ========================================================= */

add_action('admin_post_pui_anmeldung', function () {
    $ausflug_id = isset($_POST['ausflug_id']) ? absint($_POST['ausflug_id']) : 0;
    check_admin_referer('pui_anmeldung_' . $ausflug_id);

    if (!$ausflug_id || get_post_type($ausflug_id) !== 'ausflug' || get_post_status($ausflug_id) !== 'publish') {
        wp_die('Diesen Ausflug gibt es nicht.');
    }

    $user_id    = get_current_user_id();
    $teilnehmer = pui_teilnehmer($ausflug_id);
    $aktion     = isset($_POST['pui_aktion']) ? sanitize_key($_POST['pui_aktion']) : '';

    if ($aktion === 'an' && !in_array($user_id, $teilnehmer, true)) {
        $teilnehmer[] = $user_id;
    } elseif ($aktion === 'ab') {
        $teilnehmer = array_values(array_diff($teilnehmer, [$user_id]));
    }

    update_post_meta($ausflug_id, 'pui_teilnehmer', $teilnehmer);

    $zurueck = wp_get_referer() ?: home_url('/mitglieder/');
    wp_safe_redirect($zurueck . '#ausflug-' . $ausflug_id);
    exit;
});
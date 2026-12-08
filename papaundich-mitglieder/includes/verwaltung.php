<?php
/**
 * Verwaltungsbereich für Obmänner – Shortcode [pui_verwaltung]
 */

if (!defined('ABSPATH')) {
    exit;
}

add_shortcode('pui_verwaltung', function () {
    if (!current_user_can('pui_verwalten')) {
        return '<p>Dieser Bereich ist nur für Obmänner.</p>';
    }

    // Wird gerade ein Ausflug bearbeitet?
    $bearbeiten_id = isset($_GET['bearbeiten']) ? absint($_GET['bearbeiten']) : 0;
    $ausflug = ($bearbeiten_id && get_post_type($bearbeiten_id) === 'ausflug') ? get_post($bearbeiten_id) : null;

    $titel        = $ausflug ? $ausflug->post_title : '';
    $beschreibung = $ausflug ? $ausflug->post_content : '';
    $datum        = $ausflug ? get_post_meta($ausflug->ID, 'pui_datum', true) : '';
    $uhrzeit      = $ausflug ? get_post_meta($ausflug->ID, 'pui_uhrzeit', true) : '';
    $treffpunkt   = $ausflug ? get_post_meta($ausflug->ID, 'pui_treffpunkt', true) : '';

    $seite = home_url('/verwaltung/');

    ob_start();

    // Rückmeldung nach dem Speichern oder Löschen
    $meldungen = [
        'gespeichert' => 'Der Ausflug wurde gespeichert.',
        'geloescht'   => 'Der Ausflug wurde gelöscht.',
        'fehler'      => 'Bitte Titel und Datum ausfüllen.',
    ];
    $meldung = isset($_GET['pui_meldung']) ? sanitize_key($_GET['pui_meldung']) : '';
    if (isset($meldungen[$meldung])) {
        echo '<p class="pui-meldung">' . esc_html($meldungen[$meldung]) . '</p>';
    }
    ?>

    <section class="pui-verwaltung" id="formular">
        <h2><?php echo $ausflug ? 'Ausflug bearbeiten' : 'Neuen Ausflug anlegen'; ?></h2>

        <form class="pui-formular" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="pui_ausflug_speichern">
            <input type="hidden" name="ausflug_id" value="<?php echo (int) ($ausflug ? $ausflug->ID : 0); ?>">
            <?php wp_nonce_field('pui_ausflug_speichern'); ?>

            <label for="pui-f-titel">Titel *</label>
            <input type="text" id="pui-f-titel" name="titel" value="<?php echo esc_attr($titel); ?>" required>

            <label for="pui-f-datum">Datum *</label>
            <input type="date" id="pui-f-datum" name="datum" value="<?php echo esc_attr($datum); ?>" required>

            <label for="pui-f-uhrzeit">Uhrzeit</label>
            <input type="time" id="pui-f-uhrzeit" name="uhrzeit" value="<?php echo esc_attr($uhrzeit); ?>">

            <label for="pui-f-treffpunkt">Treffpunkt</label>
            <input type="text" id="pui-f-treffpunkt" name="treffpunkt" value="<?php echo esc_attr($treffpunkt); ?>">

            <label for="pui-f-beschreibung">Beschreibung</label>
            <textarea id="pui-f-beschreibung" name="beschreibung" rows="5"><?php echo esc_textarea($beschreibung); ?></textarea>

            <button type="submit" class="pui-button">Ausflug speichern</button>
            <?php if ($ausflug) : ?>
                <a class="pui-link" href="<?php echo esc_url($seite); ?>">Abbrechen</a>
            <?php endif; ?>
        </form>
    </section>

    <section class="pui-verwaltung">
        <h2>Geplante Ausflüge</h2>
        <?php
        $ausfluege = get_posts([
            'post_type'      => 'ausflug',
            'post_status'    => 'publish',
            'posts_per_page' => 50,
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
            echo '<p>Noch keine Ausflüge geplant.</p>';
        }

        foreach ($ausfluege as $a) :
            $teilnehmer = pui_teilnehmer($a->ID);
            ?>
            <div class="pui-zeile">
                <div>
                    <p class="pui-datum"><?php echo esc_html(pui_datum_lesbar(get_post_meta($a->ID, 'pui_datum', true))); ?></p>
                    <p class="pui-titel-klein"><?php echo esc_html($a->post_title); ?></p>
                    <details>
                        <summary><?php echo (int) count($teilnehmer); ?> angemeldet</summary>
                        <ul>
                            <?php foreach ($teilnehmer as $tid) {
                                $benutzer = get_userdata($tid);
                                if ($benutzer) {
                                    echo '<li>' . esc_html($benutzer->display_name) . '</li>';
                                }
                            } ?>
                        </ul>
                    </details>
                </div>
                <div class="pui-aktionen">
                    <a class="pui-button pui-button--zweit" href="<?php echo esc_url(add_query_arg('bearbeiten', $a->ID, $seite) . '#formular'); ?>">Bearbeiten</a>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                          onsubmit="return confirm('Diesen Ausflug wirklich löschen?');">
                        <input type="hidden" name="action" value="pui_ausflug_loeschen">
                        <input type="hidden" name="ausflug_id" value="<?php echo (int) $a->ID; ?>">
                        <?php wp_nonce_field('pui_ausflug_loeschen_' . $a->ID); ?>
                        <button type="submit" class="pui-button pui-button--loeschen">Löschen</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </section>

    <p><a class="pui-link" href="<?php echo esc_url(home_url('/mitglieder/')); ?>">Ansicht für Mitglieder öffnen</a></p>

    <?php
    return ob_get_clean();
});

/* ---------- Ausflug speichern (neu oder bearbeitet) ---------- */
add_action('admin_post_pui_ausflug_speichern', function () {
    if (!current_user_can('pui_verwalten')) {
        wp_die('Keine Berechtigung.');
    }
    check_admin_referer('pui_ausflug_speichern');

    $seite        = home_url('/verwaltung/');
    $id           = isset($_POST['ausflug_id']) ? absint($_POST['ausflug_id']) : 0;
    $titel        = sanitize_text_field(wp_unslash($_POST['titel'] ?? ''));
    $datum        = sanitize_text_field(wp_unslash($_POST['datum'] ?? ''));
    $uhrzeit      = sanitize_text_field(wp_unslash($_POST['uhrzeit'] ?? ''));
    $treffpunkt   = sanitize_text_field(wp_unslash($_POST['treffpunkt'] ?? ''));
    $beschreibung = sanitize_textarea_field(wp_unslash($_POST['beschreibung'] ?? ''));

    if ($titel === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
        wp_safe_redirect(add_query_arg('pui_meldung', 'fehler', $seite));
        exit;
    }

    $daten = [
        'post_type'    => 'ausflug',
        'post_status'  => 'publish',
        'post_title'   => $titel,
        'post_content' => $beschreibung,
    ];

    if ($id && get_post_type($id) === 'ausflug') {
        $daten['ID'] = $id;
        $ergebnis = wp_update_post($daten, true);
    } else {
        $ergebnis = wp_insert_post($daten, true);
    }

    if (is_wp_error($ergebnis)) {
        wp_die('Der Ausflug konnte nicht gespeichert werden.');
    }

    update_post_meta($ergebnis, 'pui_datum', $datum);
    update_post_meta($ergebnis, 'pui_uhrzeit', $uhrzeit);
    update_post_meta($ergebnis, 'pui_treffpunkt', $treffpunkt);

    wp_safe_redirect(add_query_arg('pui_meldung', 'gespeichert', $seite));
    exit;
});

/* ---------- Ausflug löschen (in den Papierkorb) ---------- */
add_action('admin_post_pui_ausflug_loeschen', function () {
    if (!current_user_can('pui_verwalten')) {
        wp_die('Keine Berechtigung.');
    }
    $id = isset($_POST['ausflug_id']) ? absint($_POST['ausflug_id']) : 0;
    check_admin_referer('pui_ausflug_loeschen_' . $id);

    if ($id && get_post_type($id) === 'ausflug') {
        wp_trash_post($id);
    }

    wp_safe_redirect(add_query_arg('pui_meldung', 'geloescht', home_url('/verwaltung/')));
    exit;
});
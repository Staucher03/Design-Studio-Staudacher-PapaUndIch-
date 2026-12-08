<?php
/**
 * Einverständniserklärungen
 * Obmänner laden Vorlagen hoch, Mitglieder reichen signierte PDFs ein.
 * Shortcodes: [pui_dokumente_verwaltung] (Obmänner) und [pui_dokumente] (Mitglieder)
 */

if (!defined('ABSPATH')) {
    exit;
}

/* =========================================================
 * Grundlagen
 * ========================================================= */

// Interner Inhaltstyp für Dokumente (nicht öffentlich, nicht im Backend)
add_action('init', function () {
    register_post_type('pui_dokument', [
        'label'    => 'Dokumente',
        'public'   => false,
        'show_ui'  => false,
        'supports' => ['title'],
    ]);
});

// Geschützter Ordner für alle PDFs
function pui_privat_ordner() {
    $uploads = wp_upload_dir();
    $ordner  = trailingslashit($uploads['basedir']) . 'pui-privat';

    if (!is_dir($ordner)) {
        wp_mkdir_p($ordner);
    }
    // Direkten Zugriff über den Browser sperren (wirkt auf Apache/LiteSpeed)
    if (!file_exists($ordner . '/.htaccess')) {
        file_put_contents($ordner . '/.htaccess',
            "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" .
            "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    }
    if (!file_exists($ordner . '/index.php')) {
        file_put_contents($ordner . '/index.php', "<?php // Kein Zugriff\n");
    }
    return $ordner;
}

// Hochgeladenes PDF prüfen und unter zufälligem Namen speichern
function pui_pdf_speichern($feld) {
    if (empty($_FILES[$feld]) || $_FILES[$feld]['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    $datei = $_FILES[$feld];

    if ($datei['size'] > 10 * MB_IN_BYTES) {   // höchstens 10 MB
        return false;
    }
    // Prüft den echten Dateiinhalt, nicht nur die Endung
    $pruefung = wp_check_filetype_and_ext($datei['tmp_name'], $datei['name'], ['pdf' => 'application/pdf']);
    if (empty($pruefung['ext']) || $pruefung['ext'] !== 'pdf') {
        return false;
    }

    $name = wp_generate_password(24, false) . '.pdf';
    if (!move_uploaded_file($datei['tmp_name'], pui_privat_ordner() . '/' . $name)) {
        return false;
    }
    return $name;
}

function pui_pdf_loeschen($name) {
    $name = basename((string) $name);
    $pfad = pui_privat_ordner() . '/' . $name;
    if ($name && file_exists($pfad)) {
        wp_delete_file($pfad);
    }
}

// Einreichungen eines Dokuments: [user_id => ['datei' => ..., 'zeit' => ...]]
function pui_einreichungen($dok_id) {
    $einreichungen = get_post_meta($dok_id, 'pui_einreichungen', true);
    return is_array($einreichungen) ? $einreichungen : [];
}

// Gesicherter Download-Link
function pui_datei_link($dok_id, $art, $user_id = 0) {
    $url = add_query_arg([
        'action' => 'pui_datei',
        'dok'    => $dok_id,
        'art'    => $art,
        'user'   => $user_id,
    ], admin_url('admin-post.php'));
    return wp_nonce_url($url, 'pui_datei_' . $dok_id . '_' . $art . '_' . $user_id);
}

function pui_zurueck_dokumente($meldung, $seite) {
    wp_safe_redirect(add_query_arg('pui_dok', $meldung, home_url('/' . $seite . '/')) . '#dokumente');
    exit;
}

function pui_dokument_meldung() {
    $meldungen = [
        'hochgeladen' => 'Die Vorlage wurde hochgeladen.',
        'geloescht'   => 'Die Vorlage und alle Einreichungen wurden gelöscht.',
        'eingereicht' => 'Danke! Deine signierte Datei wurde hochgeladen.',
        'pdf'         => 'Bitte eine PDF-Datei mit höchstens 10 MB auswählen.',
        'fehler'      => 'Bitte einen Titel eingeben.',
    ];
    $meldung = isset($_GET['pui_dok']) ? sanitize_key($_GET['pui_dok']) : '';
    return isset($meldungen[$meldung]) ? '<p class="pui-meldung">' . esc_html($meldungen[$meldung]) . '</p>' : '';
}

/* =========================================================
 * Ansicht für Obmänner – [pui_dokumente_verwaltung]
 * ========================================================= */

add_shortcode('pui_dokumente_verwaltung', function () {
    if (!current_user_can('pui_verwalten')) {
        return '';
    }

    $dokumente  = get_posts(['post_type' => 'pui_dokument', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    $mitglieder = get_users(['role' => 'mitglied', 'orderby' => 'display_name', 'order' => 'ASC']);

    ob_start();
    ?>
    <section class="pui-verwaltung" id="dokumente">
        <h2>Einverständniserklärungen</h2>
        <?php echo pui_dokument_meldung(); ?>

        <h3>Neue Vorlage hochladen</h3>
        <form class="pui-formular" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="pui_dokument_hochladen">
            <?php wp_nonce_field('pui_dokument_hochladen'); ?>

            <label for="pui-d-titel">Titel *</label>
            <input type="text" id="pui-d-titel" name="titel" placeholder="z. B. Fotoerlaubnis 2027" required>

            <label for="pui-d-frist">Abgabe bis</label>
            <input type="date" id="pui-d-frist" name="frist">

            <label for="pui-d-vorlage">PDF-Vorlage *</label>
            <input type="file" id="pui-d-vorlage" name="vorlage" accept="application/pdf" required>

            <button type="submit" class="pui-button">Vorlage hochladen</button>
        </form>

        <?php foreach ($dokumente as $dok) :
            $einreichungen = pui_einreichungen($dok->ID);
            $frist = get_post_meta($dok->ID, 'pui_frist', true);
            ?>
            <div class="pui-zeile">
                <div>
                    <p class="pui-titel-klein"><?php echo esc_html($dok->post_title); ?></p>
                    <p class="pui-anzahl">
                        <?php echo (int) count($einreichungen); ?> von <?php echo (int) count($mitglieder); ?> eingereicht
                        <?php if ($frist) { echo ' · Abgabe bis ' . esc_html(pui_datum_lesbar($frist)); } ?>
                    </p>
                    <p><a class="pui-link" href="<?php echo esc_url(pui_datei_link($dok->ID, 'vorlage')); ?>">Vorlage ansehen</a></p>
                    <details>
                        <summary>Wer hat eingereicht?</summary>
                        <ul>
                            <?php foreach ($mitglieder as $m) : ?>
                                <li>
                                    <?php echo esc_html($m->display_name); ?> –
                                    <?php if (isset($einreichungen[$m->ID])) : ?>
                                        ✓ am <?php echo esc_html(wp_date('d.m.Y', $einreichungen[$m->ID]['zeit'])); ?>
                                        (<a href="<?php echo esc_url(pui_datei_link($dok->ID, 'einreichung', $m->ID)); ?>">PDF</a>)
                                    <?php else : ?>
                                        fehlt noch
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                </div>
                <div class="pui-aktionen">
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                          onsubmit="return confirm('Vorlage und alle eingereichten Dateien wirklich löschen?');">
                        <input type="hidden" name="action" value="pui_dokument_loeschen">
                        <input type="hidden" name="dok" value="<?php echo (int) $dok->ID; ?>">
                        <?php wp_nonce_field('pui_dokument_loeschen_' . $dok->ID); ?>
                        <button type="submit" class="pui-button pui-button--loeschen">Löschen</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
    <?php
    return ob_get_clean();
});

/* =========================================================
 * Ansicht für Mitglieder – [pui_dokumente]
 * ========================================================= */

add_shortcode('pui_dokumente', function () {
    if (!is_user_logged_in()) {
        return '';
    }
    $dokumente = get_posts(['post_type' => 'pui_dokument', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    if (!$dokumente) {
        return '';
    }

    $user_id = get_current_user_id();
    // Hier später den offiziellen Link zur ID-Austria-Signatur eintragen
    $signatur_link = 'https://www.oesterreich.gv.at/de/landingpages/pdf_signatur_services';

    ob_start();
    ?>
    <section class="pui-ausfluege" id="dokumente">
        <h2>Einverständniserklärungen</h2>
        <?php echo pui_dokument_meldung(); ?>

        <?php foreach ($dokumente as $dok) :
            $einreichungen = pui_einreichungen($dok->ID);
            $meine = $einreichungen[$user_id] ?? null;
            $frist = get_post_meta($dok->ID, 'pui_frist', true);
            ?>
            <article class="<?php echo $meine ? 'pui-ausflug' : 'pui-ausflug pui-ausflug--naechster'; ?>">
                <?php if (!$meine) : ?>
                    <p class="pui-label">Bitte erledigen</p>
                <?php endif; ?>

                <h3 class="pui-titel"><?php echo esc_html($dok->post_title); ?></h3>

                <?php if ($frist) : ?>
                    <p class="pui-datum">Abgabe bis <?php echo esc_html(pui_datum_lesbar($frist)); ?></p>
                <?php endif; ?>

                <?php if ($meine) : ?>
                    <p class="pui-status">✓ Eingereicht am <?php echo esc_html(wp_date('d.m.Y', $meine['zeit'])); ?></p>
                    <p><a class="pui-link" href="<?php echo esc_url(pui_datei_link($dok->ID, 'einreichung', $user_id)); ?>">Meine Datei ansehen</a></p>
                <?php else : ?>
                    <ol class="pui-schritte">
                        <li><a class="pui-link" href="<?php echo esc_url(pui_datei_link($dok->ID, 'vorlage')); ?>">Vorlage herunterladen</a></li>
<li>Mit ID Austria signieren
    <?php if ($signatur_link) : ?>
        <a class="pui-link pui-link--extern" href="<?php echo esc_url($signatur_link); ?>" target="_blank" rel="noopener">
            Zur PDF-Signatur auf oesterreich.gv.at ↗
        </a>
    <?php endif; ?>
</li>
                        <li>Signierte Datei hier hochladen</li>
                    </ol>
                <?php endif; ?>

                <form class="pui-formular" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="pui_einreichen">
                    <input type="hidden" name="dok" value="<?php echo (int) $dok->ID; ?>">
                    <?php wp_nonce_field('pui_einreichen_' . $dok->ID); ?>

                    <label for="pui-e-<?php echo (int) $dok->ID; ?>"><?php echo $meine ? 'Neue Datei hochladen' : 'Signierte PDF-Datei'; ?></label>
                    <input type="file" id="pui-e-<?php echo (int) $dok->ID; ?>" name="signiert" accept="application/pdf" required>

                    <button type="submit" class="pui-button<?php echo $meine ? ' pui-button--zweit' : ''; ?>">
                        <?php echo $meine ? 'Datei ersetzen' : 'Hochladen'; ?>
                    </button>
                </form>
            </article>
        <?php endforeach; ?>
    </section>
    <?php
    return ob_get_clean();
});

/* =========================================================
 * Verarbeitung
 * ========================================================= */

// Obmann lädt Vorlage hoch
add_action('admin_post_pui_dokument_hochladen', function () {
    if (!current_user_can('pui_verwalten')) {
        wp_die('Keine Berechtigung.');
    }
    check_admin_referer('pui_dokument_hochladen');

    $titel = sanitize_text_field(wp_unslash($_POST['titel'] ?? ''));
    $frist = sanitize_text_field(wp_unslash($_POST['frist'] ?? ''));

    if ($titel === '') {
        pui_zurueck_dokumente('fehler', 'verwaltung');
    }
    $datei = pui_pdf_speichern('vorlage');
    if (!$datei) {
        pui_zurueck_dokumente('pdf', 'verwaltung');
    }

    $id = wp_insert_post(['post_type' => 'pui_dokument', 'post_status' => 'publish', 'post_title' => $titel], true);
    if (is_wp_error($id)) {
        pui_pdf_loeschen($datei);
        pui_zurueck_dokumente('fehler', 'verwaltung');
    }

    update_post_meta($id, 'pui_vorlage', $datei);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $frist)) {
        update_post_meta($id, 'pui_frist', $frist);
    }
    pui_zurueck_dokumente('hochgeladen', 'verwaltung');
});

// Obmann löscht Vorlage samt allen Einreichungen
add_action('admin_post_pui_dokument_loeschen', function () {
    if (!current_user_can('pui_verwalten')) {
        wp_die('Keine Berechtigung.');
    }
    $id = isset($_POST['dok']) ? absint($_POST['dok']) : 0;
    check_admin_referer('pui_dokument_loeschen_' . $id);

    if (get_post_type($id) === 'pui_dokument') {
        pui_pdf_loeschen(get_post_meta($id, 'pui_vorlage', true));
        foreach (pui_einreichungen($id) as $einreichung) {
            pui_pdf_loeschen($einreichung['datei'] ?? '');
        }
        wp_delete_post($id, true);
    }
    pui_zurueck_dokumente('geloescht', 'verwaltung');
});

// Mitglied reicht signierte Datei ein (oder ersetzt sie)
add_action('admin_post_pui_einreichen', function () {
    $id = isset($_POST['dok']) ? absint($_POST['dok']) : 0;
    check_admin_referer('pui_einreichen_' . $id);

    if (!is_user_logged_in() || get_post_type($id) !== 'pui_dokument') {
        wp_die('Dieses Dokument gibt es nicht.');
    }
    $datei = pui_pdf_speichern('signiert');
    if (!$datei) {
        pui_zurueck_dokumente('pdf', 'mitglieder');
    }

    $user_id       = get_current_user_id();
    $einreichungen = pui_einreichungen($id);

    if (!empty($einreichungen[$user_id]['datei'])) {
        pui_pdf_loeschen($einreichungen[$user_id]['datei']);   // alte Datei ersetzen
    }
    $einreichungen[$user_id] = ['datei' => $datei, 'zeit' => time()];
    update_post_meta($id, 'pui_einreichungen', $einreichungen);

    pui_zurueck_dokumente('eingereicht', 'mitglieder');
});

// Geschützter Download
add_action('admin_post_pui_datei', function () {
    $dok_id  = isset($_GET['dok']) ? absint($_GET['dok']) : 0;
    $art     = isset($_GET['art']) ? sanitize_key($_GET['art']) : '';
    $user_id = isset($_GET['user']) ? absint($_GET['user']) : 0;
    check_admin_referer('pui_datei_' . $dok_id . '_' . $art . '_' . $user_id);

    if (get_post_type($dok_id) !== 'pui_dokument') {
        wp_die('Dokument nicht gefunden.');
    }

    if ($art === 'vorlage') {
        $name      = get_post_meta($dok_id, 'pui_vorlage', true);
        $dateiname = sanitize_file_name(get_the_title($dok_id)) . '.pdf';
    } elseif ($art === 'einreichung') {
        // Mitglieder nur ihre eigene Datei, Obmänner alle
        if ($user_id !== get_current_user_id() && !current_user_can('pui_verwalten')) {
            wp_die('Keine Berechtigung.');
        }
        $einreichungen = pui_einreichungen($dok_id);
        $name          = $einreichungen[$user_id]['datei'] ?? '';
        $benutzer      = get_userdata($user_id);
        $dateiname     = sanitize_file_name(get_the_title($dok_id) . '-' . ($benutzer ? $benutzer->display_name : $user_id)) . '.pdf';
    } else {
        wp_die('Ungültige Anfrage.');
    }

    $pfad = pui_privat_ordner() . '/' . basename((string) $name);
    if (!$name || !file_exists($pfad)) {
        wp_die('Datei nicht gefunden.');
    }

    nocache_headers();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $dateiname . '"');
    header('Content-Length: ' . filesize($pfad));
    readfile($pfad);
    exit;
});

// Wird ein Mitglied entfernt, werden auch seine Dateien gelöscht
add_action('deleted_user', function ($user_id) {
    $dokumente = get_posts(['post_type' => 'pui_dokument', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any']);
    foreach ($dokumente as $id) {
        $einreichungen = pui_einreichungen($id);
        if (isset($einreichungen[$user_id])) {
            pui_pdf_loeschen($einreichungen[$user_id]['datei'] ?? '');
            unset($einreichungen[$user_id]);
            update_post_meta($id, 'pui_einreichungen', $einreichungen);
        }
    }
});
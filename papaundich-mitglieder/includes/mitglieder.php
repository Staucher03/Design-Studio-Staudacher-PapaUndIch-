<?php
/**
 * Mitgliederverwaltung für Obmänner – Shortcode [pui_mitglieder]
 */

if (!defined('ABSPATH')) {
    exit;
}

/* ---------- Anzeige im Verwaltungsbereich ---------- */
add_shortcode('pui_mitglieder', function () {
    if (!current_user_can('pui_verwalten')) {
        return '';
    }

    $meldungen = [
        'eingeladen' => 'Die Einladung wurde verschickt.',
        'erneut'     => 'Die Einladung wurde erneut verschickt.',
        'entfernt'   => 'Der Zugang wurde entfernt.',
        'vorhanden'  => 'Zu dieser E-Mail-Adresse gibt es schon ein Konto.',
        'fehler'     => 'Bitte Vorname und eine gültige E-Mail-Adresse eintragen.',
    ];
    $meldung = isset($_GET['pui_mitglied']) ? sanitize_key($_GET['pui_mitglied']) : '';

    $mitglieder = get_users([
        'role'    => 'mitglied',
        'orderby' => 'display_name',
        'order'   => 'ASC',
    ]);

    ob_start();
    ?>
    <section class="pui-verwaltung" id="mitglieder">
        <h2>Mitglieder</h2>

        <?php if (isset($meldungen[$meldung])) : ?>
            <p class="pui-meldung"><?php echo esc_html($meldungen[$meldung]); ?></p>
        <?php endif; ?>

        <h3>Neues Mitglied einladen</h3>
        <form class="pui-formular" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="pui_mitglied_einladen">
            <?php wp_nonce_field('pui_mitglied_einladen'); ?>

            <label for="pui-m-vorname">Vorname *</label>
            <input type="text" id="pui-m-vorname" name="vorname" required>

            <label for="pui-m-nachname">Nachname</label>
            <input type="text" id="pui-m-nachname" name="nachname">

            <label for="pui-m-email">E-Mail-Adresse *</label>
            <input type="email" id="pui-m-email" name="email" required>

            <button type="submit" class="pui-button">Einladen</button>
        </form>

        <h3><?php echo (int) count($mitglieder); ?> Mitglieder</h3>

        <?php foreach ($mitglieder as $m) : ?>
            <div class="pui-zeile">
                <div>
                    <p class="pui-titel-klein"><?php echo esc_html($m->display_name); ?></p>
                    <p class="pui-anzahl"><?php echo esc_html($m->user_email); ?></p>
                </div>
                <div class="pui-aktionen">
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="pui_mitglied_erneut">
                        <input type="hidden" name="user_id" value="<?php echo (int) $m->ID; ?>">
                        <?php wp_nonce_field('pui_mitglied_erneut_' . $m->ID); ?>
                        <button type="submit" class="pui-button pui-button--zweit">Einladung erneut senden</button>
                    </form>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                          onsubmit="return confirm('Zugang von <?php echo esc_js($m->display_name); ?> wirklich entfernen?');">
                        <input type="hidden" name="action" value="pui_mitglied_entfernen">
                        <input type="hidden" name="user_id" value="<?php echo (int) $m->ID; ?>">
                        <?php wp_nonce_field('pui_mitglied_entfernen_' . $m->ID); ?>
                        <button type="submit" class="pui-button pui-button--loeschen">Zugang entfernen</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
    <?php
    return ob_get_clean();
});

/* ---------- Hilfsfunktion: Benutzername aus der E-Mail-Adresse ---------- */
function pui_benutzername_aus_email($email) {
    $basis = sanitize_user(strstr($email, '@', true), true);
    if ($basis === '') {
        $basis = 'mitglied';
    }
    $name = $basis;
    $nr   = 2;
    while (username_exists($name)) {
        $name = $basis . $nr;
        $nr++;
    }
    return $name;
}

function pui_zurueck_zu_mitgliedern($meldung) {
    wp_safe_redirect(add_query_arg('pui_mitglied', $meldung, home_url('/verwaltung/')) . '#mitglieder');
    exit;
}

/* ---------- Mitglied einladen ---------- */
add_action('admin_post_pui_mitglied_einladen', function () {
    if (!current_user_can('pui_verwalten')) {
        wp_die('Keine Berechtigung.');
    }
    check_admin_referer('pui_mitglied_einladen');

    $vorname  = sanitize_text_field(wp_unslash($_POST['vorname'] ?? ''));
    $nachname = sanitize_text_field(wp_unslash($_POST['nachname'] ?? ''));
    $email    = sanitize_email(wp_unslash($_POST['email'] ?? ''));

    if ($vorname === '' || !is_email($email)) {
        pui_zurueck_zu_mitgliedern('fehler');
    }
    if (email_exists($email)) {
        pui_zurueck_zu_mitgliedern('vorhanden');
    }

    $user_id = wp_insert_user([
        'user_login'   => pui_benutzername_aus_email($email),
        'user_email'   => $email,
        'user_pass'    => wp_generate_password(24, true, true), // zufällig, wird vom Mitglied neu gesetzt
        'first_name'   => $vorname,
        'last_name'    => $nachname,
        'display_name' => trim($vorname . ' ' . $nachname),
        'role'         => 'mitglied',
    ]);

    if (is_wp_error($user_id)) {
        pui_zurueck_zu_mitgliedern('fehler');
    }

    // E-Mail mit Link zum Festlegen des Passworts
    wp_new_user_notification($user_id, null, 'user');

    pui_zurueck_zu_mitgliedern('eingeladen');
});

/* ---------- Einladung erneut senden ---------- */
add_action('admin_post_pui_mitglied_erneut', function () {
    if (!current_user_can('pui_verwalten')) {
        wp_die('Keine Berechtigung.');
    }
    $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    check_admin_referer('pui_mitglied_erneut_' . $user_id);

    $benutzer = get_userdata($user_id);
    if ($benutzer && in_array('mitglied', (array) $benutzer->roles, true)) {
        wp_new_user_notification($user_id, null, 'user');
    }
    pui_zurueck_zu_mitgliedern('erneut');
});

/* ---------- Zugang entfernen ---------- */
add_action('admin_post_pui_mitglied_entfernen', function () {
    if (!current_user_can('pui_verwalten')) {
        wp_die('Keine Berechtigung.');
    }
    $user_id = isset($_POST['user_id']) ? absint($_POST['user_id']) : 0;
    check_admin_referer('pui_mitglied_entfernen_' . $user_id);

    $benutzer = get_userdata($user_id);
    // Nur reine Mitglieder löschen, niemals Obmänner oder Admins
    if ($benutzer && (array) $benutzer->roles === ['mitglied']) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($user_id);
    }
    pui_zurueck_zu_mitgliedern('entfernt');
});

/* ---------- Gelöschte Mitglieder aus allen Teilnehmerlisten entfernen ---------- */
add_action('deleted_user', function ($user_id) {
    $ausfluege = get_posts([
        'post_type'   => 'ausflug',
        'post_status' => 'any',
        'numberposts' => -1,
        'fields'      => 'ids',
    ]);
    foreach ($ausfluege as $ausflug_id) {
        $teilnehmer = pui_teilnehmer($ausflug_id);
        if (in_array((int) $user_id, $teilnehmer, true)) {
            update_post_meta($ausflug_id, 'pui_teilnehmer', array_values(array_diff($teilnehmer, [(int) $user_id])));
        }
    }
});

/* ---------- Eigener Text für die Einladungs-E-Mail ---------- */
add_filter('wp_new_user_notification_email', function ($mail, $benutzer) {
    // Den Link zum Passwort-Festlegen aus der Standard-E-Mail übernehmen
    if (!preg_match('#https?://[^\s>]*action=rp[^\s>]*#', $mail['message'], $treffer)) {
        return $mail;
    }
    $link    = $treffer[0];
    $vorname = $benutzer->first_name ?: $benutzer->display_name;

    $mail['subject'] = 'Willkommen bei Papa und Ich – dein Zugang';
    $mail['message'] =
        "Hallo {$vorname},\n\n" .
        "du wurdest in den Mitgliederbereich von Papa und Ich eingeladen. " .
        "Dort findest du alle Ausflüge, kannst dich anmelden und Fotos teilen.\n\n" .
        "Leg hier dein Passwort fest (der Link ist 24 Stunden gültig):\n" .
        $link . "\n\n" .
        "Dein Benutzername: {$benutzer->user_login}\n" .
        "Du kannst dich auch mit deiner E-Mail-Adresse anmelden.\n\n" .
        "Danach erreichst du den Mitgliederbereich hier:\n" .
        home_url('/mitglieder/') . "\n\n" .
        "Liebe Grüße\nDas Team von Papa und Ich";

    return $mail;
}, 10, 2);

// Absendername der E-Mails
add_filter('wp_mail_from_name', function () {
    return 'Papa und Ich';
});
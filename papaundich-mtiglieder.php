<?php
/**
 * Plugin Name: Papa und Ich Mitgliederbereich
 * Description: Rollen, geschützter Bereich, Ausflüge und Verwaltung für Obmänner.
 * Version: 0.4
 * Author: Philip Staudacher
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/ausfluege.php';
require_once __DIR__ . '/includes/verwaltung.php';
require_once __DIR__ . '/includes/mitglieder.php';
require_once __DIR__ . '/includes/dokumente.php';
/* ---------- Rollen ---------- */
add_action('init', function () {
    if (!get_role('mitglied')) {
        add_role('mitglied', 'Mitglied', ['read' => true]);
    }
    if (!get_role('obmann')) {
        add_role('obmann', 'Obmann', ['read' => true, 'pui_verwalten' => true]);
    }
    // Administratoren dürfen ebenfalls verwalten
    $admin = get_role('administrator');
    if ($admin && !$admin->has_cap('pui_verwalten')) {
        $admin->add_cap('pui_verwalten');
    }
});

// Wohin kommt wer nach dem Login?
function pui_startseite_fuer($user) {
    if (user_can($user, 'manage_options')) {
        return admin_url();
    }
    if (user_can($user, 'pui_verwalten')) {
        return home_url('/verwaltung/');
    }
    return home_url('/mitglieder/');
}

/* ---------- Geschützte Seiten ---------- */
add_action('template_redirect', function () {
    if (is_page('mitglieder') && !is_user_logged_in()) {
        auth_redirect();
    }
    if (is_page('verwaltung')) {
        if (!is_user_logged_in()) {
            auth_redirect();
        }
        if (!current_user_can('pui_verwalten')) {
            wp_safe_redirect(home_url('/mitglieder/'));
            exit;
        }
    }
});

/* ---------- Weiterleitung nach dem Login ---------- */
add_filter('login_redirect', function ($redirect_to, $requested, $user) {
    if (!($user instanceof WP_User) || user_can($user, 'manage_options')) {
        return $redirect_to;
    }
    // Wollte jemand eine bestimmte Seite öffnen (nicht das Backend), dorthin zurück
    if ($requested && strpos($requested, '/wp-admin') === false) {
        return $requested;
    }
    return pui_startseite_fuer($user);
}, 10, 3);

/* ---------- Kein Backend, keine Admin-Leiste für Mitglieder und Obmänner ---------- */
add_action('after_setup_theme', function () {
    if (!current_user_can('manage_options')) {
        show_admin_bar(false);
    }
});

add_action('admin_init', function () {
    global $pagenow;
    if (wp_doing_ajax() || $pagenow === 'admin-post.php') {
        return;
    }
    if (!current_user_can('edit_posts')) {
        wp_safe_redirect(pui_startseite_fuer(wp_get_current_user()));
        exit;
    }
});

/* ---------- CSS ---------- */
add_action('login_enqueue_scripts', function () {
    wp_enqueue_style('pui-login', plugins_url('assets/login.css', __FILE__), [], '0.2');
});
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('pui-site', plugins_url('assets/style.css', __FILE__), [], '0.3');
});

/* ---------- Login-Seite: Vereinslogo und Überschrift ---------- */
add_action('login_enqueue_scripts', function () {
    $logo_id  = get_theme_mod('custom_logo') ?: get_option('site_logo');
    $logo_url = $logo_id ? wp_get_attachment_image_url($logo_id, 'medium') : get_site_icon_url(256);
    if ($logo_url) {
        wp_add_inline_style('pui-login', '.login h1 a { background-image: url(' . esc_url($logo_url) . '); }');
    }
}, 20);

add_filter('login_headerurl', function () {
    return home_url('/');
});
add_filter('login_headertext', function () {
    return get_bloginfo('name');
});
add_filter('login_message', function ($message) {
    if (empty($message)) {
        $message = '<p class="pui-login-title">Mitgliederbereich</p>';
    }
    return $message;
});
add_filter('login_display_language_dropdown', '__return_false');


// Text des Links unter dem Login-Formular
add_filter('login_site_html_link', function () {
    return '<a href="' . esc_url(home_url('/')) . '">← Zurück zur Startseite</a>';
});


// Eigene Texte auf Login-, Passwort-vergessen- und Passwort-neu-setzen-Seite
add_filter('gettext', function ($uebersetzung, $text, $domain) {
    if ($domain !== 'default' || ($GLOBALS['pagenow'] ?? '') !== 'wp-login.php') {
        return $uebersetzung;
    }

    $eigene_texte = [
        'Lost your password?' => 'Passwort vergessen?',
        'Please enter your username or email address. You will receive an email message with instructions on how to reset your password.'
            => 'Gib deine E-Mail-Adresse ein. Du bekommst eine E-Mail mit einem Link, über den du ein neues Passwort festlegen kannst.',
        'Username or Email Address' => 'E-Mail-Adresse oder Benutzername',
        'Get New Password' => 'Link zum Zurücksetzen senden',
        'Log in' => 'Zurück zur Anmeldung',
        'Enter your new password below or generate one.' => 'Leg hier dein neues Passwort fest.',
        'New password' => 'Neues Passwort',
        'Save Password' => 'Passwort speichern',
    ];

    return $eigene_texte[$text] ?? $uebersetzung;
}, 10, 3);


// Kopfbereich: Begrüßung, Abmelden, Passwort, Wechsel Mitglieder/Verwaltung
add_shortcode('pui_kopf', function () {
    if (!is_user_logged_in()) {
        return '';
    }
    $user = wp_get_current_user();
    $name = $user->first_name ?: $user->display_name;

    ob_start();
    ?>
    <div class="pui-kopf">
        <p class="pui-gruss">Hallo <?php echo esc_html($name); ?>!</p>
        <nav class="pui-kopf-links">
            <?php if (current_user_can('pui_verwalten')) : ?>
                <?php if (is_page('verwaltung')) : ?>
                    <a class="pui-link" href="<?php echo esc_url(home_url('/mitglieder/')); ?>">Zur Mitgliederseite</a>
                <?php else : ?>
                    <a class="pui-link" href="<?php echo esc_url(home_url('/verwaltung/')); ?>">Zur Verwaltung</a>
                <?php endif; ?>
            <?php endif; ?>
            <a class="pui-link" href="<?php echo esc_url(wp_lostpassword_url()); ?>">Passwort ändern</a>
            <a class="pui-link" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Abmelden</a>
        </nav>
    </div>
    <?php
    return ob_get_clean();
});
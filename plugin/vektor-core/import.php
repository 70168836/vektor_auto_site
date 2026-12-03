<?php
if (!defined('ABSPATH')) exit;
add_action('admin_menu', function () {
    add_management_page('Вектор Авто', 'Вектор Авто', 'manage_options', 'vektor-import', function () {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Вектор Авто — учебный импорт</h1><p>Единый набор data.json: 9 страниц, 50 автомобилей и 15 статей. Существующие тексты сохраняются; рубрики статей назначаются повторно по исходным данным. Повторный импорт не создаёт дубликаты.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="vektor_import">';
        wp_nonce_field('vektor_import'); submit_button('Импортировать учебные материалы');
        echo '</form></div>';
    });
});
add_action('admin_post_vektor_import', function () {
    if (!current_user_can('manage_options')) wp_die('Недостаточно прав', '', ['response'=>403]);
    check_admin_referer('vektor_import');
    $raw = file_get_contents(__DIR__ . '/data.json');
    $records = json_decode($raw, true);
    $result = json_last_error() === JSON_ERROR_NONE ? va_import_records($records) : va_schema_error('Некорректный JSON в data.json.');
    if (!is_wp_error($result)) { flush_rewrite_rules(); va_flush_project_cache(); }
    va_operation_redirect('vektor-import', $result);
});

<?php
/** Shared validation and deterministic content import. */
if (!defined('ABSPATH')) exit;

function va_is_list($value) {
    return is_array($value) && ($value === [] || array_keys($value) === range(0, count($value) - 1));
}
function va_schema_error($message) { return new WP_Error('va_invalid_data', $message); }
function va_validate_gallery($gallery) {
    if (!va_is_list($gallery) || count($gallery) > 3) return va_schema_error('Галерея должна быть массивом из 0–3 фотографий.');
    foreach ($gallery as $image) {
        if (!is_array($image)) return va_schema_error('Каждая фотография должна быть объектом.');
        foreach (['url', 'page', 'author', 'license'] as $key) {
            if (!isset($image[$key]) || !is_string($image[$key]) || trim($image[$key]) === '') return va_schema_error('У фотографии отсутствует строковое поле ' . $key . '.');
        }
        foreach (['url', 'page'] as $key) {
            if (wp_parse_url($image[$key], PHP_URL_SCHEME) !== 'https' || !wp_parse_url($image[$key], PHP_URL_HOST)) return va_schema_error('Фотографии и источники должны иметь полный HTTPS-адрес.');
        }
        if (isset($image['title']) && !is_string($image['title'])) return va_schema_error('Название фотографии должно быть строкой.');
    }
    return true;
}
function va_record_categories($row) {
    return $row['categories'] ?? (isset($row['category']) ? [$row['category']] : []);
}
function va_validate_categories($row) {
    $categories = va_record_categories($row);
    if (!va_is_list($categories)) return va_schema_error('Поле categories должно быть массивом названий рубрик.');
    foreach ($categories as $name) if (!is_string($name) || trim($name) === '') return va_schema_error('Название рубрики должно быть непустой строкой.');
    return true;
}
function va_validate_records($records) {
    if (!va_is_list($records)) return va_schema_error('Набор материалов должен быть JSON-массивом.');
    $seen = [];
    foreach ($records as $row) {
        if (!is_array($row)) return va_schema_error('Каждая запись должна быть объектом.');
        foreach (['type', 'slug', 'title', 'content'] as $key) if (!isset($row[$key]) || !is_string($row[$key])) return va_schema_error('У записи отсутствует строковое поле ' . $key . '.');
        if (!in_array($row['type'], ['post', 'page', 'va_car'], true) || sanitize_title($row['slug']) === '' || trim($row['title']) === '') return va_schema_error('Неверный тип, адрес или название записи.');
        $key = $row['type'] . ':' . sanitize_title($row['slug']);
        if (isset($seen[$key])) return va_schema_error('Повторяется адрес записи ' . $row['slug'] . '.');
        $seen[$key] = true;
        $check = va_validate_categories($row); if (is_wp_error($check)) return $check;
        if (isset($row['date']) && (!is_string($row['date']) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $row['date']))) return va_schema_error('Дата должна иметь формат YYYY-MM-DD HH:MM:SS.');
        if (isset($row['meta']) && !is_array($row['meta'])) return va_schema_error('Метаполя должны быть объектом.');
        foreach (($row['meta'] ?? []) as $field => $value) {
            if (!in_array($field, ['brand','year','km','body','price','va_gallery','_vektor_imported'], true)) return va_schema_error('Неизвестное метаполе ' . $field . '.');
            if ($field === 'va_gallery') { $check = va_validate_gallery($value); if (is_wp_error($check)) return $check; }
            elseif (!is_string($value) && !is_int($value)) return va_schema_error('Метаполе ' . $field . ' должно быть строкой или целым числом.');
            elseif (in_array($field, ['year','km','price'], true) && !preg_match('/^\d+$/D', (string)$value)) return va_schema_error('Поле ' . $field . ' должно быть неотрицательным целым числом.');
        }
    }
    return true;
}
function va_assign_categories($id, $names) {
    if (!$names) return true;
    $ids = [];
    foreach ($names as $name) {
        $name = sanitize_text_field($name);
        $term = term_exists($name, 'category');
        if (!$term) $term = wp_insert_term($name, 'category');
        if (is_wp_error($term)) return $term;
        $ids[] = (int)(is_array($term) ? $term['term_id'] : $term);
    }
    $result = wp_set_post_terms($id, $ids, 'category', false);
    return is_wp_error($result) ? $result : true;
}
function va_import_records($records) {
    $check = va_validate_records($records); if (is_wp_error($check)) return $check;
    $result = ['created'=>0, 'existing'=>0, 'categories_applied'=>0, 'errors'=>[]];
    foreach ($records as $row) {
        $slug = sanitize_title($row['slug']);
        $existing = get_page_by_path($slug, OBJECT, $row['type']);
        if ($existing) { $id = $existing->ID; $result['existing']++; }
        else {
            $post = ['post_type'=>$row['type'], 'post_title'=>sanitize_text_field($row['title']), 'post_name'=>$slug, 'post_content'=>wp_kses_post($row['content']), 'post_date'=>$row['date'] ?? current_time('mysql'), 'post_status'=>'publish', 'comment_status'=>'closed'];
            $id = wp_insert_post(wp_slash($post), true);
            if (is_wp_error($id)) { $result['errors'][] = $slug . ': ' . $id->get_error_message(); continue; }
            update_post_meta($id, '_vektor_imported', '1');
            foreach (($row['meta'] ?? []) as $key => $value) update_post_meta($id, $key, wp_slash($value));
            $result['created']++;
        }
        // Reapplying the canonical categories repairs older imports without duplicating posts.
        $names = va_record_categories($row);
        if ($row['type'] === 'post' && $names) {
            $assigned = va_assign_categories($id, $names);
            if (is_wp_error($assigned)) $result['errors'][] = $slug . ': ' . $assigned->get_error_message();
            else $result['categories_applied']++;
        }
        if ($slug === 'home' && !get_option('page_on_front')) { update_option('show_on_front', 'page'); update_option('page_on_front', $id); }
    }
    return $result;
}
function va_flush_project_cache() {
    if (function_exists('w3tc_flush_all')) w3tc_flush_all();
}
function va_operation_redirect($page, $result) {
    if (is_wp_error($result)) $result = ['errors'=>[$result->get_error_message()]];
    set_transient('va_notice_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS);
    wp_safe_redirect(add_query_arg('va_notice', '1', admin_url('tools.php?page=' . $page)), 303);
    exit;
}
add_action('admin_notices', function () {
    if (!current_user_can('manage_options') || va_value('va_notice') !== '1') return;
    $result = get_transient('va_notice_' . get_current_user_id());
    if (!is_array($result)) return;
    delete_transient('va_notice_' . get_current_user_id());
    $errors = $result['errors'] ?? [];
    echo '<div class="notice ' . ($errors ? 'notice-error' : 'notice-success') . '"><p>';
    echo esc_html($errors ? 'Операция завершена с замечаниями.' : 'Материалы успешно применены.');
    foreach (['created'=>'Создано', 'existing'=>'Уже существовало', 'categories_applied'=>'Назначены рубрики', 'articles_updated'=>'Обновлено страниц и статей', 'cars_updated'=>'Обновлено автомобилей'] as $key=>$label) if (isset($result[$key])) echo ' ' . esc_html($label . ': ' . (int)$result[$key] . '.');
    echo '</p>';
    foreach ($errors as $error) echo '<p>' . esc_html($error) . '</p>';
    echo '</div>';
});

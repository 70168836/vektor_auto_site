<?php
/** Validated, authenticated content updates with explicit operation results. */
if (!defined('ABSPATH')) exit;
function va_validate_repairs($data) {
    if (!is_array($data) || !isset($data['articles'], $data['cars']) || !va_is_list($data['articles']) || !va_is_list($data['cars'])) return va_schema_error('Поля articles и cars должны быть массивами.');
    foreach ($data['articles'] as $row) {
        if (!is_array($row)) return va_schema_error('Материал должен быть объектом.');
        foreach (['slug','content'] as $key) if (!isset($row[$key]) || !is_string($row[$key])) return va_schema_error('У материала отсутствует строковое поле ' . $key . '.');
        if (sanitize_title($row['slug']) === '' || !in_array($row['type'] ?? 'post', ['post','page'], true)) return va_schema_error('Неверный адрес или тип материала.');
        if (isset($row['title']) && !is_string($row['title'])) return va_schema_error('Название материала должно быть строкой.');
        $check = va_validate_categories($row); if (is_wp_error($check)) return $check;
    }
    foreach ($data['cars'] as $row) {
        if (!is_array($row) || !isset($row['title']) || !is_string($row['title']) || trim($row['title']) === '') return va_schema_error('Автомобиль должен иметь строковое название.');
        if (isset($row['body']) && (!is_string($row['body']) || !in_array($row['body'], ['Седан','Кроссовер','Внедорожник','Хэтчбек','Лифтбек'], true))) return va_schema_error('Неверный тип кузова.');
        if (array_key_exists('gallery', $row)) { $check = va_validate_gallery($row['gallery']); if (is_wp_error($check)) return $check; }
    }
    return true;
}
function va_apply_repairs($data) {
    // Validate the entire document before the first database write.
    $check = va_validate_repairs($data); if (is_wp_error($check)) return $check;
    $result = ['articles_updated'=>0, 'cars_updated'=>0, 'errors'=>[]];
    foreach ($data['articles'] as $row) {
        $type = $row['type'] ?? 'post'; $slug = sanitize_title($row['slug']);
        $existing = get_page_by_path($slug, OBJECT, $type);
        $post = ['post_type'=>$type, 'post_name'=>$slug, 'post_content'=>wp_kses_post($row['content'])];
        if ($existing) $post['ID'] = $existing->ID;
        else { $post['post_title'] = sanitize_text_field($row['title'] ?? $slug); $post['post_status']='publish'; $post['comment_status']='closed'; }
        $id = $existing ? wp_update_post(wp_slash($post), true) : wp_insert_post(wp_slash($post), true);
        if (is_wp_error($id)) { $result['errors'][]=$slug . ': ' . $id->get_error_message(); continue; }
        $assigned = va_assign_categories($id, va_record_categories($row));
        if (is_wp_error($assigned)) { $result['errors'][]=$slug . ': ' . $assigned->get_error_message(); continue; }
        update_post_meta($id, '_vektor_imported', '1'); $result['articles_updated']++;
    }
    foreach ($data['cars'] as $row) {
        $cars = get_posts(['post_type'=>'va_car', 'post_status'=>'publish', 'title'=>sanitize_text_field($row['title']), 'numberposts'=>1]);
        if (!$cars) { $result['errors'][]='Не найден автомобиль: ' . $row['title']; continue; }
        $car=$cars[0];
        if (isset($row['body'])) {
            $old=get_post_meta($car->ID, 'body', true); $new=sanitize_text_field($row['body']);
            $saved=wp_update_post(wp_slash(['ID'=>$car->ID, 'post_content'=>str_replace('Кузов: ' . $old, 'Кузов: ' . $new, $car->post_content)]), true);
            if (is_wp_error($saved)) { $result['errors'][]=$row['title'] . ': ' . $saved->get_error_message(); continue; }
            update_post_meta($car->ID, 'body', $new);
        }
        if (array_key_exists('gallery', $row)) {
            $gallery=[];
            foreach ($row['gallery'] as $image) $gallery[]=['url'=>esc_url_raw($image['url'], ['https']), 'page'=>esc_url_raw($image['page'], ['https']), 'author'=>sanitize_text_field($image['author']), 'license'=>sanitize_text_field($image['license']), 'title'=>sanitize_text_field($image['title'] ?? '')];
            update_post_meta($car->ID, 'va_gallery', wp_slash($gallery));
            if (get_post_meta($car->ID, 'va_gallery', true) !== $gallery) { $result['errors'][]='Не удалось сохранить галерею: ' . $row['title']; continue; }
        }
        $result['cars_updated']++;
    }
    va_flush_project_cache(); return $result;
}
add_action('admin_menu', function () {
    add_management_page('Обновление Вектор Авто', 'Обновление Вектор Авто', 'manage_options', 'va-update-content', function () {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Обновление Вектор Авто</h1><p>Выберите repairs.json. Структура всего файла проверяется до изменения материалов. Перед обновлением сохраните резервную копию.</p><form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="va_update_content">';
        wp_nonce_field('va_update_content');
        echo '<input type="file" name="payload" accept="application/json" required>'; submit_button('Применить материалы проекта'); echo '</form></div>';
    });
});
add_action('admin_post_va_update_content', function () {
    if (!current_user_can('manage_options')) wp_die('Недостаточно прав', '', ['response'=>403]);
    check_admin_referer('va_update_content'); $file=$_FILES['payload'] ?? [];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($file['size'] ?? 0) > 4*1024*1024 || !is_uploaded_file($file['tmp_name'] ?? '')) va_operation_redirect('va-update-content', va_schema_error('Файл не загружен или превышает 4 МБ.'));
    $data=json_decode(file_get_contents($file['tmp_name']), true);
    $result=json_last_error() === JSON_ERROR_NONE ? va_apply_repairs($data) : va_schema_error('Некорректный JSON.');
    va_operation_redirect('va-update-content', $result);
});

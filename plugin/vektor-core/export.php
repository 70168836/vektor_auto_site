<?php
if (!defined('ABSPATH')) exit;
function va_export_project() {
    $records=[]; $media=[];
    foreach (get_posts(['post_type'=>['page','post','va_car'], 'posts_per_page'=>-1, 'post_status'=>'publish']) as $post) {
        $row=['type'=>$post->post_type, 'slug'=>$post->post_name, 'title'=>$post->post_title, 'content'=>$post->post_content, 'date'=>$post->post_date, 'meta'=>[], 'categories'=>wp_get_post_categories($post->ID, ['fields'=>'names'])];
        foreach (['brand','year','km','body','price','va_gallery','_vektor_imported'] as $key) { $value=get_post_meta($post->ID, $key, true); if ($value !== '') $row['meta'][$key]=$value; }
        foreach (($row['meta']['va_gallery'] ?? []) as $image) {
            $name=md5($image['url']) . '.jpg'; $path=get_stylesheet_directory() . '/assets/' . $name;
            if (is_file($path)) $media['theme/vektor-auto/assets/' . $name]=base64_encode(file_get_contents($path));
        }
        $records[]=$row;
    }
    $files=[];
    foreach (['header.php','footer.php','index.php','front-page.php','functions.php','style.css'] as $file) $files['theme/vektor-auto/' . $file]=file_get_contents(get_stylesheet_directory() . '/' . $file);
    foreach (glob(__DIR__ . '/*.php') as $path) $files['plugin/vektor-core/' . basename($path)]=file_get_contents($path);
    // Generate the import data from this export, keeping categories and edited content in sync.
    $files['plugin/vektor-core/data.json']=wp_json_encode($records, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    $front=get_post((int)get_option('page_on_front'));
    return ['format'=>'vektor-project-v2', 'date'=>current_time('c'), 'url'=>home_url('/'), 'versions'=>['wordpress'=>get_bloginfo('version'), 'php'=>PHP_VERSION], 'options'=>['blogname'=>get_option('blogname'), 'permalink_structure'=>get_option('permalink_structure'), 'front_page_slug'=>$front ? $front->post_name : '', 'timezone_string'=>get_option('timezone_string')], 'files'=>$files, 'media_encoding'=>'base64', 'media_files'=>$media, 'records'=>$records];
}
add_action('admin_menu', function () {
    add_management_page('Архив проекта', 'Архив проекта', 'manage_options', 'va-export', function () {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Архив проекта</h1><p>Опубликованные материалы, все авторские PHP-модули, тема, используемые фотографии и основные настройки отображения. Пользователи, пароли и конфигурация базы данных не включаются.</p><a class="button button-primary" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=va_export'), 'va_export')) . '">Скачать данные проекта</a></div>';
    });
});
add_action('admin_post_va_export', function () {
    if (!current_user_can('manage_options')) wp_die('Недостаточно прав', '', ['response'=>403]);
    check_admin_referer('va_export'); $data=va_export_project();
    nocache_headers(); header('Content-Type: application/json; charset=utf-8'); header('Content-Disposition: attachment; filename="vektor-project.json"');
    echo wp_json_encode($data, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT); exit;
});

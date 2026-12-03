<?php
/* Plugin Name: Вектор Авто — каталог и импорт
Version: 2.3.0
Requires PHP: 8.0
Description: Учебный каталог, фильтры и безопасный повторный импорт исходных материалов.
*/
if(!defined('ABSPATH')) exit;
add_action('init',function(){register_post_type('va_car',['label'=>'Автомобили','public'=>true,'show_in_rest'=>true,'supports'=>['title','editor','thumbnail','custom-fields'],'rewrite'=>['slug'=>'auto'],'has_archive'=>false]);});
function va_value($key){return isset($_GET[$key]) && is_string($_GET[$key])?sanitize_text_field(wp_unslash($_GET[$key])):'';}
add_shortcode('vektor_catalog',function($atts){
 $a=shortcode_atts(['brand'=>'','limit'=>100],$atts);$brand=$a['brand']?:va_value('va_brand');$max=absint(va_value('va_max'));$meta=[];
 if($brand) $meta[]=['key'=>'brand','value'=>$brand];
 if($max) $meta[]=['key'=>'price','value'=>$max,'compare'=>'<=','type'=>'NUMERIC'];
 $q=new WP_Query(['post_type'=>'va_car','post_status'=>'publish','posts_per_page'=>min(100,max(1,(int)$a['limit'])),'meta_query'=>$meta,'orderby'=>'title','order'=>'ASC']);ob_start();
 ?>
 <form class="filters" method="get" action="<?php echo esc_url(get_permalink()); ?>">
 <?php if(!get_option('permalink_structure')):?><input type="hidden" name="page_id" value="<?php echo absint(get_queried_object_id()); ?>"><?php endif;?>
 <?php if(!$a['brand']):?><label>Марка<select name="va_brand"><option value="">Все марки</option><?php foreach(['Toyota','BMW','Mercedes-Benz','Kia','Hyundai','Skoda','Renault'] as $b):?><option <?php selected($brand,$b); ?> value="<?php echo esc_attr($b); ?>"><?php echo esc_html($b); ?></option><?php endforeach;?></select></label><?php endif;?>
 <label>Цена до, ₽<input type="number" min="0" step="10000" name="va_max" value="<?php echo $max?esc_attr($max):''; ?>" placeholder="Любая"></label><button>Подобрать</button><a href="<?php echo esc_url(get_permalink()); ?>">Сбросить</a></form>
 <p>Найдено: <?php echo absint($q->found_posts); ?></p><div class="grid"><?php while($q->have_posts()):$q->the_post();$id=get_the_ID();?><article class="card"><?php if(has_post_thumbnail())the_post_thumbnail('medium_large');else echo '<div class="empty">Фото будет добавлено</div>'; ?><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><p class="spec"><?php echo esc_html(get_post_meta($id,'year',true).' · '.number_format_i18n((int)get_post_meta($id,'km',true)).' км · '.get_post_meta($id,'body',true)); ?></p><p class="price"><?php echo esc_html(number_format_i18n((int)get_post_meta($id,'price',true))); ?> ₽</p><span class="spec">Учебное предложение</span></article><?php endwhile; ?></div><?php if(!$q->post_count) echo '<p>Под эти условия нет автомобилей. Измените фильтры.</p>';wp_reset_postdata();return ob_get_clean();
});
add_shortcode('vektor_news',function(){ $q=new WP_Query(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>15,'meta_key'=>'_vektor_imported','meta_value'=>'1']);ob_start();?><div class="grid"><?php while($q->have_posts()):$q->the_post();?><article class="card"><p class="eyebrow"><?php echo esc_html(implode(' · ',wp_get_post_categories(get_the_ID(),['fields'=>'names']))); ?></p><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><?php the_excerpt(); ?></article><?php endwhile;?></div><?php wp_reset_postdata();return ob_get_clean();});
require_once __DIR__ . '/data-tools.php';
require_once __DIR__ . '/import.php';
require_once __DIR__ . '/update.php';
require_once __DIR__ . '/export.php';

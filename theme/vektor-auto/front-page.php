<?php get_header(); ?>
<section class="home-showcase" aria-labelledby="home-title">
 <div class="home-intro">
  <p class="eyebrow">Автомобили с пробегом · Москва</p>
  <h1 id="home-title">Автомобиль для ваших планов</h1>
  <p>50 автомобилей в одном каталоге. Сравните фотографии, характеристики и цены — выберите свой вариант.</p>
  <a class="button home-search" href="<?php echo esc_url(va_link('catalog')); ?>">Найти автомобиль <span aria-hidden="true">↗</span></a>
  <p class="home-hint">Поиск по марке, кузову и бюджету</p>
 </div>
 <div class="home-picks">
  <div class="home-section-heading"><h2>Варианты из каталога</h2><span class="spec">Выбор для знакомства</span></div>
  <div class="grid home-car-grid">
  <?php
  $featured_ids=[];
  foreach(['toyota-camry','bmw-320i'] as $slug){$car=get_page_by_path($slug,OBJECT,'va_car');if($car && $car->post_status==='publish')$featured_ids[]=$car->ID;}
  $featured=new WP_Query(['post_type'=>'va_car','post_status'=>'publish','post__in'=>$featured_ids?:[0],'orderby'=>'post__in','posts_per_page'=>2]);
  while($featured->have_posts()):$featured->the_post();$id=get_the_ID();$gallery=get_post_meta($id,'va_gallery',true);$photo=is_array($gallery)?($gallery[0]??null):null;
  ?>
   <article class="card car-card">
    <?php if($photo):$asset='/assets/'.md5($photo['url']).'.jpg';$src=file_exists(get_stylesheet_directory().$asset)?get_stylesheet_directory_uri().$asset:$photo['url']; ?>
     <a href="<?php the_permalink(); ?>"><img src="<?php echo esc_url($src); ?>" width="720" height="480" loading="eager" decoding="async" alt="<?php echo esc_attr(get_the_title().' — иллюстрация модели'); ?>"></a>
    <?php endif; ?>
    <div class="card-body">
     <span class="eyebrow"><?php echo esc_html(get_post_meta($id,'brand',true)); ?></span>
     <h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
     <p class="spec"><?php echo esc_html(get_post_meta($id,'year',true).' · '.number_format_i18n((int)get_post_meta($id,'km',true)).' км'); ?></p>
     <div class="card-bottom"><span class="price"><?php echo number_format_i18n((int)get_post_meta($id,'price',true)); ?> ₽</span><a class="arrow" href="<?php the_permalink(); ?>" aria-label="<?php echo esc_attr('Подробнее об автомобиле '.get_the_title()); ?>">↗</a></div>
    </div>
   </article>
  <?php endwhile;wp_reset_postdata(); ?>
  </div>
  <a class="home-all" href="<?php echo esc_url(va_link('catalog')); ?>">Все 50 автомобилей и фильтры <span aria-hidden="true">→</span></a>
 </div>
</section>
<p class="notice">Учебный автосалон. Автомобили, цены и характеристики — демонстрационные данные. Фотографии иллюстрируют модели. Продажа и приём заявок не осуществляются.</p>
<section aria-labelledby="home-guide-title">
 <div class="home-section-heading home-journal-heading"><h2 id="home-guide-title">Полезно перед покупкой</h2><a href="<?php echo esc_url(va_link('guide')); ?>">Весь журнал →</a></div>
 <div class="grid">
 <?php $news=new WP_Query(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>3,'meta_key'=>'_vektor_imported','meta_value'=>'1']);while($news->have_posts()):$news->the_post(); ?>
  <article class="card"><p class="eyebrow"><?php echo esc_html(implode(' · ',wp_get_post_categories(get_the_ID(),['fields'=>'names']))); ?></p><h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3><?php the_excerpt(); ?></article>
 <?php endwhile;wp_reset_postdata(); ?>
 </div>
</section>
<?php get_footer(); ?>

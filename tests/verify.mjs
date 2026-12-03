import {runCLI} from './node_modules/@wp-playground/cli/index.js';
import fs from 'node:fs/promises';
import path from 'node:path';
const root=path.resolve(process.argv[2] || new URL('..',import.meta.url).pathname);
const output={date:new Date().toISOString(),environment:'WordPress Playground; PHP WASM; SQLite (production uses MySQL)'};
const start=async(base,port)=>runCLI({command:'server',php:'8.4',wp:'7.0.2',port,skipBrowser:true,workers:2,mount:[{hostPath:base+'/plugin/vektor-core',vfsPath:'/wordpress/wp-content/plugins/vektor-core'},{hostPath:base+'/theme/vektor-auto',vfsPath:'/wordpress/wp-content/themes/vektor-auto'}],blueprint:{steps:[{step:'activatePlugin',pluginPath:'vektor-core/vektor-core.php'},{step:'activateTheme',themeFolderName:'vektor-auto'}]}});
async function php(s,code){const r=await s.playground.run({code:"<?php require '/wordpress/wp-load.php'; "+code});if(r.exitCode!==0||r.errors)throw Error(r.errors+' '+r.text);return JSON.parse(r.text);}
const inspect=`$counts=[]; foreach(['page','post','va_car'] as $t)$counts[$t]=(int)wp_count_posts($t)->publish; $cats=[];foreach(get_categories(['hide_empty'=>true]) as $c)$cats[$c->name]=(int)$c->count; $photos=0;$missing=0;foreach(get_posts(['post_type'=>'va_car','numberposts'=>-1]) as $c)foreach(get_post_meta($c->ID,'va_gallery',true) as $i){$photos++;if(!is_file(get_stylesheet_directory().'/assets/'.md5($i['url']).'.jpg'))$missing++;} echo json_encode(['wordpress'=>get_bloginfo('version'),'php'=>PHP_VERSION,'counts'=>$counts,'categories'=>$cats,'photos'=>$photos,'missing_photos'=>$missing]);`;
const s=await start(root,9492);
try{
 await s.playground.writeFile('/tmp/repairs.json',await fs.readFile(root+'/repairs.json'));
 output.first=await php(s,`$records=json_decode(file_get_contents(WP_PLUGIN_DIR.'/vektor-core/data.json'),true); $a=va_import_records($records);$b=va_import_records($records);$r=va_apply_repairs(json_decode(file_get_contents('/tmp/repairs.json'),true)); update_option('permalink_structure','/%year%/%monthnum%/%day%/%postname%/');flush_rewrite_rules(); echo json_encode(['initial'=>$a,'repeat'=>$b,'repairs'=>$r]);`);
 output.initialInspection=await php(s,inspect);
 output.invalid=await php(s,`$before=(int)wp_count_posts('post')->publish;$bad=['articles'=>[['slug'=>'must-not-be-created','title'=>'Bad','content'=>'bad']], 'cars'=>[['title'=>'Toyota Camry','gallery'=>'bad']]];$r=va_apply_repairs($bad);$records=json_decode(file_get_contents(WP_PLUGIN_DIR.'/vektor-core/data.json'),true);$records[0]['meta']=['va_gallery'=>'bad'];$i=va_import_records($records);echo json_encode(['repair_rejected'=>is_wp_error($r),'import_rejected'=>is_wp_error($i),'no_partial_write'=>!get_page_by_path('must-not-be-created',OBJECT,'post'),'post_count_unchanged'=>$before===(int)wp_count_posts('post')->publish]);`);
 output.scenarios=await php(s,`$_GET=[];$all=do_shortcode('[vektor_catalog]');$_GET=['va_brand'=>'BMW','va_max'=>'4000000','va_sort'=>'low'];$filter=do_shortcode('[vektor_catalog]');echo json_encode(['catalog_cards'=>substr_count($all,'class="card car-card"'),'filtered_cards'=>substr_count($filter,'class="card car-card"'),'filter_2450000'=>str_contains(preg_replace('/[^0-9]/','',strip_tags($filter)),'2450000'),'filter_3970000'=>str_contains(preg_replace('/[^0-9]/','',strip_tags($filter)),'3970000')]);`);
 const data=await php(s,"echo wp_json_encode(va_export_project());");
 await fs.writeFile(root+'/research/restore-export.json',JSON.stringify(data,null,2));
 output.export={files:Object.keys(data.files),media_files:Object.keys(data.media_files).length,records:data.records.length};
 const base=path.resolve('roundtrip');await fs.mkdir(base,{recursive:true});
 for(const [file,body]of Object.entries(data.files)){const dest=path.join(base,file);await fs.mkdir(path.dirname(dest),{recursive:true});await fs.writeFile(dest,body);}
 for(const [file,body]of Object.entries(data.media_files)){const dest=path.join(base,file);await fs.mkdir(path.dirname(dest),{recursive:true});await fs.writeFile(dest,Buffer.from(body,'base64'));}
 const urls=await php(s,"echo json_encode(array_map('get_permalink',get_posts(['post_type'=>['page','post','va_car'],'numberposts'=>-1,'meta_key'=>'_vektor_imported','meta_value'=>'1'])));");
 output.routes=[];for(const url of urls){const u=new URL(url);const response=await fetch('http://127.0.0.1:9492'+u.pathname+u.search);const html=await response.text();output.routes.push({path:u.pathname,status:response.status,h1:(html.match(/<h1\b/g)||[]).length,fatal:html.includes('Fatal error')});}
 const home=await fetch('http://127.0.0.1:9492/');const html=await home.text();output.home={status:home.status,cards:(html.match(/class="card car-card"/g)||[]).length,hasSearch:html.includes('Найти автомобиль')};
 const s2=await start(base,9493);try{output.roundtrip=await php(s2,"$r=va_import_records(json_decode(file_get_contents(WP_PLUGIN_DIR.'/vektor-core/data.json'),true));echo json_encode($r);");output.roundtripInspection=await php(s2,inspect);}finally{await s2[Symbol.asyncDispose]();}
}finally{await s[Symbol.asyncDispose]();await fs.writeFile(root+'/research/restore-test.json',JSON.stringify(output,null,2));}
console.log(JSON.stringify(output));

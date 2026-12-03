<?php
declare(strict_types=1);
namespace DCP\Http\Controllers;

use DCP\Core\View;
use DCP\Core\Helpers;
use DCP\Infrastructure\Persistence\CmsRepository;
use DCP\Infrastructure\Persistence\DeviceRepository;

final class PublicController
{
    public function __construct(private CmsRepository $cms, private DeviceRepository $devices) {}
    public function home(): never
    {
        $locale=Helpers::locale();$page=$this->cms->page('/');$suffix=$locale==='ar'?'ar':'en';
        View::render('public/home',['locale'=>$locale,'nav'=>$this->cms->navigation($locale),'settings'=>$this->cms->settings(),'markers'=>$this->devices->publicMapMarkers(),'homePage'=>$page,'heroTitle'=>$page['title_'.$suffix]??($locale==='ar'?'أجهزتك. ذكاؤك. اتصال واحد آمن.':'Your devices. Your AI. One secure connection.'),'heroCopy'=>$page['content_'.$suffix]??($locale==='ar'?'اربط أجهزتك وأدر اتصالاتها من مكان واحد.':'Connect and manage your devices from one place.'),'title'=>'DCP — Device Connectivity Platform','description'=>$page['meta_description_'.$suffix]??'DCP securely connects your devices.'],'layouts/public');
    }
    public function overview(): never
    {
        $locale=Helpers::locale();
        View::render('public/overview',['locale'=>$locale,'nav'=>$this->cms->navigation($locale),'settings'=>$this->cms->settings(),'title'=>$locale==='ar'?'عرض منصة DCP':'DCP Platform Overview','description'=>$locale==='ar'?'عرض تقديمي لمعمارية DCP والهوية والاقتران والأمان والتكاملات.':'A visual presentation of DCP architecture, identity, pairing, security and integrations.'],'layouts/public');
    }
    public function about(): never
    {
        $locale=Helpers::locale();
        View::render('public/about',['locale'=>$locale,'nav'=>$this->cms->navigation($locale),'settings'=>$this->cms->settings(),'title'=>$locale==='ar'?'عن منصة DCP':'About DCP','description'=>$locale==='ar'?'تعرف على معمارية DCP المحلية أولاً ومبادئ الأمان والتحكم.':'Learn about DCP local-first architecture, security and owner-controlled device connectivity.'],'layouts/public');
    }
    public function page(string $slug): never
    {
        $locale=Helpers::locale();if($slug==='docs'){View::render('public/docs',['locale'=>$locale,'nav'=>$this->cms->navigation($locale),'settings'=>$this->cms->settings(),'title'=>'DCP Platform Guide','description'=>'DCP device setup, invitations, security, operations and API help.'],'layouts/public');} $page=$this->cms->page($slug);
        if(!$page){http_response_code(404);View::render('public/not-found',['locale'=>$locale,'title'=>'Page not found'],'layouts/public');}
        $title=$locale==='ar'?$page['title_ar']:$page['title_en'];
        $content=$locale==='ar'?$page['content_ar']:$page['content_en'];
        $description=$locale==='ar'?$page['meta_description_ar']:$page['meta_description_en'];
        View::render('public/page',['locale'=>$locale,'nav'=>$this->cms->navigation($locale),'page'=>$page,'pageTitle'=>$title,'pageContent'=>$content,'description'=>$description,'title'=>$title.' — DCP'],'layouts/public');
    }
}

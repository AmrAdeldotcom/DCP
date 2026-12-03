<?php
declare(strict_types=1);
namespace DCP\Infrastructure\Persistence;

use DCP\Core\Database;

final class CmsRepository
{
    public function __construct(private Database $db) {}
    public function navigation(string $locale): array
    {
        $column = $locale === 'ar' ? 'label_ar' : 'label_en';
        return $this->db->all("SELECT item_key AS item_key,$column AS label,url FROM cloud_site_navigation WHERE nav_key='main' AND is_active=1 AND visibility='public' ORDER BY sort_order,id");
    }
    public function page(string $slug): ?array { return $this->db->one("SELECT * FROM cloud_site_pages WHERE slug=? AND status='published' LIMIT 1", [$slug]); }
    public function pages(): array { return $this->db->all('SELECT id,page_key,slug,title_ar,title_en,status,updated_at FROM cloud_site_pages ORDER BY sort_order,id'); }
    public function updatePage(int $id, array $data, int $actor): bool
    {
        return $this->db->execute('UPDATE cloud_site_pages SET title_ar=?,title_en=?,content_ar=?,content_en=?,meta_description_ar=?,meta_description_en=?,status=?,updated_by=? WHERE id=?', [
            $data['title_ar'],$data['title_en'],$data['content_ar'],$data['content_en'],$data['meta_description_ar'],$data['meta_description_en'],$data['status'],$actor,$id
        ]) === 1;
    }
    public function adminNavigation(): array { return $this->db->all('SELECT * FROM cloud_site_navigation ORDER BY nav_key,sort_order,id'); }
    public function adminSettings(): array { return $this->db->all('SELECT setting_key,setting_value,is_public,updated_at FROM cloud_site_settings ORDER BY setting_key'); }
    public function saveNavigation(int $id,string $ar,string $en,string $url,int $order,bool $active): bool { return $this->db->execute('UPDATE cloud_site_navigation SET label_ar=?,label_en=?,url=?,sort_order=?,is_active=? WHERE id=?',[$ar,$en,$url,$order,(int)$active,$id])===1; }
    public function saveSetting(string $key,string $value,int $actor): bool { if(!in_array($key,['site_name','site_tagline','default_locale','map_public_enabled'],true))return false; return $this->db->execute('UPDATE cloud_site_settings SET setting_value=?,updated_by=? WHERE setting_key=?',[$value,$actor,$key])===1; }
    public function settings(): array
    {
        $rows=$this->db->all('SELECT setting_key,setting_value FROM cloud_site_settings WHERE is_public=1');$out=[];
        foreach($rows as $row)$out[$row['setting_key']]=$row['setting_value'];return $out;
    }
}

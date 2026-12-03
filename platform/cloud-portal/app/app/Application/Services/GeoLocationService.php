<?php
declare(strict_types=1);
namespace DCP\Application\Services;

use DCP\Core\Database;

final class GeoLocationService
{
    public function __construct(private Database $db) {}
    public function refreshIfConsented(string $deviceId, string $ip): void
    {
        $consent=$this->db->one('SELECT map_public,updated_at FROM cloud_device_locations WHERE device_id=?',[$deviceId]);
        if (!$consent || (int)$consent['map_public']!==1) return;
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) return;
        if (!empty($consent['updated_at']) && strtotime((string)$consent['updated_at'])>time()-86400) return;
        if (!function_exists('curl_init')) return;
        $ch=curl_init('https://ipwho.is/'.rawurlencode($ip));
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>3,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        if (!is_string($raw)||$status!==200) return;
        $data=json_decode($raw,true);
        if (!is_array($data)||($data['success']??false)!==true||!is_numeric($data['latitude']??null)||!is_numeric($data['longitude']??null)) return;
        $lat=round((float)$data['latitude'],1);$lon=round((float)$data['longitude'],1);
        if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) return;
        $city=mb_substr(trim((string)($data['city']??'')),0,100);$country=strtoupper(substr((string)($data['country_code']??''),0,2));
        $this->db->execute('UPDATE cloud_device_locations SET latitude=?,longitude=?,city_label=?,country_code=?,provider=?,updated_at=NOW() WHERE device_id=? AND map_public=1',[$lat,$lon,$city,$country,'ipwho.is',$deviceId]);
    }
}

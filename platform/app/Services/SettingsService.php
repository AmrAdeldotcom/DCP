<?php
declare(strict_types=1);
namespace Dcp\Services;
use Dcp\Application\Contracts\SettingsRepository;
final class SettingsService
{
    public function __construct(private SettingsRepository $settings,private array $supportedLocales){}
    public function preferences():array{return ['language'=>$this->settings->get('language','en'),'theme'=>$this->settings->get('theme','light'),'public_base_url'=>$this->settings->get('public_base_url','https://dcp.amradel.com')];}
    public function savePreferences(array $input):void
    {
        $language=(string)($input['language']??'en');if(!in_array($language,$this->supportedLocales,true))throw new \InvalidArgumentException('Unsupported language.');
        $theme=in_array($input['theme']??'light',['light','dark'],true)?(string)$input['theme']:'light';
        $url=trim((string)($input['public_base_url']??$this->settings->get('public_base_url','https://dcp.amradel.com')));if($url==='')$url='https://dcp.amradel.com';
        $parts=parse_url($url);$host=strtolower((string)($parts['host']??''));$local=in_array($host,['127.0.0.1','localhost','::1'],true);
        if(!filter_var($url,FILTER_VALIDATE_URL)||!(($parts['scheme']??'')==='https'||($local&&($parts['scheme']??'')==='http'))||isset($parts['user'])||isset($parts['pass']))throw new \InvalidArgumentException('Device pairing base URL must use HTTPS, except for a loopback development URL.');
        $this->settings->putMany(['language'=>$language,'theme'=>$theme,'public_base_url'=>rtrim($url,'/')]);
    }
}

<?php
declare(strict_types=1);
namespace Dcp\Http\Controllers;
use Dcp\Http\Responses\JsonResponse;
final class SystemController
{
    public function node():never
    {
        $status=\SystemAgentRuntime::nodeStatus();
        (new JsonResponse($status))->send();
    }
}

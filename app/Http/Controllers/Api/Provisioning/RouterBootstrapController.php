<?php

namespace App\Http\Controllers\Api\Provisioning;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\Provisioning\RouterProvisioningService;
use Illuminate\Support\Facades\Log;

class RouterBootstrapController extends Controller
{
    public function bootstrap(Request $request, RouterProvisioningService $service)
    {
        $token = $request->bearerToken() ?: $request->input('token') ?: $request->query('token');
        $uplink = $request->input('uplink') ?: $request->query('uplink', 'ether1');

        if (!$token) {
            return response('Missing token', 400);
        }

        try {
            Log::info('ROUTER_PROVISIONING_STARTED', ['ip' => $request->ip()]);
            
            $script = $service->consumeTokenAndGenerateScript($token, $uplink);
            
            Log::info('ROUTER_CONFIGURATION_APPLIED', ['ip' => $request->ip()]);
            
            return response($script, 200)->header('Content-Type', 'text/plain');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            Log::warning('ROUTER_PROVISIONING_FAILED', ['ip' => $request->ip(), 'msg' => $e->getMessage()]);
            return response($e->getMessage(), $e->getStatusCode());
        } catch (\Throwable $e) {
            Log::warning('ROUTER_PROVISIONING_FAILED', ['ip' => $request->ip(), 'msg' => $e->getMessage()]);
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
            return response($e->getMessage(), $code);
        }
    }
}

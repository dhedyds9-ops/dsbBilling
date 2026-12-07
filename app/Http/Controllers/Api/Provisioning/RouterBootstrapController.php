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
        $options = array_filter([
            'connection_mode' => $request->input('mode') ?: $request->query('mode'),
            'version' => $request->input('version') ?: $request->query('version'),
            'vpn_protocol' => $request->input('vpn_protocol') ?: $request->query('vpn_protocol'),
            'host' => $request->input('host') ?: $request->query('host'),
            'vpn_ip' => $request->input('vpn_ip') ?: $request->query('vpn_ip'),
        ], static fn ($v) => $v !== null && $v !== '');

        if (!$token) {
            return response('Missing token', 400);
        }

        try {
            Log::info('ROUTER_PROVISIONING_STARTED', ['ip' => $request->ip()]);
            
            $script = $service->consumeTokenAndGenerateScript($token, $uplink, $options);
            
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

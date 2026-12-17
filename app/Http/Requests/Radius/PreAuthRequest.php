<?php

namespace App\Http\Requests\Radius;

use Illuminate\Foundation\Http\FormRequest;

class PreAuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'protocol' => ['nullable', 'string'],
            'nas_ip_address' => ['nullable'],
            'nas_name' => ['nullable', 'string', 'max:255'],
            'calling_station_id' => ['nullable', 'string', 'max:64'],
            'called_station_id' => ['nullable', 'string', 'max:128'],
            'framed_ip_address' => ['nullable'],
            'service_type' => ['nullable', 'string', 'max:64'],
            'framed_protocol' => ['nullable', 'string', 'max:64'],
            'nas_port_type' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function normalized(): array
    {
        $data = $this->validated();
        $data['password'] = (string)($data['password'] ?? '');
        $data['protocol'] ??= 'pppoe';
        $data['service_type'] ??= $this->input('Service-Type');
        $data['framed_protocol'] ??= $this->input('Framed-Protocol');
        $data['nas_port_type'] ??= $this->input('NAS-Port-Type');
        $data['nas_ip_address'] = !empty($data['nas_ip_address']) ? (string)$data['nas_ip_address'] : ($this->attributes->get('radius_nas')?->nas_ip_address ?? $this->ip());
        return $data;
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new \Illuminate\Http\Exceptions\HttpResponseException(
            response()->json([
                'ok' => false,
                'error' => 'Validation error',
                'messages' => $validator->errors(),
            ], 422)
        );
    }
}

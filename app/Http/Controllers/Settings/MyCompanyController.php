<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * "Mi empresa": el administrador de la empresa edita sus datos, logo y configuración,
 * y consulta su plan (módulos incluidos, límites y uso). El plan solo lo cambia el superadmin.
 */
class MyCompanyController extends Controller
{
    public function edit()
    {
        $company = $this->company()->load('subscription.plan');
        $subscription = $company->subscription;

        $limits = collect(Plan::LIMITS)->keys()->mapWithKeys(fn ($key) => [$key => [
            'limit' => $company->effectiveLimit($key),
            'used' => $company->usageFor($key),
        ]]);

        return view('settings.my-company', [
            'company' => $company,
            'subscription' => $subscription,
            'features' => $company->effectiveFeatures(),
            'limits' => $limits,
        ]);
    }

    public function update(Request $request)
    {
        $company = $this->company();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'ruc' => ['nullable', 'string', 'max:20', Rule::unique('companies', 'ruc')->ignore($company->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            // Sin comillas ni < > \ para poder usarlo sin riesgo en HTML y JavaScript.
            'currency_symbol' => ['required', 'string', 'max:10', 'regex:/^[^<>"\'`\\\\]+$/'],
            'max_interest_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'name.required' => 'Ingresa el nombre de la empresa.',
            'ruc.unique' => 'Ese NIT / RUC ya está registrado en otra empresa.',
            'email.email' => 'El email no es válido.',
            'logo.image' => 'El logo debe ser una imagen (JPG, PNG o WEBP).',
            'logo.max' => 'El logo no puede pesar más de 2 MB.',
            'currency_symbol.required' => 'Indica el símbolo de la moneda (ej. Bs).',
            'currency_symbol.regex' => 'El símbolo de la moneda no puede tener comillas ni los caracteres < > \\.',
            'max_interest_rate.max' => 'La tasa máxima no puede superar el 100 %.',
        ]);
        unset($data['logo']);
        $data['interest_next_day'] = $request->boolean('interest_next_day');

        // Logo: nuevo archivo, o quitarlo (vuelve el logo de Kredia).
        if ($request->hasFile('logo') || $request->boolean('remove_logo')) {
            if ($company->logo && Storage::disk('public')->exists($company->logo)) {
                Storage::disk('public')->delete($company->logo);
            }
            $data['logo'] = $request->hasFile('logo') ? $request->file('logo')->store('companies/logos', 'public') : null;
        }

        $company->update($data);
        \App\Support\Currency::forget();

        return redirect()->route('my-company.edit', ['tab' => $request->input('tab', 'datos')])
            ->with('success', 'Datos de la empresa guardados.');
    }

    private function company(): Company
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 403, 'Selecciona una empresa.');

        return $company;
    }
}

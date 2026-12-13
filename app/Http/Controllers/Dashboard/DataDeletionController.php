<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\ContactDataDeletion;
use App\Services\WhatsApp\ContactPhoneLookup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class DataDeletionController extends Controller
{
    private const string SESSION_KEY = 'data_deletion_preview';

    public function index(Request $request): Response
    {
        $request->session()->forget(self::SESSION_KEY);

        return response()->view('pages.data-deletion')->header('Cache-Control', 'no-store');
    }

    public function preview(Request $request, ContactPhoneLookup $phones, ContactDataDeletion $deletion): Response|RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);
        $phone = $request->input('phone');

        if (! is_string($phone) || strlen($phone) > 40
            || ! preg_match('/^[1-9]\d{6,14}$/D', ContactPhoneLookup::normalize($phone))) {
            return to_route('data-deletion.index')->withErrors(['phone' => 'Introduce un teléfono válido con prefijo internacional.']);
        }

        $contact = $phones->find($phone);
        if (! $contact) {
            return to_route('data-deletion.index')->withErrors(['phone' => 'No existe ningún contacto con ese teléfono.']);
        }

        $token = Str::random(48);
        $request->session()->put(self::SESSION_KEY, [
            'user' => $request->user()->id,
            'contact' => $contact->id,
            'fingerprint' => $deletion->fingerprint($contact),
            'token' => $token,
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        $contact->loadCount(['conversations', 'messages']);

        return response()->view('pages.data-deletion', compact('contact', 'token', 'phone'))
            ->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, ContactDataDeletion $deletion): RedirectResponse
    {
        $preview = $request->session()->pull(self::SESSION_KEY);

        if (! $preview || $preview['user'] !== $request->user()->id || $preview['expires'] <= now()->timestamp
            || ! is_string($request->input('token')) || ! hash_equals($preview['token'], $request->input('token'))) {
            return to_route('data-deletion.index')->withErrors(['phone' => 'Vuelve a validar el teléfono antes de borrar los datos.']);
        }

        if (! $request->boolean('verified')) {
            return to_route('data-deletion.index')->withErrors(['phone' => 'Debes confirmar la verificación de la solicitud y la conservación de datos.']);
        }

        $report = $deletion->execute($preview['contact'], $preview['fingerprint']);

        return to_route('data-deletion.index')->with('deletion_report', $report);
    }
}

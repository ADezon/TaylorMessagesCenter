<?php

namespace App\Services\WhatsApp;

use App\Models\Contact;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContactPhoneLookup
{
    public static function normalize(string $phone): string
    {
        if (! preg_match('/^\+?[\d ().-]+$/D', $phone)) {
            return $phone;
        }

        return Str::chopStart(str_replace([' ', '(', ')', '.', '-', '+'], '', $phone), '00');
    }

    public function find(string $phone): ?Contact
    {
        $number = self::normalize($phone);
        $variants = [$number, '+'.$number, '00'.$number];
        $query = Contact::query();

        foreach (['phone_number', 'whatsapp_id'] as $column) {
            $query->orWhereIn(DB::raw("replace(replace(replace(replace(replace($column, ' ', ''), '(', ''), ')', ''), '.', ''), '-', '')"), $variants);
        }

        $contacts = $query->limit(2)->get();
        if ($contacts->count() > 1) {
            throw ValidationException::withMessages(['phone' => 'Hay varios contactos con ese número. Revisa las fichas antes de continuar.'])
                ->redirectTo(route('data-deletion.index'));
        }

        return $contacts->first();
    }
}

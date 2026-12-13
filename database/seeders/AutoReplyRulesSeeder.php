<?php

namespace Database\Seeders;

use App\Models\AutoReplyRule;
use Illuminate\Database\Seeder;

class AutoReplyRulesSeeder extends Seeder
{
    public function run(): void
    {
        AutoReplyRule::firstOrCreate(
            ['key' => 'out_of_hours'],
            [
                'enabled' => true,
                'message_body' => 'Nuestro horario comercial es de lunes a viernes de 9:00 a 18:00. Hemos recibido tu mensaje y te responderemos el próximo día laborable.',
                'delay_seconds' => null,
            ],
        );

        AutoReplyRule::firstOrCreate(
            ['key' => 'operators_busy'],
            [
                'enabled' => true,
                'message_body' => 'Todos nuestros operadores están ocupados en este momento. Te atenderemos en cuanto sea posible. Gracias por tu paciencia.',
                'delay_seconds' => 300,
            ],
        );
    }
}

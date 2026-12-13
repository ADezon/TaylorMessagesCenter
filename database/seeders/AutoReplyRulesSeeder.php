<?php

namespace Database\Seeders;

use App\Enums\ConversationLanguage;
use App\Models\AutoReplyRule;
use Illuminate\Database\Seeder;

class AutoReplyRulesSeeder extends Seeder
{
    public function run(): void
    {
        $this->createRule(
            'out_of_hours',
            'Thank you for your message. We are currently closed and will get back to you on the next business day.',
            'Nuestro horario comercial es de lunes a viernes de 9:00 a 18:00. Hemos recibido tu mensaje y te responderemos el próximo día laborable.',
        );
        $this->createRule(
            'operators_busy',
            'All our operators are currently busy. We will assist you as soon as possible. Thank you for your patience.',
            'Todos nuestros operadores están ocupados en este momento. Te atenderemos en cuanto sea posible. Gracias por tu paciencia.',
            300,
        );
    }

    private function createRule(string $key, string $english, string $spanish, ?int $delay = null): void
    {
        $rule = AutoReplyRule::firstOrCreate(
            ['key' => $key],
            ['enabled' => true, 'message_body' => $english, 'delay_seconds' => $delay],
        );

        if ($rule->wasRecentlyCreated) {
            $rule->saveTranslation(ConversationLanguage::Spanish, $spanish);
        }
    }
}

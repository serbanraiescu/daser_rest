<?php

namespace App\Modules\Public\Support;

class AllergenNotice
{
    public static function content(): array
    {
        return [
            'title' => 'INFORMAȚII PRIVIND ALERGENII',
            'greeting' => 'Stimați clienți,',
            'introduction' => 'Conform Regulamentului (UE) nr. 1169/2011, vă informăm că produsele comercializate de unitatea noastră pot conține următorii alergeni:',
            'allergens' => [
                'Cereale care conțin gluten (grâu, secară, orz, ovăz)',
                'Crustacee',
                'Ouă',
                'Pește',
                'Arahide',
                'Soia',
                'Lapte și produse derivate (inclusiv lactoză)',
                'Fructe cu coajă lemnoasă (nuci, migdale, alune, caju, fistic etc.)',
                'Țelină',
                'Muștar',
                'Semințe de susan',
                'Dioxid de sulf și sulfiți',
                'Lupin',
                'Moluște',
            ],
            'guidance' => 'Pentru informații despre alergenii specifici fiecărui preparat, vă rugăm să solicitați detalii personalului nostru înainte de plasarea comenzii.',
            'closing' => 'Alergenii prezenți în fiecare produs sunt evidențiați în lista ingredientelor disponibilă la cerere.',
        ];
    }
}

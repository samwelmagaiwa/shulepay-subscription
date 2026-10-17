<?php

return [
    'categories' => [
        'stationery' => 'Vifaa vya kuandikia na ofisi',
        'food' => 'Chakula na vifaa vya jikoni',
        'construction' => 'Ujenzi na matengenezo',
        'uniforms' => 'Sare na nguo za michezo',
        'books' => 'Vitabu na vifaa vya kujifunzia',
        'fuel_transport' => 'Mafuta na usafiri',
        'utilities' => 'Huduma za umeme, maji na mawasiliano',
        'cleaning_security' => 'Usafi na ulinzi',
        'ict' => 'TEHAMA na vifaa vya kielektroniki',
        'services' => 'Huduma za kitaalamu',
        'other' => 'Nyingine',
    ],

    'bill_expense_description' => 'Ankara ya msambazaji :number — :supplier',
    'grn_stock_note' => 'Imepokelewa kutoka kwa :supplier',
    'grn_void_note' => 'Hati ya kupokea bidhaa imebatilishwa: :reason',
    'deactivated_instead' => 'Msambazaji huyu ana historia, kwa hiyo amesitishwa badala ya kufutwa.',
    'category_hidden_in_use' => 'Kundi hili linatumika, kwa hiyo limefichwa badala ya kufutwa.',
    'category_deleted' => 'Kundi limefutwa.',
    'document_deleted' => 'Hati imefutwa.',

    'doc_types' => [
        'tin_certificate' => 'cheti cha TIN',
        'business_licence' => 'leseni ya biashara',
        'tax_clearance' => 'hati ya kodi (tax clearance)',
        'contract' => 'mkataba',
        'insurance' => 'bima',
        'other' => 'hati',
    ],

    'notify' => [
        'bill_pending' => 'Ankara ya msambazaji inasubiri idhini yako',
        'bill_pending_body' => ':supplier — ankara :number, TZS :amount.',
        'payment_pending' => 'Malipo ya msambazaji yanasubiri idhini yako',
        'payment_pending_body' => ':supplier — TZS :amount inazidi kikomo cha idhini.',
        'doc_expired' => ':supplier: :doc imeisha muda',
        'doc_expiring' => ':supplier: :doc inaisha baada ya siku :days',
        'doc_body' => ':doc ya :supplier ni halali hadi :date. Omba nakala mpya na uirekodi.',
    ],

    'err' => [
        'supplier_not_active' => 'Msambazaji huyu hayuko hai. Mwezeshe kabla ya kurekodi ankara mpya.',
        'bill_locked' => 'Ni ankara inayosubiri idhini, au iliyokataliwa, pekee inayoweza kuhaririwa.',
        'bill_not_pending' => 'Ankara hii haisubiri idhini.',
        'bill_has_payments' => 'Ankara hii tayari ina malipo. Batilisha malipo hayo kwanza.',
        'wht_too_large' => 'Kodi iliyozuiwa haiwezi kuzidi malipo.',
        'payment_not_pending' => 'Malipo haya hayasubiri idhini.',
        'payment_not_voidable' => 'Ni malipo yaliyoidhinishwa pekee yanayoweza kubatilishwa.',
        'allocation_stale' => 'Ankara :bill haiwezi tena kupokea kiasi hiki. Kataa malipo haya kisha yarekodi upya.',
        'allocation_exceeds_payment' => 'Kiasi kilichogawanywa kwenye ankara kinazidi malipo.',
        'allocation_invalid' => 'Ankara moja iliyochaguliwa haiko wazi, au kiasi kinazidi salio lake.',
        'grn_consumable_only' => 'Ni bidhaa za matumizi pekee zinazoweza kupokelewa. Mali za kudumu hurekodiwa kama mali.',
        'grn_already_void' => 'Hati hii ya kupokea bidhaa tayari imebatilishwa.',
        'grn_stock_used' => 'Haiwezi kubatilishwa: sehemu ya hisa ya ":item" imeshatolewa.',
        'possible_duplicate' => 'Msambazaji mwenye jina, simu au TIN hiyo tayari yupo.',
        'merge_same' => 'Chagua msambazaji mwingine wa kuunganisha.',
        'bill_number_taken' => 'Msambazaji huyu tayari ana ankara yenye nambari hiyo.',
    ],
];

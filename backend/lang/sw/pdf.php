<?php

/*
 * Printed documents: receipts, fee statements and bulk statement printouts.
 * Keep the keys identical in lang/en/pdf.php.
 */
return [
    'common' => [
        'tel' => 'Tel',
        'student' => 'Mwanafunzi',
        'admission_no' => 'Namba ya Usajili',
        'class' => 'Darasa',
        'school' => 'Shule',
        'guardian' => 'Mzazi / Mlezi',
        'academic_year' => 'Mwaka wa Masomo',
        'year' => 'Mwaka',
        'invoice' => 'Ankara',
        'term' => 'Muhula',
        'total' => 'Jumla',
        'paid' => 'Imelipwa',
        'balance' => 'Salio',
        'status' => 'Hali',
        'date' => 'Tarehe',
        'balance_caps' => 'SALIO',
        'total_paid' => 'Jumla Iliyolipwa',
        'issued' => 'Imetolewa',
    ],

    'status' => [
        'paid' => 'Amelipa',
        'partial' => 'Amelipa Kiasi',
        'unpaid' => 'Hajalipa',
        'paid_caps' => 'IMELIPWA',
        'partial_caps' => 'SEHEMU',
        'unpaid_caps' => 'HAIJALIPWA',
    ],

    'receipt' => [
        'title' => 'Risiti ya Malipo',
        'receipt_no' => 'NAMBA YA RISITI',
        'date' => 'TAREHE',
        'payment_date' => 'Tarehe ya Malipo',
        'payment_method' => 'Njia ya Malipo',
        'reference' => 'Kumbukumbu',
        'description' => 'Maelezo',
        'amount' => 'Kiasi',
        'other_items' => 'Vipengele vingine (:count)',
        'amount_paid' => 'KIASI KILICHOLIPWA',
        'invoice_total' => 'Jumla ya Ankara',
        'fully_paid' => '✓ ANKARA IMELIPWA YOTE',
        'received_by' => 'Imepokelewa na',
        'thanks' => 'Asante kwa malipo yako. Hati hii ni ushahidi wa malipo.',
        'filename' => 'Risiti',
    ],

    'statement' => [
        'title' => 'Taarifa ya Ada',
        'no_invoices' => 'Hakuna ankara kwa mwanafunzi huyu.',
        'total_fees' => 'Jumla ya Ada',
        'all_paid' => '✓ ADA YOTE IMELIPWA',
        'footer' => 'Hati hii imetolewa na mfumo na ni sahihi bila saini.',
        'filename' => 'Taarifa',
        'filename_full' => 'Taarifa-ya-Ada',
        'failed' => 'Imeshindwa kutengeneza taarifa ya ada.',
    ],

    'consolidated' => [
        'title' => 'Taarifa ya Malipo Yote (Ankara Zote)',
        'statement_no' => 'TAARIFA NA.',
        'date' => 'TAREHE',
        'invoice' => 'Ankara',
        'paid' => 'Alicholipa',
        'balance' => 'Salio',
        'earlier_invoices' => 'Ankara za awali (:count)',
        'invoice_prefix' => 'Ankara',
        'no_invoices' => 'Hakuna ankara.',
        'total_all_invoices' => 'Jumla ya Ankara Zote',
        'total_balance' => 'SALIO LA JUMLA (MADENI YOTE)',
        'all_paid' => '✓ ANKARA ZOTE ZIMELIPWA',
        'footer' => 'Taarifa hii inaonyesha ankara zote za mwanafunzi huyu na malipo yaliyofanyika.',
        'no_students' => 'Hakuna wanafunzi wanaolingana na kigezo hiki.',
        'too_many_students' => 'Wanafunzi ni wengi mno kuchapisha kwa mara moja (kikomo ni :max) — punguza kigezo la kuchuja.',
        'invoices_filename' => 'Ankara',
    ],
];

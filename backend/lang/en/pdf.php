<?php

/*
 * Printed documents: receipts, fee statements and bulk statement printouts.
 * Keep the keys identical in lang/sw/pdf.php — the Swahili strings there are the
 * wording the templates printed before the language switch existed.
 */
return [
    'common' => [
        'tel' => 'Tel',
        'student' => 'Student',
        'admission_no' => 'Admission No.',
        'class' => 'Class',
        'school' => 'School',
        'guardian' => 'Parent / Guardian',
        'academic_year' => 'Academic Year',
        'year' => 'Year',
        'invoice' => 'Invoice',
        'term' => 'Term',
        'total' => 'Total',
        'paid' => 'Paid',
        'balance' => 'Balance',
        'status' => 'Status',
        'date' => 'Date',
        'balance_caps' => 'BALANCE',
        'total_paid' => 'Total Paid',
        'issued' => 'Issued',
    ],

    'status' => [
        'paid' => 'Paid',
        'partial' => 'Partially Paid',
        'unpaid' => 'Unpaid',
        'paid_caps' => 'PAID',
        'partial_caps' => 'PARTIAL',
        'unpaid_caps' => 'UNPAID',
    ],

    'receipt' => [
        'title' => 'Payment Receipt',
        'receipt_no' => 'RECEIPT NO.',
        'date' => 'DATE',
        'payment_date' => 'Payment Date',
        'payment_method' => 'Payment Method',
        'reference' => 'Reference',
        'description' => 'Description',
        'amount' => 'Amount',
        'other_items' => 'Other items (:count)',
        'amount_paid' => 'AMOUNT PAID',
        'invoice_total' => 'Invoice Total',
        'fully_paid' => '✓ INVOICE FULLY PAID',
        'received_by' => 'Received by',
        'thanks' => 'Thank you for your payment. This document is proof of payment.',
        'filename' => 'Receipt',
    ],

    'statement' => [
        'title' => 'Fee Statement',
        'no_invoices' => 'No invoices for this student.',
        'total_fees' => 'Total Fees',
        'all_paid' => '✓ ALL FEES PAID',
        'footer' => 'This document is system-generated and valid without a signature.',
        'filename' => 'Statement',
        'filename_full' => 'Fee-Statement',
        'failed' => 'Could not generate the fee statement.',
    ],

    'consolidated' => [
        'title' => 'Statement of All Payments (All Invoices)',
        'statement_no' => 'STATEMENT NO.',
        'date' => 'DATE',
        'invoice' => 'Invoice',
        'paid' => 'Paid',
        'balance' => 'Balance',
        'earlier_invoices' => 'Earlier invoices (:count)',
        'invoice_prefix' => 'Invoice',
        'no_invoices' => 'No invoices.',
        'total_all_invoices' => 'Total of All Invoices',
        'total_balance' => 'TOTAL BALANCE (ALL OUTSTANDING)',
        'all_paid' => '✓ ALL INVOICES PAID',
        'footer' => "This statement shows all of this student's invoices and the payments made.",
        'no_students' => 'No students match this filter.',
        'too_many_students' => 'Too many students to print at once (the limit is :max) — narrow the filter.',
        'invoices_filename' => 'Invoices',
    ],
];

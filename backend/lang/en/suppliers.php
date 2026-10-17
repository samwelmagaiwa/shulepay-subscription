<?php

return [
    'categories' => [
        'stationery' => 'Stationery & office supplies',
        'food' => 'Food & kitchen supplies',
        'construction' => 'Construction & repairs',
        'uniforms' => 'Uniforms & sportswear',
        'books' => 'Books & learning materials',
        'fuel_transport' => 'Fuel & transport',
        'utilities' => 'Utilities',
        'cleaning_security' => 'Cleaning & security',
        'ict' => 'ICT & electronics',
        'services' => 'Professional services',
        'other' => 'Other',
    ],

    'bill_expense_description' => 'Supplier bill :number — :supplier',
    'grn_stock_note' => 'Received from :supplier',
    'grn_void_note' => 'Goods receipt voided: :reason',
    'deactivated_instead' => 'This supplier has history, so it was deactivated instead of deleted.',
    'category_hidden_in_use' => 'This category is in use, so it was hidden instead of deleted.',
    'category_deleted' => 'Category deleted.',
    'document_deleted' => 'Document deleted.',

    'doc_types' => [
        'tin_certificate' => 'TIN certificate',
        'business_licence' => 'business licence',
        'tax_clearance' => 'tax clearance',
        'contract' => 'contract',
        'insurance' => 'insurance',
        'other' => 'document',
    ],

    'notify' => [
        'bill_pending' => 'Supplier bill awaiting your approval',
        'bill_pending_body' => ':supplier — bill :number, TZS :amount.',
        'payment_pending' => 'Supplier payment awaiting your approval',
        'payment_pending_body' => ':supplier — TZS :amount is above the approval limit.',
        'doc_expired' => ':supplier: :doc has expired',
        'doc_expiring' => ':supplier: :doc expires in :days day(s)',
        'doc_body' => 'The :doc of :supplier is valid until :date. Ask for a renewed copy and record it.',
    ],

    'err' => [
        'supplier_not_active' => 'This supplier is not active. Activate it before recording new bills.',
        'bill_locked' => 'Only a bill that is waiting for approval, or was rejected, can be edited.',
        'bill_not_pending' => 'This bill is not waiting for approval.',
        'bill_has_payments' => 'This bill already has payments against it. Void those payments first.',
        'wht_too_large' => 'The tax withheld cannot be more than the payment.',
        'payment_not_pending' => 'This payment is not waiting for approval.',
        'payment_not_voidable' => 'Only an approved payment can be voided.',
        'allocation_stale' => 'Bill :bill can no longer take this amount. Reject this payment and record it again.',
        'allocation_exceeds_payment' => 'The amounts shared across bills are more than the payment.',
        'allocation_invalid' => 'One of the chosen bills is not open, or the amount is more than its balance.',
        'grn_consumable_only' => 'Only consumable stock items can be received. Fixed assets are recorded as assets.',
        'grn_already_void' => 'This goods receipt is already void.',
        'grn_stock_used' => 'Cannot void: part of the stock of ":item" has already been issued.',
        'possible_duplicate' => 'A supplier with the same name, phone or TIN already exists.',
        'merge_same' => 'Choose a different supplier to merge.',
        'bill_number_taken' => 'This supplier already has a bill with that number.',
    ],
];

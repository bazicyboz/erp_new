<?php

namespace App\Http\Controllers\Sales;

/** Credit notes are made from an invoice (InvoiceController::credit); this lists and shows them. */
class CreditNoteController extends DocumentController
{
    protected string $type = 'credit_note';

    protected string $routes = 'sales.credit-notes';
}

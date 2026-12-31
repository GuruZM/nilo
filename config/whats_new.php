<?php

use App\Services\SystemUpdate;

return [

    /*
    |--------------------------------------------------------------------------
    | What's new
    |--------------------------------------------------------------------------
    |
    | What each Nilo release changed, told once to every user in a dialog
    | after they sign in. Someone who missed several sees them together, the
    | newest first. People who join later are not shown what came before them.
    |
    | To tell users about a release, add an entry at the end under the next
    | number and ship it with that release. Write for a business owner: what
    | is different for them, in two or three short points. Never reuse or
    | reorder a number, because the highest one a user has seen is what is
    | remembered about them. Old entries can be deleted once they no longer
    | matter, as long as the newest one stays.
    |
    |   2 => [
    |       'date' => '2027-01-15',
    |       'title' => 'Send a quotation by email',
    |       'points' => [
    |           'Open a quotation and press Send. Your client gets it as a PDF.',
    |       ],
    |   ],
    |
    | An update that also needs something from the user belongs in
    | App\Services\SystemUpdate, which returns at each sign-in until it is
    | done. Give its entry here a 'told_by' with that update's key, so nobody
    | is told the same thing twice.
    |
    */

    1 => [
        'date' => '2026-12-31',
        'title' => 'Tax is now set once for each company',
        'points' => [
            'Choose TOT, VAT or None for a company, and its new invoices and quotations follow it. VAT companies set their rate there too.',
            'You can change it under Companies. Saved documents stay as they are.',
            'Every new quotation now needs a "Valid until" date.',
        ],
        'told_by' => SystemUpdate::KEY,
    ],

];

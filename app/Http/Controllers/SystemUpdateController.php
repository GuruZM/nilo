<?php

namespace App\Http\Controllers;

use App\Services\SystemUpdate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SystemUpdateController extends Controller
{
    /**
     * Close the dialog, going on to what it asks for when its main button
     * was the one pressed.
     */
    public function __invoke(Request $request, SystemUpdate $update): RedirectResponse
    {
        $update->close($request, $request->integer('through'));

        return $request->boolean('act') ? redirect(SystemUpdate::ACTION_HREF) : back();
    }
}

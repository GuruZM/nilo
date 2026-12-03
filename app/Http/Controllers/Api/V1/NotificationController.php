<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Services\NotificationFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The live alerts behind the phone's bell: the same feed as the web top bar,
 * for the company the phone is acting for. Each item carries a `target` the
 * app can route to, since `href` is a web path.
 */
class NotificationController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request, NotificationFeed $feed): JsonResponse
    {
        return response()->json($feed->for($request->user(), $this->companyId($request)));
    }
}

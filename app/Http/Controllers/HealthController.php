<?php

namespace App\Http\Controllers;

use App\Services\CrmHealthService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HealthController extends Controller
{
    public function index(Request $request, CrmHealthService $health): View
    {
        return view('health.index', $health->report($request->user()));
    }
}

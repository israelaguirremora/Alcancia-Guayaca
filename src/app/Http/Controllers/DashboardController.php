<?php

namespace App\Http\Controllers;

use App\Queries\DashboardQuery;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(DashboardQuery $query): Response
    {
        return Inertia::render('dashboard', $query->data());
    }
}

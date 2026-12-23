<?php

namespace App\Http\Controllers;

/**
 * Documentation utilisateur intégrée, consultable par tout utilisateur connecté.
 */
class GuideController extends Controller
{
    public function index()
    {
        return view('guide.index');
    }
}

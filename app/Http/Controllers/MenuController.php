<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;

class MenuController extends Controller
{
    public function index()
    {
        return view('menu.index', [
            'categories' => Category::withCount('products')->get(),
            'products'   => Product::with('category')->latest()->get(),
            'currentCategory' => null
        ]);
    }

    public function filter($id)
    {
        return view('menu.index', [
            'categories' => Category::withCount('products')->get(),
            'products'   => Product::where('category_id', $id)->get(),
            'currentCategory' => $id
        ]);
    }
}

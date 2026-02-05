<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Order;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', [
            // STATS
            'totalCategories' => Category::count(),
            'totalProducts'   => Product::count(),
            'todayOrders'     => 0,

            // LISTES
            'categories' => Category::withCount('products')->latest()->get(),
            'products'   => Product::with('category')->latest()->get(),
        ]);
    }
}

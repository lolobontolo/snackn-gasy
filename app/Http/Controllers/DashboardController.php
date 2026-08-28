<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;

class DashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard', [
            // STATS
            'totalCategories' => Category::count(),
            'totalProducts' => Product::count(),
            'todayOrders' => Order::whereDate('created_at', today())->count(),

            // LISTES
            'categories' => Category::withCount('products')->latest()->get(),
            'products' => Product::with('category')->latest()->get(),
        ]);
    }
}

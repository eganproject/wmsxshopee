<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Support\Inventory\StockCard;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockCardController extends Controller
{
    /** Kartu stok satu varian: saldo awal, setiap mutasi dan saldo berjalan (App\Support\Inventory\StockCard). */
    public function index(Request $request): View
    {
        $card = new StockCard($request);

        return view('inventory.stock-card.index', [
            'variant' => $card->variant,
            'warehouses' => $card->warehouses(),
            'locations' => $card->locations(),
            'from' => $card->from,
            'to' => $card->to,
            'opening' => $card->opening,
            'carried' => $card->carried,
            'rows' => $card->rows,
            'totalIn' => $card->totalIn,
            'totalOut' => $card->totalOut,
        ]);
    }
}

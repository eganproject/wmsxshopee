<?php

namespace App\Http\Controllers;

use App\Support\Reports\BalanceReport;
use App\Support\Reports\CartonsReport;
use App\Support\Reports\LostItemsReport;
use App\Support\Reports\MinStockReport;
use App\Support\Reports\MovementsReport;
use App\Support\Reports\MovingReport;
use App\Support\Reports\ReceivingQueueReport;
use App\Support\Reports\ReorderReport;
use App\Support\Reports\Report;
use App\Support\Reports\RequestFulfillmentReport;
use App\Support\Reports\ReworkReport;
use App\Support\Reports\RunoutReport;
use App\Support\Reports\StockLocationsReport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan stok (Blade). Query, ringkasan dan ekspor ada di App\Support\Reports\*
 * supaya sama dengan API untuk frontend Next.js; setiap laporan bisa diekspor
 * ke Excel lewat ?export=xlsx.
 */
class ReportController extends Controller
{
    public function stockLocations(Request $request): View|BinaryFileResponse
    {
        return $this->render(new StockLocationsReport($request));
    }

    public function minStock(Request $request): View|BinaryFileResponse
    {
        return $this->render(new MinStockReport($request));
    }

    public function reorder(Request $request): View|BinaryFileResponse
    {
        return $this->render(new ReorderReport($request));
    }

    public function movements(Request $request): View|BinaryFileResponse
    {
        return $this->render(new MovementsReport($request));
    }

    public function runout(Request $request): View|BinaryFileResponse
    {
        return $this->render(new RunoutReport($request));
    }

    public function balance(Request $request): View|BinaryFileResponse
    {
        return $this->render(new BalanceReport($request));
    }

    public function moving(Request $request): View|BinaryFileResponse
    {
        return $this->render(new MovingReport($request));
    }

    public function lostItems(Request $request): View|BinaryFileResponse
    {
        return $this->render(new LostItemsReport($request));
    }

    public function requestFulfillment(Request $request): View|BinaryFileResponse
    {
        return $this->render(new RequestFulfillmentReport($request));
    }

    public function receivingQueue(Request $request): View|BinaryFileResponse
    {
        return $this->render(new ReceivingQueueReport($request));
    }

    public function cartons(Request $request): View|BinaryFileResponse
    {
        return $this->render(new CartonsReport($request));
    }

    public function rework(Request $request): View|BinaryFileResponse
    {
        return $this->render(new ReworkReport($request));
    }

    private function render(Report $report): View|BinaryFileResponse
    {
        return $report->wantsExport() ? $report->export() : view($report->viewName(), $report->viewData());
    }
}

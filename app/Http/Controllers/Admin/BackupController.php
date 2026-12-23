<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\Backups;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function __construct(private Backups $backups) {}

    public function index(): View
    {
        return view('admin.backups.index', $this->backups->viewData());
    }

    public function store(): RedirectResponse
    {
        [$type, $message] = $this->backups->store();

        return back()->with($type, $message);
    }

    public function download(string $name): BinaryFileResponse
    {
        return response()->download($this->backups->pathOr404($name));
    }

    public function destroy(string $name): RedirectResponse
    {
        [$type, $message] = $this->backups->destroy($name);

        return back()->with($type, $message);
    }
}

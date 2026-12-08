<?php

namespace App\Http\Controllers;

use App\Models\JobCosting;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

class JobCostingPrintController extends Controller
{
    public function show(JobCosting $record): Response
    {
        abort_unless(auth()->user()?->can('view', $record) === true, 403);

        $record->load(['user', 'items' => fn ($query) => $query->orderBy('id')]);

        return Pdf::loadView('prints.job-costing', ['record' => $record])
            ->stream('job-costing-'.$record->nomor.'.pdf');
    }
}

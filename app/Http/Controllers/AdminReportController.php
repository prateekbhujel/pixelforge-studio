<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AdminReportFilterRequest;
use App\Services\AdminReportService;
use Inertia\Inertia;
use Inertia\Response;

final class AdminReportController
{
    public function index(
        AdminReportFilterRequest $request,
        AdminReportService $reportService,
    ): Response {
        $report = $reportService->build(
            startDate: $request->startDate(),
            endDate: $request->endDate(),
            reconcile: $request->shouldReconcile(),
        );

        return Inertia::render('Admin/Reports', [
            'report' => $report,
        ]);
    }
}

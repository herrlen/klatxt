<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreReportRequest;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /**
     * Eine Meldung einreichen (Art. 16 DSA).
     *
     * Ohne Konto moeglich: das Meldeverfahren steht jedem offen, auch
     * jemandem, der hier nichts geschrieben hat. Die Grenze haengt deshalb
     * an der IP und ist bewusst niedrig - dieser Endpunkt ist der einzige,
     * ueber den eine nicht angemeldete Person Text bei uns ablegen kann.
     */
    public function store(StoreReportRequest $request): JsonResponse
    {
        $report = $this->reports->submit(
            $request->reportable(),
            $request->string('category')->value(),
            $request->string('reason')->value(),
            $request->user(),
            $request->input('email'),
            'api',
        );

        return response()->json([
            'data' => [
                /*
                 * Das Aktenzeichen. Es ist die einzige Angabe, mit der die
                 * meldende Person auf ihren Vorgang verweisen kann - und
                 * das Gegenstueck zum Bearbeitungsstatus, den A11
                 * verlangt.
                 */
                'reference' => $report->reference,
                'status' => $report->status,
                'submitted_at' => $report->created_at?->toAtomString(),
            ],
        ], 201);
    }
}

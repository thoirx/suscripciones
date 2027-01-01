<?php

/* Nota de aprendizaje. Presenta un resumen agregado y exige confirmación por el formulario antes de solicitar una reserva. */

namespace App\Http\Controllers;

use App\Enums\Operation;
use App\Services\OperationsOverview;
use App\Services\ScheduledOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/** Separa la vista de operaciones de la confirmación de un trabajo cerrado para la cola. */
final class OperationsController extends Controller
{
    public function index(Request $request, OperationsOverview $overview): Response
    {
        return response()->view('admin.operations', $overview->read($request->user()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function requestJob(Request $request, Operation $operation, ScheduledOperations $operations): RedirectResponse
    {
        $data = Validator::make($request->request->all(), [
            'confirm'=>['required','accepted'],
            'slot'=>['required','integer','min:0'],
        ])->validate();
        $result = $operations->request($operation, (int) $data['slot'], $request->user());

        return to_route('admin.operations.index')->with('operation_status', $result);
    }
}

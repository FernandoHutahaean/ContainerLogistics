<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Http\Requests\AssignTripRequest;
use App\Models\DeliveryOrderItem;
use App\Services\AssignmentService;
use App\Services\TripPresenter;
use App\Support\ApiException;
use App\Support\Idempotency;
use Illuminate\Support\Str;

class AssignmentController extends Controller
{
    public function store(AssignTripRequest $request, DeliveryOrderItem $item, AssignmentService $service, TripPresenter $presenter, Idempotency $idempotency)
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key)) {
            throw new ApiException('Header Idempotency-Key wajib berupa UUID.', 'IDEMPOTENCY_KEY_REQUIRED', 422);
        }
        $input = $request->validated();
        if (! isset($input['container_id'])) {
            $input['container_id'] = Container::where('number', strtoupper(trim($input['container_number'])))->value('id');
        }
        unset($input['container_number']);
        [$status, $body] = $idempotency->run($request->user(), 'assignment.create.'.$item->id, $key, $input, function () use ($request, $item, $service, $presenter, $input) {
            $trip = $service->assign($request->user(), $item->id, $input);
            return [201, ['data' => $presenter->make($trip)]];
        });

        return response()->json($body, $status);
    }
}

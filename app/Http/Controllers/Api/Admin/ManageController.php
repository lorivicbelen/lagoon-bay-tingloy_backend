<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Room;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rooms, activities and settings management. */
class ManageController extends Controller
{
    public function rooms(): JsonResponse
    {
        return response()->json(Room::orderBy('sort_order')->orderBy('id')->get());
    }

    public function updateRoom(Request $request, Room $room): JsonResponse
    {
        $room->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'max_pax' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],
            'has_private_cr' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]));

        return response()->json($room);
    }

    public function activities(): JsonResponse
    {
        return response()->json(Activity::orderBy('sort_order')->orderBy('id')->get());
    }

    public function storeActivity(Request $request): JsonResponse
    {
        return response()->json(Activity::create($request->validate($this->activityRules(true))), 201);
    }

    public function updateActivity(Request $request, Activity $activity): JsonResponse
    {
        $activity->update($request->validate($this->activityRules(false)));

        return response()->json($activity);
    }

    public function settings(): JsonResponse
    {
        return response()->json(Setting::all_values());
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'base_pax' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'base_rate_fan' => ['sometimes', 'integer', 'min:0'],
            'base_rate_aircon' => ['sometimes', 'integer', 'min:0'],
            'per_pax_fan' => ['sometimes', 'integer', 'min:0'],
            'per_pax_aircon' => ['sometimes', 'integer', 'min:0'],
            'downpayment_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'check_in_time' => ['sometimes', 'date_format:H:i'],
            'check_out_time' => ['sometimes', 'date_format:H:i'],
            'gcash_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'gcash_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'facebook_url' => ['sometimes', 'nullable', 'url', 'max:255'],
            'house_rules' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ]);

        Setting::setMany(array_map(fn ($v) => $v === null ? '' : (string) $v, $data));

        return response()->json(Setting::all_values());
    }

    private function activityRules(bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'price_per_pax' => [$req, 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}

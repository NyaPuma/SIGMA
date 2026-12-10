<?php

namespace App\Actions;

use App\DTOs\StoreEquipmentData;
use App\Models\Equipment;
use Illuminate\Support\Facades\DB;

final readonly class CreateEquipmentAction
{
    public function execute(StoreEquipmentData $data): Equipment
    {
        return DB::connection('assets')->transaction(function () use ($data) {
            $equipment = Equipment::create([
                'name' => trim($data->name),
                'serial' => strtoupper(trim($data->serial)),
                'room_id' => $data->roomId,
                'category_id' => $data->categoryId,
                'active' => $data->active,
                'asset_tag' => $data->assetTag !== null ? trim($data->assetTag) : null,
                'brand' => $data->brand !== null ? trim($data->brand) : null,
                'model' => $data->model !== null ? trim($data->model) : null,
                'manufacturer' => $data->manufacturer !== null ? trim($data->manufacturer) : null,
                'purchase_date' => $data->purchaseDate,
                'warranty_until' => $data->warrantyUntil,
                'status' => trim($data->status),
                'notes' => $data->notes !== null ? trim($data->notes) : null,
            ]);

            return $equipment->load(['room', 'category']);
        });
    }
}

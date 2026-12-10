<?php

namespace Tests\Unit\Models;

use App\Models\Audit;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Models\ExchangeRate;
use App\Models\MaintenancePlan;
use App\Models\Notification;
use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Room;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\TaxRate;
use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Models\TicketWorkflowHistory;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\UserProfile;
use Tests\TestCase;

class ModuleConnectionTest extends TestCase
{
    public function test_every_model_declares_its_module_connection(): void
    {
        $expected = [
            User::class => 'core',
            UserProfile::class => 'core',
            UserPreference::class => 'core',
            Equipment::class => 'assets',
            EquipmentCategory::class => 'assets',
            Room::class => 'assets',
            Ticket::class => 'maintenance',
            TicketStatus::class => 'maintenance',
            TicketType::class => 'maintenance',
            TicketComment::class => 'maintenance',
            TicketAttachment::class => 'maintenance',
            TicketWorkflowHistory::class => 'maintenance',
            MaintenancePlan::class => 'maintenance',
            Part::class => 'inventory',
            PartCategory::class => 'inventory',
            Supplier::class => 'inventory',
            StockMovement::class => 'inventory',
            TaxRate::class => 'inventory',
            Notification::class => 'platform',
            Audit::class => 'platform',
            ExchangeRate::class => 'platform',
            SystemSetting::class => 'platform',
        ];

        foreach ($expected as $model => $connection) {
            $this->assertSame($connection, (new $model)->getConnectionName(), $model);
        }
    }
}

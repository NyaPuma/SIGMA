<?php

declare(strict_types=1);

namespace Database\Seeders\Data;

/**
 * Domain data reused by the operational seeders.
 *
 * All information is fictional but keeps the register and the technical
 * vocabulary of the industrial maintenance domain in English.
 * It contains no lorem ipsum and no meaningless random values.
 */
final class OperationalData
{
    /**
     * Realistic plant rooms (building and floor).
     *
     * @return array<int, array{name: string, building: string, floor: string}>
     */
    public static function rooms(): array
    {
        return [
            ['name' => 'Assembly Line A', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 0'],
            ['name' => 'Assembly Line B', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 0'],
            ['name' => 'R&D Laboratory', 'building' => 'Central Building', 'floor' => 'Floor 2'],
            ['name' => 'Logistics Warehouse', 'building' => 'South Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Welding Area', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'Server Room', 'building' => 'Central Building', 'floor' => 'Floor 1'],
            ['name' => 'Mechanical Workshop', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'Cold Storage Chamber', 'building' => 'North Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Packaging Line', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 1'],
            ['name' => 'Battery Charging Station', 'building' => 'North Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Electrical Switchgear Room', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 0'],
            ['name' => 'Central Control Room', 'building' => 'Central Building', 'floor' => 'Floor 1'],
            ['name' => 'Loading and Unloading Dock', 'building' => 'South Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Quality Control Area', 'building' => 'Central Building', 'floor' => 'Floor 0'],
            ['name' => 'Functional Testing Room', 'building' => 'Central Building', 'floor' => 'Floor 0'],
            ['name' => 'Stamping Area', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'Spare Parts Warehouse', 'building' => 'North Pavilion', 'floor' => 'Floor 1'],
            ['name' => 'Central Compressor Room', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'Waste Sorting Station', 'building' => 'North Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Industrial Paint Line', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 1'],
            ['name' => 'Plastic Injection Area', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'UPS and Power Room', 'building' => 'Central Building', 'floor' => 'Floor -1'],
            ['name' => 'Operations Locker Rooms', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 0'],
            ['name' => 'Cafeteria', 'building' => 'Central Building', 'floor' => 'Floor 0'],
            ['name' => 'Reception and Offices', 'building' => 'Central Building', 'floor' => 'Floor 0'],
            ['name' => 'Maintenance Office', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 1'],
            ['name' => 'Technical Meeting Room', 'building' => 'Central Building', 'floor' => 'Floor 2'],
            ['name' => 'Perimeter Security Post', 'building' => 'Central Building', 'floor' => 'Floor 0'],
            ['name' => 'Raw Materials Warehouse', 'building' => 'North Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Final Assembly Area', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 0'],
            ['name' => 'Powder Coating Room', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 1'],
            ['name' => 'CNC Turning Center', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'CNC Milling Center', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'Calibration Laboratory', 'building' => 'Central Building', 'floor' => 'Floor 2'],
            ['name' => 'Communications Room', 'building' => 'Central Building', 'floor' => 'Floor 1'],
            ['name' => 'Compressed Air Plant', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
            ['name' => 'Dispatch Area', 'building' => 'South Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Packaging Warehouse', 'building' => 'North Pavilion', 'floor' => 'Floor 0'],
            ['name' => 'Automatic Filling Line', 'building' => 'Industrial Pavilion 1', 'floor' => 'Floor 1'],
            ['name' => 'Industrial Vacuum Room', 'building' => 'Industrial Pavilion 2', 'floor' => 'Floor 0'],
        ];
    }

    /**
     * Equipment catalog with failure weight (Pareto).
     *
     * @return array<int, array{name: string, brand: string, model: string, category: string, weight: int, serial: string, description: string}>
     */
    public static function equipmentCatalog(): array
    {
        return [
            // Robotics (high weights — critical line)
            ['name' => 'KUKA KR210 Robotic Arm', 'brand' => 'KUKA', 'model' => 'KR210 R2700', 'category' => 'Robotics', 'weight' => 95, 'serial' => 'KUKA-KR210-2026', 'description' => 'Main articulated arm of the welding cell on Assembly Line A.'],
            ['name' => 'FANUC M-20iA Robotic Arm', 'brand' => 'FANUC', 'model' => 'M-20iA/35M', 'category' => 'Robotics', 'weight' => 88, 'serial' => 'FANUC-M20IA-018', 'description' => 'Part-handling robot in the assembly cell B.'],
            ['name' => 'ABB IRB 460 Palletizing Robot', 'brand' => 'ABB', 'model' => 'IRB 460', 'category' => 'Robotics', 'weight' => 60, 'serial' => 'ABB-IRB460-004', 'description' => 'Palletizing robot for the automatic packaging lines.'],
            ['name' => 'Robotic Welding Cell', 'brand' => 'Fronius', 'model' => 'TS 7000', 'category' => 'Robotics', 'weight' => 82, 'serial' => 'FRN-TS7000-011', 'description' => 'Spot welding cell with integrated quality control.'],
            ['name' => 'KRC4 Robotic Control Unit', 'brand' => 'KUKA', 'model' => 'KRC4', 'category' => 'Robotics', 'weight' => 55, 'serial' => 'KUKA-KRC4-002', 'description' => 'Main controller of the assembly-line robotic arm.'],
            ['name' => 'SICK Robotic Safety Peripheral', 'brand' => 'SICK', 'model' => 'microScan3', 'category' => 'Robotics', 'weight' => 45, 'serial' => 'SICK-MS3-007', 'description' => 'Safety scanner for the robotic cell perimeter.'],

            // Automation (medium-high weights)
            ['name' => 'Hydraulic Press 50T', 'brand' => 'Mitsubishi', 'model' => 'PH-50T', 'category' => 'Automation', 'weight' => 90, 'serial' => 'PRES-HYD-50T-99', 'description' => 'Hydraulic press for stamping metal components.'],
            ['name' => 'Mechanical Stamping Press', 'brand' => 'Bruderer', 'model' => 'BSTA 200', 'category' => 'Automation', 'weight' => 78, 'serial' => 'BRD-BSTA200-03', 'description' => 'High-speed mechanical press in the stamping area.'],
            ['name' => 'Chain Conveyor Belt', 'brand' => 'Bosch Rexroth', 'model' => 'TS 4plus', 'category' => 'Automation', 'weight' => 72, 'serial' => 'RXT-TS4P-021', 'description' => 'Chain conveyor of the main assembly line.'],
            ['name' => 'Siemens S7-1500 Automation Panel', 'brand' => 'Siemens', 'model' => 'S7-1500', 'category' => 'Automation', 'weight' => 68, 'serial' => 'SIE-S71500-008', 'description' => 'Central PLC controlling the filling line.'],
            ['name' => 'Spot Welder', 'brand' => 'Fronius', 'model' => 'TPS 400i', 'category' => 'Automation', 'weight' => 50, 'serial' => 'FRN-TPS400-014', 'description' => 'Spot welding equipment of the assembly cell.'],
            ['name' => 'Automatic Filling Station', 'brand' => 'Krones', 'model' => 'Contiform', 'category' => 'Automation', 'weight' => 85, 'serial' => 'KRN-CONT-005', 'description' => 'High-throughput filling station on line 1.'],
            ['name' => 'Palletizing Packaging Cell', 'brand' => 'Schneider', 'model' => 'EcoStruxure', 'category' => 'Automation', 'weight' => 58, 'serial' => 'SCH-ECO-016', 'description' => 'Automatic packaging and palletizing cell.'],
            ['name' => 'Fluid Dosing Pump', 'brand' => 'Grundfos', 'model' => 'CRNE', 'category' => 'Automation', 'weight' => 52, 'serial' => 'GRF-CRNE-009', 'description' => 'Lubricant dosing pump for the central system.'],

            // Infrastructure (medium weights)
            ['name' => 'Dell PowerEdge Central Server', 'brand' => 'Dell', 'model' => 'PowerEdge R750', 'category' => 'Infrastructure', 'weight' => 80, 'serial' => 'DELL-PE-R750-SRV', 'description' => 'Central application and database server.'],
            ['name' => 'Eaton 93PM Industrial UPS', 'brand' => 'Eaton', 'model' => '93PM', 'category' => 'Infrastructure', 'weight' => 65, 'serial' => 'EAT-93PM-013', 'description' => 'Three-phase UPS of the central building.'],
            ['name' => 'Main Electrical Switchboard', 'brand' => 'Schneider', 'model' => 'Prisma', 'category' => 'Infrastructure', 'weight' => 60, 'serial' => 'SCH-PRSM-001', 'description' => 'Main distribution switchboard of pavilion 1.'],
            ['name' => 'Central Air Compressor', 'brand' => 'Atlas Copco', 'model' => 'GA 75', 'category' => 'Infrastructure', 'weight' => 70, 'serial' => 'ATC-GA75-006', 'description' => 'Compressed-air compressor of the industrial ring.'],
            ['name' => 'Industrial HVAC System', 'brand' => 'Carrier', 'model' => 'AquaForce', 'category' => 'Infrastructure', 'weight' => 55, 'serial' => 'CAR-AQF-019', 'description' => 'Air-conditioning system for the server rooms.'],
            ['name' => 'Emergency Generator', 'brand' => 'Caterpillar', 'model' => 'C15', 'category' => 'Infrastructure', 'weight' => 42, 'serial' => 'CAT-C15-010', 'description' => 'Emergency generator set of the central building.'],
            ['name' => 'Cisco Catalyst Core Switch', 'brand' => 'Cisco', 'model' => 'Catalyst 9500', 'category' => 'Infrastructure', 'weight' => 35, 'serial' => 'CSC-C9500-012', 'description' => 'Core switch of the industrial network.'],
            ['name' => 'Industrial Vacuum Plant', 'brand' => 'Camfil', 'model' => 'Gold Series', 'category' => 'Infrastructure', 'weight' => 38, 'serial' => 'CMF-GS-017', 'description' => 'Dust extraction system for the painting area.'],

            // Logistics (varied weights)
            ['name' => 'Toyota Electric Forklift', 'brand' => 'Toyota', 'model' => '8FBE', 'category' => 'Logistics', 'weight' => 75, 'serial' => 'TOY-ELEC-404', 'description' => 'Counterbalance electric forklift of the logistics warehouse.'],
            ['name' => 'STILL Gas Forklift', 'brand' => 'STILL', 'model' => 'RX70', 'category' => 'Logistics', 'weight' => 58, 'serial' => 'STL-RX70-020', 'description' => 'LPG forklift for dock operations.'],
            ['name' => 'Electric Pallet Truck', 'brand' => 'Jungheinrich', 'model' => 'EJE 120', 'category' => 'Logistics', 'weight' => 40, 'serial' => 'JNG-EJE120-015', 'description' => 'Electric pallet truck used to prepare dispatches.'],
            ['name' => 'Belt Transport System', 'brand' => 'Vanderlande', 'model' => 'CBX', 'category' => 'Logistics', 'weight' => 66, 'serial' => 'VDL-CBX-022', 'description' => 'Belt conveyor of the automated warehouse.'],
            ['name' => 'Dynamic Weighing Belt', 'brand' => 'Mettler Toledo', 'model' => 'C31', 'category' => 'Logistics', 'weight' => 44, 'serial' => 'MTL-C31-024', 'description' => 'Inline dynamic weight-check scale.'],
            ['name' => 'Datalogic Barcode Scanner', 'brand' => 'Datalogic', 'model' => 'Matrix 120', 'category' => 'Logistics', 'weight' => 32, 'serial' => 'DTL-M120-025', 'description' => 'Barcode reader at the sorting station.'],
        ];
    }

    /**
     * Failure scenarios per equipment category.
     *
     * @return array<string, array<int, array{title: string, description: string, minutes: int}>>
     */
    public static function ticketScenariosByCategory(): array
    {
        return [
            'Robotics' => [
                ['title' => 'Communication error in the controller', 'description' => 'The controller loses communication with the arm and interrupts the production cycle. Alarm E-2038 appears intermittently.', 'minutes' => 180],
                ['title' => 'Position deviation at the end of the axis', 'description' => 'The robot reaches the target position with a deviation of several millimetres, affecting welding precision.', 'minutes' => 240],
                ['title' => 'Collision alarm detected', 'description' => 'The robot stopped with a collision alarm on axis 3, with no apparent cause in the program.', 'minutes' => 150],
                ['title' => 'Safety cell failure', 'description' => 'The safety scanner does not recognize the zone opening, blocking the cell start-up.', 'minutes' => 120],
                ['title' => 'Insufficient axis lubrication', 'description' => 'The lubrication unit of axis 2 does not reach nominal pressure during the cycle.', 'minutes' => 90],
                ['title' => 'Encoder error on the rotary axis', 'description' => 'The rotary-axis encoder reports inconsistent values and the cell enters emergency mode.', 'minutes' => 300],
                ['title' => 'Oil leak at the base of the arm', 'description' => 'There is an oil leak at the base joint that accumulates residue on the cell floor.', 'minutes' => 200],
                ['title' => 'Cycle time above specification', 'description' => 'The robot completes the cycle more than 10% slower than the specified time.', 'minutes' => 160],
            ],
            'Automation' => [
                ['title' => 'Oil leak in the hydraulic piston', 'description' => 'Constant dripping at the piston base after prolonged operation at high pressure.', 'minutes' => 260],
                ['title' => 'Slow cycle start-up', 'description' => 'The press takes longer than usual to reach working pressure.', 'minutes' => 130],
                ['title' => 'Pressure error in the accumulator', 'description' => 'The hydraulic accumulator does not hold pressure during the cycle pause.', 'minutes' => 180],
                ['title' => 'Abnormal vibration in the conveyor', 'description' => 'The conveyor belt shows vibration and noise in the chain return area.', 'minutes' => 100],
                ['title' => 'PLC stop with no apparent cause', 'description' => 'The automation panel restarts without an error indication and loses the line state.', 'minutes' => 220],
                ['title' => 'Misaligned limit switches', 'description' => 'The position sensors of the filling station do not detect the bottles in the correct sequence.', 'minutes' => 110],
                ['title' => 'Wear on the linear guides', 'description' => 'The sliding table guides show play and visible wear marks.', 'minutes' => 320],
                ['title' => 'Fluid dosing error', 'description' => 'The dosing pump delivers less than the amount defined in the recipe.', 'minutes' => 140],
            ],
            'Infrastructure' => [
                ['title' => 'Overheating of the primary node', 'description' => 'The disks show high latency and the fans run continuously at maximum speed.', 'minutes' => 240],
                ['title' => 'Voltage drop in the main switchboard', 'description' => 'The switchboard records voltage fluctuations that affect downstream lines.', 'minutes' => 210],
                ['title' => 'UPS load alarm', 'description' => 'The UPS reports a battery failure in the set and switches to bypass operation.', 'minutes' => 300],
                ['title' => 'Low pressure in the compressed-air ring', 'description' => 'The compressor cycles under load without reaching the ring nominal pressure.', 'minutes' => 170],
                ['title' => 'Refrigerant leak in the HVAC', 'description' => 'The server room does not reach the target temperature and the circuit reports low pressure.', 'minutes' => 280],
                ['title' => 'Connection failure in the industrial network', 'description' => 'Intermittent connection between the core switch and the production area.', 'minutes' => 90],
                ['title' => 'Generator does not start during test', 'description' => 'The emergency generator fails to start in the monthly load test due to battery charge.', 'minutes' => 160],
                ['title' => 'Vacuum inlets with no flow', 'description' => 'The vacuum plant does not generate the expected flow in the ducts of the painting area.', 'minutes' => 130],
            ],
            'Logistics' => [
                ['title' => 'Forklift battery does not charge', 'description' => 'The charger reports a failure and the battery does not reach a full charge.', 'minutes' => 150],
                ['title' => 'Power-steering failure', 'description' => 'The forklift shows high steering resistance during manoeuvres.', 'minutes' => 200],
                ['title' => 'Hydraulic fluid leak from the mast', 'description' => 'Fluid leak at the mast base with loss of lifting capacity.', 'minutes' => 240],
                ['title' => 'Conveyor belt slips', 'description' => 'The conveyor belt slips on the drive pulley, stopping the box flow.', 'minutes' => 120],
                ['title' => 'Barcode reader with failures', 'description' => 'The scanner does not read damaged labels and the sorting station backs up.', 'minutes' => 60],
                ['title' => 'Weighing out of tolerance', 'description' => 'The weighing belt returns out-of-range values and rejects valid items.', 'minutes' => 140],
                ['title' => 'Dock door does not open', 'description' => 'The dock leveller fails its electric start during loading operations.', 'minutes' => 110],
                ['title' => 'Worn forklift wheels', 'description' => 'The forklift tyres show uneven wear and vibration while moving.', 'minutes' => 180],
            ],
        ];
    }

    /**
     * Spare parts catalog by category.
     *
     * @return array<string, array<int, array{name: string, brand: string, manufacturer_ref: string, cost_min: float, cost_max: float}>>
     */
    public static function partsByCategory(): array
    {
        return [
            'Bearings' => [
                ['name' => 'Ball bearing 6205-2RS', 'brand' => 'SKF', 'manufacturer_ref' => '6205-2RS', 'cost_min' => 8, 'cost_max' => 18],
                ['name' => 'Rigid ball bearing 6208', 'brand' => 'SKF', 'manufacturer_ref' => '6208', 'cost_min' => 12, 'cost_max' => 25],
                ['name' => 'Tapered roller bearing 30208', 'brand' => 'FAG', 'manufacturer_ref' => '30208', 'cost_min' => 15, 'cost_max' => 30],
                ['name' => 'Thrust ball bearing 51207', 'brand' => 'NSK', 'manufacturer_ref' => '51207', 'cost_min' => 10, 'cost_max' => 22],
                ['name' => 'Needle bearing RNA4904', 'brand' => 'INA', 'manufacturer_ref' => 'RNA4904', 'cost_min' => 9, 'cost_max' => 20],
                ['name' => 'Self-aligning bearing 1208', 'brand' => 'NSK', 'manufacturer_ref' => '1208', 'cost_min' => 14, 'cost_max' => 28],
                ['name' => 'Pillow block UCP205', 'brand' => 'NTN', 'manufacturer_ref' => 'UCP205', 'cost_min' => 18, 'cost_max' => 35],
                ['name' => 'Angular contact bearing 7306', 'brand' => 'FAG', 'manufacturer_ref' => '7306', 'cost_min' => 16, 'cost_max' => 32],
            ],
            'Belts and Pulleys' => [
                ['name' => 'V-belt SPZ 1800', 'brand' => 'Optibelt', 'manufacturer_ref' => 'SPZ 1800', 'cost_min' => 12, 'cost_max' => 24],
                ['name' => 'Timing belt HTD 8M 1200', 'brand' => 'Gates', 'manufacturer_ref' => 'HTD 8M', 'cost_min' => 25, 'cost_max' => 45],
                ['name' => 'Poly-V belt 6PK 1700', 'brand' => 'ContiTech', 'manufacturer_ref' => '6PK1700', 'cost_min' => 20, 'cost_max' => 38],
                ['name' => 'Taper pulley 30mm SPZ', 'brand' => 'Arntz', 'manufacturer_ref' => 'PZ-30', 'cost_min' => 28, 'cost_max' => 50],
                ['name' => 'Automatic belt tensioners', 'brand' => 'Ina', 'manufacturer_ref' => 'TEN-300', 'cost_min' => 35, 'cost_max' => 60],
                ['name' => 'Flat conveyor belt 300mm', 'brand' => 'Habasit', 'manufacturer_ref' => 'PL-300', 'cost_min' => 40, 'cost_max' => 80],
                ['name' => 'Crankcase timing belt', 'brand' => 'Gates', 'manufacturer_ref' => 'GAT-428', 'cost_min' => 22, 'cost_max' => 42],
                ['name' => 'Belt connecting sleeve', 'brand' => 'Optibelt', 'manufacturer_ref' => 'MG-90', 'cost_min' => 8, 'cost_max' => 16],
            ],
            'Electrical Components' => [
                ['name' => 'Power contactor 40A', 'brand' => 'Schneider', 'manufacturer_ref' => 'LC1D40', 'cost_min' => 45, 'cost_max' => 90],
                ['name' => 'Thermal overload relay 16A', 'brand' => 'Schneider', 'manufacturer_ref' => 'LRD16', 'cost_min' => 18, 'cost_max' => 35],
                ['name' => 'Motorized circuit breaker 3P 25A', 'brand' => 'Eaton', 'manufacturer_ref' => 'PKZM0-25', 'cost_min' => 60, 'cost_max' => 110],
                ['name' => 'Power supply 24VDC 10A', 'brand' => 'Mean Well', 'manufacturer_ref' => 'SDR-240', 'cost_min' => 55, 'cost_max' => 95],
                ['name' => '16-channel digital input card', 'brand' => 'Siemens', 'manufacturer_ref' => '6ES7321', 'cost_min' => 120, 'cost_max' => 220],
                ['name' => 'Interface relay 24VDC', 'brand' => 'Phoenix', 'manufacturer_ref' => 'REL-MR-24', 'cost_min' => 12, 'cost_max' => 25],
                ['name' => '8-channel relay module', 'brand' => 'Weidmüller', 'manufacturer_ref' => '8CH-REL', 'cost_min' => 40, 'cost_max' => 70],
                ['name' => 'Control transformer 230/24V 100VA', 'brand' => 'Block', 'manufacturer_ref' => 'BST-100', 'cost_min' => 50, 'cost_max' => 85],
            ],
            'Hydraulic Components' => [
                ['name' => '4/3 directional valve with solenoid', 'brand' => 'Parker', 'manufacturer_ref' => 'D41VW', 'cost_min' => 90, 'cost_max' => 160],
                ['name' => 'Hydraulic gear pump', 'brand' => 'Bosch Rexroth', 'manufacturer_ref' => 'AZP-16', 'cost_min' => 140, 'cost_max' => 260],
                ['name' => 'Hydraulic oil filter', 'brand' => 'Pall', 'manufacturer_ref' => '30/25', 'cost_min' => 30, 'cost_max' => 55],
                ['name' => 'Diaphragm accumulator 10L', 'brand' => 'Hydac', 'manufacturer_ref' => 'SB330', 'cost_min' => 200, 'cost_max' => 340],
                ['name' => 'Hydraulic cylinder seal Ø50', 'brand' => 'Hallite', 'manufacturer_ref' => 'KIT-50', 'cost_min' => 25, 'cost_max' => 48],
                ['name' => 'Hydraulic pressure gauge 0-250 bar', 'brand' => 'Wika', 'manufacturer_ref' => '213.53', 'cost_min' => 35, 'cost_max' => 60],
                ['name' => 'Pressure relief valve', 'brand' => 'Rexroth', 'manufacturer_ref' => 'DBDH', 'cost_min' => 80, 'cost_max' => 140],
                ['name' => 'Hydraulic hose 3/4" with couplings', 'brand' => 'Gates', 'manufacturer_ref' => 'HR-3/4', 'cost_min' => 42, 'cost_max' => 75],
            ],
            'Pneumatic Components' => [
                ['name' => 'Pneumatic cylinder Ø32 stroke 100', 'brand' => 'Festo', 'manufacturer_ref' => 'ADN-32', 'cost_min' => 40, 'cost_max' => 75],
                ['name' => '5/2 monostable valve', 'brand' => 'SMC', 'manufacturer_ref' => 'SY5120', 'cost_min' => 55, 'cost_max' => 95],
                ['name' => 'FRL air treatment unit', 'brand' => 'Festo', 'manufacturer_ref' => 'MS6', 'cost_min' => 70, 'cost_max' => 120],
                ['name' => 'Proportional solenoid valve', 'brand' => 'Parker', 'manufacturer_ref' => 'P2P', 'cost_min' => 160, 'cost_max' => 280],
                ['name' => 'Pneumatic proximity sensor', 'brand' => 'SMC', 'manufacturer_ref' => 'D-A93', 'cost_min' => 15, 'cost_max' => 28],
                ['name' => 'Pneumatic hose 8mm', 'brand' => 'Norgren', 'manufacturer_ref' => 'PU-8', 'cost_min' => 5, 'cost_max' => 12],
                ['name' => 'Pressure regulator G1/4', 'brand' => 'Norgren', 'manufacturer_ref' => 'R43', 'cost_min' => 30, 'cost_max' => 55],
                ['name' => 'Silencer exhaust G1/4', 'brand' => 'Festo', 'manufacturer_ref' => 'UC', 'cost_min' => 8, 'cost_max' => 15],
            ],
            'Fasteners' => [
                ['name' => 'M8x30 bolt with washer', 'brand' => 'Bossard', 'manufacturer_ref' => 'M8-30', 'cost_min' => 0.2, 'cost_max' => 1],
                ['name' => 'M10x40 hex-head bolt', 'brand' => 'Würth', 'manufacturer_ref' => 'M10-40', 'cost_min' => 0.3, 'cost_max' => 1.5],
                ['name' => 'M8 self-locking nut', 'brand' => 'Bossard', 'manufacturer_ref' => 'M8-NYL', 'cost_min' => 0.1, 'cost_max' => 0.8],
                ['name' => 'M10 spring washer', 'brand' => 'Würth', 'manufacturer_ref' => 'AN-M10', 'cost_min' => 0.05, 'cost_max' => 0.4],
                ['name' => 'Expansion anchor kit', 'brand' => 'Fischer', 'manufacturer_ref' => 'SX-10', 'cost_min' => 5, 'cost_max' => 15],
                ['name' => 'M12x50 bench bolt', 'brand' => 'Bossard', 'manufacturer_ref' => 'M12-50', 'cost_min' => 0.4, 'cost_max' => 2],
                ['name' => 'Safety hook for suspension', 'brand' => 'Crosby', 'manufacturer_ref' => 'S-259', 'cost_min' => 18, 'cost_max' => 40],
                ['name' => 'Transmission chain 16B', 'brand' => 'Tsubaki', 'manufacturer_ref' => '16B-1', 'cost_min' => 35, 'cost_max' => 65],
            ],
            'Seals' => [
                ['name' => 'NBR O-ring Ø30', 'brand' => 'Boyd', 'manufacturer_ref' => 'OR-30', 'cost_min' => 0.5, 'cost_max' => 2],
                ['name' => 'Viton O-ring Ø40', 'brand' => 'Parker', 'manufacturer_ref' => 'V75', 'cost_min' => 2, 'cost_max' => 6],
                ['name' => 'PTFE sealing gasket', 'brand' => 'Garlock', 'manufacturer_ref' => 'PTFE-100', 'cost_min' => 8, 'cost_max' => 20],
                ['name' => 'Shaft seal 40x62x8', 'brand' => 'SKF', 'manufacturer_ref' => 'CR-40', 'cost_min' => 6, 'cost_max' => 15],
                ['name' => 'Machine flange gasket', 'brand' => 'Trelleborg', 'manufacturer_ref' => 'FL-200', 'cost_min' => 12, 'cost_max' => 25],
                ['name' => 'Head gasket lining', 'brand' => 'Reinz', 'manufacturer_ref' => 'GK-100', 'cost_min' => 20, 'cost_max' => 45],
                ['name' => 'Mechanical pump seal Ø25', 'brand' => 'John Crane', 'manufacturer_ref' => 'B-25', 'cost_min' => 60, 'cost_max' => 130],
                ['name' => 'Flat silicone gasket 200x150', 'brand' => 'Sika', 'manufacturer_ref' => 'JS-200', 'cost_min' => 4, 'cost_max' => 12],
            ],
            'Lubricants' => [
                ['name' => 'Hydraulic oil ISO VG 46 (20L)', 'brand' => 'Mobil', 'manufacturer_ref' => 'DTE 25', 'cost_min' => 60, 'cost_max' => 110],
                ['name' => 'Gear oil ISO VG 220 (20L)', 'brand' => 'Castrol', 'manufacturer_ref' => 'Optigear', 'cost_min' => 70, 'cost_max' => 130],
                ['name' => 'Multipurpose lithium grease (400g)', 'brand' => 'Lubrax', 'manufacturer_ref' => 'GRAX-2', 'cost_min' => 8, 'cost_max' => 18],
                ['name' => 'Chain lubricant (1L)', 'brand' => 'Molykote', 'manufacturer_ref' => 'MKC-1', 'cost_min' => 15, 'cost_max' => 30],
                ['name' => 'Compressor oil (20L)', 'brand' => 'Shell', 'manufacturer_ref' => 'Corena S4', 'cost_min' => 80, 'cost_max' => 150],
                ['name' => 'CNC cutting fluid (5L)', 'brand' => 'Blaser', 'manufacturer_ref' => 'B-Cool', 'cost_min' => 35, 'cost_max' => 65],
                ['name' => 'High-temperature grease (400g)', 'brand' => 'Mobil', 'manufacturer_ref' => 'XHP 222', 'cost_min' => 12, 'cost_max' => 24],
                ['name' => 'Industrial degreaser (5L)', 'brand' => 'Loctite', 'manufacturer_ref' => 'DG-5', 'cost_min' => 18, 'cost_max' => 35],
            ],
            'Filters' => [
                ['name' => 'Compressor air filter', 'brand' => 'Atlas Copco', 'manufacturer_ref' => '1622', 'cost_min' => 20, 'cost_max' => 40],
                ['name' => 'Compressor oil filter', 'brand' => 'Atlas Copco', 'manufacturer_ref' => '1604', 'cost_min' => 25, 'cost_max' => 50],
                ['name' => 'Condensate separator', 'brand' => 'Parker', 'manufacturer_ref' => 'WS-10', 'cost_min' => 15, 'cost_max' => 30],
                ['name' => 'Cabin filter cartridge', 'brand' => 'Camfil', 'manufacturer_ref' => 'H13', 'cost_min' => 45, 'cost_max' => 90],
                ['name' => 'Dust suction filter', 'brand' => 'Donaldson', 'manufacturer_ref' => 'P189', 'cost_min' => 55, 'cost_max' => 100],
                ['name' => 'Generator intake filter', 'brand' => 'Caterpillar', 'manufacturer_ref' => '1320', 'cost_min' => 18, 'cost_max' => 38],
                ['name' => 'Forklift cabin air filter', 'brand' => 'Toyota', 'manufacturer_ref' => 'CF-8FBE', 'cost_min' => 22, 'cost_max' => 45],
                ['name' => 'Switchboard magnetic filter', 'brand' => 'Bauer', 'manufacturer_ref' => 'MG-400', 'cost_min' => 10, 'cost_max' => 22],
            ],
            'Sensors' => [
                ['name' => 'Retroreflective photoelectric sensor', 'brand' => 'Sick', 'manufacturer_ref' => 'WT12', 'cost_min' => 40, 'cost_max' => 75],
                ['name' => 'M12 inductive proximity sensor', 'brand' => 'IFM', 'manufacturer_ref' => 'IGS204', 'cost_min' => 25, 'cost_max' => 48],
                ['name' => 'Pressure sensor 0-10 bar', 'brand' => 'Wika', 'manufacturer_ref' => 'SP-10', 'cost_min' => 70, 'cost_max' => 130],
                ['name' => 'Incremental encoder E6B2', 'brand' => 'Omron', 'manufacturer_ref' => 'E6B2', 'cost_min' => 55, 'cost_max' => 95],
                ['name' => 'PT100 temperature sensor', 'brand' => 'Jumo', 'manufacturer_ref' => 'PT100', 'cost_min' => 18, 'cost_max' => 35],
                ['name' => 'Air flow sensor', 'brand' => 'Festo', 'manufacturer_ref' => 'SFAW', 'cost_min' => 85, 'cost_max' => 150],
                ['name' => 'Ultrasonic level sensor', 'brand' => 'Pepperl+Fuchs', 'manufacturer_ref' => 'UC3000', 'cost_min' => 110, 'cost_max' => 190],
                ['name' => 'Roller limit switch', 'brand' => 'Omron', 'manufacturer_ref' => 'D4N', 'cost_min' => 15, 'cost_max' => 30],
            ],
        ];
    }

    /**
     * First and last names used for seeded technicians.
     *
     * @return array{first: array<int, string>, last: array<int, string>}
     */
    public static function technicianNames(): array
    {
        return [
            'first' => [
                'James', 'John', 'Andrew', 'Michael', 'Peter', 'Richard', 'Thomas', 'Robert',
                'Bruno', 'Carlos', 'Joseph', 'Nuno', 'Paul', 'Sergio', 'Helder', 'Louis',
                'Marcus', 'Victor', 'Diego', 'Francis',
            ],
            'last' => [
                'Carvalho', 'Santos', 'Ferreira', 'Pereira', 'Oliveira', 'Rodrigues', 'Marques', 'Teixeira',
                'Costa', 'Moreira', 'Rocha', 'Martins', 'Sousa', 'Ribeiro', 'Almeida', 'Gomes',
                'Pinto', 'Barbosa', 'Correia', 'Antunes',
            ],
        ];
    }

    /**
     * First and last names for public ticket reporters (QR / phone / API).
     *
     * @return array{first: array<int, string>, last: array<int, string>}
     */
    public static function reporterNames(): array
    {
        return [
            'first' => [
                'Anna', 'Maria', 'Sophia', 'Carla', 'Ines', 'Beatrice', 'Caroline', 'Martha',
                'Philippa', 'Rita', 'Teresa', 'Joanna', 'Sarah', 'Margaret', 'Patricia', 'Katherine',
                'Daniela', 'Vera', 'Helena', 'Christina',
            ],
            'last' => [
                'Lopes', 'Silva', 'Cunha', 'Mendes', 'Pires', 'Matos', 'Neves', 'Reis',
                'Smith', 'Johnson', 'Williams', 'Brown', 'Jones', 'Miller', 'Davis', 'Taylor',
                'Anderson', 'Thomas', 'Jackson', 'Martin',
            ],
        ];
    }
}

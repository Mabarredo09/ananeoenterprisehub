<?php
// admin/stock_analytics.php
// Material Requirements Planning (MRP) & Project Stock Analytics Engine
// ANANEO Solar Hub - Solar EPC Operations & Supply Chain Analytics

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../index.php");
    exit;
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

// Enforce Philippine Standard Time
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");
ensureSolarWorkflowSchema($conn);

// =========================================================================
// 1. DATA HARVESTING: INVENTORY, SUPPLIERS & ACTIVE EPC PROJECTS
// =========================================================================

// A. Fetch All Inventory SKUs with Supplier Information
$invQuery = "
    SELECT i.*, 
           s.name AS supplier_name,
           s.contact_person AS supplier_contact,
           s.phone AS supplier_phone,
           s.email AS supplier_email,
           s.tier_status AS supplier_tier,
           s.category AS supplier_category
    FROM inventory i
    LEFT JOIN suppliers s ON i.supplier_id = s.id
    ORDER BY i.category ASC, i.item_name ASC
";
$invRes = $conn->query($invQuery);
$inventoryCatalog = [];
$inventoryById = [];
$inventoryByBarcode = [];
$inventoryByName = [];

$totalWarehouseUnits = 0;
$totalWarehouseValuation = 0.0;
$categoriesList = [];

if ($invRes) {
    while ($row = $invRes->fetch_assoc()) {
        $id = (int)$row['id'];
        $qty = (int)$row['quantity'];
        $cost = (float)($row['cost'] ?? 0);
        $price = (float)($row['unit_price'] ?? 0);
        $cat = trim($row['category'] ?? 'General Supplies') ?: 'General Supplies';
        $barcode = trim($row['barcode'] ?? '');
        $cleanName = strtolower(trim($row['item_name']));

        if (!in_array($cat, $categoriesList)) {
            $categoriesList[] = $cat;
        }

        $totalWarehouseUnits += $qty;
        $totalWarehouseValuation += ($qty * $cost);

        $itemData = [
            'id'               => $id,
            'item_name'        => $row['item_name'],
            'barcode'          => $barcode,
            'category'         => $cat,
            'image_path'       => $row['image_path'] ?? null,
            'supplier_id'      => (int)($row['supplier_id'] ?? 0),
            'supplier_name'    => $row['supplier_name'] ?? 'Direct Manufacturer',
            'supplier_contact' => $row['supplier_contact'] ?? '—',
            'supplier_phone'   => $row['supplier_phone'] ?? '—',
            'supplier_email'   => $row['supplier_email'] ?? '—',
            'supplier_tier'    => $row['supplier_tier'] ?? 'Tier-1',
            'quantity'         => $qty,
            'cost'                => $cost,
            'unit_price'          => $price,
            'project_demand'      => 0,
            'pending_demand'      => 0,
            'allocated_demand'    => 0,
            'quotation_demand'    => 0,
            'impacted_projects'   => [],
            'impacted_quotations' => []
        ];

        $inventoryCatalog[$id] = $itemData;
        $inventoryById[$id] = $id;
        if (!empty($barcode)) {
            $inventoryByBarcode[strtolower($barcode)] = $id;
        }
        $inventoryByName[$cleanName] = $id;
    }
}
sort($categoriesList);

// B. Fetch All Active / Non-Cancelled Projects and their Bill of Materials (BOM)
$projQuery = "
    SELECT p.id, p.project_code, p.quote_number, p.client_name, p.client_phone,
           p.site_address, p.system_size_kwp, p.system_type, p.target_install_date,
           p.current_stage, p.stage_name, p.materials_deducted, p.status, p.installation_status,
           COALESCE(NULLIF(p.bom_json, ''), q.bom_json, '[]') AS bom_json,
           COALESCE(p.inverter_model, q.inverter_model, '') AS inverter_model,
           COALESCE(p.battery_specs, q.battery_specs, '') AS battery_specs,
           COALESCE(q.panel_model, '') AS panel_model
    FROM solar_projects p
    LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    WHERE p.status != 'Cancelled' AND p.status != 'Completed'
    ORDER BY p.target_install_date ASC, p.id DESC
";
$projRes = $conn->query($projQuery);

$activeProjects = [];
$totalProjectDemandUnits = 0;
$uncataloguedProjectItems = [];
$projectsReadiness = [];

if ($projRes) {
    while ($p = $projRes->fetch_assoc()) {
        $pId = (int)$p['id'];
        $pCode = $p['project_code'];
        $clientName = $p['client_name'];
        $installDate = !empty($p['target_install_date']) ? $p['target_install_date'] : 'TBD';
        $isDeducted = ((int)($p['materials_deducted'] ?? 0) === 1);
        $stageNum = (int)($p['current_stage'] ?? 1);
        $stageName = $p['stage_name'] ?? 'Site Survey & Assessment';
        
        $bomRaw = $p['bom_json'];
        $bomItems = json_decode($bomRaw, true) ?: [];

        $projectItemCount = 0;
        $projectFulfilledCount = 0;

        foreach ($bomItems as $bItem) {
            $bItemId = (int)($bItem['item_id'] ?? 0);
            $bName = trim($bItem['item_name'] ?? 'Solar Hardware');
            $bBarcode = strtolower(trim($bItem['barcode'] ?? $bItem['sku'] ?? ''));
            $bQty = max(1, (int)($bItem['quantity'] ?? 1));
            $bCost = (float)($bItem['unit_cost'] ?? 0);

            // Attempt matching
            $matchedInvId = null;
            if ($bItemId > 0 && isset($inventoryCatalog[$bItemId])) {
                $matchedInvId = $bItemId;
            } elseif (!empty($bBarcode) && isset($inventoryByBarcode[$bBarcode])) {
                $matchedInvId = $inventoryByBarcode[$bBarcode];
            } else {
                $cleanBName = strtolower($bName);
                if (isset($inventoryByName[$cleanBName])) {
                    $matchedInvId = $inventoryByName[$cleanBName];
                } else {
                    // Keyword / Substring fallback search
                    foreach ($inventoryCatalog as $invId => $invData) {
                        $targetName = strtolower($invData['item_name']);
                        if (strpos($targetName, $cleanBName) !== false || strpos($cleanBName, $targetName) !== false) {
                            $matchedInvId = $invId;
                            break;
                        }
                    }
                }
            }

            $projectItemCount++;

            if ($matchedInvId && isset($inventoryCatalog[$matchedInvId])) {
                $inventoryCatalog[$matchedInvId]['project_demand'] += $bQty;
                if ($isDeducted) {
                    $inventoryCatalog[$matchedInvId]['allocated_demand'] += $bQty;
                } else {
                    $inventoryCatalog[$matchedInvId]['pending_demand'] += $bQty;
                    $totalProjectDemandUnits += $bQty;
                }

                $inventoryCatalog[$matchedInvId]['impacted_projects'][] = [
                    'project_id'         => $pId,
                    'project_code'       => $pCode,
                    'client_name'        => $clientName,
                    'install_date'       => $installDate,
                    'qty_needed'         => $bQty,
                    'materials_deducted' => $isDeducted,
                    'stage_name'         => $stageName
                ];

                if ($inventoryCatalog[$matchedInvId]['quantity'] >= $bQty) {
                    $projectFulfilledCount++;
                }
            } else {
                // Item specified in BOM but not matched in current inventory table
                $totalProjectDemandUnits += $bQty;
                $uKey = md5($bName . $pCode);
                $uncataloguedProjectItems[$uKey] = [
                    'item_name'    => $bName,
                    'barcode'      => !empty($bBarcode) ? strtoupper($bBarcode) : 'CUSTOM-BOM',
                    'category'     => 'Uncatalogued BOM',
                    'quantity'     => 0,
                    'qty_needed'   => $bQty,
                    'cost'         => $bCost,
                    'project_code' => $pCode,
                    'client_name'  => $clientName,
                    'install_date' => $installDate
                ];
            }
        }

        // Project readiness metric & Deficit / Low Buffer / Sufficient classification
        $readinessPct = ($projectItemCount > 0) ? round(($projectFulfilledCount / $projectItemCount) * 100) : 100;
        $isFullyStocked = ($projectFulfilledCount === $projectItemCount && $projectItemCount > 0);
        
        $pStatus = 'SUFFICIENT';
        $pStatusLabel = 'Sufficient';
        $pStatusBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200';
        
        if ($projectFulfilledCount < $projectItemCount) {
            $pStatus = 'DEFICIT';
            $pStatusLabel = 'Deficit';
            $pStatusBadge = 'bg-rose-50 text-rose-700 border-rose-200';
        }
        
        $projectsReadiness[$pId] = [
            'project'              => $p,
            'total_items'          => $projectItemCount,
            'fulfilled_items'      => $projectFulfilledCount,
            'deficit_items'        => ($projectItemCount - $projectFulfilledCount),
            'readiness_pct'        => $readinessPct,
            'is_fully_stocked'     => $isFullyStocked,
            'overall_status'       => $pStatus,
            'overall_status_label' => $pStatusLabel,
            'overall_status_badge' => $pStatusBadge
        ];

        $activeProjects[] = $p;
    }
}

// C. Fetch Solar Quotations (Proposals Pipeline) & Evaluate Material Stock Readiness
$quotationsQuery = "
    SELECT q.id, q.quote_number, q.client_name, q.client_phone, q.client_email,
           q.site_address, q.system_size_kwp, q.system_type, q.target_install_date,
           q.current_stage, q.stage_name, q.status, q.contract_amount, q.downpayment_amount,
           q.balance_amount, q.is_converted, q.converted_project_code,
           q.bom_json, q.panel_model, q.inverter_model, q.battery_specs,
           q.created_at
    FROM solar_quotations q
    WHERE q.is_converted = 0 AND q.status != 'Cancelled'
    ORDER BY q.created_at DESC
";
$quotationsRes = $conn->query($quotationsQuery);

$activeQuotations = [];
$quotationsDeficitCount = 0;
$quotationsLowBufferCount = 0;
$quotationsSufficientCount = 0;
$totalQuotationDemandUnits = 0;
$totalQuotationShortfallCost = 0.0;

if ($quotationsRes) {
    while ($q = $quotationsRes->fetch_assoc()) {
        $qId = (int)$q['id'];
        $qCode = $q['quote_number'];
        $clientName = $q['client_name'];
        $installDate = !empty($q['target_install_date']) ? $q['target_install_date'] : 'TBD';

        // Live Material Readiness Assessment
        $qReadiness = calculateQuotationReadiness($q, $inventoryCatalog, $conn);
        $q['readiness'] = $qReadiness;
        $ovStatus = $qReadiness['overall_status'];

        if ($ovStatus === 'DEFICIT') {
            $quotationsDeficitCount++;
        } elseif ($ovStatus === 'LOW_BUFFER') {
            $quotationsLowBufferCount++;
        } else {
            $quotationsSufficientCount++;
        }

        $totalQuotationShortfallCost += (float)($qReadiness['total_shortfall_cost'] ?? 0);

        // Aggregate quotation demand per inventory SKU
        if (!empty($qReadiness['items'])) {
            foreach ($qReadiness['items'] as $qItem) {
                $mInvId = (int)($qItem['item_id'] ?? 0);
                $qNeeded = (int)($qItem['qty_required'] ?? 0);
                $totalQuotationDemandUnits += $qNeeded;

                if ($mInvId > 0 && isset($inventoryCatalog[$mInvId])) {
                    $inventoryCatalog[$mInvId]['quotation_demand'] += $qNeeded;
                    $inventoryCatalog[$mInvId]['impacted_quotations'][] = [
                        'quote_id'     => $qId,
                        'quote_number' => $qCode,
                        'client_name'  => $clientName,
                        'qty_needed'   => $qNeeded,
                        'status'       => $qItem['status'],
                        'status_label' => $qItem['status_label']
                    ];
                }
            }
        }

        $activeQuotations[] = $q;
    }
}
$totalQuotationsCount = count($activeQuotations);

// =========================================================================
// 2. STOCK METRICS, SHORTFALL CALCULATION & REORDER RECOMMENDATIONS
// =========================================================================

$processedItems = [];
$criticalShortfallCount = 0;
$lowBufferCount = 0;
$healthyCount = 0;
$totalShortfallUnits = 0;
$totalReorderUnits = 0;
$totalProcurementBudget = 0.0;
$procurementReorderList = [];

foreach ($inventoryCatalog as $id => $item) {
    $stock = $item['quantity'];
    $pendingDemand = $item['pending_demand'];
    $allocatedDemand = $item['allocated_demand'];
    $totalDemand = $item['project_demand'];
    $unitCost = $item['cost'];

    // Net Available position = Current Warehouse Stock - Unfulfilled Project Demand
    $netAvailable = $stock - $pendingDemand;
    $shortfall = max(0, $pendingDemand - $stock);

    // Status classification
    if ($shortfall > 0) {
        $statusKey = 'DEFICIT';
        $statusLabel = 'Critical Shortfall';
        $statusBadge = 'bg-rose-50 text-rose-700 border-rose-200';
        $criticalShortfallCount++;
        $totalShortfallUnits += $shortfall;

        // Recommended Reorder = Shortfall + 15% safety buffer (minimum +2 units)
        $buffer = max(2, (int)ceil($shortfall * 0.15));
        $recommendedOrderQty = $shortfall + $buffer;
        $estOrderCost = $recommendedOrderQty * $unitCost;

        $totalReorderUnits += $recommendedOrderQty;
        $totalProcurementBudget += $estOrderCost;

        $procurementReorderList[] = array_merge($item, [
            'shortfall'             => $shortfall,
            'net_available'         => $netAvailable,
            'recommended_order_qty' => $recommendedOrderQty,
            'est_order_cost'        => $estOrderCost,
            'urgency'               => 'CRITICAL',
            'status_label'          => $statusLabel,
            'status_badge'          => $statusBadge
        ]);

    } elseif ($stock == 0 && $pendingDemand == 0) {
        $statusKey = 'OUT_OF_STOCK';
        $statusLabel = 'Zero Stock';
        $statusBadge = 'bg-slate-100 text-slate-600 border-slate-200';
        $recommendedOrderQty = 10; // Standard baseline restock
        $estOrderCost = $recommendedOrderQty * $unitCost;
        $shortfall = 0;
    } elseif ($netAvailable <= 5 || $stock <= 10) {
        $statusKey = 'LOW_BUFFER';
        $statusLabel = 'Low Buffer';
        $statusBadge = 'bg-amber-50 text-amber-700 border-amber-200';
        $lowBufferCount++;
        $shortfall = 0;
        $recommendedOrderQty = max(5, 10 - $netAvailable);
        $estOrderCost = $recommendedOrderQty * $unitCost;

        if ($pendingDemand > 0) {
            // Also recommend for procurement review if pending projects will leave stock nearly empty
            $totalProcurementBudget += $estOrderCost;
            $totalReorderUnits += $recommendedOrderQty;
            $procurementReorderList[] = array_merge($item, [
                'shortfall'             => 0,
                'net_available'         => $netAvailable,
                'recommended_order_qty' => $recommendedOrderQty,
                'est_order_cost'        => $estOrderCost,
                'urgency'               => 'WARNING',
                'status_label'          => $statusLabel,
                'status_badge'          => $statusBadge
            ]);
        }
    } else {
        $statusKey = 'SUFFICIENT';
        $statusLabel = 'Sufficient';
        $statusBadge = 'bg-emerald-50 text-emerald-700 border-emerald-200';
        $healthyCount++;
        $shortfall = 0;
        $recommendedOrderQty = 0;
        $estOrderCost = 0.0;
    }

    $processedItems[$id] = array_merge($item, [
        'net_available'         => $netAvailable,
        'shortfall'             => $shortfall,
        'status_key'            => $statusKey,
        'status_label'          => $statusLabel,
        'status_badge'          => $statusBadge,
        'recommended_order_qty' => $recommendedOrderQty,
        'est_order_cost'        => $estOrderCost
    ]);
}

// Add uncatalogued project items into procurement list if any
foreach ($uncataloguedProjectItems as $uKey => $uItem) {
    $recQty = $uItem['qty_needed'] + 2;
    $estCost = $recQty * (float)$uItem['cost'];
    $totalShortfallUnits += $uItem['qty_needed'];
    $totalReorderUnits += $recQty;
    $totalProcurementBudget += $estCost;
    $criticalShortfallCount++;

    $procurementReorderList[] = [
        'id'                    => 0,
        'item_name'             => $uItem['item_name'],
        'barcode'               => $uItem['barcode'],
        'category'              => 'Uncatalogued BOM',
        'image_path'            => null,
        'supplier_id'           => 0,
        'supplier_name'         => 'Pending Supplier Allocation',
        'supplier_contact'      => '—',
        'supplier_phone'        => '—',
        'supplier_email'        => '—',
        'supplier_tier'         => 'Direct Source',
        'quantity'              => 0,
        'cost'                  => (float)$uItem['cost'],
        'unit_price'            => (float)$uItem['cost'] * 1.3,
        'project_demand'        => $uItem['qty_needed'],
        'pending_demand'        => $uItem['qty_needed'],
        'allocated_demand'      => 0,
        'net_available'         => -$uItem['qty_needed'],
        'shortfall'             => $uItem['qty_needed'],
        'recommended_order_qty' => $recQty,
        'est_order_cost'        => $estCost,
        'urgency'               => 'CRITICAL',
        'status_label'          => 'Uncatalogued Shortfall',
        'status_badge'          => 'bg-rose-50 text-rose-700 border-rose-200',
        'impacted_projects'     => [
            [
                'project_code'       => $uItem['project_code'],
                'client_name'        => $uItem['client_name'],
                'install_date'       => $uItem['install_date'],
                'qty_needed'         => $uItem['qty_needed'],
                'materials_deducted' => false,
                'stage_name'         => 'BOM Requirement'
            ]
        ]
    ];
}

// Sort procurement list by Shortfall (highest deficit first)
usort($procurementReorderList, function($a, $b) {
    if ($a['shortfall'] !== $b['shortfall']) {
        return $b['shortfall'] <=> $a['shortfall'];
    }
    return $b['est_order_cost'] <=> $a['est_order_cost'];
});

// Calculate Overall Readiness %
$totalProjects = count($activeProjects);
$readyProjectsCount = 0;
foreach ($projectsReadiness as $pr) {
    if ($pr['is_fully_stocked']) $readyProjectsCount++;
}
$portfolioReadinessRate = ($totalProjects > 0) ? round(($readyProjectsCount / $totalProjects) * 100) : 100;

// =========================================================================
// 3. CSV EXPORT DISPATCHER (STREAM SPREADSHEET TO USER)
// =========================================================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ANANEO_Project_Stocks_Reorder_Report_' . date('Ymd_His') . '.csv"');

    $output = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($output, ['ANANEO SOLAR HUB - PROJECT MATERIAL REQUIREMENTS & REORDER REPORT']);
    fputcsv($output, ['Generated Date', date('F d, Y h:i A') . ' (PST)']);
    fputcsv($output, ['Total Active Projects', $totalProjects]);
    fputcsv($output, ['Total Shortfall Units', $totalShortfallUnits]);
    fputcsv($output, ['Total Estimated Procurement Cost (PHP)', number_format($totalProcurementBudget, 2)]);
    fputcsv($output, []); // Empty line

    fputcsv($output, [
        'Item Name',
        'Barcode / SKU',
        'Category',
        'Actual Warehouse Stock',
        'Committed Project Demand',
        'Quotation Pipeline Demand',
        'Net Warehouse Balance',
        'Immediate Shortfall',
        'Recommended Order Qty',
        'Est. Unit Cost (PHP)',
        'Total Order Cost (PHP)',
        'Preferred Supplier',
        'Supplier Contact',
        'Supplier Email / Phone',
        'Impacted Projects & Quotations'
    ]);

    foreach ($procurementReorderList as $row) {
        $demandArr = [];
        if (!empty($row['impacted_projects'])) {
            foreach ($row['impacted_projects'] as $ip) {
                $demandArr[] = $ip['project_code'] . ' (' . $ip['qty_needed'] . 'x)';
            }
        }
        if (!empty($row['impacted_quotations'])) {
            foreach ($row['impacted_quotations'] as $iq) {
                $demandArr[] = $iq['quote_number'] . ' (' . $iq['qty_needed'] . 'x)';
            }
        }
        $demandStr = implode(', ', $demandArr);

        fputcsv($output, [
            $row['item_name'],
            $row['barcode'],
            $row['category'],
            $row['quantity'],
            $row['pending_demand'],
            $row['quotation_demand'] ?? 0,
            $row['net_available'],
            $row['shortfall'],
            $row['recommended_order_qty'],
            number_format($row['cost'], 2, '.', ''),
            number_format($row['est_order_cost'], 2, '.', ''),
            $row['supplier_name'],
            $row['supplier_contact'],
            $row['supplier_phone'] . ' | ' . $row['supplier_email'],
            $demandStr
        ]);
    }

    fclose($output);
    exit;
}

$pageTitle = 'Stock Analytics & Project Demand';
require_once __DIR__ . '/includes/header.php';
?>

<!-- ========================================================================= -->
<!-- CSS PRINT OVERRIDES & CUSTOM DESIGN TOKENS                                -->
<!-- ========================================================================= -->
<style>
@media print {
    body {
        background: #ffffff !important;
        color: #0f172a !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    #sidebar, #mobile-nav, header, nav, footer, .no-print, .print\:hidden {
        display: none !important;
    }
    .print-only {
        display: block !important;
    }
    .print-card {
        border: 1px solid #cbd5e1 !important;
        box-shadow: none !important;
        break-inside: avoid !important;
    }
    @page {
        size: landscape;
        margin: 10mm;
    }
}
.tab-active {
    background-color: #ffffff !important;
    color: #0f172a !important;
    box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.08), 0 1px 2px -1px rgba(0, 0, 0, 0.08) !important;
    border-color: rgba(226, 232, 240, 0.8) !important;
}
</style>

<div class="space-y-6 pb-12">

    <!-- ===================================================================== -->
    <!-- 1. BREADCRUMBS & COMMAND HEADER                                       -->
    <!-- ===================================================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 no-print">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    Dashboard
                </a>
                <span>/</span>
                <a href="inventory.php" class="hover:text-slate-600 transition-colors">Inventory</a>
                <span>/</span>
                <span class="text-emerald-600 font-extrabold uppercase tracking-wider">Project Stocks Analytics &amp; Shortfall Report</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight flex items-center gap-2.5">
                    <span>Project Stocks Analytics &amp; Reorder Engine</span>
                </h1>
                <?php if ($criticalShortfallCount > 0): ?>
                    <span class="px-2.5 py-1 rounded-full text-xs font-black bg-rose-100 text-rose-800 border border-rose-300 flex items-center gap-1.5 animate-pulse">
                        <span class="w-2 h-2 rounded-full bg-rose-600"></span>
                        <span><?php echo $criticalShortfallCount; ?> Deficit Item(s)</span>
                    </span>
                <?php else: ?>
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                        <span>All Project Stocks Covered</span>
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-xs text-slate-500 font-medium mt-1">
                Material Requirements Planning (MRP): Comparing committed project demand vs. warehouse stock on hand to prevent EPC site installation delays.
            </p>
        </div>

        <!-- Quick Action Toolbar -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="stock_analytics.php?export=csv" class="h-10 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs flex items-center gap-2 shadow-xs transition-all active:scale-95 cursor-pointer">
                <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Export CSV Report</span>
            </a>

            <button type="button" onclick="printProcurementReport()" class="h-10 px-4 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs border border-slate-200/90 shadow-2xs flex items-center gap-2 transition-all cursor-pointer">
                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                <span>Print Reorder Sheet</span>
            </button>

            <a href="purchase_orders.php" class="h-10 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs flex items-center gap-2 shadow-sm transition-all active:scale-95 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>Purchase Orders Hub</span>
            </a>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- 2. EXECUTIVE METRICS RIBBON                                           -->
    <!-- ===================================================================== -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3.5 no-print">
        
        <!-- Metric 1: Warehouse Stock on Hand -->
        <div class="p-4 rounded-3xl bg-white border border-slate-200/90 shadow-2xs space-y-1">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-[10px] font-black uppercase tracking-wider">Warehouse Stock</span>
                <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-slate-900 font-mono tracking-tight"><?php echo number_format($totalWarehouseUnits); ?> <span class="text-xs font-sans text-slate-400 font-semibold">units</span></div>
            <div class="text-[11px] text-slate-500 font-medium">Valuation: <strong class="font-mono text-slate-800">₱<?php echo number_format($totalWarehouseValuation, 2); ?></strong></div>
        </div>

        <!-- Metric 2: Active Project & Quotation Material Demand -->
        <div class="p-4 rounded-3xl bg-white border border-slate-200/90 shadow-2xs space-y-1">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-[10px] font-black uppercase tracking-wider">Committed Demand</span>
                <div class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-blue-900 font-mono tracking-tight"><?php echo number_format($totalProjectDemandUnits); ?> <span class="text-xs font-sans text-slate-400 font-semibold">units</span></div>
            <div class="text-[11px] text-slate-500 font-medium">Projects: <strong class="text-slate-800"><?php echo $totalProjects; ?></strong> &bull; Pipeline Quotes: <strong class="text-sky-700"><?php echo $totalQuotationsCount; ?></strong></div>
        </div>

        <!-- Metric 3: Critical Deficit Shortfall -->
        <div class="p-4 rounded-3xl bg-white border border-slate-200/90 shadow-2xs space-y-1">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-[10px] font-black uppercase tracking-wider">Shortfall Deficit</span>
                <div class="w-7 h-7 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
            </div>
            <div class="text-2xl font-black font-mono tracking-tight <?php echo $totalShortfallUnits > 0 ? 'text-rose-600' : 'text-slate-900'; ?>">
                <?php echo number_format($totalShortfallUnits); ?> <span class="text-xs font-sans text-slate-400 font-semibold">units</span>
            </div>
            <div class="text-[11px] text-slate-500 font-medium">Across <strong class="text-rose-700"><?php echo $criticalShortfallCount; ?></strong> critical SKU(s)</div>
        </div>

        <!-- Metric 4: Reorder Capital Required -->
        <div class="p-4 rounded-3xl bg-white border border-slate-200/90 shadow-2xs space-y-1">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-[10px] font-black uppercase tracking-wider">Procurement Budget</span>
                <div class="w-7 h-7 rounded-lg bg-purple-50 text-purple-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                </div>
            </div>
            <div class="text-2xl font-black text-purple-900 font-mono tracking-tight">₱<?php echo number_format($totalProcurementBudget, 2); ?></div>
            <div class="text-[11px] text-slate-500 font-medium">Est. capital to order needed stocks</div>
        </div>

        <!-- Metric 5: Projects & Quotations Readiness Rate -->
        <div class="p-4 rounded-3xl bg-white border border-slate-200/90 shadow-2xs space-y-1 col-span-2 lg:col-span-1">
            <div class="flex items-center justify-between text-slate-400">
                <span class="text-[10px] font-black uppercase tracking-wider">Stock Readiness</span>
                <div class="w-7 h-7 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>
            <div class="text-2xl font-black font-mono tracking-tight text-slate-900 flex items-baseline gap-1.5">
                <span><?php echo $portfolioReadinessRate; ?>%</span>
                <span class="text-xs font-sans text-slate-400 font-semibold">(<?php echo $readyProjectsCount; ?>/<?php echo $totalProjects; ?> ready)</span>
            </div>
            <div class="text-[10px] text-slate-500 font-medium">
                Quotes: <span class="font-bold text-rose-600"><?php echo $quotationsDeficitCount; ?> Deficit</span> &bull; <span class="font-bold text-amber-600"><?php echo $quotationsLowBufferCount; ?> Low</span> &bull; <span class="font-bold text-emerald-600"><?php echo $quotationsSufficientCount; ?> Ok</span>
            </div>
        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- 3. NAVIGATION TABS (MATRIX vs. REORDER vs. PROJECTS vs. QUOTATIONS)   -->
    <!-- ===================================================================== -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-200/80 pb-2 no-print">
        <div class="inline-flex p-1 bg-slate-100 rounded-2xl border border-slate-200/70 text-xs font-bold text-slate-600 flex-wrap gap-1">
            <button type="button" onclick="switchStockTab('matrix')" id="stockTabBtn_matrix" class="px-4 py-2 rounded-xl transition-all tab-active flex items-center gap-2 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                <span>Stock vs. Demand Matrix</span>
                <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-[10px] font-mono text-slate-700"><?php echo count($processedItems); ?></span>
            </button>
            <button type="button" onclick="switchStockTab('reorder')" id="stockTabBtn_reorder" class="px-4 py-2 rounded-xl transition-all hover:text-slate-900 flex items-center gap-2 cursor-pointer">
                <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Items to Order</span>
                <?php if (count($procurementReorderList) > 0): ?>
                    <span class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-mono font-black"><?php echo count($procurementReorderList); ?></span>
                <?php endif; ?>
            </button>
            <button type="button" onclick="switchStockTab('projects')" id="stockTabBtn_projects" class="px-4 py-2 rounded-xl transition-all hover:text-slate-900 flex items-center gap-2 cursor-pointer">
                <svg class="w-4 h-4 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                <span>Project BOM Fulfillment</span>
                <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-[10px] font-mono text-slate-700"><?php echo $totalProjects; ?></span>
            </button>
            <button type="button" onclick="switchStockTab('quotations')" id="stockTabBtn_quotations" class="px-4 py-2 rounded-xl transition-all hover:text-slate-900 flex items-center gap-2 cursor-pointer">
                <svg class="w-4 h-4 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Quotation Stock Analysis</span>
                <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-[10px] font-mono text-slate-700"><?php echo $totalQuotationsCount; ?></span>
                <?php if ($quotationsDeficitCount > 0): ?>
                    <span class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[9px] font-mono font-bold animate-pulse"><?php echo $quotationsDeficitCount; ?> Deficit</span>
                <?php endif; ?>
            </button>
        </div>

        <!-- Live Search Box -->
        <div class="relative w-full sm:w-72">
            <input type="text" id="liveStockSearch" onkeyup="filterStockRows(this.value)" placeholder="Search item, barcode, category, project..." 
                   class="w-full pl-9 pr-4 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 outline-none shadow-2xs transition-all">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        </div>
    </div>

    <!-- ===================================================================== -->
    <!-- TAB PANE 1: STOCK vs. DEMAND COMPARATIVE MATRIX                       -->
    <!-- ===================================================================== -->
    <div id="pane_matrix" class="space-y-4">

        <!-- Category & Status Quick Filters -->
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-3.5 rounded-2xl border border-slate-200/80 shadow-2xs no-print">
            <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold">
                <span class="text-slate-400 mr-1 text-[11px] uppercase tracking-wider">Status:</span>
                <button type="button" onclick="filterByStatus('all', this)" class="matrix-status-btn px-3 py-1 rounded-lg bg-slate-900 text-white shadow-2xs cursor-pointer">
                    All (<?php echo count($processedItems); ?>)
                </button>
                <button type="button" onclick="filterByStatus('DEFICIT', this)" class="matrix-status-btn px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-rose-700 cursor-pointer">
                    Deficit (<?php echo $criticalShortfallCount; ?>)
                </button>
                <button type="button" onclick="filterByStatus('LOW_BUFFER', this)" class="matrix-status-btn px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-amber-700 cursor-pointer">
                    Low Buffer (<?php echo $lowBufferCount; ?>)
                </button>
                <button type="button" onclick="filterByStatus('SUFFICIENT', this)" class="matrix-status-btn px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-emerald-700 cursor-pointer">
                    Sufficient (<?php echo $healthyCount; ?>)
                </button>
            </div>

            <!-- Category Selector -->
            <div class="flex items-center gap-2 text-xs">
                <span class="text-slate-400 font-bold uppercase text-[10px] tracking-wider">Category:</span>
                <select id="matrixCategorySelect" onchange="filterByCategory(this.value)" class="px-3 py-1.5 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500/20">
                    <option value="">All Categories</option>
                    <?php foreach ($categoriesList as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Master Stock & Project Demand Matrix Table -->
        <div class="bg-white rounded-3xl border border-slate-200/90 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/90 text-slate-500 uppercase tracking-wider text-[10px] font-extrabold border-b border-slate-200/80">
                            <th class="py-3.5 px-4">Equipment / Item Description</th>
                            <th class="py-3.5 px-3">Category</th>
                            <th class="py-3.5 px-3 text-right">Actual Stock</th>
                            <th class="py-3.5 px-3 text-right">Project Demand</th>
                            <th class="py-3.5 px-3 text-right">Quote Demand</th>
                            <th class="py-3.5 px-3 text-right">Net Available</th>
                            <th class="py-3.5 px-4">Stock vs Demand Coverage</th>
                            <th class="py-3.5 px-3 text-center">Status</th>
                            <th class="py-3.5 px-4 text-right">Preferred Supplier</th>
                            <th class="py-3.5 px-4 text-right no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="matrixTableBody" class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php foreach ($processedItems as $row): 
                            $stock = $row['quantity'];
                            $demand = $row['pending_demand'];
                            $net = $row['net_available'];
                            $statusKey = $row['status_key'];
                            $coverageRatio = ($demand > 0) ? min(100, round(($stock / $demand) * 100)) : 100;
                            $searchBlob = strtolower($row['item_name'] . ' ' . $row['barcode'] . ' ' . $row['category'] . ' ' . $row['supplier_name']);
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors stock-matrix-row" 
                            data-status="<?php echo $statusKey; ?>" 
                            data-category="<?php echo htmlspecialchars($row['category']); ?>"
                            data-search="<?php echo htmlspecialchars($searchBlob); ?>">
                            
                            <!-- Item Description & SKU -->
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center font-bold text-xs shrink-0 border border-slate-200/60">
                                        <?php if (!empty($row['image_path'])): ?>
                                            <img src="../uploads/<?php echo htmlspecialchars($row['image_path']); ?>" alt="" class="w-full h-full object-cover rounded-xl" onerror="this.style.display='none'">
                                        <?php else: ?>
                                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <span class="font-bold text-slate-900 block leading-tight"><?php echo htmlspecialchars($row['item_name']); ?></span>
                                        <span class="text-[10px] text-slate-400 font-mono block">SKU: <?php echo htmlspecialchars($row['barcode'] ?: 'NO-SKU'); ?></span>
                                    </div>
                                </div>
                            </td>

                            <!-- Category -->
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200/60">
                                    <?php echo htmlspecialchars($row['category']); ?>
                                </span>
                            </td>

                            <!-- Actual Stock -->
                            <td class="py-3 px-3 text-right whitespace-nowrap font-mono font-bold text-slate-900">
                                <?php echo number_format($stock); ?>
                            </td>

                            <!-- Project Demand -->
                            <td class="py-3 px-3 text-right whitespace-nowrap font-mono">
                                <?php if ($demand > 0): ?>
                                    <span class="font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-lg border border-blue-200">
                                        <?php echo number_format($demand); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-400">0</span>
                                <?php endif; ?>
                            </td>

                            <!-- Quote Demand -->
                            <td class="py-3 px-3 text-right whitespace-nowrap font-mono">
                                <?php $qDemand = (int)($row['quotation_demand'] ?? 0);
                                if ($qDemand > 0): ?>
                                    <span class="font-bold text-sky-700 bg-sky-50 px-2 py-0.5 rounded-lg border border-sky-200" title="Needed across active quotation pipeline">
                                        <?php echo number_format($qDemand); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-400">0</span>
                                <?php endif; ?>
                            </td>

                            <!-- Net Available Position -->
                            <td class="py-3 px-3 text-right whitespace-nowrap font-mono font-bold">
                                <?php if ($net < 0): ?>
                                    <span class="text-rose-700 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-200">
                                        <?php echo number_format($net); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-emerald-700">
                                        +<?php echo number_format($net); ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Coverage Bar -->
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="w-36 space-y-1">
                                    <div class="flex items-center justify-between text-[10px] font-mono">
                                        <span class="text-slate-400">Ratio</span>
                                        <span class="font-bold <?php echo $net < 0 ? 'text-rose-600' : 'text-slate-700'; ?>"><?php echo $coverageRatio; ?>%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                                        <div class="h-1.5 rounded-full <?php echo $net < 0 ? 'bg-rose-500' : ($stock <= 10 ? 'bg-amber-400' : 'bg-emerald-500'); ?>" 
                                             style="width: <?php echo $coverageRatio; ?>%;"></div>
                                    </div>
                                </div>
                            </td>

                            <!-- Status Badge -->
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border <?php echo $row['status_badge']; ?>">
                                    <?php if ($row['status_key'] === 'DEFICIT'): ?>
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-600 animate-ping"></span>
                                    <?php endif; ?>
                                    <span><?php echo $row['status_label']; ?></span>
                                </span>
                            </td>

                            <!-- Preferred Supplier -->
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <span class="font-bold text-slate-800 text-[11px] block"><?php echo htmlspecialchars($row['supplier_name']); ?></span>
                                <span class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($row['supplier_phone']); ?></span>
                            </td>

                            <!-- Actions -->
                            <td class="py-3 px-4 text-right whitespace-nowrap no-print">
                                <?php if ($net < 0): ?>
                                    <a href="purchase_orders.php?prefill_supplier=<?php echo $row['supplier_id']; ?>&prefill_item=<?php echo $row['id']; ?>&prefill_qty=<?php echo $row['recommended_order_qty']; ?>" 
                                       class="px-2.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-[10px] inline-flex items-center gap-1 shadow-xs transition-all cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                        <span>Order <?php echo $row['recommended_order_qty']; ?></span>
                                    </a>
                                <?php else: ?>
                                    <a href="inventory.php" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-all inline-block" title="View in Equipment Stock">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- TAB PANE 2: 🚨 REORDER & PROCUREMENT RECOMMENDATIONS REPORT           -->
    <!-- ===================================================================== -->
    <div id="pane_reorder" class="hidden space-y-6">

        <!-- Printable Document Area Header -->
        <div class="bg-white p-6 rounded-3xl border border-slate-200/90 shadow-2xs space-y-4 print-card">
            
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-4 border-b border-slate-200">
                <div class="flex items-center gap-3.5">
                    <img src="../assets/logo.png" alt="ANANEO Logo" class="h-12 w-auto object-contain" onerror="this.style.display='none'">
                    <div>
                        <h2 class="text-lg font-black uppercase tracking-tight text-slate-900 leading-tight">ANANEO SOLAR HUB</h2>
                        <p class="text-xs text-slate-600 font-bold">EPC Material Requirements Planning &amp; Procurement Requisition</p>
                        <p class="text-[11px] text-slate-400 font-medium">Cabanatuan City, Nueva Ecija &bull; Central Luzon Operations</p>
                    </div>
                </div>
                <div class="text-right">
                    <span class="inline-block px-3 py-1 rounded-lg text-[10px] font-black bg-rose-700 text-white uppercase tracking-wider">
                        PROCUREMENT REORDER REPORT
                    </span>
                    <div class="text-[11px] text-slate-500 font-mono mt-1.5">Generated: <?php echo date('F d, Y • h:i A'); ?> (PST)</div>
                    <div class="text-[11px] text-slate-400 font-mono">Ref: ASH-MRP-<?php echo date('Ymd-Hi'); ?></div>
                </div>
            </div>

            <!-- Report Notice Banner -->
            <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 flex items-start gap-3 text-xs text-amber-900 no-print">
                <svg class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <span class="font-bold block">Actionable Procurement Items Identified:</span>
                    <span class="text-amber-800">
                        The items below represent immediate physical shortfalls or critical buffer warnings against active project commitments. Approving purchase orders for these SKUs ensures seamless project milestone turnarounds.
                    </span>
                </div>
            </div>

            <!-- Items Table -->
            <div class="border border-slate-200 rounded-2xl overflow-hidden">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 uppercase tracking-wider text-[10px] font-black border-b border-slate-200">
                            <th class="py-3 px-3 w-10 text-center">#</th>
                            <th class="py-3 px-3">Item Name &amp; Spec</th>
                            <th class="py-3 px-3">Category</th>
                            <th class="py-3 px-3 text-right">On Hand</th>
                            <th class="py-3 px-3 text-right">Demand</th>
                            <th class="py-3 px-3 text-right text-rose-700">Shortfall</th>
                            <th class="py-3 px-3 text-right font-black">To Order</th>
                            <th class="py-3 px-3 text-right">Est. Unit Cost</th>
                            <th class="py-3 px-3 text-right">Budget (₱)</th>
                            <th class="py-3 px-3">Preferred Supplier</th>
                            <th class="py-3 px-3 no-print text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium">
                        <?php if (empty($procurementReorderList)): ?>
                            <tr>
                                <td colspan="11" class="py-12 text-center text-slate-400">
                                    <div class="w-12 h-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-2">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    </div>
                                    <span class="font-bold text-slate-800 block text-sm">All Active Project Materials Covered</span>
                                    <span class="text-xs text-slate-400 mt-0.5 block">No immediate stock shortfalls detected for current project schedules.</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php 
                            $rIdx = 1;
                            foreach ($procurementReorderList as $item): 
                            ?>
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="py-3 px-3 text-center text-slate-400 font-mono"><?php echo $rIdx++; ?></td>
                                <td class="py-3 px-3">
                                    <span class="font-bold text-slate-900 block"><?php echo htmlspecialchars($item['item_name']); ?></span>
                                    <span class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($item['barcode'] ?: 'SKU-PENDING'); ?></span>
                                    <?php if (!empty($item['impacted_projects'])): ?>
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            <?php foreach ($item['impacted_projects'] as $imp): ?>
                                                <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-mono bg-blue-50 text-blue-700 border border-blue-200" title="<?php echo htmlspecialchars($imp['client_name']); ?> (Target: <?php echo $imp['install_date']; ?>)">
                                                    <?php echo htmlspecialchars($imp['project_code']); ?>: <strong><?php echo $imp['qty_needed']; ?>x</strong>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                        <?php echo htmlspecialchars($item['category']); ?>
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-slate-800"><?php echo number_format($item['quantity']); ?></td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-blue-700"><?php echo number_format($item['pending_demand']); ?></td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-rose-600 bg-rose-50/50">
                                    <?php echo ($item['shortfall'] > 0) ? '-' . number_format($item['shortfall']) : '0'; ?>
                                </td>
                                <td class="py-3 px-3 text-right font-mono font-black text-slate-900 text-sm bg-emerald-50/50">
                                    <?php echo number_format($item['recommended_order_qty']); ?>
                                </td>
                                <td class="py-3 px-3 text-right font-mono text-slate-600">₱<?php echo number_format($item['cost'], 2); ?></td>
                                <td class="py-3 px-3 text-right font-mono font-bold text-slate-900">₱<?php echo number_format($item['est_order_cost'], 2); ?></td>
                                <td class="py-3 px-3">
                                    <span class="font-bold text-slate-800 block text-[11px]"><?php echo htmlspecialchars($item['supplier_name']); ?></span>
                                    <span class="text-[10px] text-slate-400 font-mono block"><?php echo htmlspecialchars($item['supplier_phone']); ?></span>
                                    <span class="text-[10px] text-slate-400 font-mono block"><?php echo htmlspecialchars($item['supplier_email']); ?></span>
                                </td>
                                <td class="py-3 px-3 text-right no-print whitespace-nowrap">
                                    <?php
                                        $poLink = 'purchase_orders.php?';
                                        if (!empty($item['id'])) {
                                            $poLink .= 'prefill_supplier=' . (int)$item['supplier_id'] . '&prefill_item=' . (int)$item['id'] . '&prefill_qty=' . (int)$item['recommended_order_qty'];
                                        } else {
                                            $poLink .= 'prefill_custom_name=' . urlencode($item['item_name']) . '&prefill_cost=' . (float)$item['cost'] . '&prefill_qty=' . (int)$item['recommended_order_qty'];
                                        }
                                    ?>
                                    <a href="<?php echo $poLink; ?>" 
                                       class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs inline-flex items-center gap-1 shadow-xs transition-all active:scale-95 cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                        <span>Create PO</span>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot class="bg-slate-900 text-white font-black text-xs border-t-2 border-slate-900">
                        <tr>
                            <td colspan="6" class="py-3 px-3 uppercase tracking-wider">Total Recommended Procurement Capital</td>
                            <td class="py-3 px-3 text-right font-mono text-amber-400"><?php echo number_format($totalReorderUnits); ?> units</td>
                            <td></td>
                            <td class="py-3 px-3 text-right font-mono text-emerald-400 text-sm">₱<?php echo number_format($totalProcurementBudget, 2); ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Authorization Signatures (Corporate Print / Verification) -->
            <div class="mt-8 pt-6 border-t-2 border-slate-200 grid grid-cols-3 gap-6 text-center text-xs">
                <div>
                    <div class="h-12 border-b border-slate-400 border-dashed"></div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Prepared By</span>
                    <span class="font-bold text-slate-900 text-xs block">ANANEO Warehouse Supervisor</span>
                    <span class="text-[10px] text-slate-400">Inventory &amp; Logistics Control</span>
                </div>
                <div>
                    <div class="h-12 border-b border-slate-400 border-dashed"></div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Verified &amp; Reconciled By</span>
                    <span class="font-bold text-slate-900 text-xs block">Lead Solar Project Engineer</span>
                    <span class="text-[10px] text-slate-400">EPC Engineering Operations</span>
                </div>
                <div>
                    <div class="h-12 border-b border-slate-400 border-dashed"></div>
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mt-1.5">Approved for Purchase By</span>
                    <span class="font-bold text-slate-900 text-xs block">Managing Director / Treasury</span>
                    <span class="text-[10px] text-slate-400">Executive Management</span>
                </div>
            </div>

        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- TAB PANE 3: 🛠️ PROJECT-BY-PROJECT BOM FULFILLMENT DRILL-DOWN          -->
    <!-- ===================================================================== -->
    <div id="pane_projects" class="hidden space-y-4">

        <!-- Selector Card -->
        <div class="bg-white p-4 rounded-3xl border border-slate-200/90 shadow-2xs flex flex-wrap items-center justify-between gap-4 no-print">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Project-Specific Material Fulfillment Inspector</h3>
                    <p class="text-xs text-slate-500">Select any active solar project to inspect its Bill of Materials readiness against live warehouse stocks.</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <select id="projectInspectorSelect" onchange="inspectProjectBOM(this.value)" class="px-4 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500/20">
                    <option value="">-- Choose Project to Inspect --</option>
                    <?php foreach ($activeProjects as $ap): ?>
                        <option value="<?php echo $ap['id']; ?>">
                            <?php echo htmlspecialchars($ap['project_code']); ?> &bull; <?php echo htmlspecialchars($ap['client_name']); ?> (<?php echo number_format($ap['system_size_kwp'], 2); ?> kWp)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Dynamic Project Inspection Deck -->
        <div id="projectInspectionContainer" class="bg-white rounded-3xl border border-slate-200/90 shadow-2xs p-6 space-y-5">
            <div class="text-center py-12 text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span class="font-bold text-slate-700 text-sm block">Select a Project Above</span>
                <span class="text-xs text-slate-400 mt-1 block">Cross-reference required BOM quantities with live warehouse availability.</span>
            </div>
        </div>

    </div>

    <!-- ===================================================================== -->
    <!-- TAB PANE 4: 📋 QUOTATION STOCK ANALYSIS & PIPELINE DEMAND             -->
    <!-- ===================================================================== -->
    <div id="pane_quotations" class="hidden space-y-4">

        <!-- Quotation Status Quick Filters & Metrics Strip -->
        <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-3.5 rounded-2xl border border-slate-200/80 shadow-2xs no-print">
            <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold">
                <span class="text-slate-400 mr-1 text-[11px] uppercase tracking-wider">Quote Status:</span>
                <button type="button" onclick="filterQuoteByStatus('all', this)" class="quote-status-btn px-3 py-1 rounded-lg bg-slate-900 text-white shadow-2xs cursor-pointer">
                    All (<?php echo $totalQuotationsCount; ?>)
                </button>
                <button type="button" onclick="filterQuoteByStatus('DEFICIT', this)" class="quote-status-btn px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-rose-700 cursor-pointer">
                    Deficit (<?php echo $quotationsDeficitCount; ?>)
                </button>
                <button type="button" onclick="filterQuoteByStatus('LOW_BUFFER', this)" class="quote-status-btn px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-amber-700 cursor-pointer">
                    Low Buffer (<?php echo $quotationsLowBufferCount; ?>)
                </button>
                <button type="button" onclick="filterQuoteByStatus('SUFFICIENT', this)" class="quote-status-btn px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-emerald-700 cursor-pointer">
                    Sufficient (<?php echo $quotationsSufficientCount; ?>)
                </button>
            </div>

            <div class="text-xs text-slate-500 font-medium">
                Shortfall Pipeline Capital: <strong class="font-mono text-rose-700">₱<?php echo number_format($totalQuotationShortfallCost, 2); ?></strong>
            </div>
        </div>

        <!-- Master Quotation Stock Analysis Table -->
        <div class="bg-white rounded-3xl border border-slate-200/90 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50/90 text-slate-500 uppercase tracking-wider text-[10px] font-extrabold border-b border-slate-200/80">
                            <th class="py-3.5 px-4">Quote # &amp; Client</th>
                            <th class="py-3.5 px-3">System Specification</th>
                            <th class="py-3.5 px-3">Hardware BOM</th>
                            <th class="py-3.5 px-4 text-center">Stock Readiness Status</th>
                            <th class="py-3.5 px-3 text-right">BOM Valuation</th>
                            <th class="py-3.5 px-3 text-right text-rose-600">Shortfall Cost</th>
                            <th class="py-3.5 px-4 text-right no-print">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="quotesStockTableBody" class="divide-y divide-slate-100 font-medium text-slate-700">
                        <?php if (empty($activeQuotations)): ?>
                            <tr>
                                <td colspan="7" class="py-12 text-center text-slate-400">
                                    <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </div>
                                    <p class="font-bold text-slate-700 text-sm">No Active Unconverted Quotations Found</p>
                                    <p class="text-xs text-slate-400 mt-1">All quotations are converted to projects or none are currently logged.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($activeQuotations as $qRow): 
                                $rInfo = $qRow['readiness'] ?? [];
                                $ovStatus = $rInfo['overall_status'] ?? 'SUFFICIENT';
                                $ovLabel = $rInfo['overall_status_label'] ?? 'Sufficient';
                                $ovBadge = $rInfo['overall_status_badge'] ?? 'bg-emerald-50 text-emerald-700 border-emerald-200';
                                $searchBlob = strtolower($qRow['quote_number'] . ' ' . $qRow['client_name'] . ' ' . ($qRow['site_address'] ?? '') . ' ' . ($qRow['system_type'] ?? '') . ' ' . ($qRow['inverter_model'] ?? ''));
                                $bomItemsCount = (int)($rInfo['total_items'] ?? 0);
                                $bomUnitsCount = (int)($rInfo['total_required_units'] ?? 0);
                                $deficitCount = (int)($rInfo['deficit_items'] ?? 0);
                                $lowBufferCount = (int)($rInfo['low_buffer_items'] ?? 0);
                                $shortfallCost = (float)($rInfo['total_shortfall_cost'] ?? 0);
                                $bomCost = (float)($rInfo['total_bom_cost'] ?? 0);
                            ?>
                            <tr class="hover:bg-slate-50/80 transition-colors quote-stock-row"
                                data-status="<?php echo $ovStatus; ?>"
                                data-search="<?php echo htmlspecialchars($searchBlob); ?>">
                                
                                <!-- Quote # & Client -->
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center font-bold text-xs shrink-0 border border-slate-200/60 font-mono">
                                            QUO
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-900 block font-mono"><?php echo htmlspecialchars($qRow['quote_number']); ?></span>
                                            <span class="text-xs text-slate-700 font-bold block truncate max-w-xs"><?php echo htmlspecialchars($qRow['client_name']); ?></span>
                                            <span class="text-[10px] text-slate-400 font-mono"><?php echo htmlspecialchars($qRow['client_phone'] ?: 'No Phone'); ?></span>
                                        </div>
                                    </div>
                                </td>

                                <!-- System Specs -->
                                <td class="py-3.5 px-3 whitespace-nowrap">
                                    <span class="font-extrabold text-slate-900 block font-mono"><?php echo number_format((float)$qRow['system_size_kwp'], 2); ?> kWp</span>
                                    <span class="text-[10px] text-slate-500 block"><?php echo htmlspecialchars($qRow['system_type'] ?: 'Grid-Tied'); ?></span>
                                    <span class="text-[10px] text-slate-400 font-mono block truncate max-w-[150px]"><?php echo htmlspecialchars($qRow['inverter_model'] ?: 'Standard Inverter'); ?></span>
                                </td>

                                <!-- Hardware BOM -->
                                <td class="py-3.5 px-3 whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold border border-slate-200/80 font-mono inline-block">
                                        <?php echo $bomItemsCount; ?> Items (<?php echo $bomUnitsCount; ?> units)
                                    </span>
                                </td>

                                <!-- Stock Readiness Status -->
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <?php if ($ovStatus === 'DEFICIT'): ?>
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200 animate-pulse">
                                            <span class="w-2 h-2 rounded-full bg-rose-600"></span>
                                            <span>Deficit (<?php echo $deficitCount; ?> Short)</span>
                                        </span>
                                    <?php elseif ($ovStatus === 'LOW_BUFFER'): ?>
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            <span class="w-2 h-2 rounded-full bg-amber-600"></span>
                                            <span>Low Buffer (Stock Tight)</span>
                                        </span>
                                    <?php elseif ($ovStatus === 'SUFFICIENT'): ?>
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                            <span>Sufficient (100% In Stock)</span>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-slate-400 font-mono text-xs">No BOM Defined</span>
                                    <?php endif; ?>
                                </td>

                                <!-- BOM Valuation -->
                                <td class="py-3.5 px-3 text-right whitespace-nowrap font-mono font-bold text-slate-900">
                                    ₱<?php echo number_format($bomCost, 2); ?>
                                </td>

                                <!-- Shortfall Cost -->
                                <td class="py-3.5 px-3 text-right whitespace-nowrap font-mono font-bold">
                                    <?php if ($shortfallCost > 0): ?>
                                        <span class="text-rose-700 bg-rose-50 px-2 py-0.5 rounded-lg border border-rose-200">
                                            -₱<?php echo number_format($shortfallCost, 2); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-emerald-700">₱0.00</span>
                                    <?php endif; ?>
                                </td>

                                <!-- Actions -->
                                <td class="py-3.5 px-4 text-right whitespace-nowrap no-print space-x-1">
                                    <button type="button" onclick="inspectQuoteBOM(<?php echo $qRow['id']; ?>)" class="px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs inline-flex items-center gap-1 transition-all cursor-pointer">
                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        <span>Inspect BOM</span>
                                    </button>
                                    <a href="quotations.php?search=<?php echo urlencode($qRow['quote_number']); ?>" class="px-2.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs inline-flex items-center gap-1 transition-all cursor-pointer">
                                        <span>Convert &rarr;</span>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Quotation-Specific BOM Fulfillment Inspector -->
        <div class="bg-white p-4 rounded-3xl border border-slate-200/90 shadow-2xs flex flex-wrap items-center justify-between gap-4 no-print mt-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-sky-50 text-sky-600 flex items-center justify-center font-bold">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Quotation Material Readiness &amp; BOM Inspector</h3>
                    <p class="text-xs text-slate-500">Examine quotation hardware items item-by-item against physical warehouse stocks to see if Deficit, Low Buffer, or Sufficient.</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <select id="quoteInspectorSelect" onchange="inspectQuoteBOM(this.value)" class="px-4 py-2 rounded-xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 focus:ring-2 focus:ring-emerald-500/20">
                    <option value="">-- Choose Quotation to Inspect --</option>
                    <?php foreach ($activeQuotations as $aq): ?>
                        <option value="<?php echo $aq['id']; ?>">
                            <?php echo htmlspecialchars($aq['quote_number']); ?> &bull; <?php echo htmlspecialchars($aq['client_name']); ?> (<?php echo number_format((float)$aq['system_size_kwp'], 2); ?> kWp) - [<?php echo $aq['readiness']['overall_status_label'] ?? 'Check'; ?>]
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Dynamic Quotation Inspection Deck -->
        <div id="quoteInspectionContainer" class="bg-white rounded-3xl border border-slate-200/90 shadow-2xs p-6 space-y-5">
            <div class="text-center py-12 text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span class="font-bold text-slate-700 text-sm block">Select a Quotation Above</span>
                <span class="text-xs text-slate-400 mt-1 block">Cross-reference quotation BOM items to see if they are Deficit, Low Buffer, or Sufficient.</span>
            </div>
        </div>

    </div>

</div>

<!-- Pass dynamic JSON data for interactive filters and inspectors -->
<script>
const RAW_INVENTORY_DATA = <?php echo json_encode(array_values($processedItems), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const RAW_ACTIVE_PROJECTS = <?php echo json_encode($activeProjects, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const RAW_PROJECT_READINESS = <?php echo json_encode($projectsReadiness, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
const RAW_ACTIVE_QUOTATIONS = <?php echo json_encode($activeQuotations, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

// 1. Tab Switching Controller
function switchStockTab(tabName) {
    const tabs = ['matrix', 'reorder', 'projects', 'quotations'];
    tabs.forEach(t => {
        const pane = document.getElementById('pane_' + t);
        const btn = document.getElementById('stockTabBtn_' + t);
        if (pane && btn) {
            if (t === tabName) {
                pane.classList.remove('hidden');
                btn.classList.add('tab-active');
                btn.classList.remove('hover:text-slate-900');
            } else {
                pane.classList.add('hidden');
                btn.classList.remove('tab-active');
                btn.classList.add('hover:text-slate-900');
            }
        }
    });

    history.replaceState(null, null, `?tab=${tabName}`);
}

// 2. Filter Matrix Rows by Status
function filterByStatus(statusKey, btnEl) {
    document.querySelectorAll('.matrix-status-btn').forEach(b => {
        b.classList.remove('bg-slate-900', 'text-white', 'shadow-2xs');
        b.classList.add('bg-slate-100', 'hover:bg-slate-200');
    });
    if (btnEl) {
        btnEl.classList.remove('bg-slate-100', 'hover:bg-slate-200');
        btnEl.classList.add('bg-slate-900', 'text-white', 'shadow-2xs');
    }

    const rows = document.querySelectorAll('.stock-matrix-row');
    const selectedCat = document.getElementById('matrixCategorySelect')?.value || '';
    const query = (document.getElementById('liveStockSearch')?.value || '').toLowerCase().trim();

    rows.forEach(r => {
        const rStatus = r.dataset.status;
        const rCat = r.dataset.category;
        const rSearch = r.dataset.search || '';

        const matchStatus = (statusKey === 'all' || rStatus === statusKey);
        const matchCat = (!selectedCat || rCat === selectedCat);
        const matchQuery = (!query || rSearch.includes(query));

        if (matchStatus && matchCat && matchQuery) {
            r.classList.remove('hidden');
        } else {
            r.classList.add('hidden');
        }
    });
}

// 3. Filter Matrix by Category
function filterByCategory(cat) {
    const activeStatusBtn = document.querySelector('.matrix-status-btn.bg-slate-900');
    const statusKey = activeStatusBtn ? (activeStatusBtn.innerText.includes('Deficit') ? 'DEFICIT' : (activeStatusBtn.innerText.includes('Low') ? 'LOW_BUFFER' : (activeStatusBtn.innerText.includes('Sufficient') ? 'SUFFICIENT' : 'all'))) : 'all';
    filterByStatus(statusKey, activeStatusBtn);
}

// 4. Filter Quotations by Status (Deficit, Low Buffer, Sufficient)
function filterQuoteByStatus(statusKey, btnEl) {
    document.querySelectorAll('.quote-status-btn').forEach(b => {
        b.classList.remove('bg-slate-900', 'text-white', 'shadow-2xs');
        b.classList.add('bg-slate-100', 'hover:bg-slate-200');
    });
    if (btnEl) {
        btnEl.classList.remove('bg-slate-100', 'hover:bg-slate-200');
        btnEl.classList.add('bg-slate-900', 'text-white', 'shadow-2xs');
    }

    const rows = document.querySelectorAll('.quote-stock-row');
    const query = (document.getElementById('liveStockSearch')?.value || '').toLowerCase().trim();

    rows.forEach(r => {
        const rStatus = r.dataset.status;
        const rSearch = r.dataset.search || '';

        const matchStatus = (statusKey === 'all' || rStatus === statusKey);
        const matchQuery = (!query || rSearch.includes(query));

        if (matchStatus && matchQuery) {
            r.classList.remove('hidden');
        } else {
            r.classList.add('hidden');
        }
    });
}

// 5. Live Global Text Search
function filterStockRows(query) {
    const q = query.toLowerCase().trim();
    
    // Matrix rows
    document.querySelectorAll('.stock-matrix-row').forEach(r => {
        const searchBlob = r.dataset.search || '';
        if (!q || searchBlob.includes(q)) {
            r.classList.remove('hidden');
        } else {
            r.classList.add('hidden');
        }
    });

    // Quotation rows
    document.querySelectorAll('.quote-stock-row').forEach(r => {
        const searchBlob = r.dataset.search || '';
        if (!q || searchBlob.includes(q)) {
            r.classList.remove('hidden');
        } else {
            r.classList.add('hidden');
        }
    });
}

// 6. Project-Specific BOM Fulfillment Inspector (With Deficit, Low Buffer, Sufficient badges)
function inspectProjectBOM(projectId) {
    const container = document.getElementById('projectInspectionContainer');
    if (!projectId) {
        container.innerHTML = `
            <div class="text-center py-12 text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <span class="font-bold text-slate-700 text-sm block">Select a Project Above</span>
                <span class="text-xs text-slate-400 mt-1 block">Cross-reference required BOM quantities with live warehouse availability.</span>
            </div>
        `;
        return;
    }

    const proj = RAW_ACTIVE_PROJECTS.find(p => parseInt(p.id) === parseInt(projectId));
    if (!proj) return;

    let bom = [];
    try {
        bom = typeof proj.bom_json === 'object' ? proj.bom_json : JSON.parse(proj.bom_json || '[]');
    } catch(e) { bom = []; }

    let totalBOMCost = 0.0;
    let missingItemsCount = 0;
    let lowBufferItemsCount = 0;

    let rowsHtml = '';
    if (bom.length === 0) {
        rowsHtml = `<tr><td colspan="7" class="py-8 text-center text-slate-400 italic">No itemized Bill of Materials found for this project.</td></tr>`;
    } else {
        bom.forEach((item, idx) => {
            const reqQty = parseInt(item.quantity) || 1;
            const unitCost = parseFloat(item.unit_cost) || 0;
            const rowTotal = reqQty * unitCost;
            totalBOMCost += rowTotal;

            // Match with inventory
            const invMatch = RAW_INVENTORY_DATA.find(inv => 
                (parseInt(item.item_id) > 0 && parseInt(inv.id) === parseInt(item.item_id)) ||
                (inv.barcode && item.barcode && inv.barcode.toLowerCase() === item.barcode.toLowerCase()) ||
                (inv.item_name && item.item_name && inv.item_name.toLowerCase() === item.item_name.toLowerCase())
            );

            const warehouseQty = invMatch ? parseInt(invMatch.quantity) : 0;
            const isCovered = (warehouseQty >= reqQty);
            const deficitQty = Math.max(0, reqQty - warehouseQty);
            const balanceLeft = warehouseQty - reqQty;
            const isLowBuffer = isCovered && (balanceLeft <= 5 || warehouseQty <= 10);

            if (!isCovered) {
                missingItemsCount++;
            } else if (isLowBuffer) {
                lowBufferItemsCount++;
            }

            let statusBadgeHtml = '';
            if (!isCovered) {
                statusBadgeHtml = `
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300 animate-pulse">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-600"></span>
                        <span>Deficit (-${deficitQty})</span>
                    </span>
                `;
            } else if (isLowBuffer) {
                statusBadgeHtml = `
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-600"></span>
                        <span>Low Buffer (${balanceLeft} left)</span>
                    </span>
                `;
            } else {
                statusBadgeHtml = `
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                        <span>Sufficient (${balanceLeft} left)</span>
                    </span>
                `;
            }

            rowsHtml += `
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="py-2.5 px-3 text-slate-400 font-mono text-center">${idx + 1}</td>
                    <td class="py-2.5 px-3">
                        <span class="font-bold text-slate-900 block">${escapeHtml(item.item_name || 'Hardware')}</span>
                        <span class="text-[10px] text-slate-400 font-mono">${escapeHtml(item.barcode || (invMatch ? invMatch.barcode : 'NO-SKU'))}</span>
                    </td>
                    <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">${reqQty}</td>
                    <td class="py-2.5 px-3 text-right font-mono font-bold ${warehouseQty > 0 ? 'text-slate-800' : 'text-slate-400'}">${warehouseQty}</td>
                    <td class="py-2.5 px-3 text-center">
                        ${statusBadgeHtml}
                    </td>
                    <td class="py-2.5 px-3 text-right font-mono text-slate-700">₱${unitCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">₱${rowTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                </tr>
            `;
        });
    }

    const readinessPct = (bom.length > 0) ? Math.round(((bom.length - missingItemsCount) / bom.length) * 100) : 100;

    let overallStatusPill = '';
    if (missingItemsCount > 0) {
        overallStatusPill = `<span class="px-2.5 py-1 rounded-full text-xs font-black bg-rose-100 text-rose-800 border border-rose-300 inline-flex items-center gap-1.5 animate-pulse"><span class="w-2 h-2 rounded-full bg-rose-600"></span><span>Deficit (${missingItemsCount} items short)</span></span>`;
    } else if (lowBufferItemsCount > 0) {
        overallStatusPill = `<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300 inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-600"></span><span>Low Buffer (${lowBufferItemsCount} tight)</span></span>`;
    } else {
        overallStatusPill = `<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-600"></span><span>Sufficient (100% In Stock)</span></span>`;
    }

    container.innerHTML = `
        <!-- Project Inset Overview -->
        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Project Reference</span>
                <span class="font-mono font-black text-slate-900 text-sm">${escapeHtml(proj.project_code)}</span>
                <span class="text-[11px] text-slate-500 block truncate">${escapeHtml(proj.client_name)}</span>
            </div>
            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">System Specs</span>
                <span class="font-bold text-slate-800">${parseFloat(proj.system_size_kwp).toFixed(2)} kWp &bull; ${escapeHtml(proj.system_type)}</span>
                <span class="text-[11px] text-slate-500 block font-mono">Stage: ${escapeHtml(proj.stage_name)}</span>
            </div>
            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Target Install Date</span>
                <span class="font-bold text-slate-800 font-mono">${escapeHtml(proj.target_install_date || 'TBD')}</span>
                <span class="text-[11px] text-slate-500 block">Warehouse Status: ${parseInt(proj.materials_deducted) === 1 ? '<strong class="text-emerald-700">Stock Deducted</strong>' : '<strong class="text-amber-700">Pending Draw</strong>'}</span>
            </div>
            <div class="text-right space-y-1">
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider">Overall Material Status</span>
                <div>${overallStatusPill}</div>
                <span class="text-[10px] text-slate-500 block font-mono">Readiness: <strong>${readinessPct}%</strong></span>
            </div>
        </div>

        <!-- BOM Table -->
        <div class="border border-slate-200 rounded-2xl overflow-hidden">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 uppercase tracking-wider text-[10px] font-black border-b border-slate-200">
                        <th class="py-2.5 px-3 text-center w-10">#</th>
                        <th class="py-2.5 px-3">BOM Item Description</th>
                        <th class="py-2.5 px-3 text-right">Required</th>
                        <th class="py-2.5 px-3 text-right">On Hand</th>
                        <th class="py-2.5 px-3 text-center">Stock Status</th>
                        <th class="py-2.5 px-3 text-right">Unit Cost</th>
                        <th class="py-2.5 px-3 text-right">Total Cost</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    ${rowsHtml}
                </tbody>
                <tfoot class="bg-slate-900 text-white font-black text-xs">
                    <tr>
                        <td colspan="6" class="py-3 px-3 uppercase tracking-wider">Total Project BOM Valuation</td>
                        <td class="py-3 px-3 text-right font-mono text-emerald-400 text-sm">₱${totalBOMCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    `;
}

// 7. Quotation-Specific BOM Fulfillment Inspector (With Deficit, Low Buffer, Sufficient badges)
function inspectQuoteBOM(quoteId) {
    switchStockTab('quotations');
    const container = document.getElementById('quoteInspectionContainer');
    const selector = document.getElementById('quoteInspectorSelect');
    if (selector) selector.value = quoteId;

    if (!quoteId) {
        container.innerHTML = `
            <div class="text-center py-12 text-slate-400">
                <svg class="w-12 h-12 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span class="font-bold text-slate-700 text-sm block">Select a Quotation Above</span>
                <span class="text-xs text-slate-400 mt-1 block">Cross-reference quotation BOM items to see if they are Deficit, Low Buffer, or Sufficient.</span>
            </div>
        `;
        return;
    }

    const quote = RAW_ACTIVE_QUOTATIONS.find(q => parseInt(q.id) === parseInt(quoteId));
    if (!quote) return;

    const rInfo = quote.readiness || {};
    const items = rInfo.items || [];
    const ovStatus = rInfo.overall_status || 'SUFFICIENT';

    let overallStatusPill = '';
    if (ovStatus === 'DEFICIT') {
        overallStatusPill = `<span class="px-2.5 py-1 rounded-full text-xs font-black bg-rose-100 text-rose-800 border border-rose-300 inline-flex items-center gap-1.5 animate-pulse"><span class="w-2 h-2 rounded-full bg-rose-600"></span><span>Deficit (${rInfo.deficit_items || 1} items short)</span></span>`;
    } else if (ovStatus === 'LOW_BUFFER') {
        overallStatusPill = `<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300 inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-amber-600"></span><span>Low Buffer (${rInfo.low_buffer_items || 1} tight)</span></span>`;
    } else {
        overallStatusPill = `<span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 inline-flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-emerald-600"></span><span>Sufficient (100% In Stock)</span></span>`;
    }

    let rowsHtml = '';
    if (items.length === 0) {
        rowsHtml = `<tr><td colspan="8" class="py-8 text-center text-slate-400 italic">No itemized Bill of Materials found for this quotation.</td></tr>`;
    } else {
        items.forEach((item, idx) => {
            const reqQty = parseInt(item.qty_required) || 1;
            const stockQty = parseInt(item.current_stock) || 0;
            const unitCost = parseFloat(item.unit_cost) || 0;
            const rowTotal = reqQty * unitCost;
            const statusKey = item.status || 'SUFFICIENT';
            const deficitQty = parseInt(item.deficit) || 0;
            const balanceLeft = parseInt(item.balance_after) || 0;

            let badgeHtml = '';
            if (statusKey === 'DEFICIT' || deficitQty > 0) {
                badgeHtml = `
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300 animate-pulse">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-600"></span>
                        <span>Deficit (-${deficitQty || reqQty})</span>
                    </span>
                `;
            } else if (statusKey === 'LOW_BUFFER') {
                badgeHtml = `
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-600"></span>
                        <span>Low Buffer (${balanceLeft} left)</span>
                    </span>
                `;
            } else {
                badgeHtml = `
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                        <span>Sufficient (${balanceLeft} left)</span>
                    </span>
                `;
            }

            rowsHtml += `
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="py-2.5 px-3 text-slate-400 font-mono text-center">${idx + 1}</td>
                    <td class="py-2.5 px-3">
                        <span class="font-bold text-slate-900 block">${escapeHtml(item.item_name || 'Hardware')}</span>
                        <span class="text-[10px] text-slate-400 font-mono">SKU: ${escapeHtml(item.barcode || 'NO-SKU')}</span>
                    </td>
                    <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">${reqQty}</td>
                    <td class="py-2.5 px-3 text-right font-mono font-bold ${stockQty > 0 ? 'text-slate-800' : 'text-slate-400'}">${stockQty}</td>
                    <td class="py-2.5 px-3 text-center">
                        ${badgeHtml}
                    </td>
                    <td class="py-2.5 px-3 text-right font-mono text-slate-700">₱${unitCost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="py-2.5 px-3 text-right font-mono font-bold text-slate-900">₱${rowTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="py-2.5 px-3 no-print text-right">
                        ${(deficitQty > 0 || statusKey === 'LOW_BUFFER') ? `
                            <a href="purchase_orders.php?prefill_item=${item.item_id || 0}&prefill_custom_name=${encodeURIComponent(item.item_name)}&prefill_qty=${deficitQty > 0 ? deficitQty + 2 : 5}&prefill_cost=${unitCost}" 
                               class="px-2.5 py-1 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[10px] inline-flex items-center gap-1 shadow-xs transition-all">
                                <svg class="w-3 h-3 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                <span>Order</span>
                            </a>
                        ` : `
                            <span class="text-[10px] font-bold text-emerald-600">✓ Ready</span>
                        `}
                    </td>
                </tr>
            `;
        });
    }

    container.innerHTML = `
        <!-- Quotation Inset Overview -->
        <div class="p-4 rounded-2xl bg-sky-50/50 border border-sky-200/80 grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider font-mono">Quotation Reference</span>
                <span class="font-mono font-black text-slate-900 text-sm">${escapeHtml(quote.quote_number)}</span>
                <span class="text-[11px] text-slate-600 block truncate font-bold">${escapeHtml(quote.client_name)}</span>
                <span class="text-[10px] text-slate-400 font-mono">${escapeHtml(quote.client_phone || '')}</span>
            </div>
            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider font-mono">System Specification</span>
                <span class="font-bold text-slate-800">${parseFloat(quote.system_size_kwp).toFixed(2)} kWp &bull; ${escapeHtml(quote.system_type)}</span>
                <span class="text-[11px] text-slate-500 block truncate">${escapeHtml(quote.inverter_model || 'Standard Inverter')}</span>
            </div>
            <div>
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider font-mono">Commercial Proposal</span>
                <span class="font-bold text-slate-900 font-mono text-sm">₱${parseFloat(quote.contract_amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>
                <span class="text-[11px] text-slate-500 block">Target: ${escapeHtml(quote.target_install_date || 'TBD')}</span>
            </div>
            <div class="text-right space-y-1">
                <span class="text-[10px] uppercase font-bold text-slate-400 block tracking-wider font-mono">Live Material Status</span>
                <div>${overallStatusPill}</div>
                <div class="text-[10px] text-slate-500 font-mono mt-1">Shortfall: <strong class="text-rose-700">₱${parseFloat(rInfo.total_shortfall_cost || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</strong></div>
            </div>
        </div>

        <!-- BOM Table -->
        <div class="border border-slate-200 rounded-2xl overflow-hidden">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 uppercase tracking-wider text-[10px] font-black border-b border-slate-200">
                        <th class="py-2.5 px-3 text-center w-10">#</th>
                        <th class="py-2.5 px-3">BOM Hardware Description</th>
                        <th class="py-2.5 px-3 text-right">Required</th>
                        <th class="py-2.5 px-3 text-right">Warehouse On Hand</th>
                        <th class="py-2.5 px-3 text-center">Stock Status</th>
                        <th class="py-2.5 px-3 text-right">Unit Cost</th>
                        <th class="py-2.5 px-3 text-right">Total Cost</th>
                        <th class="py-2.5 px-3 no-print text-right">Requisition</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium">
                    ${rowsHtml}
                </tbody>
                <tfoot class="bg-slate-900 text-white font-black text-xs">
                    <tr>
                        <td colspan="6" class="py-3 px-3 uppercase tracking-wider">Total Quotation Hardware Valuation</td>
                        <td class="py-3 px-3 text-right font-mono text-emerald-400 text-sm">₱${parseFloat(rInfo.total_bom_cost || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    `;

    container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

// 8. Print Procurement Report Helper
function printProcurementReport() {
    switchStockTab('reorder');
    setTimeout(() => {
        window.print();
    }, 200);
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// Restore Tab on Page Load
document.addEventListener('DOMContentLoaded', () => {
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab') || 'matrix';
    switchStockTab(tab);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
// admin/print_quotation.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/api/solar_workflow_schema.php';

$quote_id = (int)($_GET['id'] ?? 0);
if ($quote_id <= 0) {
    die("Invalid Quotation ID specified.");
}

$stmt = $conn->prepare("SELECT * FROM solar_quotations WHERE id = ?");
$stmt->bind_param("i", $quote_id);
$stmt->execute();
$quote = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$quote) {
    die("Quotation not found.");
}

// Compute Dynamic Values matching the Proposal Template
$clientName = $quote['client_name'];
$proposalDate = !empty($quote['created_at']) ? date('F j, Y', strtotime($quote['created_at'])) : date('F j, Y');
$validityDate = !empty($quote['created_at']) ? date('F j, Y', strtotime($quote['created_at'] . ' +30 days')) : date('F j, Y', strtotime('+30 days'));

// Signatory Details & Signature Asset
$signatoryName = 'John David Madrid';
$targetDir = __DIR__ . '/../assets/images/signatures';
$pngFile = $targetDir . '/john_david_madrid_signature.png';
$jpgFile = $targetDir . '/john_david_madrid_signature.jpg';
$signatureSrc = '../assets/images/signatures/john_david_madrid_signature.jpg';

if (file_exists($pngFile)) {
    $sigData = base64_encode(file_get_contents($pngFile));
    $signatureSrc = 'data:image/png;base64,' . $sigData;
} elseif (file_exists($jpgFile)) {
    $sigData = base64_encode(file_get_contents($jpgFile));
    $signatureSrc = 'data:image/jpeg;base64,' . $sigData;
}

// Official Ananeo QR Code Asset
$qrPath = __DIR__ . '/../assets/images/ananeo_qr_code.png';
$qrSrc = '../assets/images/ananeo_qr_code.png';
if (file_exists($qrPath)) {
    $qrData = base64_encode(file_get_contents($qrPath));
    $qrSrc = 'data:image/png;base64,' . $qrData;
}

$systemSizeKwp = (float)$quote['system_size_kwp'] > 0 ? (float)$quote['system_size_kwp'] : 6.0;
$systemSizeDisplay = (floor($systemSizeKwp) == $systemSizeKwp) ? number_format($systemSizeKwp, 0) : number_format($systemSizeKwp, 1);

$contractAmount = (float)$quote['contract_amount'];

// ==========================================
// 7 ACCURATE SOLAR & FINANCIAL CALCULATIONS
// Uses Official Ananeo Engineering Model (ananeo.com.ph/calculator)
// ==========================================
$sysTypeLower = strtolower($quote['system_type'] ?? '');
$isGridTied = (strpos($sysTypeLower, 'grid-tied') !== false || empty($quote['battery_specs']) || $quote['battery_specs'] === 'None (Grid-Tied)' || $quote['battery_specs'] === 'None');

if ($isGridTied) {
    // Official Grid-Tied engineering model from ananeo.com.ph/calculator:
    // 4.6 Peak Sun Hours (national average), 80% System Efficiency, 95% Savings Multiplier, ₱14.81/kWh NEECO rate
    $electricityRate = !empty($quote['utility_rate']) ? (float)$quote['utility_rate'] : 14.81;
    $psh = 4.6;
    $systemEfficiency = 0.80;
    $savingsMultiplier = 0.95;
    $annualOutputKWh = $systemSizeKwp * $psh * 365 * $systemEfficiency; // systemSizeKwp * 1343.2
    
    $annualSavings = (!empty($quote['annual_savings']) && (float)$quote['annual_savings'] > 0)
        ? (float)$quote['annual_savings']
        : round($annualOutputKWh * $electricityRate * $savingsMultiplier, 2);

    $monthlySavings = (!empty($quote['estimated_monthly_savings']) && (float)$quote['estimated_monthly_savings'] > 0 && (float)$quote['estimated_monthly_savings'] != 8500.00)
        ? (float)$quote['estimated_monthly_savings']
        : round($annualSavings / 12, 2);

    $minDaily = round($systemSizeKwp * 3.0, 0);
    $maxDaily = round($systemSizeKwp * 4.8, 0);
    $dailyHarvestDisplay = "{$minDaily} - {$maxDaily} kWh / day";
} else {
    // Hybrid / Storage setup
    $electricityRate = !empty($quote['utility_rate']) ? (float)$quote['utility_rate'] : 12.00;
    $annualOutputKWh = $systemSizeKwp * 4.0 * 365;

    $monthlySavings = (!empty($quote['estimated_monthly_savings']) && (float)$quote['estimated_monthly_savings'] > 0 && (float)$quote['estimated_monthly_savings'] != 8500.00)
        ? (float)$quote['estimated_monthly_savings']
        : round(($annualOutputKWh / 12) * $electricityRate, 2);

    $annualSavings = (!empty($quote['annual_savings']) && (float)$quote['annual_savings'] > 0)
        ? (float)$quote['annual_savings']
        : round($monthlySavings * 12, 2);

    if ($systemSizeKwp <= 4.0) {
        $dailyHarvestDisplay = '8 - 13 kWh / day';
    } elseif ($systemSizeKwp <= 7.0) {
        $dailyHarvestDisplay = '15 - 25 kWh / day';
    } elseif ($systemSizeKwp <= 10.0) {
        $dailyHarvestDisplay = '21 - 35 kWh / day';
    } elseif ($systemSizeKwp <= 15.0) {
        $dailyHarvestDisplay = '30 - 50 kWh / day';
    } else {
        $dailyHarvestDisplay = '45 - 74 kWh / day';
    }
}

// 1. Est. Annual Output (MWh)
$annualOutputMWh = round($annualOutputKWh / 1000, 1);
if ($annualOutputMWh < 0.1) $annualOutputMWh = 0.1;
$annualOutputDisplay = (floor($annualOutputMWh) == $annualOutputMWh) ? number_format($annualOutputMWh, 0) : number_format($annualOutputMWh, 1);

// 4. Payback Period (years) = Contract Price / Annual Savings
$paybackYears = (!empty($quote['payback_years']) && (float)$quote['payback_years'] > 0)
    ? (float)$quote['payback_years']
    : (($annualSavings > 0 && $contractAmount > 0) ? round($contractAmount / $annualSavings, 1) : 0.0);

// 5. Est. CO2 Reduction in Year 1: Philippine Grid Emission Factor ~0.71 kg CO2/kWh = 0.71 tons CO2/MWh
$co2ReductionTons = round(($annualOutputKWh * 0.71) / 1000, 1);
$co2ReductionDisplay = (floor($co2ReductionTons) == $co2ReductionTons) ? number_format($co2ReductionTons, 0) : number_format($co2ReductionTons, 1);

// 6. Est. Coal Saved for 20 Years: 0.40 kg coal / kWh standard thermal generation factor
$coalSaveTons = round(($annualOutputKWh * 20 * 0.40) / 1000, 1);
$coalSaveDisplay = (floor($coalSaveTons) == $coalSaveTons) ? number_format($coalSaveTons, 0) : number_format($coalSaveTons, 1);

// 7. Deforestation Reduced per Year: 1 mature tree absorbs ~21.8 kg CO2 per year
$treesReduced = (int)round(($annualOutputKWh * 0.71) / 21.8);

// BOM parsing for Panels, Inverter, and Battery quantities
$bomItems = json_decode($quote['bom_json'] ?? '[]', true) ?: [];
$panelModel = !empty($quote['panel_model']) ? $quote['panel_model'] : 'Seraphim Bi-facial 620Wp';
$inverterModel = !empty($quote['inverter_model']) ? $quote['inverter_model'] : 'Growatt MIN 6000 TL-X';
$batterySpecs = !empty($quote['battery_specs']) ? trim($quote['battery_specs']) : '';

$panelQty = 0;
$inverterQty = 1;
$batteryQty = 0;

foreach ($bomItems as $bItem) {
    $iName = strtolower($bItem['item_name'] ?? '');
    if (strpos($iName, 'panel') !== false || strpos($iName, 'seraphim') !== false || strpos($iName, 'tongwei') !== false || strpos($iName, 'solar') !== false) {
        $panelQty += (int)$bItem['quantity'];
        if (!empty($bItem['item_name']) && empty($quote['panel_model'])) {
            $panelModel = $bItem['item_name'];
        }
    } elseif (strpos($iName, 'inverter') !== false || strpos($iName, 'growatt') !== false || strpos($iName, 'deye') !== false) {
        $inverterQty = max(1, (int)$bItem['quantity']);
        if (!empty($bItem['item_name']) && empty($quote['inverter_model'])) {
            $inverterModel = $bItem['item_name'];
        }
    } elseif (strpos($iName, 'battery') !== false || strpos($iName, 'pylontech') !== false || strpos($iName, 'dyness') !== false || strpos($iName, 'lifepo4') !== false) {
        $batteryQty += (int)$bItem['quantity'];
        if (!empty($bItem['item_name']) && empty($quote['battery_specs'])) {
            $batterySpecs = $bItem['item_name'];
        }
    }
}

// Fallback Panel count if not specified in BOM
if ($panelQty <= 0) {
    $panelQty = (int)ceil(($systemSizeKwp * 1000) / 620);
    if ($panelQty <= 0) $panelQty = 9;
}
if ($batteryQty <= 0 && !empty($batterySpecs) && stripos($batterySpecs, 'none') === false) {
    $batteryQty = 1;
}

// ==========================================
// SYSTEM TOPOLOGY & CLASSIFICATION
// ==========================================
$rawSystemType = trim($quote['system_type'] ?? 'Grid-Tied');
$rawLower = strtolower($rawSystemType);

if (strpos($rawLower, 'hybrid') !== false) {
    $topologyType = 'hybrid';
    $topologyTitle = 'Hybrid Energy Storage';
    $topologyShort = 'Hybrid';
    $topologyDescription = 'Solar PV + Battery Energy Storage (Grid-Connected with Seamless Backup Power)';
    $topologyBadgeClass = 'bg-amber-500/10 text-amber-700 border-amber-300';
    $topologyPillClass = 'bg-amber-100 text-amber-800';
    $topologyColor = '#d97706';
    $topologyIcon = '<svg class="w-3 h-3 text-amber-600 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>';
} elseif (strpos($rawLower, 'off-grid') !== false || strpos($rawLower, 'isolated') !== false || strpos($rawLower, 'island') !== false) {
    $topologyType = 'off-grid';
    $topologyTitle = 'Off-Grid Isolated';
    $topologyShort = 'Off-Grid';
    $topologyDescription = '100% Standalone Islanded Solar System with Independent Battery Storage';
    $topologyBadgeClass = 'bg-purple-500/10 text-purple-700 border-purple-300';
    $topologyPillClass = 'bg-purple-100 text-purple-800';
    $topologyColor = '#7e22ce';
    $topologyIcon = '<svg class="w-3 h-3 text-purple-600 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>';
} else {
    // Default to Grid-Tied
    $topologyType = 'grid-tied';
    $topologyTitle = 'Grid-Tied';
    $topologyShort = 'Grid-Tied';
    $topologyDescription = 'Utility Grid-Tied Solar System with Net-Metering Export Capability';
    $topologyBadgeClass = 'bg-emerald-500/10 text-emerald-800 border-emerald-300';
    $topologyPillClass = 'bg-emerald-100 text-emerald-800';
    $topologyColor = '#00843D';
    $topologyIcon = '<svg class="w-3 h-3 text-[#00843D] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>';
}

// ==========================================
// DYNAMIC BRAND LOGO & WARRANTY RESOLUTION
// ==========================================
function resolveEquipmentBrand($explicitBrand, $modelString, $defaultBrand) {
    if (!empty($explicitBrand) && $explicitBrand !== 'None' && $explicitBrand !== 'Other/Custom') {
        return $explicitBrand;
    }
    $s = strtolower($modelString);
    if (empty($s) || strpos($s, 'none') !== false) return 'None';
    if (strpos($s, 'centrener') !== false) return 'Centrener';
    if (strpos($s, 'seraphim') !== false) return 'Seraphim';
    if (strpos($s, 'tw solar') !== false || strpos($s, 'tw ') !== false || strpos($s, 'tongwei') !== false) return 'TW Solar';
    if (strpos($s, 'jinko') !== false) return 'Jinko Solar';
    if (strpos($s, 'trina') !== false) return 'Trina Solar';
    if (strpos($s, 'longi') !== false) return 'LONGi';
    if (strpos($s, 'canadian') !== false) return 'Canadian Solar';
    if (strpos($s, 'ja solar') !== false) return 'JA Solar';
    if (strpos($s, 'growatt') !== false) return 'Growatt';
    if (strpos($s, 'deye') !== false) return 'Deye';
    if (strpos($s, 'huawei') !== false) return 'Huawei';
    if (strpos($s, 'sungrow') !== false) return 'Sungrow';
    if (strpos($s, 'solis') !== false) return 'Solis';
    if (strpos($s, 'goodwe') !== false) return 'GoodWe';
    if (strpos($s, 'sma') !== false) return 'SMA';
    if (strpos($s, 'luxpower') !== false) return 'Luxpower';
    if (strpos($s, 'pylontech') !== false) return 'Pylontech';
    if (strpos($s, 'dyness') !== false) return 'Dyness';
    if (strpos($s, 'felicity') !== false) return 'Felicity Solar';
    return $defaultBrand;
}

$panelBrand = resolveEquipmentBrand($quote['panel_brand'] ?? '', $panelModel, 'Seraphim');
$inverterBrand = resolveEquipmentBrand($quote['inverter_brand'] ?? '', $inverterModel, 'Growatt');
$batteryBrand = resolveEquipmentBrand($quote['battery_brand'] ?? '', $batterySpecs, 'None');

function getBrandVisualDetails($brand, $type = 'panel') {
    $b = strtolower(trim($brand));
    $logoHtml = '';
    $warrantyHtml = '';

    // ==========================================
    // 1. EXACT USER UPLOADED BRAND LOGOS
    // ==========================================
    if (strpos($b, 'seraphim') !== false) {
        $logoHtml = '<img src="../assets/images/brands/seraphim.png" alt="Seraphim" class="h-4.5 w-auto max-w-[95px] object-contain shrink-0">';
        if ($type === 'battery') {
            $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Cycle Life: 6,000 cycles</span>';
        } else {
            $warrantyHtml = '<span>Product Warranty: 10 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 25-30 years</span>';
        }
    } elseif (strpos($b, 'tw') !== false || strpos($b, 'tongwei') !== false) {
        $logoHtml = '<img src="../assets/images/brands/tw_solar.png" alt="TW Solar" class="h-5 w-auto max-w-[85px] object-contain shrink-0">';
        $warrantyHtml = '<span>Product Warranty: 15 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 30 years</span>';
    } elseif (strpos($b, 'jinko') !== false) {
        $logoHtml = '<img src="../assets/images/brands/jinko_solar.png" alt="Jinko Solar" class="h-4.5 w-auto max-w-[85px] object-contain shrink-0">';
        $warrantyHtml = '<span>Product Warranty: 15 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 30 years</span>';
    } elseif (strpos($b, 'trina') !== false) {
        $logoHtml = '<img src="../assets/images/brands/trina_solar.png" alt="Trina Solar" class="h-4.5 w-auto max-w-[90px] object-contain shrink-0">';
        $warrantyHtml = '<span>Product Warranty: 15 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 25 years</span>';
    } elseif (strpos($b, 'centrener') !== false) {
        $logoHtml = '<img src="../assets/images/brands/centrener.jpg" alt="Centrener" class="h-4 w-auto max-w-[100px] object-contain shrink-0 mix-blend-multiply">';
        if ($type === 'battery') {
            $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Cycle Life: 6,000 cycles (80% DoD)</span>';
        } else {
            $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 10 years</span>';
        }
    } elseif (strpos($b, 'growatt') !== false) {
        $logoHtml = '<img src="../assets/images/brands/growatt.png" alt="Growatt" class="h-4.5 w-auto max-w-[100px] object-contain shrink-0 mix-blend-multiply">';
        if ($type === 'battery') {
            $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Cycle Life: 6,000 cycles</span>';
        } else {
            $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 10 years</span>';
        }
    }
    // ==========================================
    // 2. ADDITIONAL SUPPORTED BRANDS
    // ==========================================
    elseif (strpos($b, 'luxpower') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="#0072CE" stroke-width="2.5"/><path d="M12 7l3 5h-6l3 5" stroke="#FF8A00" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="font-black text-[#0072CE] text-[9.5px] tracking-wider uppercase font-sans">LUXPOWER</span></span>';
        $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 10 years</span>';
    } elseif (strpos($b, 'longi') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="18" height="18" rx="3" fill="#E60012"/><path d="M8 8h3v8H8zm5 0h3v8h-3z" fill="#FFFFFF"/></svg><span class="font-black text-[#E60012] text-[10px] tracking-wider uppercase font-sans">LONGi</span></span>';
        $warrantyHtml = '<span>Product Warranty: 15 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 25 years</span>';
    } elseif (strpos($b, 'canadian') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><path d="M12 2l2 4 4-1-2 4 4 2-4 2 2 4-4-1-2 4-2-4-4 1 2-4-4-2 4-2-2-4 4 1 2-4z" fill="#E31B23"/></svg><span class="font-black text-[#222222] text-[9.5px] tracking-tight uppercase font-sans">CanadianSolar</span></span>';
        $warrantyHtml = '<span>Product Warranty: 12 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 25 years</span>';
    } elseif (strpos($b, 'ja solar') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" fill="#0072CE"/><path d="M7 12a5 5 0 0110 0" stroke="#FFFFFF" stroke-width="2"/></svg><span class="font-black text-[#0072CE] text-[9.5px] tracking-wider uppercase font-sans">JA SOLAR</span></span>';
        $warrantyHtml = '<span>Product Warranty: 12 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 25 years</span>';
    } elseif (strpos($b, 'deye') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><path d="M4 4l16 8-16 8V4z" fill="#E60012"/><path d="M9 8l8 4-8 4V8z" fill="#FFFFFF"/></svg><span class="font-black text-[#003366] text-[10px] tracking-tight uppercase font-sans">Deye</span></span>';
        if ($type === 'battery') {
            $warrantyHtml = '<span>Product Warranty: 10 years</span><span class="text-slate-300">•</span><span>Cycle Life: 6,000 cycles (80% DoD)</span>';
        } else {
            $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 10 years</span>';
        }
    } elseif (strpos($b, 'huawei') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><path d="M12 3c-1 3 1 6 1 6s2-3 1-6zm-4 3c0 3 3 5 3 5s0-4-3-5zm8 0c-3 1-3 5-3 5s3-2 3-5zm-7 5c1 3 4 3 4 3s-2-3-4-3zm6 0c-2 0-4 3-4 3s3 0 4-3z" fill="#ED1B24"/></svg><span class="font-black text-[#ED1B24] text-[9.5px] tracking-wider uppercase font-sans">HUAWEI</span></span>';
        if ($type === 'battery') {
            $warrantyHtml = '<span>Product Warranty: 10 years</span><span class="text-slate-300">•</span><span>Smart String ESS LUNA2000</span>';
        } else {
            $warrantyHtml = '<span>Product Warranty: 10 years</span><span class="text-slate-300">•</span><span>FusionSolar Smart PV System</span>';
        }
    } elseif (strpos($b, 'sungrow') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><path d="M4 14a8 8 0 0116 0H4z" fill="#FF6600"/><circle cx="12" cy="14" r="3" fill="#FFFFFF"/></svg><span class="font-black text-[#00356B] text-[9.5px] tracking-wider uppercase font-sans">SUNGROW</span></span>';
        $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 10 years</span>';
    } elseif (strpos($b, 'solis') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="8" stroke="#F39800" stroke-width="2.5" stroke-dasharray="35 15"/></svg><span class="font-black text-[#F39800] text-[9.5px] tracking-wider uppercase font-sans">SOLIS</span></span>';
        $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>High-Efficiency String Tech</span>';
    } elseif (strpos($b, 'goodwe') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><path d="M6 6l6 6-6 6M12 6l6 6-6 6" stroke="#E5002D" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="font-black text-[#E5002D] text-[9.5px] tracking-wider uppercase font-sans">GOODWE</span></span>';
        $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Smart Energy Innovator</span>';
    } elseif (strpos($b, 'sma') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><rect x="3" y="3" width="18" height="18" rx="4" fill="#002D62"/><path d="M6 14l3-6 3 6m3 0V8" stroke="#FDB913" stroke-width="2" stroke-linecap="round"/></svg><span class="font-black text-[#002D62] text-[10px] tracking-wider uppercase font-sans">SMA</span></span>';
        $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>German Solar Engineering</span>';
    } elseif (strpos($b, 'pylontech') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><polygon points="12,2 22,12 12,22 2,12" stroke="#0066CC" stroke-width="2.5" fill="none"/><circle cx="12" cy="12" r="3" fill="#0066CC"/></svg><span class="font-black text-[#0066CC] text-[9.5px] tracking-wider uppercase font-sans">PYLONTECH</span></span>';
        $warrantyHtml = '<span>Product Warranty: 10 years</span><span class="text-slate-300">•</span><span>Cycle Life: 6,000 cycles (90% DoD)</span>';
    } elseif (strpos($b, 'dyness') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><rect x="3" y="6" width="16" height="12" rx="2" stroke="#00A859" stroke-width="2.5" fill="none"/><rect x="20" y="9" width="2" height="6" rx="1" fill="#00A859"/><path d="M8 12h2l2-3 2 6 2-3h2" stroke="#00A859" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="font-black text-[#00A859] text-[9.5px] tracking-wider uppercase font-sans">DYNESS</span></span>';
        $warrantyHtml = '<span>Product Warranty: 10 years</span><span class="text-slate-300">•</span><span>Ultra-Safe LiFePO4 Module</span>';
    } elseif (strpos($b, 'felicity') !== false) {
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="5" fill="#F39200"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3m-15.5-7.5l2.1 2.1m10.8 10.8l2.1 2.1m-15 0l2.1-2.1m10.8-10.8l2.1-2.1" stroke="#F39200" stroke-width="2"/></svg><span class="font-black text-[#F39200] text-[9.5px] tracking-tight uppercase font-sans">FELICITY</span></span>';
        $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Cycle Life: 6,000 cycles</span>';
    } else {
        $nameClean = strtoupper(htmlspecialchars($brand));
        $logoHtml = '<span class="inline-flex items-center gap-1 shrink-0"><svg class="w-3.5 h-3.5 text-[#00843D]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg><span class="font-black text-slate-800 text-[9.5px] tracking-wider uppercase font-sans">' . $nameClean . '</span></span>';
        if ($type === 'battery') {
            $warrantyHtml = '<span>Product Warranty: 10 years</span><span class="text-slate-300">•</span><span>Cycle Life: 6,000 cycles</span>';
        } elseif ($type === 'inverter') {
            $warrantyHtml = '<span>Product Warranty: 5 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 10 years</span>';
        } else {
            $warrantyHtml = '<span>Product Warranty: 12 years</span><span class="text-slate-300">•</span><span>Performance Guaranteed: 25 years</span>';
        }
    }

    return ['logo' => $logoHtml, 'warranty' => $warrantyHtml];
}

$panelVisual = getBrandVisualDetails($panelBrand, 'panel');
$inverterVisual = getBrandVisualDetails($inverterBrand, 'inverter');
$batteryVisual = getBrandVisualDetails($batteryBrand, 'battery');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposal_<?php echo htmlspecialchars($quote['quote_number']); ?>_<?php echo htmlspecialchars($topologyShort); ?>_<?php echo htmlspecialchars($clientName); ?></title>
    
    <!-- Google Fonts for crisp modern typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600&display=swap" rel="stylesheet">
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            overflow-x: hidden;
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            background-color: #f1f5f9;
            color: #1e293b;
        }

        /* Preview Stage for Responsive Desktop & Mobile Scaling */
        .preview-stage {
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 18px 12px 36px 12px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            box-sizing: border-box;
        }

        .canvas-scaler {
            transform-origin: top center;
            transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            justify-content: center;
            box-sizing: border-box;
            flex-shrink: 0;
        }

        /* Standard A4 Sheet Dimensions: 210mm x 297mm (~793.7px x 1122.5px) */
        .page-canvas {
            width: 210mm;
            min-height: 297mm;
            padding: 12mm 14mm 10mm 20mm;
            margin: 0 auto;
            background: #ffffff;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.12), 0 8px 10px -6px rgba(0, 0, 0, 0.08);
            position: relative;
            box-sizing: border-box;
            flex-shrink: 0;
        }

        /* Left Forest Green Accent Stripe */
        .page-canvas::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            bottom: 0;
            height: 100%;
            width: 14mm;
            background-color: #00843D;
            z-index: 10;
        }

        /* Watermark Background */
        .watermark-container {
            position: absolute;
            top: 50%;
            left: 55%;
            transform: translate(-50%, -50%);
            width: 150mm;
            opacity: 0.055;
            pointer-events: none;
            z-index: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        .watermark-logo {
            width: 130mm;
            height: auto;
            filter: grayscale(10%);
        }

        /* Signature Styling - Native High-Fidelity Transparent PNG */
        .signature-img {
            display: block;
            image-rendering: auto;
        }

        /* Mobile Viewport Breakpoint Adjustments */
        @media screen and (max-width: 640px) {
            .preview-stage {
                padding: 12px 6px 40px 6px;
            }
        }

        /* Strict Print Media Query: Works on Desktop, iOS Safari, Android Chrome */
        @media print {
            @page {
                size: A4 portrait;
                margin: 0;
            }
            html, body {
                width: 210mm !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .signature-img {
                display: block !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .no-print, .mobile-fab {
                display: none !important;
            }
            .preview-stage {
                padding: 0 !important;
                margin: 0 !important;
                display: block !important;
                overflow: visible !important;
                width: 100% !important;
            }
            .canvas-scaler {
                transform: none !important;
                width: 100% !important;
                height: auto !important;
                display: block !important;
            }
            .page-canvas {
                margin: 0 !important;
                padding: 10mm 12mm 8mm 18mm !important;
                width: 210mm !important;
                max-width: 210mm !important;
                height: 297mm !important;
                max-height: 297mm !important;
                min-height: 297mm !important;
                box-shadow: none !important;
                box-sizing: border-box !important;
                overflow: visible !important;
                page-break-after: avoid !important;
                page-break-inside: avoid !important;
            }
            .page-canvas::before {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                height: 100% !important;
            }
            .disclaimer-block {
                display: block !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body>

    <!-- ============================================== -->
    <!-- TOP SCREEN ACTION BAR (Hidden during Print)     -->
    <!-- ============================================== -->
    <div class="no-print sticky top-0 z-50 bg-slate-900/95 backdrop-blur-md border-b border-slate-800 text-white px-3 sm:px-6 py-2.5 sm:py-3.5 flex items-center justify-between shadow-xl gap-2">
        <div class="flex items-center gap-2 sm:gap-3 min-w-0">
            <a href="quotations.php" class="h-8 sm:h-9 px-2.5 sm:px-3 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-bold transition-all flex items-center gap-1.5 border border-slate-700 shrink-0" title="Back to Hub">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
                <span class="hidden xs:inline">Back</span>
            </a>
            <div class="h-4 w-px bg-slate-700 shrink-0 hidden xs:block"></div>
            <div class="min-w-0 truncate">
                <div class="text-xs font-bold text-white truncate max-w-[120px] xs:max-w-[170px] sm:max-w-none"><?php echo htmlspecialchars($clientName); ?></div>
                <div class="text-[10px] text-slate-400 font-mono truncate">#<?php echo htmlspecialchars($quote['quote_number']); ?></div>
            </div>
        </div>

        <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
            <!-- Mobile Viewport Scaler Controls (Shown on screens < 840px) -->
            <div class="inline-flex md:hidden items-center bg-slate-800 border border-slate-700 rounded-lg p-0.5 text-[10px] font-bold">
                <button type="button" onclick="setMobileViewMode('fit')" id="btnZoomFit" class="px-2 py-1 rounded bg-emerald-600 text-white transition-all shadow-2xs" title="Fit A4 document onto mobile screen">Fit</button>
                <button type="button" onclick="setMobileViewMode('100')" id="btnZoom100" class="px-2 py-1 rounded text-slate-400 hover:text-white transition-all" title="View 100% full scale resolution">100%</button>
            </div>

            <span class="text-[11px] text-slate-400 hidden lg:inline">Official Ananeo Template (Letter / A4)</span>
            
            <button onclick="triggerPrint()" class="h-8 sm:h-9 px-3 sm:px-5 bg-gradient-to-r from-[#00843D] to-[#004880] hover:opacity-95 text-white text-xs font-black rounded-xl shadow-lg shadow-green-500/20 transition-all flex items-center gap-1.5 sm:gap-2 shrink-0 btn-press">
                <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                <span>Print / PDF</span>
            </button>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- PREVIEW STAGE & SCALED A4 PROPOSAL CONTAINER   -->
    <!-- ============================================== -->
    <div class="preview-stage" id="previewStage">
        <div class="canvas-scaler" id="canvasScaler">
            <div class="page-canvas relative" id="printableProposal">
        
        <!-- Subtle Background Watermark -->
        <div class="watermark-container">
            <img src="../assets/logo.png" alt="ANANEO Watermark" class="watermark-logo">
            <div class="text-7xl font-black text-slate-400 tracking-[0.2em] uppercase mt-2 select-none opacity-40">ANANEO</div>
        </div>

        <!-- Document Content Grid -->
        <div class="relative z-10 grid grid-cols-12 gap-8 h-full">

            <!-- ========================================== -->
            <!-- LEFT COLUMN                                -->
            <!-- ========================================== -->
            <div class="col-span-5 flex flex-col justify-between pr-2">
                <div>
                    <!-- 1. Client Details -->
                    <div class="mb-2">
                        <h2 class="text-xl font-bold text-[#00843D] tracking-tight mb-1.5">Client Details:</h2>
                        <div class="space-y-1 text-xs">
                            <p>
                                <span class="font-bold text-[#00843D]">Name:</span> 
                                <span class="font-bold text-slate-900 ml-1"><?php echo htmlspecialchars($clientName); ?></span>
                            </p>
                            <p>
                                <span class="font-bold text-[#00843D]">Date of proposal:</span> 
                                <span class="font-bold text-slate-900 ml-1"><?php echo htmlspecialchars($proposalDate); ?></span>
                            </p>
                            <p>
                                <span class="font-bold text-[#00843D]">System Type:</span> 
                                <span class="font-bold text-slate-900 ml-1"><?php echo htmlspecialchars($topologyTitle); ?> (<?php echo htmlspecialchars($systemSizeDisplay); ?> kWp)</span>
                            </p>
                        </div>
                    </div>

                    <div class="w-full border-t border-slate-400/80 my-2"></div>

                    <!-- 2. Potential Monthly Savings & Payback -->
                    <div class="my-1.5 p-2.5 rounded-xl border border-[#00843D]/30 bg-gradient-to-br from-emerald-50/70 via-slate-50/50 to-blue-50/40">
                        <div class="flex items-center justify-between mb-0.5">
                            <span class="text-[9.5px] font-black text-[#00843D] uppercase tracking-wider font-mono">
                                Potential Monthly Savings
                            </span>
                            <span class="px-1.5 py-0.2 rounded bg-[#00843D] text-white text-[8.5px] font-black font-mono">
                                95% Offset
                            </span>
                        </div>
                        <div class="text-xl font-black text-[#004880] tracking-tight font-sans">
                            ₱ <?php echo number_format($monthlySavings, 2); ?>
                            <span class="text-[9.5px] font-bold text-slate-500 font-mono">/ mo</span>
                        </div>
                        <div class="mt-1.5 pt-1.5 border-t border-emerald-900/10 flex items-center justify-between text-xs">
                            <div>
                                <span class="text-[8.5px] font-bold text-[#00843D] uppercase tracking-wider block font-mono">Est. Payback</span>
                                <span class="text-sm font-black text-[#004880] tracking-tight font-sans">
                                    <?php echo number_format($paybackYears, 1); ?> Years
                                </span>
                            </div>
                            <div class="text-right">
                                <span class="text-[8.5px] font-bold text-[#00843D] uppercase tracking-wider block font-mono">Annual Savings</span>
                                <span class="text-xs font-bold text-slate-800 font-mono">
                                    ₱<?php echo number_format($annualSavings, 0); ?>/yr
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="w-full border-t border-slate-400/80 my-2"></div>

                    <!-- 3. Company Section -->
                    <div class="my-1.5">
                        <h3 class="text-sm font-bold text-[#00843D] uppercase tracking-wider mb-1">COMPANY:</h3>
                        <h4 class="text-sm font-black text-[#004880] leading-snug mb-2">
                            Ananeo Solar Power<br>Engineering Services
                        </h4>

                        <!-- QR Code & Address -->
                        <div class="flex items-start gap-2.5 mb-1.5">
                            <div class="w-16 h-16 rounded-lg shrink-0 overflow-hidden shadow-xs border border-emerald-700/20 bg-[#00843D] p-1 flex items-center justify-center">
                                <img src="<?php echo $qrSrc; ?>" 
                                     alt="Ananeo Solar Power QR Code" 
                                     class="w-full h-full object-contain rounded-sm"
                                     style="-webkit-print-color-adjust: exact; print-color-adjust: exact;">
                            </div>
                            <div class="text-[10px] text-slate-700 leading-tight pt-0.5">
                                Rivera St., Brgy.<br>
                                Sampaguita, General<br>
                                Tinio, Nueva Ecija,<br>
                                Philippines (3104)
                            </div>
                        </div>

                        <!-- Mobile, Email & Web -->
                        <div class="text-[11px] space-y-0.5 mt-1.5">
                            <p class="font-bold">
                                <span class="text-[#00843D]">M:</span> 
                                <span class="text-[#004880] ml-1">+6395-1223-2834</span>
                            </p>
                            <p class="font-bold">
                                <span class="text-[#00843D]">E:</span> 
                                <span class="text-[#004880] ml-1">anane02024@gmail.com</span>
                            </p>
                            <p class="font-bold">
                                <span class="text-[#00843D]">W:</span> 
                                <span class="text-[#004880] ml-1">https://ananeo.com.ph</span>
                            </p>
                        </div>
                    </div>

                    <div class="w-full border-t border-slate-400/80 my-2"></div>

                    <!-- 4. Why Choose ANANEO -->
                    <div class="mt-1.5">
                        <h3 class="text-base font-bold text-[#00843D]">Why Choose ANANEO:</h3>
                        <p class="text-[8.5px] italic text-slate-500 mt-0.5 mb-2 leading-tight">
                            ANANEO may install other brands and types of equivalent or superior quality without decreasing the system's size.
                        </p>

                        <!-- Feature 1: Safety Icon & Text -->
                        <div class="text-center my-2">
                            <div class="w-9 h-9 mx-auto mb-1 flex items-center justify-center">
                                <svg class="w-8 h-8" viewBox="0 0 48 48" fill="none">
                                    <!-- Pot / Soil -->
                                    <path d="M12 36L16 44H32L36 36H12Z" fill="#1e293b"/>
                                    <!-- Plant Stem -->
                                    <path d="M24 36V22" stroke="#00843D" stroke-width="3" stroke-linecap="round"/>
                                    <!-- Leaves -->
                                    <path d="M24 28C20 26 14 28 14 32C18 32 24 30 24 28Z" fill="#00843D"/>
                                    <path d="M24 24C28 22 34 24 34 28C30 28 24 26 24 24Z" fill="#00843D"/>
                                    <!-- Lightning Bulb Badge -->
                                    <circle cx="24" cy="14" r="10" fill="#facc15" stroke="#1e293b" stroke-width="2"/>
                                    <path d="M25 7L20 15H25L23 21L29 13H24L25 7Z" fill="#1e293b"/>
                                </svg>
                            </div>
                            <h4 class="font-black text-xs text-slate-900 leading-tight">Proven History of Safety</h4>
                            <p class="text-[9.5px] text-slate-600 max-w-[170px] mx-auto mt-0.5 leading-tight">
                                We are dedicated to maintaining the highest standards
                            </p>
                        </div>

                        <!-- Feature 2: Energy Specialization -->
                        <div class="text-center mt-2.5">
                            <div class="w-9 h-9 mx-auto mb-1 flex items-center justify-center">
                                <svg class="w-8 h-8" viewBox="0 0 48 48" fill="none">
                                    <!-- Person Head -->
                                    <circle cx="24" cy="14" r="7" fill="#1e293b"/>
                                    <!-- Person Body -->
                                    <path d="M13 38C13 31 18 26 24 26C30 26 35 31 35 38V40H13V38Z" fill="#1e293b"/>
                                    <!-- Lightning Bolt on Chest -->
                                    <path d="M25 24L20 32H25L23 38L29 30H24L25 24Z" fill="#facc15"/>
                                </svg>
                            </div>
                            <h4 class="font-black text-xs text-slate-900 leading-tight">Energy Specialization</h4>
                            <p class="text-[9.5px] text-slate-600 max-w-[170px] mx-auto mt-0.5 leading-tight">
                                Our management team is trained and has expertise in energy
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- RIGHT COLUMN                               -->
            <!-- ========================================== -->
            <div class="col-span-7 flex flex-col justify-between pl-2">
                <div>
                    <!-- Top Logo Header -->
                    <div class="flex justify-end mb-0.5">
                        <img src="../assets/logo.png" alt="ANANEO Logo" class="h-13 w-auto object-contain max-h-[52px]">
                    </div>

                    <!-- Proposal Header -->
                    <div class="mt-0">
                        <div class="flex items-center justify-between">
                            <h2 class="text-xl font-bold text-[#00843D] tracking-tight">Our Proposal:</h2>
                            <!-- System Topology Pill Badge -->
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border shadow-xs <?php echo $topologyBadgeClass; ?>">
                                <?php echo $topologyIcon; ?>
                                <span><?php echo htmlspecialchars($topologyTitle); ?></span>
                            </span>
                        </div>
                        <div class="flex items-baseline gap-2 my-0.5 flex-wrap">
                            <span class="text-4xl font-black text-[#004880] leading-none tracking-tight font-sans">
                                <?php echo htmlspecialchars($systemSizeDisplay); ?>
                            </span>
                            <span class="text-lg font-black text-[#004880] tracking-tight">
                                kW <?php echo htmlspecialchars($topologyShort); ?> Rooftop Solar
                            </span>
                            <span class="text-[10px] font-mono font-bold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md border border-slate-200">
                                <?php echo $panelQty; ?>x Panels
                            </span>
                        </div>
                    </div>

                    <!-- Benefits & System Sizing Matrix -->
                    <div class="mt-2">
                        <div class="flex items-center justify-between mb-1">
                            <h3 class="text-sm font-bold text-[#00843D]">Your Benefits &amp; Energy Metrics:</h3>
                            <span class="text-[9px] font-mono font-bold text-slate-500">Benchmark: ₱<?php echo number_format($electricityRate, 2); ?>/kWh</span>
                        </div>
                        
                        <!-- Structured 2-Column Benefits Matrix -->
                        <div class="grid grid-cols-2 gap-1.5 text-[10px]">
                            <!-- Metric 1: Daily Harvest -->
                            <div class="p-1.5 rounded-lg bg-amber-50/70 border border-amber-200/80 flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs">☀️</span>
                                    <span class="text-amber-900 font-bold">Daily Harvest:</span>
                                </div>
                                <span class="font-black text-amber-950 font-sans"><?php echo htmlspecialchars($dailyHarvestDisplay); ?></span>
                            </div>

                            <!-- Metric 2: Annual Output -->
                            <div class="p-1.5 rounded-lg bg-blue-50/70 border border-blue-200/80 flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs">🛰️</span>
                                    <span class="text-blue-900 font-bold">Annual Output:</span>
                                </div>
                                <span class="font-black text-[#004880] font-sans"><?php echo $annualOutputDisplay; ?> MWh</span>
                            </div>

                            <!-- Metric 3: Annual Savings -->
                            <div class="p-1.5 rounded-lg bg-emerald-50/70 border border-emerald-200/80 flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs">💰</span>
                                    <span class="text-emerald-900 font-bold">Annual Savings:</span>
                                </div>
                                <span class="font-black text-emerald-950 font-sans">₱<?php echo number_format($annualSavings, 2); ?></span>
                            </div>

                            <!-- Metric 4: Estimated Payback -->
                            <div class="p-1.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs">⚡</span>
                                    <span class="text-slate-800 font-bold">Payback Period:</span>
                                </div>
                                <span class="font-black text-[#004880] font-sans"><?php echo number_format($paybackYears, 1); ?> Years</span>
                            </div>
                        </div>

                        <!-- Environmental Impact Mini Strip -->
                        <div class="grid grid-cols-3 gap-1 mt-1 text-[9px]">
                            <div class="px-2 py-0.5 bg-slate-50 rounded-md border border-slate-200/90 flex items-center justify-between">
                                <span class="text-slate-600 font-medium flex items-center gap-1"><span>🍃</span> CO2:</span>
                                <strong class="text-slate-900 font-sans"><?php echo $co2ReductionDisplay; ?>t / yr</strong>
                            </div>
                            <div class="px-2 py-0.5 bg-slate-50 rounded-md border border-slate-200/90 flex items-center justify-between">
                                <span class="text-slate-600 font-medium flex items-center gap-1"><span>🏭</span> Coal:</span>
                                <strong class="text-slate-900 font-sans"><?php echo $coalSaveDisplay; ?>t (20y)</strong>
                            </div>
                            <div class="px-2 py-0.5 bg-slate-50 rounded-md border border-slate-200/90 flex items-center justify-between">
                                <span class="text-slate-600 font-medium flex items-center gap-1"><span>🌲</span> Trees:</span>
                                <strong class="text-emerald-800 font-sans"><?php echo number_format($treesReduced); ?> / yr</strong>
                            </div>
                        </div>
                    </div>

                    <div class="w-full border-t border-slate-400/80 my-2"></div>

                    <!-- Total Price (Vat-exc) -->
                    <div>
                        <h3 class="text-base font-bold text-[#00843D]">Total Price (Vat-exc):</h3>
                        <div class="text-2xl font-black text-[#004880] my-0.5 tracking-tight font-sans">
                            ₱<?php echo number_format($contractAmount, 2); ?>
                        </div>
                        <div class="mt-0.5">
                            <p class="text-xs font-bold text-[#00843D]">
                                Offer Validity: <span class="text-slate-900 font-bold"><?php echo htmlspecialchars($validityDate); ?></span>
                            </p>
                            <p class="text-[8.5px] italic text-slate-500 mt-0.5 leading-tight">
                                This proposal shall be valid 30 days after the submission date for as long as USD is at most PHP 59.00.
                            </p>
                        </div>
                    </div>

                    <!-- Investment Inclusions -->
                    <div class="mt-2">
                        <h3 class="text-sm font-bold text-[#00843D] mb-1.5">Investment Inclusions</h3>
                        <div class="space-y-1 text-[11px]">
                            
                            <!-- 1. Solar Panel -->
                            <div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <!-- Green Circle Checkmark -->
                                        <svg class="w-3.5 h-3.5 text-[#00843D] shrink-0 fill-current" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                        </svg>
                                        <span class="font-bold text-[#00843D]">Solar Panel:</span>
                                        <span class="font-black text-slate-900"><?php echo htmlspecialchars($panelModel); ?></span>
                                    </div>
                                    <span class="font-black text-red-600 text-[11px] shrink-0">x <?php echo $panelQty; ?> pcs</span>
                                </div>
                                <div class="ml-5 flex items-center gap-2 text-[9px] text-slate-600">
                                    <?php echo $panelVisual['logo']; ?>
                                    <?php echo $panelVisual['warranty']; ?>
                                </div>
                            </div>

                            <!-- 2. Inverter -->
                            <div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <svg class="w-3.5 h-3.5 text-[#00843D] shrink-0 fill-current" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                        </svg>
                                        <span class="font-bold text-[#00843D]">Inverter:</span>
                                        <span class="font-black text-slate-900"><?php echo htmlspecialchars($inverterModel); ?></span>
                                    </div>
                                    <span class="font-black text-red-600 text-[11px] shrink-0">x <?php echo $inverterQty; ?> pc</span>
                                </div>
                                <div class="ml-5 flex items-center gap-2 text-[9px] text-slate-600">
                                    <?php echo $inverterVisual['logo']; ?>
                                    <?php echo $inverterVisual['warranty']; ?>
                                </div>
                            </div>

                            <!-- 3. Battery Storage (Rendered when battery specs chosen and not None) -->
                            <?php if (!empty($batterySpecs) && stripos($batterySpecs, 'none') === false && $batteryBrand !== 'None'): ?>
                            <div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <svg class="w-3.5 h-3.5 text-[#00843D] shrink-0 fill-current" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                        </svg>
                                        <span class="font-bold text-[#00843D]">Battery Storage:</span>
                                        <span class="font-black text-slate-900"><?php echo htmlspecialchars($batterySpecs); ?></span>
                                    </div>
                                    <span class="font-black text-red-600 text-[11px] shrink-0">x <?php echo $batteryQty; ?> unit<?php echo $batteryQty > 1 ? 's' : ''; ?></span>
                                </div>
                                <div class="ml-5 flex items-center gap-2 text-[9px] text-slate-600">
                                    <?php echo $batteryVisual['logo']; ?>
                                    <?php echo $batteryVisual['warranty']; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- 4. Mounting Structure -->
                            <div>
                                <div class="flex items-center gap-2">
                                    <svg class="w-3.5 h-3.5 text-[#00843D] shrink-0 fill-current" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                    </svg>
                                    <span class="font-bold text-slate-900">Mounting Structure</span>
                                </div>
                                <div class="ml-5 text-[9px] text-slate-500">
                                    Engineered aluminum rail, mid/end clamps &amp; stainless hardware.
                                </div>
                            </div>

                            <!-- 5. AC/DC Protection Box -->
                            <div>
                                <div class="flex items-center gap-2">
                                    <svg class="w-3.5 h-3.5 text-[#00843D] shrink-0 fill-current" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                    </svg>
                                    <span class="font-bold text-slate-900">AC/DC Protection &amp; Safety Breakers</span>
                                </div>
                                <div class="ml-5 flex items-center gap-2 text-[9px] text-slate-600">
                                    <span>Pre-wired DC SPD, DC Isolator, AC Surge Protection</span>
                                    <span class="text-slate-300">&bull;</span>
                                    <span class="font-semibold text-emerald-800">Breaker: 3 Yrs Warranty</span>
                                </div>
                            </div>

                            <!-- 6. WiFi / Cloud App Monitoring -->
                            <div>
                                <div class="flex items-center gap-2">
                                    <svg class="w-3.5 h-3.5 text-[#00843D] shrink-0 fill-current" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                    </svg>
                                    <span class="font-bold text-slate-900">WiFi / Mobile App Cloud Monitoring</span>
                                </div>
                                <div class="ml-5 text-[9px] text-slate-500">
                                    Real-time solar yield, consumption tracking &amp; battery state-of-charge.
                                </div>
                            </div>

                            <!-- 7. Professional Installation & Workmanship Warranty -->
                            <div>
                                <div class="flex items-center gap-2">
                                    <svg class="w-3.5 h-3.5 text-[#00843D] shrink-0 fill-current" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                    </svg>
                                    <span class="font-bold text-slate-900">Professional Installation &amp; 2 Years Workmanship Warranty</span>
                                </div>
                                <div class="ml-5 text-[8.5px] italic text-slate-500">
                                    a. wires b. pipes c. breakers and covering any defects in workmanship.
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- 5. Signature & Sign-off Section -->
                <div class="mt-2.5 pt-1">
                    <p class="text-[8.5px] italic text-slate-600 leading-tight mb-1.5">
                        Please take a moment to review the attached proposal. We hope it meets your approval. Your signature in the space below will allow us to start the project as outlined in the attachment.
                    </p>
                    <div class="grid grid-cols-12 gap-4 items-end">
                        <div class="col-span-8 relative">
                            <!-- Official Signature of John David Madrid -->
                            <div class="relative h-12 flex items-end pl-1 overflow-visible">
                                <img id="signatorySigImg"
                                     src="<?php echo $signatureSrc; ?>" 
                                     alt="Signature of <?php echo htmlspecialchars($signatoryName); ?>" 
                                     class="signature-img absolute -bottom-2 left-1 h-[52px] w-auto max-w-[185px] object-contain pointer-events-none select-none">
                            </div>
                            <div class="border-b-2 border-slate-900"></div>
                            <div class="pt-1">
                                <p class="text-[12px] font-black text-slate-900 uppercase tracking-wide font-sans leading-tight"><?php echo htmlspecialchars($signatoryName); ?></p>
                                <p class="text-[9.5px] text-slate-500 font-medium tracking-normal mt-0.5 flex items-center gap-1.5">
                                    <span class="font-bold text-[#00843D]">Name and Signature</span>
                                    <span class="text-slate-300">&bull;</span>
                                    <span class="text-slate-600 font-medium">Ananeo Solar Power</span>
                                </p>
                            </div>
                        </div>
                        <div class="col-span-4">
                            <div class="h-12 flex items-end pb-1 pl-1">
                                <span class="text-xs font-bold text-slate-900 font-sans tracking-tight"><?php echo htmlspecialchars($proposalDate); ?></span>
                            </div>
                            <div class="border-b-2 border-slate-900"></div>
                            <div class="pt-1">
                                <p class="text-[11px] font-bold text-slate-900 uppercase tracking-wide font-sans leading-tight">Date</p>
                                <p class="text-[9.5px] text-slate-400 font-medium mt-0.5">Proposal Issuance</p>
                            </div>
                        </div>
                    </div>

                    <!-- Disclaimer anchored cleanly inside the proposal boundary -->
                    <div class="disclaimer-block mt-2 pt-1 border-t border-slate-200/80">
                        <p class="text-[8px] italic text-slate-500 leading-snug">
                            <strong class="text-blue-900 not-italic font-bold">Disclaimer:</strong> The prices listed on this ad are based on standard pricing and may vary depending on specific project requirements. A formal quotation will be provided to confirm the final pricing.
                        </p>
                    </div>
                </div>

            </div>

        </div>

    </div>
        </div> <!-- /#canvasScaler -->
    </div> <!-- /#previewStage -->

    <!-- Mobile Floating Action Button (FAB) for Instant 1-Tap Printing -->
    <div class="no-print md:hidden fixed bottom-5 right-5 z-40">
        <button onclick="triggerPrint()" class="h-11 px-4 bg-gradient-to-r from-[#00843D] to-[#004880] text-white text-xs font-black rounded-full shadow-2xl flex items-center gap-2 border border-white/20 active:scale-95 transition-all shadow-emerald-900/30">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
            <span>Print / PDF</span>
        </button>
    </div>

    <!-- ============================================== -->
    <!-- MOBILE VIEWPORT & PRINT RESOLUTION CONTROLLER  -->
    <!-- ============================================== -->
    <script>
    let currentMobileMode = 'fit'; // 'fit' or '100'

    function updateMobileScale() {
        const scaler = document.getElementById('canvasScaler');
        const stage = document.getElementById('previewStage');
        const canvas = document.getElementById('printableProposal');
        if (!scaler || !stage || !canvas) return;

        const screenWidth = window.innerWidth || document.documentElement.clientWidth;

        if (screenWidth >= 840) {
            // Desktop / tablet: Natural 1:1 layout
            scaler.style.transform = 'none';
            scaler.style.width = 'auto';
            scaler.style.height = 'auto';
            stage.style.overflowX = 'visible';
            return;
        }

        if (currentMobileMode === '100') {
            // 100% Zoom: Natural width with smooth horizontal swipe
            scaler.style.transform = 'none';
            scaler.style.width = '210mm';
            scaler.style.height = 'auto';
            stage.style.overflowX = 'auto';
        } else {
            // 'fit' mode: Proportionally scale A4 width down to fit the phone screen width cleanly
            const availableWidth = Math.max(280, screenWidth - 16);
            const a4WidthPx = 793.7;  // 210mm in standard CSS pixels (96 DPI)
            const a4HeightPx = 1122.5; // 297mm in standard CSS pixels
            const scale = availableWidth / a4WidthPx;

            scaler.style.transform = `scale(${scale})`;
            scaler.style.width = `${a4WidthPx}px`;
            // Set scaled bounding height to prevent empty space beneath the document
            scaler.style.height = `${Math.ceil(a4HeightPx * scale)}px`;
            stage.style.overflowX = 'hidden';
        }
    }

    function setMobileViewMode(mode) {
        currentMobileMode = mode;
        const btnFit = document.getElementById('btnZoomFit');
        const btn100 = document.getElementById('btnZoom100');
        if (btnFit && btn100) {
            if (mode === 'fit') {
                btnFit.className = 'px-2 py-1 rounded bg-emerald-600 text-white transition-all shadow-2xs';
                btn100.className = 'px-2 py-1 rounded text-slate-400 hover:text-white transition-all';
            } else {
                btn100.className = 'px-2 py-1 rounded bg-emerald-600 text-white transition-all shadow-2xs';
                btnFit.className = 'px-2 py-1 rounded text-slate-400 hover:text-white transition-all';
            }
        }
        updateMobileScale();
    }

    // Prepare viewport and canvas before printing (fixes mobile right-column cutoff)
    function prepareForPrint() {
        const scaler = document.getElementById('canvasScaler');
        if (scaler) {
            scaler.style.transform = 'none';
            scaler.style.width = '100%';
            scaler.style.height = 'auto';
        }

        // Dynamically adjust viewport width to 794 so mobile print engines (iOS Safari, Android Chrome)
        // render the complete 210mm A4 width across both columns without truncating the right side
        let vp = document.querySelector('meta[name="viewport"]');
        if (!vp) {
            vp = document.createElement('meta');
            vp.name = 'viewport';
            document.head.appendChild(vp);
        }
        vp.setAttribute('content', 'width=794');
    }

    function restoreAfterPrint() {
        let vp = document.querySelector('meta[name="viewport"]');
        if (vp) {
            vp.setAttribute('content', 'width=device-width, initial-scale=1.0, maximum-scale=5.0');
        }
        updateMobileScale();
    }

    window.addEventListener('beforeprint', prepareForPrint);
    window.addEventListener('afterprint', restoreAfterPrint);

    function triggerPrint() {
        prepareForPrint();
        // Give mobile WebKit a tick to register layout boundary before launching native print dialog
        setTimeout(() => {
            window.print();
            setTimeout(() => {
                restoreAfterPrint();
            }, 1000);
        }, 50);
    }

    window.addEventListener('resize', updateMobileScale);
    window.addEventListener('orientationchange', () => {
        setTimeout(updateMobileScale, 150);
    });
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', updateMobileScale);
    } else {
        updateMobileScale();
    }
    </script>

    <!-- Client-side Transparency Processor for Legacy JPG Signatures -->
    <script>
    (function() {
        function removeSignatureBg() {
            const img = document.getElementById('signatorySigImg');
            if (!img) return;

            // If image is already a clean transparent PNG, skip canvas processing
            if (img.src.indexOf('data:image/png;base64') === 0 || img.src.indexOf('.png') !== -1) {
                return;
            }

            function processCanvas() {
                try {
                    const canvas = document.createElement('canvas');
                    const ctx = canvas.getContext('2d');
                    canvas.width = img.naturalWidth || img.width || 870;
                    canvas.height = img.naturalHeight || img.height || 520;
                    
                    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                    const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                    const d = imgData.data;
                    
                    let converted = false;
                    for (let i = 0; i < d.length; i += 4) {
                        if (d[i+3] === 0) continue; // Already transparent
                        const r = d[i];
                        const g = d[i+1];
                        const b = d[i+2];
                        const lum = 0.299 * r + 0.587 * g + 0.114 * b;
                        
                        // Anything lighter than dark ink strokes becomes completely transparent
                        if (lum > 185) {
                            d[i+3] = 0; // Pure 100% transparency
                            converted = true;
                        } else if (lum < 85) {
                            // Deep black ink
                            d[i] = 15;
                            d[i+1] = 23;
                            d[i+2] = 42;
                            d[i+3] = 255;
                            converted = true;
                        } else {
                            // Smooth anti-aliased edge
                            const alpha = Math.round(255 * (1 - (lum - 85) / (185 - 85)));
                            d[i] = 15;
                            d[i+1] = 23;
                            d[i+2] = 42;
                            d[i+3] = alpha;
                            converted = true;
                        }
                    }
                    
                    if (converted) {
                        ctx.putImageData(imgData, 0, 0);
                        const cleanPng = canvas.toDataURL('image/png');
                        img.src = cleanPng;
                        
                        // Cache transparent PNG on server
                        fetch('api/save_signature_asset.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ data_url: cleanPng })
                        }).catch(() => {});
                    }
                } catch (e) {
                    // Fallback gracefully
                }
            }

            if (img.complete && img.naturalWidth > 0) {
                processCanvas();
            } else {
                img.addEventListener('load', processCanvas);
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', removeSignatureBg);
        } else {
            removeSignatureBg();
        }
    })();
    </script>

    <!-- Auto Print Script if requested via query param ?autoprint=1 -->
    <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] == '1'): ?>
    <script>
        window.addEventListener('load', () => {
            setTimeout(() => triggerPrint(), 500);
        });
    </script>
    <?php endif; ?>

</body>
</html>

<?php
// admin/print_contract.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php"); 
    exit;
}
require_once __DIR__ . '/../conn/conn.php';
global $conn;
require_once __DIR__ . '/api/solar_workflow_schema.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    // If no ID specified, load the latest contract or seed contract
    $lastRes = $conn->query("SELECT id FROM solar_contracts ORDER BY id DESC LIMIT 1");
    if ($lastRes && $lastRow = $lastRes->fetch_assoc()) {
        $id = (int)$lastRow['id'];
    } else {
        die("No contracts found to display. Please create a contract first.");
    }
}

$stmt = $conn->prepare("SELECT * FROM solar_contracts WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$contract = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$contract) {
    die("Contract not found.");
}

// Format dates
$contractDateFormatted = !empty($contract['contract_date']) ? date('F j, Y', strtotime($contract['contract_date'])) : date('F j, Y');
$commenceDateFormatted = !empty($contract['commence_date']) ? date('F j, Y', strtotime($contract['commence_date'])) : 'January 22, 2026';
$completionDateFormatted = !empty($contract['completion_date']) ? date('F j, Y', strtotime($contract['completion_date'])) : 'January 23, 2026';

// Payment Terms
$paymentTerms = json_decode($contract['payment_terms_json'] ?? '[]', true) ?: [];
if (empty($paymentTerms)) {
    $half = round((float)$contract['total_cost'] / 2, 2);
    $rem = (float)$contract['total_cost'] - $half;
    $paymentTerms = [
        ['amount' => $half, 'description' => 'upon order of the solar panels and other equipment.'],
        ['amount' => $rem, 'description' => 'upon completion of the installation and commissioning of the system.']
    ];
}

// Digital Signature Asset
$sigPng = __DIR__ . '/../assets/images/signatures/john_david_madrid_signature.png';
$sigJpg = __DIR__ . '/../assets/images/signatures/john_david_madrid_signature.jpg';
$signatureSrc = '';
if (file_exists($sigPng)) {
    $signatureSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($sigPng));
} elseif (file_exists($sigJpg)) {
    $signatureSrc = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($sigJpg));
}

// Watermark Logo
$logoPath = __DIR__ . '/../assets/logo.png';
$logoSrc = '../assets/logo.png';
if (file_exists($logoPath)) {
    $logoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
}

$includeSig = (int)($contract['include_installer_signature'] ?? 1) === 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contract - <?php echo htmlspecialchars($contract['contract_number']); ?> (<?php echo htmlspecialchars($contract['client_name']); ?>)</title>
    
    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            background-color: #525659;
            color: #0f172a;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .contract-page {
            width: 210mm;
            min-height: 297mm;
            height: 297mm;
            padding: 16mm 20mm 16mm 20mm;
            margin: 20px auto;
            background: #ffffff;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3);
            position: relative;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            page-break-after: always;
            overflow: hidden;
        }

        .contract-page:last-child {
            page-break-after: avoid;
        }

        /* Subtle Watermark */
        .contract-watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 480px;
            opacity: 0.07;
            pointer-events: none;
            z-index: 1;
            user-select: none;
        }

        .contract-content {
            position: relative;
            z-index: 2;
        }

        .company-header-title {
            font-size: 17pt !important;
            font-weight: 900 !important;
            letter-spacing: 0.2px;
            color: #0f172a;
            line-height: 1.25;
            text-transform: uppercase;
        }

        .company-header-subtitle {
            font-size: 9.5pt !important;
            font-weight: 600 !important;
            color: #475569;
            line-height: 1.35;
            margin-top: 3px;
        }

        .green-divider {
            height: 3px;
            background-color: #00c853;
            width: 100%;
            margin: 6px 0;
        }

        .section-title {
            font-size: 11pt;
            font-weight: 800;
            color: #0f172a;
            margin-top: 10px;
            margin-bottom: 3px;
        }

        .section-text {
            font-size: 9.5pt;
            line-height: 1.45;
            color: #1e293b;
            text-align: justify;
        }

        .component-item {
            font-size: 9.5pt;
            line-height: 1.4;
            color: #1e293b;
            margin-left: 14px;
        }

        .warranty-subtext {
            font-size: 9pt;
            color: #475569;
            margin-left: 18px;
            margin-bottom: 3px;
        }

        .installer-sig-overlay {
            position: absolute;
            bottom: -8px;
            left: 8px;
            height: 52px;
            max-height: 52px;
            width: auto;
            max-width: 260px;
            object-fit: contain;
            pointer-events: none;
            mix-blend-mode: multiply;
        }

        .client-sig-overlay {
            position: absolute;
            bottom: -8px;
            left: 8px;
            height: 52px;
            max-height: 52px;
            width: auto;
            max-width: 260px;
            object-fit: contain;
            pointer-events: none;
            mix-blend-mode: multiply;
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 0;
            }
            html, body {
                width: 210mm !important;
                max-width: 100% !important;
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .no-print {
                display: none !important;
            }
            .contract-page {
                margin: 0 !important;
                box-shadow: none !important;
                width: 210mm !important;
                max-width: 210mm !important;
                height: 297mm !important;
                min-height: 297mm !important;
                overflow: visible !important;
                page-break-after: always !important;
            }
            .contract-page:last-child {
                page-break-after: avoid !important;
            }
        }
    </style>
</head>
<body>

    <!-- ============================================== -->
    <!-- FLOATING TOP TOOLBAR (Screen Only)             -->
    <!-- ============================================== -->
    <div class="no-print sticky top-0 z-50 bg-[#0f172a]/95 backdrop-blur-md border-b border-slate-700 px-4 py-3 shadow-xl">
        <div class="max-w-4xl mx-auto flex flex-wrap items-center justify-between gap-3 text-xs">
            
            <div class="flex items-center gap-3">
                <a href="contracts.php" onclick="if (window.history.length > 1) { window.history.back(); return false; }" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white font-bold transition-colors flex items-center gap-1.5" title="Back to Previous Page">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    <span>Back</span>
                </a>
                <div class="border-l border-slate-700 pl-3">
                    <span class="font-mono font-bold text-white text-sm"><?php echo htmlspecialchars($contract['contract_number']); ?></span>
                    <span class="text-slate-400 ml-1.5">&bull; <?php echo htmlspecialchars($contract['client_name']); ?></span>
                </div>
                <span class="px-2 py-0.5 rounded text-[10px] font-bold <?php 
                    echo ($contract['status'] === 'Signed' || $contract['status'] === 'Active') ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30';
                ?>">
                    <?php echo htmlspecialchars($contract['status']); ?>
                </span>
            </div>

            <div class="flex items-center gap-2">
                <!-- E-Sign Button / Status Badge -->
                <?php if (!empty($contract['client_signature_data'])): ?>
                    <button type="button" onclick="openESignModal(<?php echo $contract['id']; ?>, '<?php echo addslashes($contract['client_name']); ?>')" class="px-3.5 py-1.5 rounded-xl border border-emerald-500/40 bg-emerald-500/20 text-emerald-300 font-bold hover:bg-emerald-500/30 transition-all flex items-center gap-1.5 shadow-sm" title="Client signature verified. Click to update.">
                        <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        <span>E-Signed (Verified)</span>
                    </button>
                    <button type="button" onclick="clearSignature(<?php echo $contract['id']; ?>)" class="px-2.5 py-1.5 rounded-xl border border-slate-700 bg-slate-800 text-slate-400 hover:text-rose-400 hover:bg-slate-700 font-bold transition-all text-xs" title="Clear client signature">
                        Clear Sig
                    </button>
                <?php else: ?>
                    <button type="button" onclick="openESignModal(<?php echo $contract['id']; ?>, '<?php echo addslashes($contract['client_name']); ?>')" class="px-3.5 py-1.5 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-bold transition-all flex items-center gap-1.5 shadow-lg shadow-emerald-500/20 animate-pulse">
                        <svg class="w-3.5 h-3.5 text-emerald-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                        <span>✍️ E-Sign Contract</span>
                    </button>
                <?php endif; ?>

                <!-- Signature Toggle -->
                <form method="POST" action="api/manage_contracts.php" class="inline" onsubmit="toggleSig(event)">
                    <button type="button" onclick="toggleSignature(<?php echo $contract['id']; ?>, <?php echo $includeSig ? 0 : 1; ?>)" class="px-3 py-1.5 rounded-xl border border-slate-700 bg-slate-800/80 hover:bg-slate-700 text-slate-200 font-bold transition-all flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 <?php echo $includeSig ? 'text-emerald-400' : 'text-slate-400'; ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                        <span><?php echo $includeSig ? 'Installer Sig: Yes' : 'Installer Sig: No'; ?></span>
                    </button>
                </form>

                <a href="contracts.php?edit_id=<?php echo $contract['id']; ?>" class="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold transition-colors flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    <span>Edit</span>
                </a>

                <button onclick="window.print()" class="px-4 py-1.5 rounded-xl bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black shadow-lg shadow-emerald-500/20 transition-all flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    <span>Print Contract</span>
                </button>
            </div>

        </div>
    </div>

    <!-- ============================================== -->
    <!-- CONTRACT PAGE 1                                -->
    <!-- ============================================== -->
    <div class="contract-page">
        
        <!-- Watermark Background -->
        <img src="<?php echo $logoSrc; ?>" alt="ANANEO" class="contract-watermark">

        <div class="contract-content">
            
            <!-- 1. Header (Logo & Company Title) -->
            <div class="text-center pt-1 pb-1">
                <div class="flex items-center justify-center mb-1">
                    <img src="<?php echo $logoSrc; ?>" alt="ANANEO Logo" class="h-12 w-auto object-contain">
                </div>
                <h1 class="company-header-title text-[17pt] font-black tracking-tight text-slate-900 mt-1 uppercase leading-snug">
                    Ananeo Solar Power Engineering Services
                </h1>
                <p class="company-header-subtitle text-[9.5pt] font-semibold text-slate-600 leading-tight mt-0.5">
                    General Tinio, Nueva Ecija, Philippines (3103)
                </p>
            </div>

            <!-- Green Divider -->
            <div class="green-divider"></div>

            <!-- Date & Parties Section -->
            <div class="py-1">
                <p class="text-[9.5pt] font-normal text-slate-900 leading-relaxed">
                    This Contract is made on <strong><?php echo $contractDateFormatted; ?></strong> between:
                </p>
                <div class="mt-1 space-y-0.5 text-[9.5pt]">
                    <p>
                        <strong>Installer:</strong> <?php echo htmlspecialchars($contract['installer_name']); ?> (<?php echo htmlspecialchars($contract['installer_phone']); ?>)
                    </p>
                    <p>
                        <strong>Client:</strong> <?php echo htmlspecialchars($contract['client_name']); ?> (<?php echo htmlspecialchars($contract['client_phone']); ?>)
                    </p>
                </div>
            </div>

            <!-- Green Divider -->
            <div class="green-divider"></div>

            <!-- 1. Scope of Work -->
            <div class="mt-2">
                <h2 class="section-title">1. Scope of Work</h2>
                <p class="section-text">
                    The Installer agrees to install a solar photovoltaic (PV) system with a total capacity of <strong><?php echo number_format($contract['system_capacity_kwp'], 2); ?>kWp <?php echo htmlspecialchars($contract['system_type']); ?> system</strong> at the Customer's property located at <strong><?php echo htmlspecialchars($contract['site_address']); ?></strong>, according to the specifications and terms outlined in this contract.
                </p>
            </div>

            <!-- 2. System Components -->
            <div class="mt-2">
                <h2 class="section-title">2. System Components</h2>
                <div class="space-y-1 mt-1">
                    <div>
                        <p class="component-item">
                            <strong>A. Solar Panels <?php echo number_format($contract['system_capacity_kwp'], 2); ?>kWp:</strong> <?php echo htmlspecialchars($contract['panels_spec']); ?> (<strong><?php echo (int)$contract['panels_qty']; ?>pcs</strong>)
                        </p>
                        <p class="warranty-subtext">Warranty: <?php echo (int)$contract['panels_warranty_years']; ?> years</p>
                    </div>

                    <div>
                        <p class="component-item">
                            <strong>B. Inverter <?php echo htmlspecialchars($contract['system_capacity_kwp']); ?>kW:</strong> <?php echo htmlspecialchars($contract['inverter_spec']); ?> (<strong><?php echo (int)$contract['inverter_qty']; ?>pc</strong>)
                        </p>
                        <p class="warranty-subtext">Warranty: <?php echo (int)$contract['inverter_warranty_years']; ?> years</p>
                    </div>

                    <?php if (!empty($contract['battery_spec']) && (int)$contract['battery_qty'] > 0): ?>
                    <div>
                        <p class="component-item">
                            <strong>C. Battery Storage:</strong> <?php echo htmlspecialchars($contract['battery_spec']); ?> (<strong><?php echo (int)$contract['battery_qty']; ?>pc</strong>)
                        </p>
                        <p class="warranty-subtext">Warranty: <?php echo (int)$contract['battery_warranty_years']; ?> years</p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 3. Installation Timeline -->
            <div class="mt-2">
                <h2 class="section-title">3. Installation Timeline</h2>
                <p class="section-text">
                    The installation will commence on <strong><?php echo $commenceDateFormatted; ?></strong> and is anticipated to be completed by <strong><?php echo $completionDateFormatted; ?></strong>. Any delays beyond these dates will be communicated promptly to the Customer.
                </p>
            </div>

            <!-- 4. Payment Terms -->
            <div class="mt-2">
                <h2 class="section-title">4. Payment Terms</h2>
                <p class="section-text">
                    The total cost of the installation is <strong>₱ <?php echo number_format((float)$contract['total_cost'], 2); ?></strong>, payable in the following manner:
                </p>
                <div class="mt-1 space-y-1">
                    <?php foreach ($paymentTerms as $term): ?>
                        <p class="text-[9.5pt] text-slate-800 ml-4">
                            <strong>₱ <?php echo number_format((float)($term['amount'] ?? 0), 2); ?></strong> <?php echo htmlspecialchars($term['description'] ?? ''); ?>
                        </p>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 5. Permits and Approvals -->
            <div class="mt-2">
                <h2 class="section-title">5. Permits and Approvals</h2>
                <p class="section-text">
                    The Installer is responsible for obtaining all necessary permits and approvals required for the installation of the solar PV system at the Customer's property.
                </p>
            </div>

            <!-- 6. Warranties -->
            <div class="mt-2">
                <h2 class="section-title">6. Warranties</h2>
                <p class="section-text">
                    The Installer provides the following warranties:
                </p>
                <div class="mt-1 space-y-1">
                    <p class="text-[9.5pt] text-slate-800">
                        The solar panels are warranted against defects in materials and workmanship for <strong><?php echo (int)$contract['panels_warranty_years']; ?> years</strong> from the date of installation.
                    </p>
                    <p class="text-[9.5pt] text-slate-800">
                        The inverter is warranted against defects in materials and workmanship for <strong><?php echo (int)$contract['inverter_warranty_years']; ?> years</strong> from the date of installation.
                    </p>
                    <?php if (!empty($contract['battery_spec']) && (int)$contract['battery_qty'] > 0): ?>
                    <p class="text-[9.5pt] text-slate-800">
                        The battery is warranted against defects in materials and workmanship for <strong><?php echo (int)$contract['battery_warranty_years']; ?> years</strong> from the date of installation.
                    </p>
                    <?php endif; ?>
                    <p class="text-[9.5pt] text-slate-800">
                        The installation workmanship is warranted for <strong><?php echo (int)$contract['workmanship_warranty_years']; ?> year</strong> from the date of installation.
                    </p>
                    <p class="text-[9.5pt] text-slate-800">
                        Any defects in the above items shall be replaced by the installer at no cost to the client.
                    </p>
                </div>
            </div>

        </div>
    </div>

    <!-- ============================================== -->
    <!-- CONTRACT PAGE 2                                -->
    <!-- ============================================== -->
    <div class="contract-page">
        
        <!-- Watermark Background -->
        <img src="<?php echo $logoSrc; ?>" alt="ANANEO" class="contract-watermark">

        <div class="contract-content">
            
            <!-- 7. Maintenance and Support -->
            <div class="mt-1">
                <h2 class="section-title">7. Maintenance and Support</h2>
                <p class="section-text">
                    The Customer will receive one free maintenance check within the first year after installation. Subsequent maintenance and support will be provided at the Customer's request and may be subject to additional charges.
                </p>
            </div>

            <!-- 8. Liability and Insurance -->
            <div class="mt-3">
                <h2 class="section-title">8. Liability and Insurance</h2>
                <p class="section-text">
                    The Installer will carry adequate liability insurance to cover any damages or injuries that may occur during the installation process. The Customer agrees to maintain their own property insurance.
                </p>
            </div>

            <!-- 9. Termination -->
            <div class="mt-3">
                <h2 class="section-title">9. Termination</h2>
                <p class="section-text">
                    This contract may be terminated by either party if the other party fails to fulfill their obligations under this contract. Termination will be effective 30 days after written notice has been provided to the defaulting party.
                </p>
            </div>

            <!-- 10. Governing Law -->
            <div class="mt-3">
                <h2 class="section-title">10. Governing Law</h2>
                <p class="section-text">
                    This contract shall be governed by and construed in accordance with the laws of the Republic of the Philippines, specifically the Renewable Energy Act of 2008 (Republic Act No. 9513).
                </p>
            </div>

            <!-- 11. Entire Agreement -->
            <div class="mt-3">
                <h2 class="section-title">11. Entire Agreement</h2>
                <p class="section-text">
                    This contract constitutes the entire agreement between the parties and supersedes all prior agreements or understandings, whether written or oral, relating to the subject matter herein.
                </p>
            </div>

            <!-- 12. Signatures -->
            <div class="mt-6">
                <h2 class="section-title">12. Signatures</h2>
                <p class="section-text mb-4">
                    By signing below, both parties agree to the terms, hardware specifications, and conditions outlined in this contract.
                </p>

                <!-- Two-Column Executive Signature Deck: Zero Overlap Architecture -->
                <div class="mt-6 grid grid-cols-2 gap-8 items-start">
                    
                    <!-- 1. Client / Customer Signature Block -->
                    <div class="space-y-3 bg-slate-50/50 p-4 rounded-xl border border-slate-200/80">
                        <div class="flex items-center justify-between min-h-[22px]">
                            <span class="text-[9pt] font-black uppercase tracking-wider text-slate-700 font-sans">Client Acceptance</span>
                            <?php if (!empty($contract['client_signature_data'])): ?>
                                <!-- <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-300 font-mono text-[7.5pt] font-bold">
                                    <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span>Verified E-Sign</span>
                                </span> -->
                            <?php else: ?>
                                <button type="button" onclick="openESignModal(<?php echo $contract['id']; ?>, '<?php echo addslashes($contract['client_name']); ?>')" class="no-print text-[8pt] font-bold text-emerald-600 hover:text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 px-2 py-0.5 rounded-md transition-all shadow-2xs">
                                    ✍️ Sign Contract
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Dedicated Signature Box with Baseline: Keeps signature safely framed above the line -->
                        <div class="relative h-20 border-b-2 border-slate-900 flex items-end justify-start pb-0.5 overflow-visible">
                            <?php if (!empty($contract['client_signature_data'])): ?>
                                <img id="clientSigImg" 
                                     src="<?php echo htmlspecialchars($contract['client_signature_data']); ?>" 
                                     alt="Client Signature" 
                                     class="h-16 max-h-16 w-auto max-w-full object-contain pointer-events-none select-none pb-0.5 pl-1" 
                                     style="mix-blend-mode: multiply;">
                            <?php else: ?>
                                <span class="text-[9pt] text-slate-300 italic pb-1 select-none">Authorized Client Signature</span>
                            <?php endif; ?>
                        </div>

                        <!-- Client Metadata Lines -->
                        <div class="space-y-2 text-[9pt] pt-1">
                            <div>
                                <span class="text-[7.5pt] font-bold text-slate-400 uppercase tracking-wider block">Printed Name</span>
                                <span class="font-extrabold text-slate-900 uppercase font-sans tracking-tight block truncate"><?php echo htmlspecialchars($contract['client_name']); ?></span>
                            </div>
                            <div class="pt-0.5">
                                <span class="text-[7.5pt] font-bold text-slate-400 uppercase tracking-wider block">Date &amp; Time Signed</span>
                                <span class="font-bold text-slate-800 font-mono text-[8.5pt]">
                                    <?php echo !empty($contract['client_signed_at']) ? date('F j, Y h:i A', strtotime($contract['client_signed_at'])) : '<span class="text-slate-400 font-normal italic">Pending signature</span>'; ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Installer / Contractor Signature Block -->
                    <div class="space-y-3 bg-slate-50/50 p-4 rounded-xl border border-slate-200/80">
                        <div class="flex items-center justify-between min-h-[22px]">
                            <span class="text-[9pt] font-black uppercase tracking-wider text-slate-700 font-sans">Installer / Contractor</span>
                            <span class="text-[7.5pt] text-slate-500 font-medium font-sans">Ananeo Solar Power</span>
                        </div>

                        <!-- Dedicated Signature Box with Baseline -->
                        <div class="relative h-20 border-b-2 border-slate-900 flex items-end justify-start pb-0.5 overflow-visible">
                            <?php if ($includeSig && !empty($signatureSrc)): ?>
                                <img src="<?php echo $signatureSrc; ?>" 
                                     alt="Installer Signature" 
                                     class="h-16 max-h-16 w-auto max-w-full object-contain pointer-events-none select-none pb-0.5 pl-1" 
                                     style="mix-blend-mode: multiply;">
                            <?php else: ?>
                                <span class="text-[9pt] text-slate-300 italic pb-1 select-none">Installer Signature</span>
                            <?php endif; ?>
                        </div>

                        <!-- Installer Metadata Lines -->
                        <div class="space-y-2 text-[9pt] pt-1">
                            <div>
                                <span class="text-[7.5pt] font-bold text-slate-400 uppercase tracking-wider block">Authorized Signatory</span>
                                <span class="font-extrabold text-slate-900 uppercase font-sans tracking-tight block"><?php echo htmlspecialchars($contract['installer_name']); ?></span>
                                <span class="text-[7.5pt] text-slate-500 font-medium block"><?php echo htmlspecialchars($contract['installer_title'] ?? 'Managing Director & Lead Engineer'); ?></span>
                            </div>
                            <div class="pt-0.5">
                                <span class="text-[7.5pt] font-bold text-slate-400 uppercase tracking-wider block">Execution Date</span>
                                <span class="font-bold text-slate-800 font-mono text-[8.5pt]">
                                    <?php echo date('F j, Y', strtotime($contract['contract_date'])); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                </div>

            </div>

        </div>
    </div>

    <!-- ============================================== -->
    <!-- MODAL: ELECTRONIC SIGNATURE PAD (R.A. 8792)   -->
    <!-- ============================================== -->
    <div id="eSignModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/70 backdrop-blur-sm p-4 no-print select-none">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-lg w-full overflow-hidden transform scale-95 transition-transform duration-200 flex flex-col" id="eSignCard">
            <!-- Modal Header -->
            <div class="px-6 py-4.5 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold text-sm border border-emerald-500/30">✍️</span>
                    <div>
                        <h3 class="text-sm font-bold text-white tracking-tight">Electronic Contract Signature</h3>
                        <p class="text-[10px] text-slate-400 font-mono">Compliant with Philippine R.A. 8792 (E-Commerce Act)</p>
                    </div>
                </div>
                <button type="button" onclick="closeESignModal()" class="w-8 h-8 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 transition-colors flex items-center justify-center">
                    ✕
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 space-y-4 text-xs text-slate-700">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-slate-900 block">Signatory: <span id="eSignSignerName" class="text-emerald-700"><?php echo htmlspecialchars($contract['client_name']); ?></span></span>
                        <span class="text-[10px] text-slate-500">Draw signature with finger, stylus, or mouse below.</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="clearSignaturePad()" class="px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                            Clear
                        </button>
                        <button type="button" onclick="undoSignatureStroke()" class="px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                            Undo
                        </button>
                    </div>
                </div>

                <!-- Signature Canvas Container -->
                <div class="relative bg-slate-50 border-2 border-dashed border-slate-300 rounded-2xl overflow-hidden touch-none" style="height: 180px;">
                    <canvas id="signatureCanvas" class="w-full h-full cursor-crosshair block"></canvas>
                    <div id="canvasEmptyHint" class="absolute inset-0 flex items-center justify-center pointer-events-none text-slate-400 text-xs font-medium">
                        <span class="bg-white/90 px-3 py-1 rounded-full border border-slate-200 shadow-2xs">✍️ Sign here</span>
                    </div>
                    <div class="absolute bottom-3 left-4 right-4 border-b border-slate-300 pointer-events-none"></div>
                </div>

                <!-- Or Adopt Typed Calligraphic Signature -->
                <div class="pt-2 border-t border-slate-100">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-[11px] font-bold text-slate-700">Or Type Legal Name to Adopt Signature:</span>
                    </div>
                    <div class="flex gap-2">
                        <input type="text" id="typedSignInput" placeholder="Type full name..." value="<?php echo htmlspecialchars($contract['client_name']); ?>" class="flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                        <button type="button" onclick="adoptTypedSignature()" class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition-all shrink-0">
                            Adopt Script
                        </button>
                    </div>
                </div>

                <!-- Legal notice -->
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 text-[10px] text-slate-500 leading-relaxed font-sans">
                    By confirming this signature, I acknowledge and accept all terms, payment schedules, and hardware specifications outlined in Contract <strong><?php echo htmlspecialchars($contract['contract_number']); ?></strong>.
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="px-6 py-4 bg-slate-50 border-t border-slate-200/80 flex items-center justify-between">
                <button type="button" onclick="closeESignModal()" class="px-4 py-2 bg-white hover:bg-slate-100 text-slate-700 font-bold text-xs rounded-xl border border-slate-200 transition-colors">
                    Cancel
                </button>
                <button type="button" onclick="saveSignatureAndSubmit()" id="btnSaveSig" class="px-5 py-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-bold text-xs rounded-xl shadow-md transition-all flex items-center gap-2">
                    <svg class="w-4 h-4 text-emerald-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    <span>Adopt &amp; Save E-Signature</span>
                </button>
            </div>
        </div>
    </div>

    <script>
        let currentContractId = <?php echo (int)$contract['id']; ?>;
        let isDrawing = false;
        let signatureStrokes = [];
        let currentStroke = [];
        let canvas = null;
        let ctx = null;

        function initSignatureCanvas() {
            canvas = document.getElementById('signatureCanvas');
            if (!canvas) return;
            ctx = canvas.getContext('2d');

            // Handle HiDPI screens (Retina)
            const rect = canvas.getBoundingClientRect();
            const dpr = window.devicePixelRatio || 2;
            canvas.width = rect.width * dpr;
            canvas.height = rect.height * dpr;
            ctx.scale(dpr, dpr);

            ctx.lineWidth = 2.5;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#0f172a'; // Deep slate ink

            // Pointer/Touch/Mouse listeners
            canvas.addEventListener('mousedown', startStroke);
            canvas.addEventListener('mousemove', drawStroke);
            window.addEventListener('mouseup', endStroke);

            canvas.addEventListener('touchstart', (e) => {
                e.preventDefault();
                const touch = e.touches[0];
                startStroke(touch);
            }, { passive: false });

            canvas.addEventListener('touchmove', (e) => {
                e.preventDefault();
                const touch = e.touches[0];
                drawStroke(touch);
            }, { passive: false });

            window.addEventListener('touchend', endStroke);
        }

        function getCanvasPos(e) {
            const rect = canvas.getBoundingClientRect();
            return {
                x: (e.clientX || e.pageX) - rect.left,
                y: (e.clientY || e.pageY) - rect.top
            };
        }

        function startStroke(e) {
            isDrawing = true;
            const pos = getCanvasPos(e);
            currentStroke = [pos];
            ctx.beginPath();
            ctx.moveTo(pos.x, pos.y);
            const hint = document.getElementById('canvasEmptyHint');
            if (hint) hint.classList.add('hidden');
        }

        function drawStroke(e) {
            if (!isDrawing) return;
            const pos = getCanvasPos(e);
            currentStroke.push(pos);
            ctx.lineTo(pos.x, pos.y);
            ctx.stroke();
        }

        function endStroke() {
            if (!isDrawing) return;
            isDrawing = false;
            if (currentStroke.length > 0) {
                signatureStrokes.push(currentStroke);
                currentStroke = [];
            }
        }

        function redrawAllStrokes() {
            if (!canvas || !ctx) return;
            const rect = canvas.getBoundingClientRect();
            ctx.clearRect(0, 0, rect.width, rect.height);
            const hint = document.getElementById('canvasEmptyHint');

            if (signatureStrokes.length === 0) {
                if (hint) hint.classList.remove('hidden');
                return;
            }
            if (hint) hint.classList.add('hidden');

            signatureStrokes.forEach(stroke => {
                if (stroke.length === 0) return;
                ctx.beginPath();
                ctx.moveTo(stroke[0].x, stroke[0].y);
                for (let i = 1; i < stroke.length; i++) {
                    ctx.lineTo(stroke[i].x, stroke[i].y);
                }
                ctx.stroke();
            });
        }

        function clearSignaturePad() {
            signatureStrokes = [];
            currentStroke = [];
            redrawAllStrokes();
        }

        function undoSignatureStroke() {
            if (signatureStrokes.length > 0) {
                signatureStrokes.pop();
                redrawAllStrokes();
            }
        }

        function adoptTypedSignature() {
            const name = (document.getElementById('typedSignInput')?.value || '').trim();
            if (!name) return;
            if (!canvas || !ctx) return;

            const rect = canvas.getBoundingClientRect();
            ctx.clearRect(0, 0, rect.width, rect.height);
            signatureStrokes = [[]]; // mark non-empty

            const hint = document.getElementById('canvasEmptyHint');
            if (hint) hint.classList.add('hidden');

            ctx.save();
            ctx.font = 'italic 34px "Brush Script MT", "Caveat", "Segoe Script", cursive';
            ctx.fillStyle = '#0f172a';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(name, rect.width / 2, rect.height / 2);
            ctx.restore();
        }

        function openESignModal(contractId, clientName) {
            currentContractId = contractId;
            const nameEl = document.getElementById('eSignSignerName');
            const typedInput = document.getElementById('typedSignInput');
            if (nameEl && clientName) nameEl.textContent = clientName;
            if (typedInput && clientName) typedInput.value = clientName;

            const modal = document.getElementById('eSignModal');
            const card = document.getElementById('eSignCard');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            setTimeout(() => card.classList.remove('scale-95'), 10);

            setTimeout(() => {
                initSignatureCanvas();
                clearSignaturePad();
            }, 60);
        }

        function closeESignModal() {
            const modal = document.getElementById('eSignModal');
            const card = document.getElementById('eSignCard');
            card.classList.add('scale-95');
            setTimeout(() => {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }, 180);
        }

        function getTrimmedCanvas(sourceCanvas) {
            const sCtx = sourceCanvas.getContext('2d');
            const width = sourceCanvas.width;
            const height = sourceCanvas.height;
            const imgData = sCtx.getImageData(0, 0, width, height);
            const data = imgData.data;

            let minX = width, minY = height, maxX = 0, maxY = 0;
            let found = false;

            for (let y = 0; y < height; y++) {
                for (let x = 0; x < width; x++) {
                    const alpha = data[(y * width + x) * 4 + 3];
                    if (alpha > 15) {
                        found = true;
                        if (x < minX) minX = x;
                        if (x > maxX) maxX = x;
                        if (y < minY) minY = y;
                        if (y > maxY) maxY = y;
                    }
                }
            }

            if (!found) return sourceCanvas;

            const pad = 12;
            minX = Math.max(0, minX - pad);
            minY = Math.max(0, minY - pad);
            maxX = Math.min(width, maxX + pad);
            maxY = Math.min(height, maxY + pad);

            const cropW = Math.max(20, maxX - minX);
            const cropH = Math.max(20, maxY - minY);

            const trimmedCanvas = document.createElement('canvas');
            trimmedCanvas.width = cropW;
            trimmedCanvas.height = cropH;
            const tCtx = trimmedCanvas.getContext('2d');
            tCtx.drawImage(sourceCanvas, minX, minY, cropW, cropH, 0, 0, cropW, cropH);
            return trimmedCanvas;
        }

        async function saveSignatureAndSubmit() {
            if (!canvas) return;
            if (signatureStrokes.length === 0) {
                alert('Please sign on the canvas or click "Adopt Script" before saving.');
                return;
            }

            const btn = document.getElementById('btnSaveSig');
            const origText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span>Saving...</span>';

            // Trim transparent padding to keep signature tightly framed on the baseline
            const trimmed = getTrimmedCanvas(canvas);
            const signatureData = trimmed.toDataURL('image/png');

            const formData = new FormData();
            formData.append('action', 'save_client_signature');
            formData.append('contract_id', currentContractId);
            formData.append('signature_data', signatureData);

            try {
                const res = await fetch('api/manage_contracts.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if (data.success) {
                    closeESignModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Error saving signature.');
                    btn.disabled = false;
                    btn.innerHTML = origText;
                }
            } catch(e) {
                console.error(e);
                alert('Network error while saving signature.');
                btn.disabled = false;
                btn.innerHTML = origText;
            }
        }

        async function clearSignature(contractId) {
            if (!confirm('Are you sure you want to remove the client electronic signature? Contract will revert to Draft.')) return;
            const formData = new FormData();
            formData.append('action', 'clear_client_signature');
            formData.append('contract_id', contractId);
            try {
                const res = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    window.location.reload();
                } else {
                    alert(data.message || 'Error clearing signature.');
                }
            } catch(e) {
                console.error(e);
                alert('Network error while clearing signature.');
            }
        }

        async function toggleSignature(contractId, state) {
            try {
                const formData = new FormData();
                formData.append('action', 'save_contract');
                formData.append('id', contractId);
                formData.append('include_installer_signature', state);

                const curRes = await fetch(`api/manage_contracts.php?action=get_contract&id=${contractId}`);
                const curData = await curRes.json();
                if (curData.success && curData.contract) {
                    const c = curData.contract;
                    for (const key in c) {
                        if (c[key] !== null && key !== 'include_installer_signature') {
                            formData.append(key, c[key]);
                        }
                    }
                    formData.set('include_installer_signature', state);
                    const updateRes = await fetch('api/manage_contracts.php', { method: 'POST', body: formData });
                    const resJson = await updateRes.json();
                    if (resJson.success) {
                        window.location.reload();
                    }
                }
            } catch(e) {
                console.error(e);
            }
        }

        // Mobile Print Viewport Scaler
        window.addEventListener('beforeprint', () => {
            let vp = document.querySelector('meta[name="viewport"]');
            if (vp) vp.setAttribute('content', 'width=794');
        });
        window.addEventListener('afterprint', () => {
            let vp = document.querySelector('meta[name="viewport"]');
            if (vp) vp.setAttribute('content', 'width=device-width, initial-scale=1.0');
        });
        // Auto-trim existing signatures on page render to eliminate dead vertical whitespace
        (function() {
            function autoTrimSig() {
                const img = document.getElementById('clientSigImg');
                if (!img || !img.src) return;

                function doCrop() {
                    try {
                        const tempCanvas = document.createElement('canvas');
                        tempCanvas.width = img.naturalWidth || img.width;
                        tempCanvas.height = img.naturalHeight || img.height;
                        if (!tempCanvas.width || !tempCanvas.height) return;
                        const tCtx = tempCanvas.getContext('2d');
                        tCtx.drawImage(img, 0, 0);

                        const trimmed = getTrimmedCanvas(tempCanvas);
                        if (trimmed && (trimmed.width < tempCanvas.width || trimmed.height < tempCanvas.height)) {
                            img.src = trimmed.toDataURL('image/png');
                        }
                    } catch(e) {}
                }

                if (img.complete && img.naturalWidth > 0) {
                    doCrop();
                } else {
                    img.addEventListener('load', doCrop);
                }
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', autoTrimSig);
            } else {
                autoTrimSig();
            }
        })();
    </script>
</body>
</html>

<?php
// admin/print_receipt.php
// Official Executive Acknowledgement Receipt Print & PDF Template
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

ensureSolarAcknowledgementReceiptsSchema($conn);

$id = (int)($_GET['id'] ?? 0);
$receiptNumber = trim($_GET['receipt_number'] ?? '');

$receipt = null;
if ($id > 0) {
    $stmt = $conn->prepare("SELECT * FROM solar_acknowledgement_receipts WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $receipt = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} elseif (!empty($receiptNumber)) {
    $stmt = $conn->prepare("SELECT * FROM solar_acknowledgement_receipts WHERE receipt_number = ? LIMIT 1");
    $stmt->bind_param("s", $receiptNumber);
    $stmt->execute();
    $receipt = $stmt->get_result()->fetch_assoc();
    $stmt->close();
} else {
    // Load latest receipt
    $lastRes = $conn->query("SELECT * FROM solar_acknowledgement_receipts ORDER BY id DESC LIMIT 1");
    if ($lastRes && $row = $lastRes->fetch_assoc()) {
        $receipt = $row;
    }
}

if (!$receipt) {
    die("No acknowledgement receipt found to display. Please create one first.");
}

// Format dates and numbers
$receiptDateFormatted = !empty($receipt['receipt_date']) ? date('F j, Y', strtotime($receipt['receipt_date'])) : date('F j, Y');
$formattedAmount = number_format((float)$receipt['amount'], 2);

// Digital Signature Asset
$sigPng = __DIR__ . '/../assets/images/signatures/john_david_madrid_signature.png';
$signatureSrc = '';
if (file_exists($sigPng)) {
    $signatureSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($sigPng));
}

// Watermark Logo
$logoPath = __DIR__ . '/../assets/logo.png';
$logoSrc = '../assets/logo.png';
if (file_exists($logoPath)) {
    $logoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
}

$showSignature = isset($_GET['signature']) ? (int)$_GET['signature'] === 1 : false;
$showWatermark = isset($_GET['watermark']) ? (int)$_GET['watermark'] === 1 : true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acknowledgment Receipt - <?php echo htmlspecialchars($receipt['receipt_number']); ?> (<?php echo htmlspecialchars($receipt['client_name']); ?>)</title>
    
    <!-- Google Fonts: Inter & Calibri-like fallback for authentic formal letters -->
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
            font-family: 'Calibri', 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            background-color: #525659;
            color: #0f172a;
            margin: 0;
            padding: 0;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Standard A4 dimensions in mm: 210 x 297 */
        .receipt-page {
            width: 210mm;
            min-height: 297mm;
            padding: 38mm 28mm 32mm 28mm;
            margin: 20px auto;
            background: #ffffff;
            position: relative;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.35);
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Faint Center Watermark */
        .watermark-container {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -46%);
            width: 480px;
            max-width: 82%;
            opacity: 0.16;
            pointer-events: none;
            z-index: 1;
            user-select: none;
        }

        .watermark-container img {
            width: 100%;
            height: auto;
            display: block;
        }

        .receipt-content {
            position: relative;
            z-index: 2;
        }

        /* Typography sizing matching the template */
        .receipt-title {
            font-size: 21px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-align: center;
            margin-bottom: 45px;
            color: #000000;
        }

        .receipt-meta {
            font-size: 13.5px;
            line-height: 1.6;
            color: #111827;
            margin-bottom: 35px;
        }

        .receipt-paragraph {
            font-size: 13.5px;
            line-height: 1.65;
            color: #111827;
            text-align: justify;
            margin-bottom: 30px;
        }

        .payment-details-box {
            font-size: 13.5px;
            line-height: 1.7;
            color: #111827;
            margin-bottom: 30px;
        }

        .payment-details-box ul {
            list-style-type: disc;
            padding-left: 24px;
            margin-top: 6px;
        }

        .signatory-block {
            margin-top: 55px;
            font-size: 13.5px;
            line-height: 1.45;
            color: #111827;
        }

        /* Print Override */
        @media print {
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .receipt-page {
                width: 210mm !important;
                height: 297mm !important;
                min-height: 297mm !important;
                padding: 38mm 28mm 32mm 28mm !important;
                margin: 0 !important;
                box-shadow: none !important;
                page-break-after: avoid;
                page-break-inside: avoid;
            }

            .no-print {
                display: none !important;
            }

            .watermark-container {
                opacity: 0.15 !important;
            }
        }
    </style>
</head>
<body class="antialiased">

    <!-- ============================================== -->
    <!-- 1. FLOATING CONTROL BAR (HIDDEN ON PRINT)      -->
    <!-- ============================================== -->
    <header class="no-print sticky top-0 z-50 bg-[#0b1329]/95 backdrop-blur-md border-b border-slate-700/80 px-4 py-3 shadow-xl">
        <div class="max-w-5xl mx-auto flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <a href="receipts.php" class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-bold transition-colors flex items-center gap-1.5 border border-slate-600">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
                    <span>Back to Receipts</span>
                </a>
                <div class="h-4 w-px bg-slate-700 hidden sm:block"></div>
                <div class="hidden sm:block">
                    <div class="text-xs font-black text-white flex items-center gap-2">
                        <span><?php echo htmlspecialchars($receipt['receipt_number']); ?></span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                            <?php echo htmlspecialchars($receipt['status']); ?>
                        </span>
                    </div>
                    <div class="text-[11px] text-slate-400"><?php echo htmlspecialchars($receipt['client_name']); ?> • ₱<?php echo $formattedAmount; ?></div>
                </div>
            </div>

            <!-- Toggles & Print Action -->
            <div class="flex items-center gap-2.5">
                <button type="button" onclick="toggleWatermark()" id="btnWatermark" class="px-2.5 py-1.5 rounded-lg text-xs font-bold transition-all border <?php echo $showWatermark ? 'bg-slate-800 text-slate-200 border-slate-600' : 'bg-transparent text-slate-500 border-slate-800'; ?>">
                    Watermark: <span id="wmStatus"><?php echo $showWatermark ? 'ON' : 'OFF'; ?></span>
                </button>
                <button type="button" onclick="toggleSignature()" id="btnSignature" class="px-2.5 py-1.5 rounded-lg text-xs font-bold transition-all border <?php echo $showSignature ? 'bg-slate-800 text-slate-200 border-slate-600' : 'bg-transparent text-slate-500 border-slate-800'; ?>">
                    Signature: <span id="sigStatus"><?php echo $showSignature ? 'ON' : 'OFF'; ?></span>
                </button>
                <button type="button" onclick="window.print()" class="px-4 py-2 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white text-xs font-black rounded-lg shadow-md transition-all flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                    <span>Print Receipt (A4)</span>
                </button>
            </div>
        </div>
    </header>

    <!-- ============================================== -->
    <!-- 2. OFFICIAL A4 ACKNOWLEDGEMENT RECEIPT PAGE    -->
    <!-- ============================================== -->
    <main>
        <article class="receipt-page" id="printableReceipt">

            <!-- Centered Faint Watermark Logo -->
            <div class="watermark-container" id="watermarkElement" style="<?php echo $showWatermark ? '' : 'display: none;'; ?>">
                <img src="<?php echo $logoSrc; ?>" alt="ANANEO Logo Watermark">
            </div>

            <!-- Receipt Document Content -->
            <div class="receipt-content">

                <!-- 1. Document Title -->
                <h1 class="receipt-title uppercase">ACKNOWLEDGMENT RECEIPT</h1>

                <!-- 2. Date and Receipt Number -->
                <div class="receipt-meta">
                    <div><span class="font-bold">Date:</span> <?php echo $receiptDateFormatted; ?></div>
                    <div><span class="font-bold">Receipt No.:</span> <?php echo htmlspecialchars($receipt['receipt_number']); ?></div>
                </div>

                <!-- 3. Primary Acknowledgment Statement -->
                <p class="receipt-paragraph">
                    I, <?php echo htmlspecialchars($receipt['issuer_name']); ?> hereby acknowledge receipt of the amount of <?php echo htmlspecialchars($receipt['amount_in_words']); ?> (PHP <?php echo $formattedAmount; ?>) from <?php echo htmlspecialchars($receipt['client_name']); ?> as a <?php echo htmlspecialchars($receipt['payment_type']); ?> for <?php echo htmlspecialchars($receipt['description']); ?>,
                </p>

                <!-- 4. Itemized Payment Details -->
                <div class="payment-details-box">
                    <div class="font-bold">Payment Details:</div>
                    <ul>
                        <li><span class="font-bold">Amount Received:</span> PHP <?php echo $formattedAmount; ?></li>
                        <li><span class="font-bold">Mode of Payment:</span> <?php echo htmlspecialchars($receipt['payment_mode']); ?><?php if (!empty($receipt['reference_number'])): ?> (Ref: <?php echo htmlspecialchars($receipt['reference_number']); ?>)<?php endif; ?><?php if (!empty($receipt['bank_name'])): ?> - <?php echo htmlspecialchars($receipt['bank_name']); ?><?php endif; ?></li>
                        <li><span class="font-bold">Description:</span> <?php echo htmlspecialchars($receipt['description']); ?></li>
                    </ul>
                </div>

                <!-- 5. Concluding Mutual Agreement Statement -->
                <p class="receipt-paragraph">
                    This payment is received as <?php echo htmlspecialchars($receipt['payment_type']); ?> for the <?php echo htmlspecialchars($receipt['description']); ?>, As agreed upon by both parties.
                </p>

                <!-- 6. Authorized Signatory Block -->
                <div class="signatory-block">
                    <!-- Optional Digital Signature Graphic -->
                    <div id="signatureElement" style="<?php echo ($showSignature && !empty($signatureSrc)) ? '' : 'display: none;'; ?>" class="mb-1">
                        <img src="<?php echo $signatureSrc; ?>" alt="Authorized Signature" class="h-14 object-contain">
                    </div>
                    <div class="font-bold"><?php echo htmlspecialchars($receipt['issuer_name']); ?></div>
                    <div><?php echo htmlspecialchars($receipt['issuer_phone']); ?></div>
                </div>

            </div>

        </article>
    </main>

    <script>
        let watermarkOn = <?php echo $showWatermark ? 'true' : 'false'; ?>;
        let signatureOn = <?php echo $showSignature ? 'true' : 'false'; ?>;

        function toggleWatermark() {
            watermarkOn = !watermarkOn;
            document.getElementById('watermarkElement').style.display = watermarkOn ? 'block' : 'none';
            document.getElementById('wmStatus').innerText = watermarkOn ? 'ON' : 'OFF';
            const btn = document.getElementById('btnWatermark');
            if (watermarkOn) {
                btn.className = "px-2.5 py-1.5 rounded-lg text-xs font-bold transition-all border bg-slate-800 text-slate-200 border-slate-600";
            } else {
                btn.className = "px-2.5 py-1.5 rounded-lg text-xs font-bold transition-all border bg-transparent text-slate-500 border-slate-800";
            }
        }

        function toggleSignature() {
            signatureOn = !signatureOn;
            const sigEl = document.getElementById('signatureElement');
            if (sigEl) sigEl.style.display = signatureOn ? 'block' : 'none';
            document.getElementById('sigStatus').innerText = signatureOn ? 'ON' : 'OFF';
            const btn = document.getElementById('btnSignature');
            if (signatureOn) {
                btn.className = "px-2.5 py-1.5 rounded-lg text-xs font-bold transition-all border bg-slate-800 text-slate-200 border-slate-600";
            } else {
                btn.className = "px-2.5 py-1.5 rounded-lg text-xs font-bold transition-all border bg-transparent text-slate-500 border-slate-800";
            }
        }

        // Auto print prompt if query param ?autoprint=1 is passed
        <?php if (isset($_GET['autoprint']) && $_GET['autoprint'] === '1'): ?>
        window.addEventListener('DOMContentLoaded', () => {
            setTimeout(() => window.print(), 400);
        });
        <?php endif; ?>
    </script>
</body>
</html>


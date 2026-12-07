<?php
// admin/calculator.php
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
ensureSolarUtilityRatesSchema($conn);

// Fetch dynamic utility provider tariffs
$utilRatesRes = $conn->query("SELECT * FROM solar_utility_rates WHERE status = 'Active' ORDER BY is_default DESC, provider_name ASC");
$utilityRatesList = [];
$defaultCalcRate = 14.81;
if ($utilRatesRes) {
    while ($ur = $utilRatesRes->fetch_assoc()) {
        $utilityRatesList[] = $ur;
        if ((int)$ur['is_default'] === 1) {
            $defaultCalcRate = (float)$ur['total_rate_kwh'];
        }
    }
}
$pageTitle = 'Solar Sizing & ROI - Ananeo Hub';

require_once 'includes/header.php';
?>

<div class="space-y-6">
    <!-- 1. Header & Navigation -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-1">
        <div class="space-y-1">
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" /></svg>
                    Dashboard
                </a>
                <span class="text-slate-300">/</span>
                <a href="quotations.php" class="hover:text-slate-600 transition-colors">Solar Quotations</a>
                <span class="text-slate-300">/</span>
                <span class="text-slate-900 font-bold uppercase tracking-wider text-[11px]">System Sizing &amp; ROI</span>
            </div>
            
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">System Sizing &amp; ROI Calculator</h1>
                <span class="craft-badge-blue text-[11px] font-mono font-bold">Standard Sizing Model</span>
            </div>
            
            <p class="text-slate-500 text-xs sm:text-sm max-w-3xl font-normal leading-relaxed text-pretty">
                Estimate recommended system capacity, equipment, payback period, and monthly savings based on client electric consumption.
            </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0 self-start lg:self-center">
            <a href="quotations.php" class="inline-flex items-center gap-2 px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold rounded-xl transition-all border border-slate-200 shadow-xs btn-press">
                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
                <span>Quotations</span>
            </a>
            <button type="button" onclick="launchQuotationFromCalculator()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-[#0091ea] to-[#00c853] hover:from-blue-600 hover:to-emerald-600 text-white text-xs font-bold rounded-xl shadow-md hover:shadow-lg transition-all btn-press">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" /></svg>
                <span>+ Create Quotation</span>
            </button>
        </div>
    </div>

    <!-- 2. Dual-Column Interactive Calculator Engine -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        
        <!-- Left Column: Input Parameters & Sizer Console -->
        <div class="lg:col-span-5 space-y-5">
            <div class="layer-surface p-5 rounded-2xl border border-slate-200/90 shadow-soft-sm space-y-5">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div class="flex items-center gap-2">
                        <span class="w-7 h-7 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center font-bold text-xs">⚡</span>
                        <h2 class="text-sm font-black text-slate-900 uppercase tracking-wide">Monthly Consumption &amp; Sizing</h2>
                    </div>
                    <span class="text-[10px] font-mono font-bold text-slate-400 uppercase">Input Parameters</span>
                </div>

                <!-- Mode Switcher: Bill (₱) vs Monthly kWh -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-2">Calculation Basis</label>
                    <div class="grid grid-cols-2 gap-2 p-1 bg-slate-100 rounded-xl">
                        <button type="button" id="calcModeBillBtn" onclick="setStandaloneCalcMode('bill')" class="py-2 px-3 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs flex items-center justify-center gap-1.5">
                            <span>₱</span> Monthly Electric Bill
                        </button>
                        <button type="button" id="calcModeKwhBtn" onclick="setStandaloneCalcMode('kwh')" class="py-2 px-3 rounded-lg text-xs font-bold transition-all text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1.5">
                            <span>⚡</span> Monthly kWh Usage
                        </button>
                    </div>
                </div>

                <!-- Input Amount & Range Slider -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <label id="calcLabelPrimary" class="text-xs font-bold text-slate-700">Monthly Electric Bill</label>
                        <span id="calcEquivalentText" class="text-xs font-mono font-bold text-[#0091ea]">≈ 338 kWh / mo</span>
                    </div>
                    <div class="relative">
                        <span id="calcPrefix" class="absolute left-3.5 top-2.5 text-sm font-black font-mono text-slate-400">₱</span>
                        <input type="number" id="calcMainInput" value="5000" min="0" step="any" inputmode="numeric" oninput="syncMainInput(this.value)" class="no-spinner w-full pl-8 pr-16 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-base font-black font-mono text-slate-900 outline-none focus:ring-2 focus:ring-[#0091ea] focus:border-[#0091ea] [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                        <span id="calcSuffix" class="absolute right-3.5 top-3 text-xs font-bold font-mono text-slate-400">PHP</span>
                    </div>
                    <input type="range" id="calcSlider" min="2000" max="80000" step="500" value="5000" oninput="syncSliderInput(this.value)" class="w-full accent-[#0091ea] cursor-pointer">
                    <div class="flex justify-between text-[10px] font-mono text-slate-400">
                        <span id="sliderMinLabel">₱2,000</span>
                        <span>Select Monthly Bill</span>
                        <span id="sliderMaxLabel">₱80,000+</span>
                    </div>
                </div>

                <!-- Utility Tariff Selection -->
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-bold text-slate-700">Utility Provider &amp; Tariff</label>
                        <a href="utility_rates.php" class="text-[10px] font-bold text-[#0091ea] hover:text-blue-700 hover:underline flex items-center gap-1 transition-colors">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span>Manage Rates</span>
                        </a>
                    </div>
                    <select id="calcUtilitySelect" onchange="runStandaloneCalc()" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]">
                        <?php if (!empty($utilityRatesList)): ?>
                            <?php foreach ($utilityRatesList as $ur): ?>
                                <?php $isDef = ((int)$ur['is_default'] === 1); ?>
                                <option value="<?php echo number_format((float)$ur['total_rate_kwh'], 2, '.', ''); ?>" 
                                        data-name="<?php echo htmlspecialchars($ur['provider_name']); ?>"
                                        data-export="<?php echo (float)$ur['export_rate_kwh']; ?>"
                                        <?php echo $isDef ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($ur['provider_name']); ?> — ₱<?php echo number_format((float)$ur['total_rate_kwh'], 2); ?> / kWh<?php echo $isDef ? ' (Default)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="14.81" selected>NEECO II - Area 1 (Nueva Ecija) — ₱14.81 / kWh (Default)</option>
                            <option value="14.78">Meralco — ₱14.78 / kWh</option>
                            <option value="13.50">CEPALCO / CEC — ₱13.50 / kWh</option>
                            <option value="14.90">VECO (Visayan Electric) — ₱14.90 / kWh</option>
                            <option value="12.00">Standard Grid — ₱12.00 / kWh</option>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- System Topology Radio Group -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">System Type</label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-blue-500 bg-blue-50/50 cursor-pointer">
                            <input type="radio" name="calcTopology" value="Grid-Tied" checked onchange="runStandaloneCalc()" class="accent-[#0091ea]">
                            <div>
                                <span class="text-xs font-black text-blue-900 block">Grid-Tied (No Battery)</span>
                                <span class="text-[10px] text-blue-700">Grid-Connected • Daytime Offset</span>
                            </div>
                        </label>
                        <label class="flex items-center gap-2 p-2.5 rounded-xl border border-slate-200 hover:border-slate-300 bg-white cursor-pointer">
                            <input type="radio" name="calcTopology" value="Hybrid Energy Storage" onchange="runStandaloneCalc()" class="accent-[#00c853]">
                            <div>
                                <span class="text-xs font-black text-slate-800 block">Hybrid Storage</span>
                                <span class="text-[10px] text-slate-500">Battery Backup • Continuous Power</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Mathematical Constants Verified Badge -->
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 text-[11px] text-slate-600 space-y-1 font-mono">
                    <div class="font-bold text-slate-800 flex items-center gap-1.5 text-xs">
                        <span>Calculation Assumptions</span>
                    </div>
                    <div class="grid grid-cols-2 gap-1 text-[10.5px]">
                        <div>• Peak Sun Hours: <strong>4.6 PSH</strong></div>
                        <div>• Performance Ratio: <strong>80%</strong></div>
                        <div>• Yield Multiplier: <strong>95%</strong></div>
                        <div>• Daily Factor: <strong>3.0 – 4.8 kWh/kWp</strong></div>
                    </div>
                </div>
            </div>

            <!-- Quick Sizing Presets Palette -->
            <div class="layer-surface p-4 rounded-2xl border border-slate-200/90 space-y-2.5">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Standard System Presets:</span>
                <div class="grid grid-cols-3 gap-2 text-xs">
                    <button type="button" onclick="setPresetBill(3500)" class="p-2 rounded-xl bg-slate-50 hover:bg-blue-50 border border-slate-200 text-left transition-all btn-press">
                        <span class="text-[10px] text-slate-400 font-mono block">₱3,500/mo</span>
                        <strong class="text-xs text-slate-800 font-mono block">2.5 kWp</strong>
                    </button>
                    <button type="button" onclick="setPresetBill(5000)" class="p-2 rounded-xl bg-blue-50/70 hover:bg-blue-50 border border-blue-200 text-left transition-all btn-press">
                        <span class="text-[10px] text-blue-600 font-mono block">₱5,000/mo</span>
                        <strong class="text-xs text-blue-900 font-mono block">3.5 kWp</strong>
                    </button>
                    <button type="button" onclick="setPresetBill(7000)" class="p-2 rounded-xl bg-slate-50 hover:bg-blue-50 border border-slate-200 text-left transition-all btn-press">
                        <span class="text-[10px] text-slate-400 font-mono block">₱7,000/mo</span>
                        <strong class="text-xs text-slate-800 font-mono block">5.0 kWp</strong>
                    </button>
                    <button type="button" onclick="setPresetBill(9000)" class="p-2 rounded-xl bg-slate-50 hover:bg-blue-50 border border-slate-200 text-left transition-all btn-press">
                        <span class="text-[10px] text-slate-400 font-mono block">₱9,000/mo</span>
                        <strong class="text-xs text-slate-800 font-mono block">6.0 kWp</strong>
                    </button>
                    <button type="button" onclick="setPresetBill(15000)" class="p-2 rounded-xl bg-slate-50 hover:bg-blue-50 border border-slate-200 text-left transition-all btn-press">
                        <span class="text-[10px] text-slate-400 font-mono block">₱15,000/mo</span>
                        <strong class="text-xs text-slate-800 font-mono block">10.0 kWp</strong>
                    </button>
                    <button type="button" onclick="setPresetBill(23000)" class="p-2 rounded-xl bg-slate-50 hover:bg-blue-50 border border-slate-200 text-left transition-all btn-press">
                        <span class="text-[10px] text-slate-400 font-mono block">₱23,000/mo</span>
                        <strong class="text-xs text-slate-800 font-mono block">15.0 kWp</strong>
                    </button>
                </div>
            </div>
        </div>

        <!-- Right Column: Sizing Results, Financial ROI & Launch Proposal -->
        <div class="lg:col-span-7 space-y-5">
            
            <!-- Hero Sizing & Investment Summary Card -->
            <div class="layer-surface rounded-2xl overflow-hidden border border-slate-200/90 shadow-soft-sm bg-gradient-to-br from-slate-900 via-slate-800 to-slate-900 text-white p-6 space-y-6">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-700/80">
                    <div>
                        <span class="text-[10px] font-mono uppercase tracking-widest text-slate-400 font-bold block">Recommended System</span>
                        <h3 class="text-xl sm:text-2xl font-black text-white tracking-tight flex items-center gap-2">
                            <span id="heroPvSize">3.5 kWp</span>
                            <span id="heroTopologyBadge" class="text-xs font-mono font-bold px-2 py-0.5 rounded-lg bg-blue-500/20 text-blue-300 border border-blue-500/30">Grid-Tied</span>
                        </h3>
                    </div>
                    <div class="text-right">
                        <span class="text-[10px] font-mono text-slate-400 uppercase tracking-wider block">Estimated Total Cost</span>
                        <span id="heroSystemCost" class="text-2xl sm:text-3xl font-black font-mono text-amber-400">₱124,000</span>
                    </div>
                </div>

                <!-- Financial & Generation Estimates -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="bg-white/5 border border-white/10 p-3 rounded-xl">
                        <span class="text-[10px] font-mono text-slate-400 uppercase block">Daily Generation</span>
                        <div id="statDailyHarvest" class="text-sm sm:text-base font-black font-mono text-amber-300 mt-0.5">11 - 17 kWh</div>
                        <span class="text-[9px] text-slate-400">est. output per day</span>
                    </div>
                    <div class="bg-white/5 border border-white/10 p-3 rounded-xl">
                        <span class="text-[10px] font-mono text-slate-400 uppercase block">Monthly Savings</span>
                        <div id="statMonthlySavings" class="text-sm sm:text-base font-black font-mono text-emerald-400 mt-0.5">₱5,512</div>
                        <span class="text-[9px] text-slate-400">est. bill reduction</span>
                    </div>
                    <div class="bg-white/5 border border-white/10 p-3 rounded-xl">
                        <span class="text-[10px] font-mono text-slate-400 uppercase block">Annual Savings</span>
                        <div id="statAnnualSavings" class="text-sm sm:text-base font-black font-mono text-emerald-400 mt-0.5">₱66,144</div>
                        <span class="text-[9px] text-slate-400">est. annual savings</span>
                    </div>
                    <div class="bg-white/5 border border-white/10 p-3 rounded-xl">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] font-mono text-slate-400 uppercase block">Payback Period</span>
                            <span id="statPaybackBadge" class="text-[9px] px-1 py-0.2 rounded bg-emerald-500/20 text-emerald-300 font-bold font-mono">Fast</span>
                        </div>
                        <div id="statPayback" class="text-sm sm:text-base font-black font-mono text-[#0091ea] mt-0.5">1.9 Years</div>
                        <span class="text-[9px] text-slate-400">est. break-even</span>
                    </div>
                </div>

                <!-- Hardware Allocation Breakdown -->
                <div class="bg-white/5 border border-white/10 p-4 rounded-xl space-y-2">
                    <span class="text-[10px] font-mono font-bold text-slate-300 uppercase tracking-wider block">Equipment Allocation:</span>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-lg bg-blue-500/20 text-blue-400 flex items-center justify-center font-bold text-xs shrink-0">☀️</span>
                            <div>
                                <span class="font-bold text-white block" id="hwPanels">6x Seraphim 620Wp</span>
                                <span class="text-[10px] text-slate-400">Bi-facial Mono-PERC</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-lg bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold text-xs shrink-0">🔌</span>
                            <div>
                                <span class="font-bold text-white block" id="hwInverter">Growatt MIN 3000 TL-X</span>
                                <span class="text-[10px] text-slate-400">Grid-Tied String Inverter</span>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-lg bg-purple-500/20 text-purple-400 flex items-center justify-center font-bold text-xs shrink-0">🔋</span>
                            <div>
                                <span class="font-bold text-white block" id="hwBattery">None (Grid-Tied)</span>
                                <span class="text-[10px] text-slate-400">Grid-Connected</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 20-Year Lifetime & Downpayment Row -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-700/80 text-xs">
                    <div>
                        <span class="text-[10px] text-slate-400 uppercase font-mono block">50% Downpayment:</span>
                        <strong id="statDownpayment" class="text-sm font-black font-mono text-white">₱62,000</strong>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-400 uppercase font-mono block">20-Year Savings:</span>
                        <strong id="stat20YearSavings" class="text-sm font-black font-mono text-emerald-400">₱1,198,880</strong>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-400 uppercase font-mono block">20-Year ROI:</span>
                        <strong id="statRoiPercent" class="text-sm font-black font-mono text-[#0091ea]">967%</strong>
                    </div>
                </div>

                <!-- Primary CTA Button: Transfer to Official Quotation -->
                <button type="button" onclick="launchQuotationFromCalculator()" class="w-full py-3 px-4 bg-gradient-to-r from-[#0091ea] to-[#00c853] hover:from-blue-600 hover:to-emerald-600 text-white font-black text-sm rounded-xl transition-all shadow-lg flex items-center justify-center gap-2 btn-press">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Create Quotation with this System</span>
                </button>
            </div>

            <!-- Environmental Sustainability Impact Matrix -->
            <div class="layer-surface p-5 rounded-2xl border border-slate-200/90 shadow-soft-sm space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="text-base">🍃</span>
                        <h4 class="text-xs font-black text-slate-900 uppercase tracking-wider">Environmental Impact</h4>
                    </div>
                    <span class="text-[10px] font-mono text-slate-400">Estimated Annual Offsets</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="p-3 bg-emerald-50/70 border border-emerald-200/80 rounded-xl">
                        <span class="text-[10px] font-bold text-emerald-800 uppercase block">CO2 Avoided</span>
                        <div id="statCo2" class="text-base font-black font-mono text-emerald-900 mt-0.5">3.3t / year</div>
                        <span class="text-[10px] text-emerald-700">0.71 kg CO2/kWh</span>
                    </div>
                    <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl">
                        <span class="text-[10px] font-bold text-slate-700 uppercase block">Coal Saved (20 yrs)</span>
                        <div id="statCoal" class="text-base font-black font-mono text-slate-900 mt-0.5">37.6 tons</div>
                        <span class="text-[10px] text-slate-500">0.40 kg coal/kWh</span>
                    </div>
                    <div class="p-3 bg-teal-50/70 border border-teal-200/80 rounded-xl">
                        <span class="text-[10px] font-bold text-teal-800 uppercase block">Equivalent Trees</span>
                        <div id="statTrees" class="text-base font-black font-mono text-teal-900 mt-0.5">153 trees / yr</div>
                        <span class="text-[10px] text-teal-700">21.8 kg CO2/tree/yr</span>
                    </div>
                </div>
            </div>

            <!-- Quick Copy Summary & Share Tools -->
            <div class="flex flex-wrap items-center justify-between gap-3 p-4 layer-surface rounded-2xl border border-slate-200/90 text-xs">
                <span class="text-slate-600 font-medium">Share or print this solar sizing estimate.</span>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="copyCalculationSummary()" class="px-3.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition-all border border-slate-200 flex items-center gap-1.5 btn-press">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                        <span>Copy Summary</span>
                    </button>
                    <button type="button" onclick="window.print()" class="px-3.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition-all border border-slate-200 flex items-center gap-1.5 btn-press">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Print Page</span>
                    </button>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
    let standaloneMode = 'bill'; // 'bill' or 'kwh'
    let currentCalcResult = {};

    function setStandaloneCalcMode(mode) {
        standaloneMode = mode;
        const bBtn = document.getElementById('calcModeBillBtn');
        const kBtn = document.getElementById('calcModeKwhBtn');
        const label = document.getElementById('calcLabelPrimary');
        const prefix = document.getElementById('calcPrefix');
        const suffix = document.getElementById('calcSuffix');
        const input = document.getElementById('calcMainInput');
        const slider = document.getElementById('calcSlider');
        const minL = document.getElementById('sliderMinLabel');
        const maxL = document.getElementById('sliderMaxLabel');
        const rate = parseFloat(document.getElementById('calcUtilitySelect')?.value || 14.81);

        if (mode === 'bill') {
            bBtn.className = 'py-2 px-3 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs flex items-center justify-center gap-1.5';
            kBtn.className = 'py-2 px-3 rounded-lg text-xs font-bold transition-all text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1.5';
            label.textContent = 'Monthly Electric Bill';
            prefix.textContent = '₱';
            suffix.textContent = 'PHP';
            slider.min = '2000';
            slider.max = '80000';
            slider.step = '500';
            minL.textContent = '₱2,000';
            maxL.textContent = '₱80,000+';

            const curVal = parseFloat(input.value || 338);
            const newBill = Math.round(curVal * rate);
            input.value = newBill;
            slider.value = newBill;
        } else {
            kBtn.className = 'py-2 px-3 rounded-lg text-xs font-bold transition-all bg-white text-slate-900 shadow-xs flex items-center justify-center gap-1.5';
            bBtn.className = 'py-2 px-3 rounded-lg text-xs font-bold transition-all text-slate-600 hover:text-slate-900 flex items-center justify-center gap-1.5';
            label.textContent = 'Monthly Electricity Usage';
            prefix.textContent = '⚡';
            suffix.textContent = 'kWh';
            slider.min = '150';
            slider.max = '5500';
            slider.step = '50';
            minL.textContent = '150 kWh';
            maxL.textContent = '5,500 kWh';

            const curVal = parseFloat(input.value || 5000);
            const newKwh = Math.round(curVal / rate);
            input.value = newKwh;
            slider.value = newKwh;
        }
        runStandaloneCalc();
    }

    function syncMainInput(val) {
        const slider = document.getElementById('calcSlider');
        if (slider && document.activeElement !== slider) {
            slider.value = val;
        }
        runStandaloneCalc();
    }

    function syncSliderInput(val) {
        const input = document.getElementById('calcMainInput');
        if (input) input.value = val;
        runStandaloneCalc();
    }

    function setPresetBill(amount) {
        if (standaloneMode !== 'bill') {
            setStandaloneCalcMode('bill');
        }
        const input = document.getElementById('calcMainInput');
        const slider = document.getElementById('calcSlider');
        if (input) input.value = amount;
        if (slider) slider.value = amount;
        runStandaloneCalc();
    }

    function runStandaloneCalc() {
        const inputVal = parseFloat(document.getElementById('calcMainInput')?.value || 5000);
        const rate = parseFloat(document.getElementById('calcUtilitySelect')?.value || 14.81);
        const topology = document.querySelector('input[name="calcTopology"]:checked')?.value || 'Grid-Tied';
        const isGridTied = (topology === 'Grid-Tied');

        let monthlyBill = 0;
        let monthlyKwh = 0;

        if (standaloneMode === 'bill') {
            monthlyBill = Math.max(100, inputVal);
            monthlyKwh = Math.round(monthlyBill / rate);
        } else {
            monthlyKwh = Math.max(10, inputVal);
            monthlyBill = Math.round(monthlyKwh * rate);
        }

        // PV Sizing Formula from ananeo.com.ph:
        // ceil(((monthlyKwh / 30) / (4.6 * 0.8)) / 0.5) * 0.5
        let pvKw = Math.ceil(((monthlyKwh / 30) / (4.6 * 0.8)) / 0.5) * 0.5;
        if (pvKw < 1.0) pvKw = 1.0;

        // Annual Production (kWh)
        const annualOutput = pvKw * 4.6 * 365 * 0.80; // = pvKw * 1343.2
        const annualSavings = Math.round(annualOutput * rate * 0.95);
        const monthlySavings = Math.round(annualSavings / 12);

        // Target Payback & System Cost
        const clampedKw = Math.max(1.0, Math.min(72.5, pvKw));
        const targetPaybackMonths = 35 - ((clampedKw - 1.0) / (72.5 - 1.0)) * (35 - 24);
        const targetTotalCost = annualSavings * (targetPaybackMonths / 12);
        
        let systemCost = 0;
        let paybackYears = 0;

        if (isGridTied) {
            // Grid-tied share is 65% of turnkey total (no battery)
            systemCost = Math.round((targetTotalCost * 0.65) / 1000) * 1000;
            paybackYears = annualSavings > 0 ? (systemCost / annualSavings) : 0;
        } else {
            // Hybrid storage setup with LiFePO4 battery
            systemCost = Math.round(targetTotalCost / 1000) * 1000;
            paybackYears = annualSavings > 0 ? (systemCost / annualSavings) : 0;
        }

        const downpayment = Math.round(systemCost * 0.5);
        const minDaily = Math.round(pvKw * 3.0);
        const maxDaily = Math.round(pvKw * 4.8);

        const co2Tons = (annualOutput * 0.71) / 1000;
        const coalTons = (annualOutput * 20 * 0.40) / 1000;
        const trees = Math.round((annualOutput * 0.71) / 21.8);

        const total20YSavings = (annualSavings * 20) - systemCost;
        const roiPercent = systemCost > 0 ? Math.round(((annualSavings * 20) / systemCost) * 100) : 0;

        // Inverter and panel estimation
        const panelCount = Math.ceil((pvKw * 1000) / 620);
        let inverterModel = 'Growatt MIN 5000 TL-X';
        if (pvKw <= 2.5) inverterModel = 'Growatt MIN 2500 TL-X';
        else if (pvKw <= 4.0) inverterModel = 'Growatt MIN 3000 TL-X';
        else if (pvKw <= 5.5) inverterModel = 'Growatt MIN 5000 TL-X';
        else if (pvKw <= 7.0) inverterModel = 'Growatt MIN 6000 TL-X';
        else if (pvKw <= 11.0) inverterModel = 'Growatt MOD 10KTL3-X (3-Phase)';
        else inverterModel = 'Growatt MID 15KTL3-X (3-Phase)';

        let batteryModel = 'None (Grid-Tied)';
        if (!isGridTied) {
            if (pvKw <= 4.0) batteryModel = 'Centrener 25.6V 200Ah LiFePO4';
            else if (pvKw <= 9.0) batteryModel = 'Centrener 51.2V 300Ah LiFePO4';
            else batteryModel = 'Centrener 51.2V 324Ah (Dual Rack)';
        }

        // Store result for sharing / CTA
        currentCalcResult = {
            pvKw,
            systemCost,
            downpayment,
            annualSavings,
            monthlySavings,
            paybackYears,
            monthlyBill,
            monthlyKwh,
            rate,
            topology,
            minDaily,
            maxDaily,
            panelCount,
            inverterModel,
            batteryModel,
            co2Tons,
            coalTons,
            trees,
            total20YSavings,
            roiPercent
        };

        // Update UI
        const eqText = document.getElementById('calcEquivalentText');
        if (eqText) {
            if (standaloneMode === 'bill') {
                eqText.textContent = `≈ ${monthlyKwh.toLocaleString()} kWh / mo`;
            } else {
                eqText.textContent = `≈ ₱${monthlyBill.toLocaleString()} / mo`;
            }
        }

        document.getElementById('heroPvSize').textContent = `${pvKw.toFixed(1)} kWp`;
        document.getElementById('heroTopologyBadge').textContent = topology;
        document.getElementById('heroTopologyBadge').className = isGridTied 
            ? 'text-xs font-mono font-bold px-2 py-0.5 rounded-lg bg-blue-500/20 text-blue-300 border border-blue-500/30'
            : 'text-xs font-mono font-bold px-2 py-0.5 rounded-lg bg-emerald-500/20 text-emerald-300 border border-emerald-500/30';

        document.getElementById('heroSystemCost').textContent = `₱${systemCost.toLocaleString()}`;
        document.getElementById('statDailyHarvest').textContent = `${minDaily} - ${maxDaily} kWh`;
        document.getElementById('statMonthlySavings').textContent = `₱${monthlySavings.toLocaleString()}`;
        document.getElementById('statAnnualSavings').textContent = `₱${annualSavings.toLocaleString()}`;
        document.getElementById('statPayback').textContent = `${paybackYears.toFixed(1)} Years`;
        const pBadge = document.getElementById('statPaybackBadge');
        if (pBadge) {
            if (paybackYears <= 2.0) {
                pBadge.textContent = 'A+ Fast';
                pBadge.className = 'text-[9px] px-1 py-0.2 rounded bg-emerald-500/20 text-emerald-300 font-bold font-mono';
            } else if (paybackYears <= 3.5) {
                pBadge.textContent = 'High Yield';
                pBadge.className = 'text-[9px] px-1 py-0.2 rounded bg-blue-500/20 text-blue-300 font-bold font-mono';
            } else {
                pBadge.textContent = 'Steady';
                pBadge.className = 'text-[9px] px-1 py-0.2 rounded bg-white/10 text-slate-300 font-bold font-mono';
            }
        }

        document.getElementById('hwPanels').textContent = `${panelCount}x Seraphim 620Wp`;
        document.getElementById('hwInverter').textContent = inverterModel;
        document.getElementById('hwBattery').textContent = batteryModel;

        document.getElementById('statDownpayment').textContent = `₱${downpayment.toLocaleString()}`;
        document.getElementById('stat20YearSavings').textContent = `₱${Math.max(0, total20YSavings).toLocaleString()}`;
        document.getElementById('statRoiPercent').textContent = `${roiPercent}%`;

        document.getElementById('statCo2').textContent = `${co2Tons.toFixed(1)}t / year`;
        document.getElementById('statCoal').textContent = `${coalTons.toFixed(1)} tons`;
        document.getElementById('statTrees').textContent = `${trees.toLocaleString()} trees / yr`;
    }

    function launchQuotationFromCalculator() {
        if (!currentCalcResult.pvKw) runStandaloneCalc();
        const r = currentCalcResult;
        const url = `quotations.php?create=1&kwp=${r.pvKw}&cost=${r.systemCost}&bill=${r.monthlyBill}&utility=${r.rate}&type=${encodeURIComponent(r.topology)}`;
        window.location.href = url;
    }

    function copyCalculationSummary() {
        if (!currentCalcResult.pvKw) runStandaloneCalc();
        const r = currentCalcResult;
        const text = `ANANEO SOLAR SIZING ESTIMATE
System Size: ${r.pvKw.toFixed(1)} kWp (${r.topology})
Equipment: ${r.panelCount}x Seraphim 620Wp Solar Panels + ${r.inverterModel}${r.batteryModel !== 'None (Grid-Tied)' ? ' + ' + r.batteryModel : ''}
Estimated Cost: ₱${r.systemCost.toLocaleString()} (50% Downpayment: ₱${r.downpayment.toLocaleString()})
Daily Generation: ${r.minDaily} - ${r.maxDaily} kWh/day
Estimated Monthly Savings: ₱${r.monthlySavings.toLocaleString()} / month
Estimated Annual Savings: ₱${r.annualSavings.toLocaleString()} / year
Payback Period: ${r.paybackYears.toFixed(1)} years
CO2 Avoided: ${r.co2Tons.toFixed(1)} tons / year`;

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(() => {
                Toast.fire({ icon: 'success', title: 'Solar sizing estimate copied to clipboard.' });
            }).catch(() => fallbackCopy(text));
        } else {
            fallbackCopy(text);
        }
    }

    function fallbackCopy(text) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        Toast.fire({ icon: 'success', title: 'Solar sizing estimate copied to clipboard.' });
    }

    document.addEventListener('DOMContentLoaded', function() {
        runStandaloneCalc();
    });
</script>

<?php require_once 'includes/footer.php'; ?>

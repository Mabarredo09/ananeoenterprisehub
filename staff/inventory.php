<?php
// staff/inventory.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$pageTitle = 'Hardware & Materials Stock Lookup';
$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Staff';

// Fetch Inventory Catalog with Category Join
$invQuery = "
    SELECT i.*, COALESCE(c.name, 'General Hardware') AS category_name 
    FROM inventory i 
    LEFT JOIN categories c ON i.category_id = c.id 
    ORDER BY i.item_name ASC
";
$invRes = $conn->query($invQuery);
$inventory = [];
$totalSkus = 0;
$inStockCount = 0;
$lowStockCount = 0;
$outStockCount = 0;

if ($invRes) {
    while ($row = $invRes->fetch_assoc()) {
        $qty = (int)$row['quantity'];
        if ($qty > 10) $inStockCount++;
        elseif ($qty > 0) $lowStockCount++;
        else $outStockCount++;

        $inventory[] = $row;
    }
}
$totalSkus = count($inventory);

// Fetch Categories for Filter Dropdown
$catRes = $conn->query("SELECT * FROM categories ORDER BY name ASC");
$categories = [];
if ($catRes) {
    while ($c = $catRes->fetch_assoc()) $categories[] = $c;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="space-y-6">

    <!-- ============================================== -->
    <!-- 1. HEADER & ACTION TOOLBAR                     -->
    <!-- ============================================== -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs font-bold text-slate-400 mb-1">
                <a href="dashboard.php" class="hover:text-slate-600 transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    Dashboard
                </a>
                <span>/</span>
                <span class="text-slate-600">Supply Chain</span>
                <span>/</span>
                <span class="text-purple-600 font-black uppercase tracking-wider">Materials & BOM Stock</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Hardware Stock & Parts Lookup</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-purple-50 text-purple-700 border border-purple-200">
                    <?php echo $totalSkus; ?> SKUs Available
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Verify warehouse availability of solar panels, hybrid inverters, batteries, cables, and mounting hardware before dispatching.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <a href="evidence.php" class="px-4 py-2 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black text-xs rounded-xl shadow-xs transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>Log Evidence</span>
            </a>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 2. STOCK HEALTH COUNTERS                       -->
    <!-- ============================================== -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Total Catalog Items</span>
            <span class="text-xl sm:text-2xl font-black text-slate-900 mt-0.5 block"><?php echo $totalSkus; ?></span>
            <span class="text-[10px] text-slate-500 font-medium">BOM & Hardware SKUs</span>
        </div>
        <div class="p-4 rounded-2xl bg-emerald-50/50 border border-emerald-200/60 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-700 block">Sufficient In Stock</span>
            <span class="text-xl sm:text-2xl font-black text-emerald-900 mt-0.5 block"><?php echo $inStockCount; ?></span>
            <span class="text-[10px] text-emerald-600 font-medium">&gt; 10 Units in Warehouse</span>
        </div>
        <div class="p-4 rounded-2xl bg-amber-50/50 border border-amber-200/60 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-amber-700 block">Low Stock Alert</span>
            <span class="text-xl sm:text-2xl font-black text-amber-900 mt-0.5 block"><?php echo $lowStockCount; ?></span>
            <span class="text-[10px] text-amber-600 font-medium">1 - 10 Units Remaining</span>
        </div>
        <div class="p-4 rounded-2xl bg-rose-50/50 border border-rose-200/60 shadow-xs">
            <span class="text-[10px] font-black uppercase tracking-wider text-rose-700 block">Out of Stock</span>
            <span class="text-xl sm:text-2xl font-black text-rose-900 mt-0.5 block"><?php echo $outStockCount; ?></span>
            <span class="text-[10px] text-rose-600 font-medium">Requires Restock</span>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 3. SEARCH & CATEGORY FILTER                    -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        
        <!-- Category Filter -->
        <div class="flex items-center gap-2">
            <label class="text-xs font-bold text-slate-600 shrink-0">Category:</label>
            <select id="invCategoryFilter" onchange="applyStaffInvFilters()" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-[#0091ea]/30">
                <option value="ALL">All Categories (<?php echo $totalSkus; ?>)</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat['name']); ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Search Input -->
        <div class="relative flex-1 md:max-w-md">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" id="invSearchInput" oninput="applyStaffInvFilters()" placeholder="Search item name, brand, or barcode..." class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 4. INVENTORY TABLE                             -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200/80 text-slate-500 font-extrabold uppercase tracking-wider text-[10px]">
                        <th class="py-3.5 px-4">Hardware Item / SKU</th>
                        <th class="py-3.5 px-4">Category</th>
                        <th class="py-3.5 px-4">Barcode / Serial</th>
                        <th class="py-3.5 px-4 text-center">Stock Level</th>
                        <th class="py-3.5 px-4 text-right">Unit Price</th>
                        <th class="py-3.5 px-4">Warehouse Shelf</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php if (empty($inventory)): ?>
                        <tr>
                            <td colspan="6" class="py-12 text-center text-slate-400 font-bold">
                                No hardware items currently in catalog.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($inventory as $item): 
                            $qty = (int)$item['quantity'];
                            $isOut = ($qty <= 0);
                            $isLow = ($qty > 0 && $qty <= 10);

                            $stockBadgeClass = $isOut 
                                ? 'bg-rose-50 text-rose-700 border-rose-200' 
                                : ($isLow ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200');

                            $searchData = strtolower($item['item_name'] . ' ' . ($item['barcode'] ?? '') . ' ' . ($item['category_name'] ?? '') . ' ' . ($item['shelf_location'] ?? ''));
                        ?>
                        <tr class="inv-row hover:bg-slate-50/80 transition-colors"
                            data-id="<?php echo $item['id']; ?>"
                            data-category="<?php echo htmlspecialchars($item['category_name']); ?>"
                            data-search="<?php echo htmlspecialchars($searchData); ?>">
                            <td class="py-3.5 px-4">
                                <div class="font-black text-slate-900 text-xs"><?php echo htmlspecialchars($item['item_name']); ?></div>
                                <span class="text-[10px] text-slate-400">ID #<?php echo $item['id']; ?></span>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px] border border-slate-200/60">
                                    <?php echo htmlspecialchars($item['category_name']); ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="font-mono font-bold text-[11px] text-slate-700 bg-slate-50 px-2 py-0.5 rounded border border-slate-200">
                                    <?php echo htmlspecialchars($item['barcode'] ?: 'BARCODE'); ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-black border <?php echo $stockBadgeClass; ?>">
                                    <?php echo number_format($qty); ?> Units
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right font-black text-slate-900">
                                ₱<?php echo number_format((float)$item['unit_price'], 2); ?>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500 font-medium">
                                <?php echo htmlspecialchars($item['shelf_location'] ?? 'Aisle 1 / General'); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls -->
        <div id="invPaginationBar" class="px-6 py-4 border-t border-slate-200/80 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-xs text-slate-500 font-medium">
                Showing <span id="invPagStart" class="font-bold text-slate-800">0</span> to <span id="invPagEnd" class="font-bold text-slate-800">0</span> of <span id="invPagTotal" class="font-bold text-slate-800">0</span> items
            </div>
            <div class="flex items-center gap-1">
                <button id="invPagPrevBtn" onclick="changeStaffInvPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Prev
                </button>
                <div id="invPagNumbers" class="flex gap-1"></div>
                <button id="invPagNextBtn" onclick="changeStaffInvPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    Next
                </button>
            </div>
        </div>
    </div>

</div>

<script>
    let staffInvCurrentPage = 1;
    const staffInvPerPage = 10;
    let matchingStaffInv = [];

    function applyStaffInvFilters() {
        const query = (document.getElementById('invSearchInput')?.value || '').toLowerCase().trim();
        const category = document.getElementById('invCategoryFilter')?.value || 'ALL';
        const allRows = Array.from(document.querySelectorAll('.inv-row'));

        matchingStaffInv = allRows.filter(row => {
            const rowCat = row.getAttribute('data-category') || '';
            const searchData = row.getAttribute('data-search') || '';

            const matchCat = (category === 'ALL' || rowCat === category);
            const matchSearch = (query === '' || searchData.includes(query));

            return matchCat && matchSearch;
        });

        const total = matchingStaffInv.length;
        const totalPages = Math.ceil(total / staffInvPerPage) || 1;
        if (staffInvCurrentPage > totalPages) staffInvCurrentPage = totalPages;
        if (staffInvCurrentPage < 1) staffInvCurrentPage = 1;

        allRows.forEach(el => el.style.display = 'none');

        const start = (staffInvCurrentPage - 1) * staffInvPerPage;
        const end = Math.min(start + staffInvPerPage, total);

        for (let i = start; i < end; i++) {
            if (matchingStaffInv[i]) {
                matchingStaffInv[i].style.display = '';
            }
        }

        // Update Pagination Info
        const pagStart = document.getElementById('invPagStart');
        const pagEnd = document.getElementById('invPagEnd');
        const pagTotal = document.getElementById('invPagTotal');
        const prevBtn = document.getElementById('invPagPrevBtn');
        const nextBtn = document.getElementById('invPagNextBtn');

        if (pagStart) pagStart.textContent = total > 0 ? (start + 1) : 0;
        if (pagEnd) pagEnd.textContent = end;
        if (pagTotal) pagTotal.textContent = total;

        if (prevBtn) prevBtn.disabled = (staffInvCurrentPage <= 1);
        if (nextBtn) nextBtn.disabled = (staffInvCurrentPage >= totalPages || total === 0);

        renderStaffInvPaginationButtons(totalPages);
    }

    function changeStaffInvPage(delta) {
        staffInvCurrentPage += delta;
        applyStaffInvFilters();
    }

    function setStaffInvPage(page) {
        staffInvCurrentPage = page;
        applyStaffInvFilters();
    }

    function renderStaffInvPaginationButtons(totalPages) {
        const container = document.getElementById('invPagNumbers');
        if (!container) return;
        container.innerHTML = '';

        if (totalPages <= 1) return;

        let startPage = Math.max(1, staffInvCurrentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) {
            startPage = Math.max(1, endPage - 4);
        }

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.onclick = () => setStaffInvPage(i);
            btn.className = `w-8 h-8 rounded-lg font-bold text-xs flex items-center justify-center transition-colors ${
                i === staffInvCurrentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs' 
                    : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
            }`;
            container.appendChild(btn);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        applyStaffInvFilters();
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

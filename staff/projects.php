<?php
// staff/projects.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../conn/conn.php';
global $conn;
require_once __DIR__ . '/../admin/api/solar_workflow_schema.php';

require_once __DIR__ . '/includes/assignment_helper.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$pageTitle = 'My Assigned Solar Sites';
$userId = (int)$_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Staff';

// Fetch only projects assigned to this logged-in technician
$projRes = $conn->query("
    SELECT p.*, 
           COALESCE(p.inverter_model, q.inverter_model, '') AS inverter_model,
           COALESCE(p.battery_specs, q.battery_specs, '') AS battery_specs,
           COALESCE(q.panel_model, '') AS panel_model,
           COALESCE(NULLIF(p.bom_json, ''), q.bom_json, '[]') AS bom_json
    FROM solar_projects p
    LEFT JOIN solar_quotations q ON p.quote_number = q.quote_number
    ORDER BY p.created_at DESC
");
$allProjects = [];
$myProjectIds = [];

if ($projRes) {
    while ($p = $projRes->fetch_assoc()) {
        if (isUserAssignedToCrew($p['assigned_crew_json'] ?? '', $userId, $username)) {
            $allProjects[] = $p;
            $myProjectIds[] = (int)$p['id'];
        }
    }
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
                <span class="text-slate-600">Field Deployments</span>
                <span>/</span>
                <span class="text-[#0091ea] font-black uppercase tracking-wider">My Assigned Sites</span>
            </div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">My Assigned Solar Sites</h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <?php echo count($allProjects); ?> Assigned
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Showing all installation sites specifically assigned to you. Review engineering specs, BOM hardware, client addresses, and log field evidence.
            </p>
        </div>

        <!-- Right Quick Button -->
        <a href="evidence.php" class="self-start lg:self-auto px-4 py-2.5 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-black text-xs rounded-xl shadow-lg shadow-emerald-500/10 transition-all flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            <span>+ Log Field Evidence</span>
        </a>
    </div>

    <!-- ============================================== -->
    <!-- 2. FILTER TABS & SEARCH CONTROLS               -->
    <!-- ============================================== -->
    <div class="bg-white rounded-3xl p-4 sm:p-5 border border-slate-200/80 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-4">
        
        <!-- Filter Tabs -->
        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0 custom-scrollbar text-xs">
            <button onclick="setPhaseFilter('ALL')" id="tab-ALL" class="phase-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs">
                All My Sites (<?php echo count($allProjects); ?>)
            </button>
            <button onclick="setPhaseFilter('Installation')" id="tab-Installation" class="phase-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Installation
            </button>
            <button onclick="setPhaseFilter('Commissioning')" id="tab-Commissioning" class="phase-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Commissioning
            </button>
            <button onclick="setPhaseFilter('Handover')" id="tab-Handover" class="phase-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200">
                Handover / Complete
            </button>
        </div>

        <!-- Search & View Toggle -->
        <div class="flex items-center gap-2 sm:gap-3">
            <div class="relative flex-1 sm:w-64">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" id="projectSearchInput" oninput="applyStaffProjectFilters()" placeholder="Search project, client, or site..." class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0091ea]/30">
            </div>

            <!-- View Switcher -->
            <div class="flex items-center p-1 bg-slate-100 rounded-xl border border-slate-200/80 shrink-0">
                <button onclick="switchStaffProjectView('grid')" id="viewGridBtn" class="p-1.5 rounded-lg bg-white text-[#0091ea] shadow-xs transition-all" title="Card Grid">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                </button>
                <button onclick="switchStaffProjectView('table')" id="viewTableBtn" class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all" title="Table View">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                </button>
            </div>
        </div>

    </div>

    <!-- ============================================== -->
    <!-- 3A. CARD GRID VIEW                             -->
    <!-- ============================================== -->
    <div id="projectGridView" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
        <?php if (empty($allProjects)): ?>
            <div class="col-span-full py-16 text-center bg-white rounded-3xl border border-slate-200/80 p-8 shadow-xs">
                <div class="w-16 h-16 rounded-2xl bg-amber-50 text-amber-600 border border-amber-200 flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                </div>
                <h3 class="text-base font-black text-slate-900 tracking-tight">No Assigned Solar Sites</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto mt-1 font-medium">
                    You currently have no solar installation sites assigned to your account. As soon as management dispatches you to an active project crew, its specifications, hardware BOM, and customer location will appear here.
                </p>
            </div>
        <?php else: ?>
        <?php foreach ($allProjects as $pj): 
            $stageNum = (int)($pj['current_stage'] ?? 1);
            $stageName = $pj['stage_name'] ?? 'Planning';
            $progressPct = min(100, max(15, round(($stageNum / 7) * 100)));
            $isMy = in_array((int)$pj['id'], $myProjectIds);
            $searchData = strtolower($pj['project_code'] . ' ' . $pj['client_name'] . ' ' . ($pj['site_address'] ?? '') . ' ' . ($pj['system_size_kwp'] ?? '') . ' ' . ($pj['system_type'] ?? ''));
        ?>
        <div class="project-card bg-white rounded-3xl p-5 border border-slate-200/90 hover:border-[#0091ea]/40 hover:shadow-lg transition-all flex flex-col justify-between"
             data-id="<?php echo $pj['id']; ?>"
             data-phase="<?php echo htmlspecialchars($stageName); ?>"
             data-my="<?php echo $isMy ? '1' : '0'; ?>"
             data-search="<?php echo htmlspecialchars($searchData); ?>">
            
            <div>
                <!-- Top Badge & kWp -->
                <div class="flex items-center justify-between gap-2 mb-2.5">
                    <div class="flex items-center gap-1.5">
                        <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-mono font-bold text-xs">
                            <?php echo htmlspecialchars($pj['project_code']); ?>
                        </span>
                        <?php if ($isMy): ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-700 border border-emerald-200">
                                My Crew
                            </span>
                        <?php endif; ?>
                    </div>
                    <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 font-bold text-[11px] border border-blue-100">
                        <?php echo htmlspecialchars($pj['system_size_kwp']); ?> kWp
                    </span>
                </div>

                <!-- Client Name & System -->
                <h3 class="font-black text-slate-900 text-sm truncate"><?php echo htmlspecialchars($pj['client_name']); ?></h3>
                <p class="text-[11px] text-slate-500 font-medium"><?php echo htmlspecialchars($pj['system_type']); ?></p>

                <!-- Site Address -->
                <p class="text-[11px] text-slate-500 mt-2 flex items-start gap-1 line-clamp-2">
                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span><?php echo htmlspecialchars($pj['site_address'] ?? 'Site address unassigned'); ?></span>
                </p>

                <!-- Inverter Spec -->
                <?php if (!empty($pj['inverter_model'])): ?>
                    <div class="mt-2.5 px-2.5 py-1.5 rounded-xl bg-slate-50 border border-slate-200/70 text-[10px] text-slate-600 font-medium truncate">
                        <span class="font-bold text-slate-700">Inverter:</span> <?php echo htmlspecialchars($pj['inverter_model']); ?>
                    </div>
                <?php endif; ?>

                <!-- Progress Bar -->
                <div class="mt-3.5 space-y-1">
                    <div class="flex justify-between items-center text-[10px] font-bold text-slate-500">
                        <span><?php echo htmlspecialchars($stageName); ?></span>
                        <span><?php echo $progressPct; ?>%</span>
                    </div>
                    <div class="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
                        <div class="bg-gradient-to-r from-[#00c853] to-[#0091ea] h-full rounded-full transition-all" style="width: <?php echo $progressPct; ?>%"></div>
                    </div>
                </div>
            </div>

            <!-- Card Bottom Actions -->
            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                <button type="button" onclick="openProjectModal(<?php echo htmlspecialchars(json_encode($pj)); ?>)" class="text-xs font-bold text-slate-600 hover:text-[#0091ea] transition-colors flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Specs</span>
                </button>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="openStaffStageModal(<?php echo $pj['id']; ?>, '<?php echo htmlspecialchars($pj['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($pj['client_name'])); ?>', <?php echo $stageNum; ?>, '<?php echo htmlspecialchars($pj['installation_status'] ?? 'In Progress'); ?>')" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg font-bold text-[11px] transition-colors flex items-center gap-1 btn-press" title="Update Milestone Progress">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                        <span>Progress</span>
                    </button>
                    <a href="evidence.php?project_id=<?php echo $pj['id']; ?>" class="px-2.5 py-1 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white rounded-lg font-bold text-[11px] transition-all flex items-center gap-1 shadow-xs">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span>+ Photo</span>
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- 3B. TABLE VIEW (HIDDEN BY DEFAULT) -->
    <div id="projectTableView" class="hidden bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200/80 text-slate-500 font-extrabold uppercase tracking-wider text-[10px]">
                        <th class="py-3.5 px-4">Project Code</th>
                        <th class="py-3.5 px-4">Client & Address</th>
                        <th class="py-3.5 px-4">System Specs</th>
                        <th class="py-3.5 px-4">Milestone Stage</th>
                        <th class="py-3.5 px-4">Crew Status</th>
                        <th class="py-3.5 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php if (empty($allProjects)): ?>
                        <tr>
                            <td colspan="6" class="py-12 text-center text-slate-400 font-bold">
                                No assigned solar installation sites found.
                            </td>
                        </tr>
                    <?php else: ?>
                    <?php foreach ($allProjects as $pj): 
                        $stageName = $pj['stage_name'] ?? 'Planning';
                        $isMy = in_array((int)$pj['id'], $myProjectIds);
                        $searchData = strtolower($pj['project_code'] . ' ' . $pj['client_name'] . ' ' . ($pj['site_address'] ?? '') . ' ' . ($pj['system_size_kwp'] ?? '') . ' ' . ($pj['system_type'] ?? ''));
                    ?>
                    <tr class="project-row hover:bg-slate-50/80 transition-colors"
                        data-id="<?php echo $pj['id']; ?>"
                        data-phase="<?php echo htmlspecialchars($stageName); ?>"
                        data-my="<?php echo $isMy ? '1' : '0'; ?>"
                        data-search="<?php echo htmlspecialchars($searchData); ?>">
                        <td class="py-3.5 px-4">
                            <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-mono font-bold text-xs">
                                <?php echo htmlspecialchars($pj['project_code']); ?>
                            </span>
                        </td>
                        <td class="py-3.5 px-4">
                            <div class="font-bold text-slate-900"><?php echo htmlspecialchars($pj['client_name']); ?></div>
                            <div class="text-[11px] text-slate-500 truncate max-w-xs"><?php echo htmlspecialchars($pj['site_address'] ?? 'No address'); ?></div>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 font-bold text-[11px] border border-blue-100">
                                <?php echo htmlspecialchars($pj['system_size_kwp']); ?> kWp
                            </span>
                            <div class="text-[11px] text-slate-500 mt-0.5"><?php echo htmlspecialchars($pj['system_type']); ?></div>
                        </td>
                        <td class="py-3.5 px-4">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-slate-100 text-slate-700">
                                <?php echo htmlspecialchars($stageName); ?>
                            </span>
                        </td>
                        <td class="py-3.5 px-4">
                            <?php if ($isMy): ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    Assigned to Me
                                </span>
                            <?php else: ?>
                                <span class="text-slate-400 text-[11px]">Hub General</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3.5 px-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <button type="button" onclick="openStaffStageModal(<?php echo $pj['id']; ?>, '<?php echo htmlspecialchars($pj['project_code']); ?>', '<?php echo htmlspecialchars(addslashes($pj['client_name'])); ?>', <?php echo (int)($pj['current_stage'] ?? 1); ?>, '<?php echo htmlspecialchars($pj['installation_status'] ?? 'In Progress'); ?>')" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-lg font-bold text-[11px] transition-colors flex items-center gap-1" title="Update Milestone Progress">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                    <span>Progress</span>
                                </button>
                                <button onclick="openProjectModal(<?php echo htmlspecialchars(json_encode($pj)); ?>)" class="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors" title="View Project Specs">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </button>
                                <a href="evidence.php?project_id=<?php echo $pj['id']; ?>" class="px-2.5 py-1 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white rounded-lg font-bold text-[11px] transition-all flex items-center gap-1 shadow-xs">
                                    <span>+ Photo</span>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ============================================== -->
    <!-- 4. PAGINATION CONTROLS                         -->
    <!-- ============================================== -->
    <div id="projectPaginationBar" class="px-6 py-4 border border-slate-200/80 bg-white rounded-3xl flex flex-col sm:flex-row items-center justify-between gap-4 shadow-xs">
        <div class="text-xs text-slate-500 font-medium">
            Showing <span id="pagStart" class="font-bold text-slate-800">0</span> to <span id="pagEnd" class="font-bold text-slate-800">0</span> of <span id="pagTotal" class="font-bold text-slate-800">0</span> projects
        </div>
        <div class="flex items-center gap-1">
            <button id="pagPrevBtn" onclick="changeStaffProjectPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Prev
            </button>
            <div id="pagNumbers" class="flex gap-1"></div>
            <button id="pagNextBtn" onclick="changeStaffProjectPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 hover:text-[#0091ea] font-bold text-xs transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Next
            </button>
        </div>
    </div>

</div>

<!-- ============================================== -->
<!-- 5. PROJECT DETAIL / SPECIFICATIONS MODAL       -->
<!-- ============================================== -->
<!-- 5. PROJECT DETAIL / SPECIFICATIONS MODAL       -->
<!-- ============================================== -->
<div id="projectModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface rounded-3xl max-w-2xl w-full max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 shadow-2xl border border-slate-200/90 overflow-hidden transform scale-95 transition-transform duration-200" id="staffProjectCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Modal Header -->
        <div class="px-6 py-5 bg-gradient-to-r from-slate-900 to-slate-800 text-white flex items-center justify-between shrink-0" style="flex-shrink: 0;">
            <div class="flex items-center gap-2.5">
                <span class="w-2.5 h-2.5 rounded-full bg-[#00c853]"></span>
                <div>
                    <h3 class="text-base font-black tracking-tight" id="modalProjectCode">PRJ-0000-00</h3>
                    <p class="text-xs text-slate-400 mt-0.5" id="modalClientName">Client Specifications</p>
                </div>
            </div>
            <button onclick="closeProjectModal()" class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white flex items-center justify-center transition-colors btn-press">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="p-6 space-y-4 flex-1 min-h-0 overflow-y-auto custom-scrollbar text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <!-- Site & Contact -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-2xl layer-inset border border-slate-200/80">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Site Installation Address</span>
                    <p class="font-bold text-slate-800 mt-0.5" id="modalAddress">-</p>
                </div>
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Client Contact</span>
                    <p class="font-bold text-[#0091ea] mt-0.5" id="modalPhone">-</p>
                    <p class="text-[11px] text-slate-500" id="modalEmail">-</p>
                </div>
            </div>

            <!-- Technical PV Specs -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="p-3 bg-blue-50/50 rounded-xl border border-blue-100">
                    <span class="text-[10px] font-bold text-blue-700 uppercase block">System Size</span>
                    <span class="text-sm font-black text-blue-900 font-mono" id="modalKwp">0.00 kWp</span>
                </div>
                <div class="p-3 bg-emerald-50/50 rounded-xl border border-emerald-100">
                    <span class="text-[10px] font-bold text-emerald-700 uppercase block">System Type</span>
                    <span class="text-xs font-black text-emerald-900" id="modalType">Grid-Tied</span>
                </div>
                <div class="p-3 bg-amber-50/50 rounded-xl border border-amber-100">
                    <span class="text-[10px] font-bold text-amber-700 uppercase block">Inverter</span>
                    <span class="text-[11px] font-bold text-amber-900 line-clamp-1" id="modalInverter">-</span>
                </div>
                <div class="p-3 bg-purple-50/50 rounded-xl border border-purple-100">
                    <span class="text-[10px] font-bold text-purple-700 uppercase block">Storage Battery</span>
                    <span class="text-[11px] font-bold text-purple-900 line-clamp-1" id="modalBattery">None</span>
                </div>
            </div>

            <!-- Milestone Status -->
            <div class="p-4 rounded-2xl border border-slate-200 space-y-2">
                <div class="flex justify-between items-center">
                    <span class="font-bold text-slate-700 text-xs uppercase tracking-wider">Current Milestone</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-blue-50 text-[#0091ea] border border-blue-200" id="modalStageName">Planning</span>
                </div>
                <p class="text-[11px] text-slate-500" id="modalNotes">Project ready for field crew deployment and installation execution.</p>
            </div>
        </div>

        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2 shrink-0" style="flex-shrink: 0;">
            <button type="button" onclick="closeProjectModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-xl font-bold text-xs transition-colors btn-press">
                Close
            </button>
            <div class="flex items-center gap-2">
                <button type="button" id="modalUpdateStageBtn" onclick="openStaffStageModalFromDetails()" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl font-black text-xs shadow-md transition-all flex items-center gap-1.5 btn-press">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                    <span>Update Milestone</span>
                </button>
                <a id="modalLogEvidenceBtn" href="evidence.php" class="px-4 py-2 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white rounded-xl font-black text-xs shadow-md transition-all flex items-center gap-1.5 btn-press">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>Upload Field Photo</span>
                </a>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- 6. STAFF MILESTONE PROGRESS UPDATE MODAL       -->
<!-- ============================================== -->
<div id="staffStageModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 backdrop-blur-sm p-3 sm:p-4 md:p-6 overflow-hidden">
    <div class="layer-surface w-full max-w-xl max-h-[88vh] sm:max-h-[85vh] flex flex-col min-h-0 overflow-hidden transform scale-95 transition-transform duration-200 border border-slate-200/90 shadow-2xl rounded-3xl" id="staffStageCard" style="max-height: 88vh; max-height: 88dvh; min-height: 0; display: flex; flex-direction: column;">
        <!-- Header -->
        <div class="px-6 py-5 border-b border-slate-100 flex justify-between items-start bg-slate-50/70 shrink-0" style="flex-shrink: 0;">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-slate-900 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">
                        <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block font-mono">Field Crew Milestone</span>
                        <h3 class="text-base font-black text-slate-900 tracking-tight">Update Project Installation Stage</h3>
                    </div>
                </div>
            </div>
            
            <button type="button" onclick="closeStaffStageModal()" class="text-slate-400 hover:text-slate-700 p-2 rounded-xl transition-colors hover:bg-slate-100 btn-press">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="staffStageForm" onsubmit="handleStaffStageSubmit(event)" class="flex-1 flex flex-col min-h-0 overflow-hidden" style="display: flex; flex-direction: column; flex: 1 1 0%; min-height: 0; overflow: hidden;">
            <div class="flex-1 overflow-y-auto custom-scrollbar p-6 space-y-4 min-h-0 text-xs" style="flex: 1 1 0%; min-height: 0; overflow-y: auto;">
            <input type="hidden" name="action" value="update_project_stage">
            <input type="hidden" name="project_id" id="staffStageProjectId" value="">

            <!-- Recessed Inset -->
            <div class="layer-inset p-3.5 rounded-2xl grid grid-cols-2 gap-2 text-xs border border-slate-200/80">
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Project Ref</span>
                    <span id="staffStageProjectCode" class="font-bold text-[#0091ea] font-mono text-xs">PRJ-000</span>
                </div>
                <div>
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Current Milestone</span>
                    <span id="staffStageCurrentBadge" class="font-bold text-emerald-700 text-xs">Stage 1 (14%)</span>
                </div>
                <div class="col-span-2">
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">Client &amp; Site</span>
                    <span id="staffStageClientName" class="font-extrabold text-slate-900 truncate block text-xs">Client Name</span>
                </div>
            </div>

            <!-- Milestone Selection -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                    Select Milestone Stage Achieved
                </label>
                <div class="space-y-1.5 max-h-56 overflow-y-auto p-1 custom-scrollbar" id="staffStagesList">
                    <!-- Stages 1 to 7 -->
                    <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                        <input type="radio" name="current_stage" value="1" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-xs text-slate-900">Stage 1: Site Survey &amp; Engineering Assessment</span>
                                <span class="font-mono text-[10px] font-bold text-slate-400">14%</span>
                            </div>
                            <p class="text-[10px] text-slate-500">Structural roof assessment &amp; electrical service panel check.</p>
                        </div>
                    </label>

                    <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                        <input type="radio" name="current_stage" value="2" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-xs text-slate-900">Stage 2: BOM Hardware Staged &amp; Dispatched</span>
                                <span class="font-mono text-[10px] font-bold text-slate-400">28%</span>
                            </div>
                            <p class="text-[10px] text-slate-500">Panels, inverter, rails, and BOS materials staged &amp; delivered.</p>
                        </div>
                    </label>

                    <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                        <input type="radio" name="current_stage" value="3" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-xs text-slate-900">Stage 3: Roof Racking, Flashings &amp; Mounting</span>
                                <span class="font-mono text-[10px] font-bold text-slate-400">43%</span>
                            </div>
                            <p class="text-[10px] text-slate-500">L-feet anchored, flashings waterproofed, and rails secured.</p>
                        </div>
                    </label>

                    <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                        <input type="radio" name="current_stage" value="4" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-xs text-slate-900">Stage 4: PV Modules &amp; DC String Wiring</span>
                                <span class="font-mono text-[10px] font-bold text-slate-400">57%</span>
                            </div>
                            <p class="text-[10px] text-slate-500">Modules clamped, MC4 connectors crimped, and DC series strings run.</p>
                        </div>
                    </label>

                    <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                        <input type="radio" name="current_stage" value="5" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-xs text-slate-900">Stage 5: Inverter, BOS &amp; Battery Wiring</span>
                                <span class="font-mono text-[10px] font-bold text-slate-400">71%</span>
                            </div>
                            <p class="text-[10px] text-slate-500">Inverter mounted, AC/DC combiner, conduit run, ESS battery linked.</p>
                        </div>
                    </label>

                    <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                        <input type="radio" name="current_stage" value="6" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-xs text-slate-900">Stage 6: Testing &amp; Electrical Commissioning</span>
                                <span class="font-mono text-[10px] font-bold text-slate-400">86%</span>
                            </div>
                            <p class="text-[10px] text-slate-500">Voc/Isc testing, insulation test, torque check, initial energization.</p>
                        </div>
                    </label>

                    <label class="staff-stage-option flex items-start gap-3 p-2.5 rounded-2xl border border-slate-200 hover:border-[#0091ea]/50 hover:bg-blue-50/20 cursor-pointer transition-all">
                        <input type="radio" name="current_stage" value="7" onchange="highlightStaffStage(this)" class="mt-1 text-[#0091ea]">
                        <div class="flex-1">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-xs text-slate-900">Stage 7: Utility Net-Metering &amp; Client Handover</span>
                                <span class="font-mono text-[10px] font-bold text-emerald-600 font-black">100% Complete</span>
                            </div>
                            <p class="text-[10px] text-slate-500">Net-metering activated, monitoring app configured, handover complete.</p>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Installation Status & Remarks -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        Site Execution Status
                    </label>
                    <select name="installation_status" id="staffStageStatus" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-800 focus:ring-2 focus:ring-[#0091ea]">
                        <option value="Scheduled">Scheduled</option>
                        <option value="In Progress">In Progress</option>
                        <option value="On Hold">On Hold (Inclement Weather / Access)</option>
                        <option value="Completed">Completed / Handed Over</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        Field Notes / Observations
                    </label>
                    <input type="text" name="remarks" id="staffStageRemarks" placeholder="e.g. Inverter installed, grid sync test OK" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 focus:ring-2 focus:ring-[#0091ea]">
                </div>
            </div>

            </div>

            <!-- Footer -->
            <div class="flex items-center justify-end gap-2.5 px-6 py-4 border-t border-slate-100 bg-slate-50/50 shrink-0" style="flex-shrink: 0;">
                <button type="button" onclick="closeStaffStageModal()" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors btn-press">
                    Cancel
                </button>
                <button type="submit" id="staffSaveStageBtn" class="px-5 py-2 bg-gradient-to-r from-[#00c853] to-[#0091ea] hover:opacity-95 text-white font-bold text-xs rounded-xl shadow-md transition-all btn-press">
                    Save Stage Progress
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let staffProjectView = 'grid';
    let staffActivePhase = 'ALL';
    let staffProjectCurrentPage = 1;
    const staffProjectsPerPageGrid = 8;
    const staffProjectsPerPageTable = 10;
    let matchingStaffProjects = [];

    function switchStaffProjectView(view) {
        staffProjectView = view;
        const gridView = document.getElementById('projectGridView');
        const tableView = document.getElementById('projectTableView');
        const gridBtn = document.getElementById('viewGridBtn');
        const tableBtn = document.getElementById('viewTableBtn');

        if (view === 'grid') {
            gridView.classList.remove('hidden');
            tableView.classList.add('hidden');
            gridBtn.className = 'p-1.5 rounded-lg bg-white text-[#0091ea] shadow-xs transition-all';
            tableBtn.className = 'p-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all';
        } else {
            gridView.classList.add('hidden');
            tableView.classList.remove('hidden');
            gridBtn.className = 'p-1.5 rounded-lg text-slate-500 hover:text-slate-800 transition-all';
            tableBtn.className = 'p-1.5 rounded-lg bg-white text-[#0091ea] shadow-xs transition-all';
        }
        applyStaffProjectFilters();
    }

    function setPhaseFilter(phase) {
        staffActivePhase = phase;
        document.querySelectorAll('.phase-tab').forEach(tab => {
            tab.className = 'phase-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-100 text-slate-600 hover:bg-slate-200';
        });
        const activeTab = document.getElementById(`tab-${phase}`);
        if (activeTab) {
            activeTab.className = 'phase-tab px-3 py-1.5 rounded-xl font-bold transition-all bg-slate-900 text-white shadow-xs';
        }
        staffProjectCurrentPage = 1;
        applyStaffProjectFilters();
    }

    function applyStaffProjectFilters() {
        const query = (document.getElementById('projectSearchInput')?.value || '').toLowerCase().trim();
        const perPage = (staffProjectView === 'grid') ? staffProjectsPerPageGrid : staffProjectsPerPageTable;

        const allItems = (staffProjectView === 'grid')
            ? Array.from(document.querySelectorAll('.project-card'))
            : Array.from(document.querySelectorAll('.project-row'));

        matchingStaffProjects = allItems.filter(item => {
            const phase = item.getAttribute('data-phase') || '';
            const isMy = item.getAttribute('data-my') === '1';
            const searchData = item.getAttribute('data-search') || '';

            let matchPhase = true;
            if (staffActivePhase === 'MY') {
                matchPhase = isMy;
            } else if (staffActivePhase !== 'ALL') {
                matchPhase = phase.toLowerCase().includes(staffActivePhase.toLowerCase());
            }

            const matchSearch = (query === '' || searchData.includes(query));
            return matchPhase && matchSearch;
        });

        const total = matchingStaffProjects.length;
        const totalPages = Math.ceil(total / perPage) || 1;
        if (staffProjectCurrentPage > totalPages) staffProjectCurrentPage = totalPages;
        if (staffProjectCurrentPage < 1) staffProjectCurrentPage = 1;

        allItems.forEach(el => el.style.display = 'none');

        const start = (staffProjectCurrentPage - 1) * perPage;
        const end = Math.min(start + perPage, total);

        for (let i = start; i < end; i++) {
            if (matchingStaffProjects[i]) {
                matchingStaffProjects[i].style.display = '';
            }
        }

        // Update Pagination Info
        const pagStart = document.getElementById('pagStart');
        const pagEnd = document.getElementById('pagEnd');
        const pagTotal = document.getElementById('pagTotal');
        const prevBtn = document.getElementById('pagPrevBtn');
        const nextBtn = document.getElementById('pagNextBtn');

        if (pagStart) pagStart.textContent = total > 0 ? (start + 1) : 0;
        if (pagEnd) pagEnd.textContent = end;
        if (pagTotal) pagTotal.textContent = total;

        if (prevBtn) prevBtn.disabled = (staffProjectCurrentPage <= 1);
        if (nextBtn) nextBtn.disabled = (staffProjectCurrentPage >= totalPages || total === 0);

        renderStaffProjectPaginationButtons(totalPages);
    }

    function changeStaffProjectPage(delta) {
        staffProjectCurrentPage += delta;
        applyStaffProjectFilters();
    }

    function setStaffProjectPage(page) {
        staffProjectCurrentPage = page;
        applyStaffProjectFilters();
    }

    function renderStaffProjectPaginationButtons(totalPages) {
        const container = document.getElementById('pagNumbers');
        if (!container) return;
        container.innerHTML = '';

        if (totalPages <= 1) return;

        let startPage = Math.max(1, staffProjectCurrentPage - 2);
        let endPage = Math.min(totalPages, startPage + 4);
        if (endPage - startPage < 4) {
            startPage = Math.max(1, endPage - 4);
        }

        for (let i = startPage; i <= endPage; i++) {
            const btn = document.createElement('button');
            btn.textContent = i;
            btn.onclick = () => setStaffProjectPage(i);
            btn.className = `w-8 h-8 rounded-lg font-bold text-xs flex items-center justify-center transition-colors ${
                i === staffProjectCurrentPage 
                    ? 'bg-[#0091ea] text-white shadow-xs' 
                    : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100'
            }`;
            container.appendChild(btn);
        }
    }

    // Modal Operations
    let currentModalProjectData = null;

    function openProjectModal(data) {
        currentModalProjectData = data;
        document.getElementById('modalProjectCode').textContent = data.project_code || 'PRJ-000';
        document.getElementById('modalClientName').textContent = data.client_name || 'Client Specs';
        document.getElementById('modalAddress').textContent = data.site_address || 'Address not registered';
        document.getElementById('modalPhone').textContent = data.client_phone ? `Phone: ${data.client_phone}` : 'No phone listed';
        document.getElementById('modalEmail').textContent = data.client_email ? `Email: ${data.client_email}` : '';
        document.getElementById('modalKwp').textContent = `${data.system_size_kwp || '0.00'} kWp`;
        document.getElementById('modalType').textContent = data.system_type || 'Grid-Tied';
        document.getElementById('modalInverter').textContent = data.inverter_model || 'Standard Inverter';
        document.getElementById('modalBattery').textContent = data.battery_specs || 'None';
        document.getElementById('modalStageName').textContent = data.stage_name || 'In Progress';
        document.getElementById('modalNotes').textContent = data.notes || 'Installation workflow active.';
        
        const logBtn = document.getElementById('modalLogEvidenceBtn');
        if (logBtn) logBtn.href = `evidence.php?project_id=${data.id}`;

        const modal = document.getElementById('projectModal');
        const card = document.getElementById('staffProjectCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function closeProjectModal() {
        const modal = document.getElementById('projectModal');
        const card = document.getElementById('staffProjectCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    function openStaffStageModalFromDetails() {
        if (!currentModalProjectData) return;
        const p = currentModalProjectData;
        closeProjectModal();
        setTimeout(() => {
            openStaffStageModal(
                p.id,
                p.project_code,
                p.client_name,
                p.current_stage || 1,
                p.installation_status || 'In Progress'
            );
        }, 220);
    }

    // ==========================================
    // STAFF MILESTONE PROGRESS UPDATE HANDLERS
    // ==========================================
    function openStaffStageModal(projectId, projectCode, clientName, currentStage, installStatus) {
        document.getElementById('staffStageProjectId').value = projectId;
        document.getElementById('staffStageProjectCode').textContent = projectCode;
        document.getElementById('staffStageClientName').textContent = clientName || 'Client';

        const stageNum = parseInt(currentStage) || 1;
        const pct = Math.min(100, Math.round((stageNum / 7) * 100));
        document.getElementById('staffStageCurrentBadge').textContent = `Stage ${stageNum} (${pct}%)`;

        const radios = document.querySelectorAll('#staffStageModal input[name="current_stage"]');
        radios.forEach(r => {
            r.checked = (parseInt(r.value) === stageNum);
            highlightStaffStage(r);
        });

        const statusSelect = document.getElementById('staffStageStatus');
        if (statusSelect) {
            statusSelect.value = installStatus || (stageNum === 7 ? 'Completed' : 'In Progress');
        }

        document.getElementById('staffStageRemarks').value = '';

        const modal = document.getElementById('staffStageModal');
        const card = document.getElementById('staffStageCard');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        setTimeout(() => card.classList.remove('scale-95'), 10);
    }

    function highlightStaffStage(radio) {
        const allOptions = document.querySelectorAll('#staffStageModal .staff-stage-option');
        allOptions.forEach(opt => {
            const r = opt.querySelector('input[type="radio"]');
            if (r && r.checked) {
                opt.classList.add('border-[#0091ea]', 'bg-blue-50/40', 'ring-1', 'ring-[#0091ea]/30');
            } else {
                opt.classList.remove('border-[#0091ea]', 'bg-blue-50/40', 'ring-1', 'ring-[#0091ea]/30');
            }
        });
    }

    function closeStaffStageModal() {
        const modal = document.getElementById('staffStageModal');
        const card = document.getElementById('staffStageCard');
        card.classList.add('scale-95');
        setTimeout(() => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }, 200);
    }

    async function handleStaffStageSubmit(e) {
        e.preventDefault();
        const btn = document.getElementById('staffSaveStageBtn');
        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="inline-block animate-spin mr-1.5">&circlearrowright;</span> Saving...';

        const formData = new FormData(e.target);

        try {
            const res = await fetch('../admin/api/manage_project_flow.php', {
                method: 'POST',
                body: formData
            });
            const data = await res.json();
            if (data.success) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'success', title: data.message });
                } else if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.success({ title: 'Milestone Updated', message: data.message });
                } else {
                    alert(data.message);
                }
                closeStaffStageModal();
                setTimeout(() => window.location.reload(), 500);
            } else {
                if (typeof AnaneAlert !== 'undefined') {
                    AnaneAlert.error({ title: 'Update Failed', message: data.message });
                } else if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: 'error', title: data.message });
                } else {
                    alert(data.message);
                }
            }
        } catch (err) {
            console.error(err);
            alert('An unexpected error occurred while saving project stage.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        applyStaffProjectFilters();
    });
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

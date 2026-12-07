<?php
// staff/includes/assignment_helper.php
// Centralized security & assignment scoping for staff field operations

if (!function_exists('isUserAssignedToCrew')) {
    /**
     * Checks if a user is assigned to a project or maintenance record
     *
     * @param string|array|null $crewJson
     * @param int $userId
     * @param string $username
     * @return bool
     */
    function isUserAssignedToCrew($crewJson, $userId, $username = '') {
        if (empty($crewJson)) return false;
        $crew = is_array($crewJson) ? $crewJson : (json_decode($crewJson, true) ?: []);
        if (!is_array($crew)) return false;

        $targetUserId = (int)$userId;
        $targetUserStr = strtolower(trim((string)$username));

        foreach ($crew as $cm) {
            if (is_array($cm)) {
                $cId = isset($cm['user_id']) ? (int)$cm['user_id'] : (isset($cm['id']) ? (int)$cm['id'] : null);
                if ($cId !== null && $cId === $targetUserId && $targetUserId > 0) {
                    return true;
                }
                if (!empty($targetUserStr)) {
                    $cUsername = strtolower(trim((string)($cm['username'] ?? '')));
                    if ($cUsername !== '' && $cUsername === $targetUserStr) {
                        return true;
                    }
                }
            } elseif (is_numeric($cm)) {
                if ((int)$cm === $targetUserId && $targetUserId > 0) {
                    return true;
                }
            } elseif (is_string($cm)) {
                $clean = strtolower(trim($cm));
                if (!empty($targetUserStr) && $clean === $targetUserStr) {
                    return true;
                }
                if (is_numeric($clean) && (int)$clean === $targetUserId && $targetUserId > 0) {
                    return true;
                }
            }
        }
        return false;
    }
}

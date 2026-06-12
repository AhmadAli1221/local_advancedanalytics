<?php
namespace local_advancedanalytics;

defined('MOODLE_INTERNAL') || die();

class insights_engine {

    /**
     * Executes all insight rules. Called via the scheduled task.
     */
    public function run_all_rules(): void {
        mtrace('  -> Running AI Insight Rules...');
        $this->rule_inactive_users();
        $this->rule_suspicious_speed_completion();
        $this->rule_compliance_below_threshold();
        // Placeholder for the remaining 3 complex rules (Low Completion, Score Drop, High Retake)
        // which rely on historical data generated over multiple weeks.
    }

    /**
     * Helper: Safely inserts or updates an insight without duplicating active warnings.
     */
    private function generate_insight(?int $userid, string $type, array $data, string $severity): void {
        global $DB;
        $now = time();
        $json_data = json_encode($data);

        $params = ['type' => $type];
        $usercheck = "userid IS NULL";
        if ($userid !== null) {
            $usercheck = "userid = :userid";
            $params['userid'] = $userid;
        }

        $sql = "SELECT id, insight_data FROM {local_adv_insights} 
                WHERE insight_type = :type AND $usercheck AND dismissed_at IS NULL";
        $existing = $DB->get_record_sql($sql, $params);

        if ($existing) {
            if ($existing->insight_data !== $json_data) {
                $existing->insight_data = $json_data;
                $DB->update_record('local_adv_insights', $existing);
            }
        } else {
            $record = new \stdClass();
            $record->userid = $userid;
            $record->insight_type = $type;
            $record->insight_data = $json_data;
            $record->severity = $severity;
            $record->generated_at = $now;
            $DB->insert_record('local_adv_insights', $record);
        }
    }

    /**
     * RULE 1: User with no activity for 14 days (Warning)
     */
    private function rule_inactive_users(): void {
        global $DB;
        $two_weeks_ago = time() - (14 * DAYSECS);
        
        $sql = "SELECT id, firstname, lastname, lastaccess 
                FROM {user} 
                WHERE lastaccess < ? AND lastaccess > 0 AND deleted = 0 AND confirmed = 1";
        
        // Limit to 50 to prevent insight spam on large dormant sites
        $records = $DB->get_records_sql($sql, [$two_weeks_ago], 0, 50);
        
        foreach ($records as $u) {
            $days = round((time() - $u->lastaccess) / DAYSECS);
            $data = ['fullname' => $u->firstname . ' ' . $u->lastname, 'days' => $days];
            $this->generate_insight($u->id, 'inactive_user', $data, 'warning');
        }
    }

    /**
     * RULE 6: User completes 3+ courses in < 24 hours (Warning)
     */
    private function rule_suspicious_speed_completion(): void {
        global $DB;
        $yesterday = time() - DAYSECS;
        
        $sql = "SELECT userid, COUNT(id) as comps 
                FROM {course_completions} 
                WHERE timecompleted > ? 
                GROUP BY userid 
                HAVING COUNT(id) >= 3";
                
        $records = $DB->get_records_sql($sql, [$yesterday]);
        
        foreach ($records as $rec) {
            $u = $DB->get_record('user', ['id' => $rec->userid], 'id, firstname, lastname');
            if ($u) {
                $data = ['fullname' => $u->firstname . ' ' . $u->lastname, 'count' => $rec->comps];
                $this->generate_insight($u->id, 'suspicious_speed', $data, 'warning');
            }
        }
    }

    /**
     * RULE 4: Platform compliance rate < 80% (Critical)
     */
    private function rule_compliance_below_threshold(): void {
        global $DB;
        $sql = "SELECT COUNT(id) as total, 
                       SUM(CASE WHEN status IN ('completed', 'pending') THEN 1 ELSE 0 END) as compliant 
                FROM {local_adv_compliance}";
        $res = $DB->get_record_sql($sql);
        
        if ($res && $res->total > 0) {
            $rate = round(($res->compliant / $res->total) * 100);
            if ($rate < 80) {
                $overdue = $res->total - $res->compliant;
                $data = ['overdue' => $overdue, 'rate' => $rate];
                $this->generate_insight(null, 'low_compliance', $data, 'critical');
            }
        }
    }
    
    /**
     * Fetches active insights for the UI.
     */
    public static function get_active_insights(?string $role = 'admin', ?string $department = null): array {
        global $DB;
        // For Phase 4, we pull all global and user insights. 
        // Department filtering will be layered on in Polish phase.
        return $DB->get_records_select('local_adv_insights', 'dismissed_at IS NULL', [], 'severity ASC, generated_at DESC');
    }
}
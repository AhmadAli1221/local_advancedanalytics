<?php
namespace local_advancedanalytics\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Scheduled task to aggregate raw analytics data into the caching tables.
 */
class aggregate_analytics extends \core\task\scheduled_task {

    /**
     * Get a descriptive name for this task (shown to admins in the UI).
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_aggregate', 'local_advancedanalytics');
    }

    /**
     * The actual background job logic.
     * Currently a stub. We will build the logic in Phase 3.
     */
    public function execute(): void {
        global $CFG;
        
        mtrace('Advanced Analytics: Starting data aggregation...');
        
        // TODO: Phase 3 - Load analytics_service and process data.
        // Run AI Insights Engine
        $insights_engine = new \local_advancedanalytics\insights_engine();
        $insights_engine->run_all_rules();
        
        mtrace('Advanced Analytics: Aggregation complete.');
    }
}
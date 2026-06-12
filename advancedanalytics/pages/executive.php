<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

// Security: Must be an admin or have viewall
if (!is_siteadmin() && !has_capability('local/advancedanalytics:viewall', $context)) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access executive dashboard');
}

$timerange = optional_param('timerange', 30, PARAM_INT);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/executive.php', ['timerange' => $timerange]));
$PAGE->set_title(get_string('page_executive', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_executive', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_executive', 'local_advancedanalytics'));

// Fetch Data via Service
$service = new \local_advancedanalytics\analytics_service($USER->id, 'admin', null, $timerange);
$kpis = $service->get_kpis();

// Handle Insight Dismissals
$action = optional_param('action', '', PARAM_ALPHA);
$insightid = optional_param('insightid', 0, PARAM_INT);
if ($action === 'dismissinsight' && $insightid > 0 && confirm_sesskey()) {
    $insight = $DB->get_record('local_adv_insights', ['id' => $insightid]);
    if ($insight) {
        $insight->dismissed_at = time();
        $insight->dismissed_by = $USER->id;
        $DB->update_record('local_adv_insights', $insight);
        redirect(new moodle_url('/local/advancedanalytics/pages/executive.php', ['timerange' => $timerange]));
    }
}

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('executive');

// Time Range Filter Bar
echo html_writer::start_div('d-flex justify-content-between align-items-center mb-4 bg-light p-3 rounded border shadow-sm');
echo html_writer::tag('h5', 'Executive View — Global Platform Analytics', ['class' => 'm-0 text-dark']);
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'form-inline m-0']);
echo html_writer::tag('label', 'Time Range: ', ['class' => 'mr-2 font-weight-bold']);
echo html_writer::start_tag('select', ['name' => 'timerange', 'class' => 'custom-select', 'onchange' => 'this.form.submit()']);
foreach ([7 => 'Last 7 Days', 30 => 'Last 30 Days', 90 => 'Last 90 Days', 365 => 'Last Year'] as $val => $label) {
    $selected = ($timerange == $val) ? 'selected' : '';
    echo "<option value=\"$val\" $selected>$label</option>";
}
echo html_writer::end_tag('select');
echo html_writer::end_tag('form');
echo html_writer::end_div();

// Check if cron has populated data
if ($kpis['total_users'] === 0) {
    echo html_writer::start_div('alert alert-warning mt-4 shadow-sm');
    echo html_writer::tag('strong', '<i class="fa fa-exclamation-triangle"></i> ' . get_string('cron_not_run', 'local_advancedanalytics'));
    if (is_siteadmin()) {
        $run_url = new moodle_url('/admin/tool/task/schedule_task.php', ['task' => '\local_advancedanalytics\task\aggregate_analytics']);
        echo html_writer::empty_tag('br');
        echo html_writer::link($run_url, 'Run Aggregation Task Now →', ['class' => 'btn btn-sm btn-warning mt-2']);
    }
    echo html_writer::end_div();
}

// ---------------------------------------------------------
// ROW 1: KPI CARDS
// ---------------------------------------------------------
$kpi_data = [
    ['value' => $kpis['total_users'], 'label' => 'Total Users', 'tooltip_text' => get_string('tooltip_total_users', 'local_advancedanalytics')],
    ['value' => $kpis['active_users'], 'label' => 'Active Users', 'tooltip_text' => get_string('tooltip_active_users', 'local_advancedanalytics')],
    ['value' => $kpis['total_enrollments'], 'label' => 'Active Enrollments', 'tooltip_text' => 'Total active enrollments currently in progress.'],
    ['value' => $kpis['total_completions'], 'label' => 'Completions', 'tooltip_text' => get_string('tooltip_completion_rate', 'local_advancedanalytics')]
];

echo html_writer::start_div('row mb-4');
foreach ($kpi_data as $data) {
    echo html_writer::start_div('col-md-3');
    echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', $data);
    echo html_writer::end_div();
}
echo html_writer::end_div();

// ---------------------------------------------------------
// ROW 2: PHASE 5 VISUAL CHARTS
// ---------------------------------------------------------
echo html_writer::start_div('row mb-5');

// Chart 1: Department Completion Performance (Bar)
echo html_writer::start_div('col-md-8');
echo html_writer::start_div('card shadow-sm h-100 p-4');
echo html_writer::tag('h5', 'Department Performance (Top 10)');
$dept_sql = "SELECT department, avg_completion FROM {local_adv_dept_stats} WHERE timeframe_days = ? ORDER BY avg_completion DESC LIMIT 10";
$dept_stats = $DB->get_records_sql($dept_sql, [in_array($timerange, [7,30,90,365]) ? $timerange : 30]);

if (empty($dept_stats)) {
    echo html_writer::tag('p', 'No department data aggregated yet.', ['class' => 'text-muted mt-3']);
} else {
    $chart_bar = new \core\chart_bar();
    $labels = []; $values = [];
    foreach ($dept_stats as $stat) {
        $labels[] = s($stat->department ?: 'Unassigned');
        $values[] = (float)$stat->avg_completion;
    }
    $series = new \core\chart_series('Avg Completion %', $values);
    $chart_bar->add_series($series);
    $chart_bar->set_labels($labels);
    echo $OUTPUT->render($chart_bar);
}
echo html_writer::end_div();
echo html_writer::end_div();

// Chart 2: Course Tracking Health (Doughnut/Pie)
echo html_writer::start_div('col-md-4');
echo html_writer::start_div('card shadow-sm h-100 p-4');
echo html_writer::tag('h5', 'Platform Tracking Health');
$health_sql = "SELECT enablecompletion, COUNT(id) as ccount FROM {course} WHERE id > 1 GROUP BY enablecompletion";
$health_data = $DB->get_records_sql($health_sql);

if (empty($health_data)) {
    echo html_writer::tag('p', 'No courses found.', ['class' => 'text-muted mt-3']);
} else {
    $chart_pie = new \core\chart_pie();
    $labels = []; $values = [];
    
    $tracked = isset($health_data[1]) ? $health_data[1]->ccount : 0;
    $untracked = isset($health_data[0]) ? $health_data[0]->ccount : 0;
    
    $series = new \core\chart_series('Courses', [$tracked, $untracked]);
    $chart_pie->add_series($series);
    $chart_pie->set_labels(['Tracking Enabled (Good)', 'Tracking Disabled (Bad)']);
    echo $OUTPUT->render($chart_pie);
}
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::end_div(); // End Chart Row

// ---------------------------------------------------------
// ROW 3: AI INSIGHTS
// ---------------------------------------------------------
echo html_writer::tag('h3', 'Platform Insights & Warnings', ['class' => 'mt-4 border-bottom pb-2']);

$insights = \local_advancedanalytics\insights_engine::get_active_insights();

if (empty($insights)) {
    echo html_writer::tag('div', 'No active insights or warnings at this time. All systems nominal.', ['class' => 'alert alert-success shadow-sm']);
} else {
    echo html_writer::start_div('row');
    foreach ($insights as $insight) {
        $data = json_decode($insight->insight_data);
        
        $border_class = 'border-info'; $icon = 'fa-info-circle text-info'; $text = '';
        if ($insight->severity === 'critical') { $border_class = 'border-danger'; $icon = 'fa-exclamation-triangle text-danger'; } 
        elseif ($insight->severity === 'warning') { $border_class = 'border-warning'; $icon = 'fa-bell text-warning'; }

        if ($insight->insight_type === 'inactive_user') {
            $text = "<strong>" . s($data->fullname) . "</strong> hasn't logged in for " . $data->days . " days. Consider a re-engagement nudge.";
        } elseif ($insight->insight_type === 'suspicious_speed') {
            $text = "<strong>" . s($data->fullname) . "</strong> completed " . $data->count . " courses in less than 24 hours. Verify actual content engagement.";
        } elseif ($insight->insight_type === 'low_compliance') {
            $text = "<strong>" . $data->overdue . " users</strong> are overdue for mandatory training. Global compliance rate has dropped to <strong>" . $data->rate . "%</strong>.";
        } else {
            $text = "System insight generated.";
        }

        $time_ago = format_time(time() - $insight->generated_at) . ' ago';

        echo html_writer::start_div('col-md-4 mb-3');
        echo html_writer::start_div("card shadow-sm h-100 $border_class");
        echo html_writer::start_div('card-body d-flex flex-column');
        echo html_writer::tag('p', "<i class='fa $icon mr-2'></i>" . $text, ['class' => 'flex-grow-1']);
        echo html_writer::start_div('d-flex justify-content-between align-items-center mt-3 pt-2 border-top');
        echo html_writer::tag('small', 'Generated: ' . $time_ago, ['class' => 'text-muted']);
        
        $dismiss_url = new moodle_url('/local/advancedanalytics/pages/executive.php', ['action' => 'dismissinsight', 'insightid' => $insight->id, 'sesskey' => sesskey(), 'timerange' => $timerange]);
        echo html_writer::link($dismiss_url, 'Dismiss', ['class' => 'btn btn-sm btn-outline-secondary']);
        
        echo html_writer::end_div(); echo html_writer::end_div(); echo html_writer::end_div(); echo html_writer::end_div();
    }
    echo html_writer::end_div();
}

echo $OUTPUT->footer();
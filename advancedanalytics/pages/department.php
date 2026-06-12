<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();

$is_admin = is_siteadmin() || has_capability('local/advancedanalytics:viewall', $context);
$is_manager = has_capability('local/advancedanalytics:viewdepartment', $context);

// Security: Must have department view or be admin
if (!$is_admin && !$is_manager) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access department dashboard');
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/department.php'));
$PAGE->set_title(get_string('page_department', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_department', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_department', 'local_advancedanalytics'));

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('department');

// --- ADMIN DEPARTMENT SELECTOR ---
$req_dept = optional_param('dept', '', PARAM_TEXT);
$active_dept = '';

if ($is_admin) {
    $active_dept = $req_dept;
    
    // Fetch all unique departments currently assigned to users
    $dept_options = $DB->get_fieldset_sql("SELECT DISTINCT department FROM {user} WHERE deleted = 0 AND department IS NOT NULL AND department != '' ORDER BY department ASC");
    
    echo html_writer::start_div('card p-3 mb-4 bg-light shadow-sm');
    echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'form-inline']);
    echo html_writer::tag('label', 'View As Department: ', ['class' => 'mr-2 font-weight-bold']);
    echo html_writer::start_tag('select', ['name' => 'dept', 'class' => 'custom-select mr-3', 'onchange' => 'this.form.submit()']);
    echo html_writer::tag('option', '-- Select a Department --', ['value' => '']);
    foreach ($dept_options as $d) {
        $sel = ($active_dept === $d) ? 'selected' : '';
        echo "<option value=\"".s($d)."\" $sel>".s($d)."</option>";
    }
    echo html_writer::end_tag('select');
    echo html_writer::end_tag('form');
    echo html_writer::end_div();
    
    // Halt rendering if Admin hasn't picked a department yet
    if (empty($active_dept)) {
        echo $OUTPUT->notification('Please select a department from the dropdown above to view its team analytics.', 'info');
        echo $OUTPUT->footer();
        exit;
    }
} else {
    // Strict Manager Guard: Normal managers are locked to their own profile's department
    $active_dept = $USER->department;
    if (empty($active_dept)) {
        $profile_link = html_writer::link(new moodle_url('/user/profile.php', ['id' => $USER->id]), get_string('viewmyprofile', 'local_advancedanalytics'));
        echo $OUTPUT->notification(get_string('nodeptassigned', 'local_advancedanalytics') . ' ' . $profile_link, 'warning');
        echo $OUTPUT->footer();
        exit;
    }
}

$timerange = optional_param('timerange', 30, PARAM_INT);

// We pass 'manager' to the service here to strictly isolate the data to $active_dept
$service = new \local_advancedanalytics\analytics_service($USER->id, 'manager', $active_dept, $timerange);
$kpis = $service->get_kpis();

// Banner
echo html_writer::start_div('alert alert-primary mb-4 shadow-sm');
echo html_writer::tag('h5', "Department: <strong>" . s($active_dept) . "</strong> | Active Timeframe: Last $timerange Days", ['class' => 'm-0']);
echo html_writer::end_div();

// KPI Row (FIXED: Passing tooltip text directly into the array to prevent HTML escaping leaks)
$kpi_data = [
    ['value' => $kpis['total_users'], 'label' => 'Team Size', 'tooltip_text' => 'Users with matching department field in their profile.'],
    ['value' => $kpis['active_users'], 'label' => 'Active This Period', 'tooltip_text' => 'Team members who accessed Moodle in the selected range.'],
    ['value' => $kpis['total_enrollments'], 'label' => 'Team Enrollments', 'tooltip_text' => 'Total course enrollments for your team.'],
    ['value' => $kpis['total_completions'], 'label' => 'Team Completions', 'tooltip_text' => 'Total courses completed by your team.']
];

echo html_writer::start_div('row mb-5');
foreach ($kpi_data as $data) {
    echo html_writer::start_div('col-md-3');
    echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', $data);
    echo html_writer::end_div();
}
echo html_writer::end_div();

// --- ROW 2: PHASE 5 VISUAL CHARTS & TABLES ---
echo html_writer::start_div('row');

// Chart: Course Progress
echo html_writer::start_div('col-md-7');
echo html_writer::start_div('card shadow-sm h-100 p-4');
echo html_writer::tag('h5', 'Team Course Progress (Average Completion %)', ['class' => 'mb-4 border-bottom pb-2']);

$chart_sql = "
    SELECT c.id, c.fullname, COUNT(ue.id) as total_enrolled,
           SUM(CASE WHEN cc.timecompleted IS NOT NULL THEN 1 ELSE 0 END) as total_completed
    FROM {course} c
    JOIN {enrol} e ON e.courseid = c.id
    JOIN {user_enrolments} ue ON ue.enrolid = e.id
    JOIN {user} u ON ue.userid = u.id
    LEFT JOIN {course_completions} cc ON cc.course = c.id AND cc.userid = u.id
    WHERE u.department = ? AND ue.status = 0 AND u.deleted = 0
    GROUP BY c.id, c.fullname
    HAVING COUNT(ue.id) > 0
    ORDER BY total_enrolled DESC
    LIMIT 10
";
$chart_data = $DB->get_records_sql($chart_sql, [$active_dept]);

if (empty($chart_data)) {
    echo html_writer::tag('p', 'No active enrollments found for this department.', ['class' => 'text-muted mt-3']);
} else {
    $chart_bar = new \core\chart_bar();
    $labels = []; $values = [];
    foreach ($chart_data as $cd) {
        $labels[] = shorten_text(format_string($cd->fullname), 15);
        $values[] = round(($cd->total_completed / $cd->total_enrolled) * 100, 1);
    }
    $series = new \core\chart_series('Avg Completion %', $values);
    $chart_bar->add_series($series);
    $chart_bar->set_labels($labels);
    
    // Lock Y-axis to 100%
    $yaxis = new \core\chart_axis();
    $yaxis->set_max(100);
    $yaxis->set_min(0);
    $chart_bar->set_yaxis($yaxis);
    
    echo $OUTPUT->render($chart_bar);
}
echo html_writer::end_div();
echo html_writer::end_div();

// Mini Compliance Summary
echo html_writer::start_div('col-md-5');
echo html_writer::start_div('card shadow-sm h-100 p-4');
echo html_writer::tag('h5', 'Mini Compliance Summary', ['class' => 'mb-4 border-bottom pb-2']);

$comp_engine = new \local_advancedanalytics\compliance_engine($USER->id, 'manager', $active_dept);
$comp_data = $comp_engine->get_aggregate_compliance();

if (empty($comp_data)) {
     echo html_writer::tag('p', 'No mandatory courses configured or mapped to this team.', ['class' => 'text-muted mt-3']);
} else {
    $ctable = new html_table();
    $ctable->attributes['class'] = 'table table-sm table-striped';
    $ctable->head = ['Course', 'Compliant', 'Overdue'];
    $row_count = 0;
    foreach ($comp_data as $cd) {
        if ($row_count++ > 5) break; 
        $ctable->data[] = [
            s(shorten_text($cd['coursename'], 20)),
            html_writer::tag('span', $cd['compliant'], ['class' => 'text-success font-weight-bold']),
            html_writer::tag('span', $cd['overdue'], ['class' => 'text-danger font-weight-bold'])
        ];
    }
    echo html_writer::table($ctable);
    
    $full_link = new moodle_url('/local/advancedanalytics/pages/compliance.php'); 
    echo html_writer::link($full_link, 'View full compliance report →', ['class' => 'mt-3 d-block']);
}
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::end_div(); // End Row 2

echo $OUTPUT->footer();
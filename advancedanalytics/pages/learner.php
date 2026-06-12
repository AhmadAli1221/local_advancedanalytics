<?php
require_once(__DIR__ . '/../../../config.php');

require_login();
$context = context_system::instance();
require_capability('local/advancedanalytics:viewown', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/pages/learner.php'));
$PAGE->set_title(get_string('page_learner', 'local_advancedanalytics'));
$PAGE->set_heading(get_string('page_learner', 'local_advancedanalytics'));
$PAGE->navbar->add(get_string('pluginname', 'local_advancedanalytics'), new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->navbar->add(get_string('page_learner', 'local_advancedanalytics'));

// PRIVACY ENFORCEMENT: Learners can only ever query their own ID
$userid = $USER->id; 
$service = new \local_advancedanalytics\analytics_service($userid, 'learner', null, 30);
$kpis = $service->get_kpis();
$my_courses = $service->get_live_hybrid_scores(20);

echo $OUTPUT->header();
echo \local_advancedanalytics\ui_helper::render_tabs('learner');

echo html_writer::tag('h4', "Welcome back, " . s($USER->firstname) . "! Here's your learning snapshot.", ['class' => 'mb-4']);

// KPI Row
$kpi_data = [
    ['value' => $kpis['total_enrollments'], 'label' => 'My Active Courses', 'tooltip_text' => 'Courses you are currently taking.'],
    ['value' => $kpis['total_completions'], 'label' => 'Recently Completed', 'tooltip_text' => 'Courses finished in the last 30 days.'],
];

echo html_writer::start_div('row mb-5');
foreach ($kpi_data as $data) {
    echo html_writer::start_div('col-md-4');
    echo $OUTPUT->render_from_template('local_advancedanalytics/kpi_card', $data);
    echo html_writer::end_div();
}
echo html_writer::end_div();

// Live Course Progress
echo html_writer::tag('h5', 'My Active Course Progress', ['class' => 'border-bottom pb-2 mb-3']);

if (empty($my_courses)) {
    echo html_writer::tag('div', 'You are not currently enrolled in any active courses.', ['class' => 'alert alert-secondary']);
} else {
    echo html_writer::start_div('row');
    foreach ($my_courses as $course) {
        // Dynamic badge styling based on backend logic
        $badge_class = $course->is_passing ? 'badge-success' : 'badge-warning';
        if ($course->status === 'Completed (No Grade)') {
            $badge_class = 'badge-primary';
        }

        echo html_writer::start_div('col-md-6 mb-3');
        echo html_writer::start_div('card shadow-sm h-100 p-3');
        echo html_writer::tag('h6', s($course->course_name), ['class' => 'text-truncate font-weight-bold']);
        echo html_writer::tag('p', 'Status: <span class="badge ' . $badge_class . '">' . s($course->status) . '</span>', ['class' => 'mb-1 small']);
        echo html_writer::tag('p', 'Score/Progress: <strong>' . s($course->score_display) . '</strong>', ['class' => 'mb-0 small text-muted']);
        echo html_writer::end_div(); // card
        echo html_writer::end_div(); // col
    }
    echo html_writer::end_div();
}

echo $OUTPUT->footer();